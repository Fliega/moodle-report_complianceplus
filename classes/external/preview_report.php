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
use report_complianceplus\local\query;
use report_complianceplus\local\report_store;

/**
 * The first rows of a report that is being built.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class preview_report extends base {
    /** @var int Rows shown while building. */
    private const ROWS = 10;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Course, category or 0 for the whole site', VALUE_DEFAULT, 0),
            'definition' => new external_value(PARAM_RAW, 'Definition as JSON'),
        ]);
    }

    /**
     * Does the work.
     *
     * @param int $contextid
     * @param string $definition
     * @return array
     */
    public static function execute(int $contextid, string $definition): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['contextid' => $contextid, 'definition' => $definition]);
        $context = self::place($params['contextid'], access::BUILD);
        require_capability(access::VIEW, $context);
        $definition = self::definition($params['definition']);
        // Whether somebody belongs to a cohort is nobody else's business. Reports of others can hold a cohort the viewer lacks.
        $cohort = $definition->cohortid;
        if (
            $cohort && !isset(access::cohorts((int) $USER->id)[$cohort])
                && !in_array($cohort, array_column(report_store::visible($context, (int) $USER->id), 'cohortid'))
        ) {
            throw new \moodle_exception('error_cohort', 'report_complianceplus');
        }
        $query = new query($definition, new access((int) $USER->id, $context));
        \core\session\manager::write_close();
        return self::table($query, 0, self::ROWS) + ['missing' => $query->missing];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(self::table_structure()->keys + ['missing' => new external_multiple_structure(
            new external_value(PARAM_ALPHANUMEXT, 'Key of a field that does not exist any more')
        )]);
    }
}
