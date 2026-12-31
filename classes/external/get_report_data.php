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
use report_complianceplus\event\report_viewed;
use report_complianceplus\local\access;
use report_complianceplus\local\audit_log;
use report_complianceplus\local\definition;
use report_complianceplus\local\presets;
use report_complianceplus\local\query;
use report_complianceplus\local\report_store;

/**
 * One page of a report, with the rights of the caller.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_report_data extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Course, category or 0 for the whole site', VALUE_DEFAULT, 0),
            'reportid' => new external_value(PARAM_INT, 'Report; 0 for a ready-made one', VALUE_DEFAULT, 0),
            'preset' => new external_value(PARAM_ALPHA, 'Key of a ready-made report', VALUE_DEFAULT, ''),
            'page' => new external_value(PARAM_INT, 'Page, counted from 0', VALUE_DEFAULT, 0),
            'perpage' => new external_value(PARAM_INT, 'Rows on a page, at most 500', VALUE_DEFAULT, 100),
        ]);
    }

    /**
     * Does the work.
     *
     * @param int $contextid
     * @param int $reportid
     * @param string $preset
     * @param int $page
     * @param int $perpage
     * @return array
     */
    public static function execute(
        int $contextid = 0,
        int $reportid = 0,
        string $preset = '',
        int $page = 0,
        int $perpage = 100
    ): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['contextid' => $contextid, 'reportid' => $reportid,
            'preset' => $preset, 'page' => $page, 'perpage' => $perpage]);
        $context = self::place($params['contextid'], access::VIEW);
        if ($params['reportid']) {
            $record = report_store::get($params['reportid'], $context, (int) $USER->id);
            $definition = definition::from_record($record);
            report_store::trigger(report_viewed::class, $record, $context);
        } else if (in_array($params['preset'], presets::KEYS, true)) {
            $definition = presets::definition($params['preset']);
        } else {
            throw new \invalid_parameter_exception('preset');
        }
        // Data that leaves through a token is an export and is named in the trail like one.
        $table = self::table(
            new query($definition, new access((int) $USER->id, $context)),
            min(1000000, max(0, $params['page'])),
            min(500, max(1, $params['perpage']))
        );
        audit_log::add($context, 'service', 'sent', (int) $USER->id, count($table['rows']), ['reportid' => $params['reportid'],
            'detail' => $params['preset']]);
        return $table;
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return self::table_structure();
    }
}
