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
 * Turns a definition into SQL for one person and reads the result.
 *
 * The parts that decide whose data comes back are in the class access. This class puts the tables for each kind of row
 * together, adds only the joins that the chosen columns need, and never puts a value from outside into the statement.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class query {
    /** @var field[] Fields of this kind of row that exist on this site. */
    private array $fields;

    /** @var string[] Keys in the definition that no longer exist, for example a deleted profile field. */
    public readonly array $missing;

    /**
     * Prepares a report for one person.
     *
     * @param definition $definition
     * @param access $access
     * @param int[] $userids
     */
    public function __construct(
        /** @var definition What to show. */
        public readonly definition $definition,
        /** @var access Whose rights apply. */
        public readonly access $access,
        /** @var int[] Only these learners, for files that are written in portions; empty: all. */
        private readonly array $userids = []
    ) {
        $this->fields = field_registry::fields($definition->rowtype);
        $used = array_column([...$definition->columns, ...$definition->filters, ...$definition->sort], 'key');
        $this->missing = array_values(array_unique(array_diff($used, array_keys($this->fields))));
    }

    /**
     * Columns of the result.
     *
     * @return array Labels by key of the field, not escaped
     */
    public function headings(): array {
        $headings = [];
        foreach ($this->definition->columns as $column) {
            if ($field = $this->fields[$column['key']] ?? null) {
                $headings[$column['key']] = $column['label'] !== '' ? $column['label'] : $field->label;
            }
        }
        return $headings;
    }

    /**
     * A field of the report.
     *
     * @param string $key
     * @return field
     */
    public function field(string $key): field {
        return $this->fields[$key];
    }

    /**
     * Checks conditions and fields without asking the database.
     */
    public function validate(): void {
        if ($this->missing) {
            throw new \moodle_exception('missing', 'report_complianceplus');
        }
        $this->filters(new param_bag());
    }

    /**
     * Number of rows.
     *
     * @return int
     */
    public function count(): int {
        global $DB;
        $bag = new param_bag();
        $from = $this->from($bag, array_column($this->definition->filters, 'key'));
        return $DB->count_records_sql("SELECT COUNT(1) $from", $bag->all());
    }

    /**
     * Rows as they are in the database.
     *
     * @param int $offset
     * @param int $limit 0: all
     * @return \Generator Objects with f0, f1, ... in the order of headings(), and rowuserid, rowcourseid, rowitemid
     */
    public function rows(int $offset = 0, int $limit = 0): \Generator {
        global $DB;
        $bag = new param_bag();
        $select = [];
        $keys = array_keys($this->headings());
        foreach ($keys as $index => $key) {
            $select[] = $this->guarded($bag, $this->fields[$key]) . " AS f$index";
        }
        // Rows can also be put in the order of a column that is not shown.
        $order = [];
        foreach ($this->definition->sort as $index => $sort) {
            if (!isset($this->fields[$sort['key']])) {
                continue;
            }
            $shown = array_search($sort['key'], $keys, true);
            $alias = $shown === false ? "s$index" : "f$shown";
            if ($shown === false) {
                $select[] = $this->guarded($bag, $this->fields[$sort['key']]) . " AS $alias";
            }
            $order[] = $alias . ($sort['dir'] === 'desc' ? ' DESC' : ' ASC');
        }
        [$course, $item, $unique] = match ($this->definition->rowtype) {
            'user' => ['0', '0', []],
            'enrolment' => ['c.id', '0', ['c.id']],
            'activity' => ['c.id', 'cm.id', ['c.id', 'cm.id']],
            'grade' => ['c.id', 'gi.id', ['c.id', 'gi.sortorder', 'gi.id']],
            'credential' => ['COALESCE(c.id, 0)', 'cr.issueid', ['cr.source', 'cr.issueid']],
        };
        array_push($select, 'u.id AS rowuserid', "$course AS rowcourseid", "$item AS rowitemid");
        // A fixed last order keeps pages free of repeated and missing rows.
        $order = [...$order, 'u.id', ...$unique];
        $from = $this->from($bag, array_column([...$this->definition->columns, ...$this->definition->filters,
            ...$this->definition->sort], 'key'));
        $rows = $DB->get_recordset_sql(
            'SELECT ' . implode(', ', $select) . " $from ORDER BY " . implode(', ', $order),
            $bag->all(),
            $offset,
            $limit
        );
        try {
            foreach ($rows as $row) {
                yield $row;
            }
        } finally {
            $rows->close();
        }
    }

    /**
     * Expression of a column that is empty where the person may not see it.
     *
     * @param param_bag $bag
     * @param field $field
     * @return string
     */
    private function guarded(param_bag $bag, field $field): string {
        $condition = $this->allowed($bag, $field);
        if ($condition === access::NO) {
            return 'NULL';
        }
        $sql = ($field->sql)($bag, $this->access);
        return $condition === access::YES ? $sql : "CASE WHEN $condition THEN $sql ELSE NULL END";
    }

    /**
     * Rows in which the person may see a column.
     *
     * @param param_bag $bag
     * @param field $field
     * @return string
     */
    private function allowed(param_bag $bag, field $field): string {
        if (!$field->capabilities) {
            return access::YES;
        }
        // What belongs to the course of the row is asked in this course, everything else for the learner.
        return $field->group !== 'course' && in_array($this->definition->rowtype, ['user', 'credential'])
            ? $this->access->person_with($bag, 'u.id', $field->capabilities)
            : $this->access->in_courses_all($bag, 'c.id', $field->capabilities);
    }

    /**
     * FROM and WHERE of the report.
     *
     * @param param_bag $bag
     * @param string[] $keys Fields whose joins are needed
     * @return string
     */
    private function from(param_bag $bag, array $keys): string {
        [$tables, $where] = $this->base($bag);
        $joins = [];
        foreach ($keys as $key) {
            foreach (($this->fields[$key] ?? null)?->joins ?? [] as $name) {
                $joins[$name] = field_registry::join($name);
            }
        }
        $where[] = 'u.deleted = 0';
        $where[] = 'u.id <> ' . (int) guest_user()->id;
        if ($this->definition->cohortid) {
            $cohort = $bag->add($this->definition->cohortid);
            $where[] = "u.id IN (SELECT rcm.userid FROM {cohort_members} rcm WHERE rcm.cohortid = $cohort)";
        }
        if ($this->userids) {
            $where[] = 'u.id ' . $bag->in($this->userids);
        }
        if ($filters = $this->filters($bag)) {
            $where[] = $filters;
        }
        return "FROM $tables " . implode(' ', $joins) . ' WHERE ' . implode(' AND ', $where);
    }

    /**
     * Tables of one kind of row and the conditions that limit them to what the person may see.
     *
     * @param param_bag $bag
     * @return array [string, string[]]
     */
    private function base(param_bag $bag): array {
        $access = $this->access;
        $type = $this->definition->rowtype;
        if ($type === 'user') {
            $where = [$access->person($bag, 'u.id')];
            if ($this->definition->learnersonly) {
                $where[] = 'u.id IN (' . $this->learners('lx.contextlevel = ' . CONTEXT_COURSE) . ')';
            }
            return ['{user} u', $where];
        }
        if ($type === 'credential') {
            $course = 'cr.courseid > 0 AND ' . $access->in_place($bag, 'cr.courseid') . ' AND '
                . $access->viewable($bag, 'cr.courseid') . ' AND ' . $access->learner($bag, 'cr.userid', 'c');
            $site = $access->context->contextlevel == CONTEXT_SYSTEM
                ? 'cr.courseid = 0 AND ' . $access->person($bag, 'cr.userid') : access::NO;
            $from = '(' . credentials::union() . ') cr
                JOIN {user} u ON u.id = cr.userid LEFT JOIN {course} c ON c.id = cr.courseid';
            return [$from, ["(($course) OR ($site))"]];
        }
        $active = access::active('ue', 'e');
        $where = [
            $access->in_place($bag, 'c.id'),
            $access->viewable($bag, 'c.id'),
            $access->learner($bag, 'u.id', 'c'),
            $access->enrolment($bag, 'c.id', $active),
            // Somebody enrolled twice in a course counts once: the active enrolment, else the oldest one.
            "NOT EXISTS (SELECT 1 FROM {user_enrolments} ue2 JOIN {enrol} e2 ON e2.id = ue2.enrolid
                          WHERE ue2.userid = ue.userid AND e2.courseid = e.courseid AND ue2.id <> ue.id
                                AND ((" . access::active('ue2', 'e2') . " AND NOT $active)
                                     OR (ue2.id < ue.id AND (" . access::active('ue2', 'e2') . " OR NOT $active))))",
        ];
        if ($this->definition->learnersonly) {
            $where[] = 'u.id IN (' . $this->learners('lx.contextlevel = ' . CONTEXT_COURSE . ' AND lx.instanceid = c.id') . ')';
        }
        $tables = '{user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid JOIN {course} c ON c.id = e.courseid
                   JOIN {user} u ON u.id = ue.userid';
        if ($type === 'activity') {
            $tables .= ' JOIN {course_modules} cm ON cm.course = c.id JOIN {modules} m ON m.id = cm.module';
            $where[] = 'cm.deletioninprogress = 0 AND m.visible = 1';
            // Only what is tracked or graded; texts and links without completion say nothing about a learner.
            $where[] = "(cm.completion > 0 OR EXISTS (SELECT 1 FROM {grade_items} xgi WHERE xgi.courseid = c.id
                          AND xgi.itemtype = 'mod' AND xgi.itemmodule = m.name AND xgi.iteminstance = cm.instance))";
            $where[] = '(cm.visible = 1 OR ' . $access->in_courses($bag, 'c.id', 'moodle/course:viewhiddenactivities') . ')';
            $where[] = $access->learner(
                $bag,
                'u.id',
                'c',
                'CASE WHEN c.groupmodeforce = 1 THEN c.groupmode ELSE cm.groupmode END',
                'cm.groupingid'
            );
        } else if ($type === 'grade') {
            $tables .= ' JOIN {grade_items} gi ON gi.courseid = c.id
                         LEFT JOIN {grade_grades} gg ON gg.itemid = gi.id AND gg.userid = u.id';
            $where[] = 'gi.gradetype IN (1, 2)';
            $where[] = $access->in_courses($bag, 'c.id', 'moodle/grade:viewall');
            $now = \core\di::get(\core\clock::class)->time();
            $where[] = '(' . field_registry::shown('gi.hidden', $now) . ' OR '
                . $access->in_courses($bag, 'c.id', 'moodle/grade:viewhidden') . ')';
        }
        return [$tables, $where];
    }

    /**
     * People who hold a role that is graded.
     *
     * @param string $contexts Condition on the context table lx
     * @return string
     */
    private function learners(string $contexts): string {
        global $CFG;
        $roles = array_filter(array_map('intval', explode(',', (string) ($CFG->gradebookroles ?? '')))) ?: [0];
        return "SELECT lra.userid FROM {role_assignments} lra JOIN {context} lx ON lx.id = lra.contextid
                 WHERE $contexts AND lra.roleid IN (" . implode(', ', $roles) . ')';
    }

    /**
     * All filters as one condition.
     *
     * @param param_bag $bag
     * @return string
     */
    private function filters(param_bag $bag): string {
        $parts = [];
        foreach ($this->definition->filters as $filter) {
            $field = $this->fields[$filter['key']] ?? null;
            if (!$field) {
                // A filter on a field that was deleted must not make the report wider: it matches nothing.
                $parts[] = access::NO;
                continue;
            }
            $allowed = $this->allowed($bag, $field);
            $condition = $allowed === access::NO ? access::NO : filter::condition($bag, $field, $filter, $this->access);
            $parts[] = $allowed === access::YES || $allowed === access::NO ? "($condition)" : "($allowed AND $condition)";
        }
        return $parts ? '(' . implode($this->definition->match === 'any' ? ' OR ' : ' AND ', $parts) . ')' : '';
    }
}
