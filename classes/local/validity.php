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
 * How long the completion of a course counts.
 *
 * A course without an entry of its own follows the default of the site. Zero days means that it does not expire.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class validity {
    /** @var int Ten years. */
    public const MAXDAYS = 3660;
    /** @var int Courses on a page. */
    public const PERPAGE = 50;

    /**
     * Expression for the number of days; needs the join "validity".
     *
     * @return string
     */
    public static function days_sql(): string {
        return 'COALESCE(va.validdays, ' . self::default_days() . ')';
    }

    /**
     * Expression for the time of expiry; needs the joins "completion" and "validity". NULL: never, or not completed.
     *
     * @return string
     */
    public static function expiry_sql(): string {
        $days = self::days_sql();
        return "(CASE WHEN cc.timecompleted > 0 AND $days > 0 THEN cc.timecompleted + $days * " . DAYSECS . ' ELSE NULL END)';
    }

    /**
     * Default of the site.
     *
     * @return int
     */
    public static function default_days(): int {
        return min(self::MAXDAYS, max(0, (int) get_config('report_complianceplus', 'defaultvalidity')));
    }

    /**
     * Stores the period of a course. The caller has checked the capability in the course.
     *
     * @param int $courseid
     * @param int|null $days Null goes back to the default of the site
     */
    public static function set(int $courseid, ?int $days): void {
        global $DB, $USER;
        if ($days !== null && ($days < 0 || $days > self::MAXDAYS)) {
            throw new \invalid_parameter_exception('days');
        }
        $lock = \core\lock\lock_config::get_lock_factory('report_complianceplus')->get_lock("validity$courseid", 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $record = $DB->get_record('report_complianceplus_validity', ['courseid' => $courseid]);
            if ($days === null) {
                $DB->delete_records('report_complianceplus_validity', ['courseid' => $courseid]);
            } else {
                $values = ['courseid' => $courseid, 'validdays' => $days, 'usermodified' => $USER->id,
                    'timemodified' => \core\di::get(\core\clock::class)->time()];
                if ($record) {
                    $DB->update_record('report_complianceplus_validity', ['id' => $record->id] + $values);
                } else {
                    $DB->insert_record('report_complianceplus_validity', $values);
                }
            }
        } finally {
            $lock->release();
        }
        $old = $record ? (int) $record->validdays : null;
        if ($old !== $days) {
            \report_complianceplus\event\validity_updated::create(['context' => \context_course::instance($courseid),
                'other' => ['old' => $old, 'new' => $days]])->trigger();
        }
    }

    /**
     * Courses of a place whose period the person may set.
     *
     * @param \context $context
     * @param string $search
     * @param int $page
     * @return array Rows for the template, and their number
     */
    public static function courses(\context $context, string $search, int $page): array {
        global $DB, $USER;
        $bag = new param_bag();
        $access = new access((int) $USER->id, $context);
        $where = $access->in_place($bag, 'c.id') . ' AND ' . $access->in_courses($bag, 'c.id', access::CONFIGURE)
            . ' AND (c.visible = 1 OR ' . $access->in_courses($bag, 'c.id', 'moodle/course:viewhiddencourses') . ')';
        if ($search !== '') {
            $like = '%' . $DB->sql_like_escape($search) . '%';
            $where .= ' AND (' . $DB->sql_like('c.fullname', $bag->add($like), false) . ' OR '
                . $DB->sql_like('c.shortname', $bag->add($like), false) . ')';
        }
        $total = $DB->count_records_sql("SELECT COUNT(1) FROM {course} c WHERE $where", $bag->all());
        $records = $DB->get_records_sql(
            "SELECT c.id, c.fullname, c.enablecompletion, va.validdays FROM {course} c
            LEFT JOIN {report_complianceplus_validity} va ON va.courseid = c.id WHERE $where ORDER BY c.fullname, c.id",
            $bag->all(),
            $page * self::PERPAGE,
            self::PERPAGE
        );
        $rows = [];
        foreach ($records as $record) {
            $rows[] = ['id' => (int) $record->id, 'days' => $record->validdays ?? '', 'untracked' => !$record->enablecompletion,
                'name' => formatter::name($record->fullname, \context_course::instance($record->id))];
        }
        return [$rows, $total];
    }

    /**
     * Saves the periods of one page.
     *
     * @param array $days By course; an empty text takes the setting of the site
     * @param \context $context
     * @param array $was Values when the page was opened. Only what differs is saved, so that a page that was left open does not
     *     undo what somebody else has changed since.
     * @return int Number of changed courses
     */
    public static function save_page(array $days, \context $context, array $was = []): int {
        global $DB, $USER;
        $bag = new param_bag();
        $access = new access((int) $USER->id, $context);
        $days = array_filter($days, fn($value, $id) => !isset($was[$id]) || $was[$id] !== $value, ARRAY_FILTER_USE_BOTH);
        if (!$days) {
            return 0;
        }
        $ids = array_slice(array_map('intval', array_keys($days)), 0, self::PERPAGE);
        $where = 'c.id ' . $bag->in($ids) . ' AND ' . $access->in_place($bag, 'c.id') . ' AND '
            . $access->in_courses($bag, 'c.id', access::CONFIGURE);
        $records = $DB->get_records_sql("SELECT c.id, va.validdays FROM {course} c
            LEFT JOIN {report_complianceplus_validity} va ON va.courseid = c.id WHERE $where", $bag->all());
        $changes = [];
        foreach ($records as $id => $record) {
            $value = $days[$id];
            if ($value !== '' && (!ctype_digit($value) || (int) $value > self::MAXDAYS)) {
                throw new \moodle_exception('error_validity', 'report_complianceplus', '', self::MAXDAYS);
            }
            $new = $value === '' ? null : (int) $value;
            if ($new !== ($record->validdays === null ? null : (int) $record->validdays)) {
                $changes[$id] = $new;
            }
        }
        foreach ($changes as $id => $new) {
            self::set((int) $id, $new);
        }
        return count($changes);
    }
}
