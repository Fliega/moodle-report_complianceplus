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

use core_external\external_api;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use report_complianceplus\local\access;
use report_complianceplus\local\definition;
use report_complianceplus\local\formatter;
use report_complianceplus\local\query;

/**
 * What the web services have in common.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends external_api {
    /**
     * Checks the login and a right in a place.
     *
     * @param int $contextid 0 for the whole site
     * @param string $capability
     * @return \context
     */
    protected static function place(int $contextid, string $capability): \context {
        $context = access::place($contextid);
        self::validate_context($context);
        require_capability($capability, $context);
        return $context;
    }

    /**
     * Reads a definition that arrives as JSON.
     *
     * @param string $json
     * @return definition
     */
    protected static function definition(string $json): definition {
        $raw = strlen($json) <= 200000 ? json_decode($json, true, 8) : null;
        if (!is_array($raw)) {
            throw new \invalid_parameter_exception('definition');
        }
        return definition::clean($raw);
    }

    /**
     * Headings and one page of rows.
     *
     * @param query $query
     * @param int $page Counted from 0
     * @param int $perpage
     * @return array
     */
    protected static function table(query $query, int $page, int $perpage): array {
        $headings = $query->headings();
        $formatter = new formatter();
        $rows = [];
        foreach ($query->rows($page * $perpage, $perpage) as $row) {
            $values = [];
            foreach (array_keys($headings) as $index => $key) {
                $values[] = $formatter->value($query->field($key), $row->{"f$index"});
            }
            $rows[] = ['userid' => (int) $row->rowuserid, 'courseid' => (int) $row->rowcourseid,
                'itemid' => (int) $row->rowitemid, 'values' => $values];
        }
        $columns = [];
        foreach ($headings as $key => $label) {
            $columns[] = ['key' => $key, 'label' => $label, 'type' => $query->field($key)->type];
        }
        return ['total' => $query->count(), 'columns' => $columns, 'rows' => $rows];
    }

    /**
     * Structure of table().
     *
     * @return external_single_structure
     */
    protected static function table_structure(): external_single_structure {
        return new external_single_structure([
            'total' => new external_value(PARAM_INT, 'Number of rows on all pages'),
            'columns' => new external_multiple_structure(new external_single_structure([
                'key' => new external_value(PARAM_ALPHANUMEXT, 'Key of the field'),
                'label' => new external_value(PARAM_RAW, 'Heading as plain text'),
                'type' => new external_value(PARAM_ALPHA, 'text, date, number, percent, bool, enum, duration or days'),
            ])),
            'rows' => new external_multiple_structure(new external_single_structure([
                'userid' => new external_value(PARAM_INT, 'Learner'),
                'courseid' => new external_value(PARAM_INT, 'Course; 0 when the row belongs to none'),
                'itemid' => new external_value(PARAM_INT, 'Activity, grade item or credential; 0 for other rows'),
                'values' => new external_multiple_structure(new external_value(PARAM_RAW, 'Plain text')),
            ])),
        ]);
    }
}
