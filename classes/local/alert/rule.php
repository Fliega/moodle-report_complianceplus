<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace report_complianceplus\local\alert;

use report_complianceplus\local\access;
use report_complianceplus\local\definition;
use report_complianceplus\local\field;
use report_complianceplus\local\formatter;
use report_complianceplus\local\query;

/**
 * Conditions that can trigger an alert.
 *
 * Each one is a report: the same query decides what is found and what the recipient may see of it.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rule {
    /** @var string[] Kinds of alerts; names are rule_<kind>. */
    public const KINDS = ['inactive', 'notcompleted', 'grading', 'expiry', 'completionrate'];

    /**
     * An alert.
     *
     * @param string $kind
     * @param int $limit
     * @param int $cohortid
     */
    public function __construct(
        /** @var string One of KINDS. */
        public readonly string $kind,
        /** @var int Days, or a percentage for completionrate. */
        public readonly int $limit,
        /** @var int Only members of this cohort; 0: all. */
        public readonly int $cohortid
    ) {
        if (!in_array($kind, self::KINDS, true) || $limit < 0 || $limit > ($kind === 'completionrate' ? 100 : 3660)) {
            throw new \invalid_parameter_exception('rule');
        }
    }

    /**
     * Reads the rule of a stored alert.
     *
     * @param \stdClass $sched Row of report_complianceplus_sched
     * @return self
     */
    public static function from_record(\stdClass $sched): self {
        $data = json_decode((string) $sched->threshold_json, true);
        return new self((string) ($data['kind'] ?? ''), (int) ($data['limit'] ?? 0), (int) $sched->cohortid);
    }

    /**
     * Everything that meets the condition now.
     *
     * @param access $access Rights of the recipient
     * @return \Generator Objects with hash, userid, courseid and values (texts by key of the field)
     */
    public function find(access $access): \Generator {
        if ($this->kind === 'completionrate') {
            yield from $this->rates($access);
            return;
        }
        foreach ($this->definitions() as $definition) {
            $query = new query($definition, $access);
            $formatter = new formatter();
            $keys = array_keys($query->headings());
            foreach ($query->rows() as $row) {
                $values = [];
                $expires = '';
                foreach ($keys as $index => $key) {
                    $values[$key] = $formatter->value($query->field($key), $row->{"f$index"});
                    // A renewed certificate has a new date and is a new finding when that comes near.
                    $expires .= $key === 'x_expires' ? '-' . (int) $row->{"f$index"} : '';
                }
                yield (object) [
                    'hash' => sha1("$this->kind-$definition->rowtype-$row->rowuserid-$row->rowcourseid-$row->rowitemid$expires"),
                    'userid' => (int) $row->rowuserid, 'courseid' => (int) $row->rowcourseid, 'values' => $values,
                ];
            }
        }
    }

    /**
     * Labels of the values, in the order of the message.
     *
     * @return string[] By key
     */
    public function headings(): array {
        if ($this->kind === 'completionrate') {
            return ['c_fullname' => get_string('field_c_fullname', 'report_complianceplus'),
                'rate' => get_string('rule_rate', 'report_complianceplus')];
        }
        $headings = [];
        foreach ($this->definitions() as $definition) {
            foreach ($definition->columns as $column) {
                $headings[$column['key']] = get_string('field_' . $column['key'], 'report_complianceplus');
            }
        }
        return $headings;
    }

    /**
     * Reports behind the condition.
     *
     * @return definition[]
     */
    private function definitions(): array {
        $active = ['key' => 'e_status', 'op' => 'any', 'value' => ['active']];
        $open = ['key' => 'cc_status', 'op' => 'none', 'value' => ['completed']];
        $days = (string) $this->limit;
        $make = fn(string $rowtype, array $columns, array $filters) => definition::clean([
            'rowtype' => $rowtype, 'columns' => array_map(fn($key) => ['key' => $key], $columns), 'filters' => $filters,
            'sort' => [['key' => end($columns), 'dir' => 'desc']], 'cohortid' => $this->cohortid]);
        return match ($this->kind) {
            'inactive' => [$make('enrolment', ['u_fullname', 'c_fullname', 'a_lastaccess', 'a_inactive'],
                [$active, $open, ['key' => 'a_inactive', 'op' => 'atleast', 'value' => $days]])],
            'notcompleted' => [$make('enrolment', ['u_fullname', 'c_fullname', 'cc_progress', 'e_days'],
                [$active, ['key' => 'cc_status', 'op' => 'any', 'value' => ['inprogress', 'notyetstarted']],
                    ['key' => 'e_days', 'op' => 'atleast', 'value' => $days]])],
            'grading' => [$make('activity', ['u_fullname', 'c_fullname', 'm_name', 'm_waiting'],
                [['key' => 'm_waiting', 'op' => 'atleast', 'value' => $days]])],
            'expiry' => [
                $make(
                    'enrolment',
                    ['u_fullname', 'c_fullname', 'x_expires', 'x_daysleft'],
                    [$active, ['key' => 'x_daysleft', 'op' => 'atmost', 'value' => $days]]
                ),
                $make(
                    'credential',
                    ['u_fullname', 'c_fullname', 'r_name', 'x_expires', 'x_daysleft'],
                    [['key' => 'x_daysleft', 'op' => 'atmost', 'value' => $days]]
                ),
            ],
        };
    }

    /**
     * Courses in which enough learners have completed.
     *
     * @param access $access
     * @return \Generator
     */
    private function rates(access $access): \Generator {
        $query = new query(definition::clean(['rowtype' => 'enrolment',
            'columns' => [['key' => 'c_fullname'], ['key' => 'cc_status']], 'cohortid' => $this->cohortid,
            'filters' => [['key' => 'e_status', 'op' => 'any', 'value' => ['active']],
                ['key' => 'cc_status', 'op' => 'none', 'value' => ['nottracked']]]]), $access);
        $courses = [];
        $formatter = new formatter();
        foreach ($query->rows() as $row) {
            $course = $courses[(int) $row->rowcourseid] ??= (object) ['all' => 0, 'done' => 0,
                'name' => $formatter->value($query->field('c_fullname'), $row->f0)];
            $course->all++;
            $course->done += $row->f1 === 'completed' ? 1 : 0;
        }
        foreach ($courses as $id => $course) {
            if ($course->done * 100 >= $this->limit * $course->all && $course->done > 0) {
                yield (object) ['hash' => sha1("completionrate-$id-$this->limit"), 'userid' => 0, 'courseid' => $id,
                    'values' => ['c_fullname' => $course->name, 'rate' => "$course->done / $course->all ("
                        . floor($course->done * 100 / $course->all) . ' %)']];
            }
        }
    }
}
