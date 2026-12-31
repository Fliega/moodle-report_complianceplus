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
use report_complianceplus\local\query;
use report_complianceplus\local\report_store;

/**
 * Creates or changes a report.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_report extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Course, category or 0 for the whole site', VALUE_DEFAULT, 0),
            'id' => new external_value(PARAM_INT, 'Report to change; 0 for a new one'),
            'name' => new external_value(PARAM_RAW, 'Name'),
            'description' => new external_value(PARAM_RAW, 'Description as plain text'),
            'shared' => new external_value(PARAM_BOOL, 'Whether others with access to the place can open it'),
            'definition' => new external_value(PARAM_RAW, 'Definition as JSON'),
        ]);
    }

    /**
     * Does the work.
     *
     * @param int $contextid
     * @param int $id
     * @param string $name
     * @param string $description
     * @param bool $shared
     * @param string $definition
     * @return array
     */
    public static function execute(
        int $contextid,
        int $id,
        string $name,
        string $description,
        bool $shared,
        string $definition
    ): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['contextid' => $contextid, 'id' => $id, 'name' => $name,
            'description' => $description, 'shared' => $shared, 'definition' => $definition]);
        $context = self::place($params['contextid'], access::VIEW);
        $record = $params['id'] ? report_store::get($params['id'], $context, (int) $USER->id) : null;
        $definition = self::definition($params['definition']);
        (new query($definition, new access((int) $USER->id, $context)))->validate();
        // The store checks the right to build or to change.
        $saved = report_store::save(
            $record,
            $context,
            clean_param($params['name'], PARAM_TEXT),
            clean_param($params['description'], PARAM_TEXT),
            $params['shared'],
            $definition
        );
        return ['id' => (int) $saved->id, 'url' => (new \core\url('/report/complianceplus/view.php', ['id' => $saved->id,
            'contextid' => $context->id]))->out(false)];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Report'),
            'url' => new external_value(PARAM_RAW, 'Address of the report'),
        ]);
    }
}
