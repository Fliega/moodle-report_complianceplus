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
use report_complianceplus\local\file_store;
use report_complianceplus\local\packet\builder;

/**
 * Orders an audit packet. It is made in the background.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class request_packet extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Course, category or 0 for the whole site', VALUE_DEFAULT, 0),
            'title' => new external_value(PARAM_TEXT, 'Title on the first page', VALUE_DEFAULT, ''),
            'cohortid' => new external_value(PARAM_INT, 'Only members of this cohort; 0 for all', VALUE_DEFAULT, 0),
            'from' => new external_value(PARAM_RAW, 'First day of completion, YYYY-MM-DD, or empty', VALUE_DEFAULT, ''),
            'to' => new external_value(PARAM_RAW, 'Last day of completion, YYYY-MM-DD, or empty', VALUE_DEFAULT, ''),
            'onlycompleted' => new external_value(PARAM_BOOL, 'Leave out courses that are not completed', VALUE_DEFAULT, false),
            'activities' => new external_value(PARAM_BOOL, 'Include activities, attempts and grading times', VALUE_DEFAULT, true),
        ]);
    }

    /**
     * Does the work.
     *
     * @param int $contextid
     * @param string $title
     * @param int $cohortid
     * @param string $from
     * @param string $to
     * @param bool $onlycompleted
     * @param bool $activities
     * @return array
     */
    public static function execute(
        int $contextid = 0,
        string $title = '',
        int $cohortid = 0,
        string $from = '',
        string $to = '',
        bool $onlycompleted = false,
        bool $activities = true
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), ['contextid' => $contextid, 'title' => $title,
            'cohortid' => $cohortid, 'from' => $from, 'to' => $to, 'onlycompleted' => $onlycompleted, 'activities' => $activities]);
        $context = self::place($params['contextid'], access::EXPORT);
        require_capability(access::VIEW, $context);
        unset($params['contextid']);
        $record = file_store::request('packet', $context, builder::clean($params));
        return ['id' => (int) $record->id, 'reference' => $record->reference, 'status' => $record->status];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Packet, for get_packet'),
            'reference' => new external_value(PARAM_RAW, 'Reference that is printed in the packet'),
            'status' => new external_value(PARAM_ALPHA, 'waiting'),
        ]);
    }
}
