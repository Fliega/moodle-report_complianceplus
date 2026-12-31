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

use report_complianceplus\local\access;
use report_complianceplus\local\definition;
use report_complianceplus\local\validity;

/**
 * Restores the validity period and the shared reports of a course.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_report_complianceplus_plugin extends restore_report_plugin {
    /**
     * Elements of the backup.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure(): array {
        return [
            new restore_path_element('complianceplus_validity', $this->get_pathfor('/validity')),
            new restore_path_element('complianceplus_report', $this->get_pathfor('/reports/report')),
        ];
    }

    /**
     * Whether the person who restores holds a right in the new course.
     *
     * @param string $capability
     * @return bool
     */
    private function allowed(string $capability): bool {
        return has_capability($capability, \context_course::instance($this->task->get_courseid()), $this->task->get_userid());
    }

    /**
     * The validity period. A period that the course has already stays.
     *
     * @param array $data
     */
    public function process_complianceplus_validity(array $data): void {
        global $DB;
        $courseid = $this->task->get_courseid();
        $days = (int) $data['validdays'];
        if (
            $days < 0 || $days > validity::MAXDAYS || !$this->allowed(access::CONFIGURE)
                || $DB->record_exists('report_complianceplus_validity', ['courseid' => $courseid])
        ) {
            return;
        }
        $DB->insert_record('report_complianceplus_validity', ['courseid' => $courseid, 'validdays' => $days,
            'usermodified' => $this->task->get_userid(), 'timemodified' => time()]);
    }

    /**
     * A report. The file can come from anywhere, so the definition is checked like one from the browser.
     *
     * @param array $data
     */
    public function process_complianceplus_report(array $data): void {
        global $DB;
        if (!$this->allowed(access::BUILD)) {
            return;
        }
        try {
            $definition = definition::from_record((object) ($data + ['scope_type' => 'context', 'cohortid' => 0]));
        } catch (\moodle_exception $e) {
            $this->step->log('report_complianceplus: ' . $e->getMessage(), backup::LOG_WARNING);
            return;
        }
        // Fields for profile and course data carry ids that mean something else on another site.
        $foreign = !$this->task->is_samesite();
        $own = fn($item) => !preg_match('/^(profile|custom)_/', $item['key']);
        $raw = $definition->export();
        if ($foreign && count(array_filter($raw['filters'], $own)) !== count($raw['filters'])) {
            // Without its condition the report would show more than intended.
            return;
        }
        if ($foreign) {
            $raw['columns'] = array_filter($raw['columns'], $own);
            $raw['sort'] = array_filter($raw['sort'], $own);
            if (!$raw['columns']) {
                return;
            }
        }
        $contextid = \context_course::instance($this->task->get_courseid())->id;
        $name = \core_text::substr(clean_param($data['name'], PARAM_TEXT), 0, 255);
        $values = definition::clean($raw)->to_columns();
        foreach ($DB->get_records('report_complianceplus_defs', ['contextid' => $contextid]) as $existing) {
            // Restoring twice into the same course must not double the reports.
            if ($existing->name === $name && $existing->columns_json === $values['columns_json']) {
                return;
            }
        }
        $now = time();
        $DB->insert_record('report_complianceplus_defs', $values + ['contextid' => $contextid, 'name' => $name,
            'description' => clean_param((string) $data['description'], PARAM_TEXT), 'ownerid' => $this->task->get_userid(),
            'is_public' => 1, 'timecreated' => $now, 'timemodified' => $now]);
    }
}
