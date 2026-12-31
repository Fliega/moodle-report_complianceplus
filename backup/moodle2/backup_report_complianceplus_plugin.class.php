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

/**
 * Backs up what belongs to a course: how long completion is valid and the shared reports of the course.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_report_complianceplus_plugin extends backup_report_plugin {
    /**
     * Structure below the course.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure(): backup_plugin_element {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $validity = new backup_nested_element('validity', null, ['validdays']);
        $reports = new backup_nested_element('reports');
        $report = new backup_nested_element('report', ['id'], ['name', 'description', 'rowtype', 'columns_json', 'filters_json',
            'sort_json']);
        $plugin->add_child($wrapper);
        $wrapper->add_child($validity);
        $wrapper->add_child($reports);
        $reports->add_child($report);
        $validity->set_source_table('report_complianceplus_validity', ['courseid' => backup::VAR_COURSEID]);
        // Reports for one cohort stay behind: another site can have another cohort with the same id.
        $report->set_source_sql('SELECT d.* FROM {report_complianceplus_defs} d
            WHERE d.contextid = ? AND d.is_public = 1 AND d.cohortid = 0 ORDER BY d.id', [backup::VAR_CONTEXTID]);
        return $plugin;
    }
}
