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
use report_complianceplus\local\presets;
use report_complianceplus\local\report_store;

/**
 * Reports that can be opened in a place.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_reports extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Course, category or 0 for the whole site', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Does the work.
     *
     * @param int $contextid
     * @return array
     */
    public static function execute(int $contextid = 0): array {
        global $USER;
        ['contextid' => $contextid] = self::validate_parameters(self::execute_parameters(), ['contextid' => $contextid]);
        $context = self::place($contextid, access::VIEW);
        $reports = [];
        foreach (report_store::visible($context, (int) $USER->id) as $record) {
            $reports[] = ['id' => (int) $record->id, 'name' => $record->name, 'description' => (string) $record->description,
                'rowtype' => $record->rowtype, 'shared' => (bool) $record->is_public,
                'canedit' => report_store::can_edit($record, (int) $USER->id), 'timemodified' => (int) $record->timemodified];
        }
        return ['presets' => array_map(
            fn($key) => ['key' => $key, 'name' => get_string("preset_$key", 'report_complianceplus')],
            presets::KEYS
        ), 'reports' => $reports];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'presets' => new external_multiple_structure(new external_single_structure([
                'key' => new external_value(PARAM_ALPHA, 'Key of a ready-made report'),
                'name' => new external_value(PARAM_RAW, 'Name as plain text'),
            ])),
            'reports' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Report'),
                'name' => new external_value(PARAM_RAW, 'Name as entered'),
                'description' => new external_value(PARAM_RAW, 'Description as plain text'),
                'rowtype' => new external_value(PARAM_ALPHA, 'What one row stands for'),
                'shared' => new external_value(PARAM_BOOL, 'Whether others can open it'),
                'canedit' => new external_value(PARAM_BOOL, 'Whether the caller can change it'),
                'timemodified' => new external_value(PARAM_INT, 'Last change'),
            ])),
        ]);
    }
}
