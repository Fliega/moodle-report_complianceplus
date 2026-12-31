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

namespace report_complianceplus\external;

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use report_complianceplus\local\access;
use report_complianceplus\local\definition;
use report_complianceplus\local\field_registry;

/**
 * Fields that the report builder offers for a kind of row.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_fields extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Course, category or 0 for the whole site', VALUE_DEFAULT, 0),
            'rowtype' => new external_value(PARAM_ALPHA, 'user, enrolment, activity, grade or credential'),
        ]);
    }

    /**
     * Does the work.
     *
     * @param int $contextid
     * @param string $rowtype
     * @return array
     */
    public static function execute(int $contextid, string $rowtype): array {
        global $USER;
        ['contextid' => $contextid, 'rowtype' => $rowtype] = self::validate_parameters(
            self::execute_parameters(),
            ['contextid' => $contextid, 'rowtype' => $rowtype]
        );
        $context = self::place($contextid, access::VIEW);
        if (!in_array($rowtype, definition::ROWTYPES, true)) {
            throw new \invalid_parameter_exception('rowtype');
        }
        $groups = [];
        foreach (field_registry::available($rowtype, new access((int) $USER->id, $context)) as $field) {
            $options = $field->members ? access::cohorts((int) $USER->id) : $field->options;
            $groups[$field->group] ??= ['key' => $field->group, 'label' => get_string(
                "group_$field->group",
                'report_complianceplus'
            ), 'fields' => []];
            $groups[$field->group]['fields'][] = ['key' => $field->key, 'label' => $field->label, 'type' => $field->type,
                'operators' => $field->operators(), 'options' => array_map(fn($value, $label) => ['value' => (string) $value,
                    'label' => $label], array_keys($options), $options)];
        }
        return ['groups' => array_values($groups)];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['groups' => new external_multiple_structure(new external_single_structure([
            'key' => new external_value(PARAM_ALPHA, 'Key of the group'),
            'label' => new external_value(PARAM_RAW, 'Name as plain text'),
            'fields' => new external_multiple_structure(new external_single_structure([
                'key' => new external_value(PARAM_ALPHANUMEXT, 'Key'),
                'label' => new external_value(PARAM_RAW, 'Name as plain text'),
                'type' => new external_value(PARAM_ALPHA, 'Type'),
                'operators' => new external_multiple_structure(new external_value(PARAM_ALPHA, 'Operator')),
                'options' => new external_multiple_structure(new external_single_structure([
                    'value' => new external_value(PARAM_RAW, 'Value for a filter'),
                    'label' => new external_value(PARAM_RAW, 'Name as plain text'),
                ])),
            ])),
        ]))]);
    }
}
