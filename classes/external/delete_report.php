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
use core_external\external_single_structure;
use core_external\external_value;
use report_complianceplus\local\access;
use report_complianceplus\local\report_store;

/**
 * Deletes a report with its deliveries.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class delete_report extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'id' => new external_value(PARAM_INT, 'Report'),
        ]);
    }

    /**
     * Does the work.
     *
     * @param int $id
     * @return array
     */
    public static function execute(int $id): array {
        global $DB, $USER;
        ['id' => $id] = self::validate_parameters(self::execute_parameters(), ['id' => $id]);
        $contextid = $DB->get_field('report_complianceplus_defs', 'contextid', ['id' => $id], MUST_EXIST);
        $context = self::place((int) $contextid, access::VIEW);
        // The store checks the right to delete.
        report_store::delete(report_store::get($id, $context, (int) $USER->id));
        return ['deleted' => true];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['deleted' => new external_value(PARAM_BOOL, 'Always true')]);
    }
}
