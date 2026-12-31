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

namespace report_complianceplus;

use report_complianceplus\local\schedule_store;

/**
 * Removes data when the course, the category, the cohort or the person it belongs to is deleted.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * A course is gone.
     *
     * @param \core\event\course_deleted $event
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        $DB->delete_records('report_complianceplus_usage', ['courseid' => $event->objectid]);
        $DB->delete_records('report_complianceplus_validity', ['courseid' => $event->objectid]);
        self::place_deleted((int) $event->contextid);
    }

    /**
     * A category is gone.
     *
     * @param \core\event\course_category_deleted $event
     */
    public static function category_deleted(\core\event\course_category_deleted $event): void {
        self::place_deleted((int) $event->contextid);
    }

    /**
     * Removes reports, schedules and files of a place. The entries in the audit trail stay.
     *
     * @param int $contextid
     */
    private static function place_deleted(int $contextid): void {
        global $DB;
        foreach ($DB->get_fieldset_select('report_complianceplus_sched', 'id', 'contextid = ?', [$contextid]) as $id) {
            schedule_store::remove((int) $id);
        }
        $reports = $DB->get_fieldset_select('report_complianceplus_defs', 'id', 'contextid = ?', [$contextid]);
        foreach ($reports as $id) {
            foreach ($DB->get_fieldset_select('report_complianceplus_sched', 'id', 'reportid = ?', [$id]) as $schedid) {
                schedule_store::remove((int) $schedid);
            }
        }
        $DB->delete_records('report_complianceplus_defs', ['contextid' => $contextid]);
        get_file_storage()->delete_area_files($contextid, 'report_complianceplus');
        $DB->set_field('report_complianceplus_packets', 'status', 'expired', ['contextid' => $contextid]);
    }

    /**
     * A cohort is gone.
     *
     * Reports that are limited to it stay limited and are empty from now on: without the limit they would show everybody.
     *
     * @param \core\event\cohort_deleted $event
     */
    public static function cohort_deleted(\core\event\cohort_deleted $event): void {
        global $DB;
        $DB->delete_records('report_complianceplus_scopes', ['cohortid' => $event->objectid]);
    }

    /**
     * A person is gone.
     *
     * @param \core\event\user_deleted $event
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        privacy\provider::erase_user((int) $event->objectid);
    }
}
