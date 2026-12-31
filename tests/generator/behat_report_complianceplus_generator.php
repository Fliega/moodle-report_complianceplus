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
 * Entities for Behat features.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_report_complianceplus_generator extends behat_generator_base {
    /**
     * Entities that can be created in a feature.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'reports' => ['singular' => 'report', 'datagenerator' => 'report', 'required' => ['name'],
                'switchids' => ['owner' => 'ownerid', 'course' => 'contextid']],
            'validities' => ['singular' => 'validity', 'datagenerator' => 'validity', 'required' => ['course', 'days'],
                'switchids' => ['course' => 'courseid']],
            'scopes' => ['singular' => 'scope', 'datagenerator' => 'scope', 'required' => ['user', 'cohort'],
                'switchids' => ['user' => 'userid', 'cohort' => 'cohortid']],
            'completions' => ['singular' => 'completion', 'datagenerator' => 'completion',
            'required' => ['user', 'course', 'daysago'],
                'switchids' => ['user' => 'userid', 'course' => 'courseid']],
        ];
    }

    /**
     * Id of a user.
     *
     * @param string $username
     * @return int
     */
    protected function get_owner_id(string $username): int {
        return $this->get_user_id($username);
    }

    /**
     * Course id, or the id of its context for reports.
     *
     * @param array $data
     * @return array
     */
    protected function preprocess_report(array $data): array {
        if (isset($data['contextid'])) {
            $data['contextid'] = \context_course::instance($data['contextid'])->id;
        }
        $data['is_public'] = (int) !empty($data['shared']);
        unset($data['shared']);
        return $data;
    }
}
