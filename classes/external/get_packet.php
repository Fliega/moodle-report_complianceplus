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

/**
 * State and address of a file that was ordered.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_packet extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'id' => new external_value(PARAM_INT, 'Packet'),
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
        // Files belong to one person. Those of others look as if they did not exist.
        $record = $DB->get_record('report_complianceplus_packets', ['id' => $id, 'userid' => $USER->id], '*', MUST_EXIST);
        self::place((int) $record->contextid, access::VIEW);
        $ready = file_store::can_download($record, (int) $USER->id);
        // Programs with a token download files from another address than browsers.
        $script = AJAX_SCRIPT && !WS_SERVER ? '/pluginfile.php' : '/webservice/pluginfile.php';
        $url = \core\url::make_webservice_pluginfile_url(
            $record->contextid,
            'report_complianceplus',
            'files',
            $record->id,
            '/',
            (string) $record->filename
        )->out(false);
        return ['id' => $id, 'reference' => $record->reference, 'status' => $record->status, 'rows' => (int) $record->row_count,
            'filename' => $ready ? $record->filename : '', 'checksum' => $ready ? $record->checksum : '',
            'url' => $ready ? str_replace('/webservice/pluginfile.php', $script, $url) : '', 'error' => (string) $record->error];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Packet'),
            'reference' => new external_value(PARAM_RAW, 'Reference'),
            'status' => new external_value(PARAM_ALPHA, 'waiting, running, ready, failed or expired'),
            'rows' => new external_value(PARAM_INT, 'Number of rows'),
            'filename' => new external_value(PARAM_RAW, 'Name of the file'),
            'checksum' => new external_value(PARAM_ALPHANUM, 'SHA-256 of the file'),
            'url' => new external_value(PARAM_RAW, 'Address of the file; empty while it is not ready'),
            'error' => new external_value(PARAM_RAW, 'Why it failed'),
        ]);
    }
}
