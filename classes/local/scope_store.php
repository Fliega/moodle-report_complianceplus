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

namespace report_complianceplus\local;

/**
 * Which cohorts were assigned to whom.
 *
 * An assignment lets a person see the members of the cohort wherever the person may open reports, also without the right to
 * see all learners of a course.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scope_store {
    /** @var string Table of the assignments. */
    private const TABLE = 'report_complianceplus_scopes';

    /**
     * Assignments, one page of people.
     *
     * @param int $offset
     * @param int $limit
     * @return array List of rows with userid, person and cohorts (id => name)
     */
    public static function people(int $offset, int $limit): array {
        global $DB;
        $names = implode(', ', array_map(fn($name) => "u.$name", \core_user\fields::get_name_fields()));
        $people = $DB->get_records_sql("SELECT u.id, $names FROM {user} u WHERE u.deleted = 0 AND u.id IN
            (SELECT s.userid FROM {report_complianceplus_scopes} s) ORDER BY u.lastname, u.firstname, u.id", null, $offset, $limit);
        if (!$people) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal(array_keys($people));
        $rows = [];
        foreach ($people as $person) {
            $rows[$person->id] = ['userid' => (int) $person->id, 'person' => fullname($person), 'cohorts' => []];
        }
        $records = $DB->get_records_sql("SELECT s.id, s.userid, s.cohortid, c.name FROM {report_complianceplus_scopes} s
            JOIN {cohort} c ON c.id = s.cohortid WHERE s.userid $in ORDER BY c.name, s.id", $params);
        foreach ($records as $record) {
            $rows[$record->userid]['cohorts'][(int) $record->cohortid] = formatter::name($record->name);
        }
        return array_values($rows);
    }

    /**
     * Number of people with an assignment.
     *
     * @return int
     */
    public static function count(): int {
        global $DB;
        return $DB->count_records_sql('SELECT COUNT(DISTINCT s.userid) FROM {report_complianceplus_scopes} s
            JOIN {user} u ON u.id = s.userid AND u.deleted = 0');
    }

    /**
     * Assigns a cohort or takes it away.
     *
     * @param int $userid
     * @param int $cohortid
     * @param bool $assigned
     */
    public static function set(int $userid, int $cohortid, bool $assigned): void {
        global $DB, $USER;
        $system = \context_system::instance();
        require_capability(access::CONFIGURE, $system);
        $keys = ['userid' => $userid, 'cohortid' => $cohortid];
        if ($DB->record_exists(self::TABLE, $keys) === $assigned) {
            return;
        }
        if ($assigned) {
            $user = \core_user::get_user($userid, '*', MUST_EXIST);
            if ($user->deleted || isguestuser($user) || !$DB->record_exists('cohort', ['id' => $cohortid])) {
                throw new \invalid_parameter_exception('userid');
            }
            try {
                $DB->insert_record(self::TABLE, $keys + ['usermodified' => $USER->id,
                    'timecreated' => \core\di::get(\core\clock::class)->time()]);
            } catch (\dml_write_exception $e) {
                // Somebody else was faster with the same assignment.
                return;
            }
        } else {
            $DB->delete_records(self::TABLE, $keys);
        }
        \report_complianceplus\event\scope_updated::create(['context' => $system, 'relateduserid' => $userid,
            'other' => ['cohortid' => $cohortid, 'added' => $assigned]])->trigger();
    }
}
