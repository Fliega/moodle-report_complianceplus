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
use report_complianceplus\local\overview;

/**
 * Figures of the start page.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_overview extends base {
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
        \core\session\manager::write_close();
        $tiles = overview::tiles(new access((int) $USER->id, $context));
        return ['tiles' => $tiles, 'next' => overview::next_step($tiles)];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'tiles' => new external_multiple_structure(new external_single_structure([
                'key' => new external_value(PARAM_ALPHA, 'Key of the ready-made report behind the figure'),
                'label' => new external_value(PARAM_RAW, 'Name as plain text'),
                'value' => new external_value(PARAM_INT, 'Number of rows'),
                'url' => new external_value(PARAM_RAW, 'Address of the report'),
                'alert' => new external_value(PARAM_BOOL, 'Whether something is late'),
            ])),
            'next' => new external_single_structure([
                'text' => new external_value(PARAM_RAW, 'What to look at first, as plain text'),
                'url' => new external_value(PARAM_RAW, 'Address; can be empty'),
            ]),
        ]);
    }
}
