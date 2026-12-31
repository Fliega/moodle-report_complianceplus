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

use report_complianceplus\local\definition;
use report_complianceplus\local\presets;

/**
 * Test data for CompliancePlus.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_complianceplus_generator extends component_generator_base {
    /**
     * Creates a report from a ready-made one or from a definition.
     *
     * @param array $record Keys name, contextid, ownerid, is_public, preset, definition
     * @return stdClass
     */
    public function create_report(array $record): stdClass {
        global $DB;
        $definition = isset($record['definition']) ? definition::clean($record['definition'])
            : presets::definition($record['preset'] ?? 'completion');
        $now = \core\di::get(\core\clock::class)->time();
        $id = $DB->insert_record('report_complianceplus_defs', $definition->to_columns() + [
            'contextid' => $record['contextid'] ?? \context_system::instance()->id,
            'name' => $record['name'] ?? 'Report', 'description' => $record['description'] ?? '',
            'ownerid' => $record['ownerid'] ?? get_admin()->id, 'is_public' => $record['is_public'] ?? 0,
            'timecreated' => $now, 'timemodified' => $now]);
        return $DB->get_record('report_complianceplus_defs', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Sets how long completion of a course is valid.
     *
     * @param array $record Keys courseid, days
     */
    public function create_validity(array $record): void {
        global $DB;
        $DB->insert_record('report_complianceplus_validity', ['courseid' => $record['courseid'], 'validdays' => $record['days'],
            'usermodified' => get_admin()->id, 'timemodified' => time()]);
    }

    /**
     * Assigns a cohort to a person.
     *
     * @param array $record Keys userid, cohortid
     */
    public function create_scope(array $record): void {
        global $DB;
        $DB->insert_record('report_complianceplus_scopes', ['userid' => $record['userid'], 'cohortid' => $record['cohortid'],
            'usermodified' => get_admin()->id, 'timecreated' => time()]);
    }

    /**
     * Completes a course some days ago.
     *
     * @param array $record Keys userid, courseid, daysago
     */
    public function create_completion(array $record): void {
        global $DB;
        $time = \core\di::get(\core\clock::class)->time() - $record['daysago'] * DAYSECS;
        $DB->delete_records('course_completions', ['userid' => $record['userid'], 'course' => $record['courseid']]);
        $DB->insert_record('course_completions', ['userid' => $record['userid'], 'course' => $record['courseid'],
            'timeenrolled' => $time - DAYSECS, 'timestarted' => $time - DAYSECS, 'timecompleted' => $time]);
    }

    /**
     * Estimated time of one day.
     *
     * @param array $record Keys userid, courseid, daykey, seconds, logins
     */
    public function create_usage(array $record): void {
        global $DB;
        $DB->insert_record('report_complianceplus_usage', $record + ['events' => 5, 'logins' => 0, 'seconds' => 600,
            'firstevent' => 1000, 'lastevent' => 2000]);
    }
}
