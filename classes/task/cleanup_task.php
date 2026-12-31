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

namespace report_complianceplus\task;

use report_complianceplus\local\file_store;

/**
 * Deletes files and entries whose time is over.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup_task extends \core\task\scheduled_task {
    /**
     * Name for administrators.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_cleanup', 'report_complianceplus');
    }

    /**
     * Does the work.
     */
    public function execute(): void {
        global $DB;
        file_store::expire();
        $days = (int) get_config('report_complianceplus', 'logdays');
        if ($days > 0) {
            $before = \core\di::get(\core\clock::class)->time() - $days * DAYSECS;
            $DB->delete_records_select('report_complianceplus_logs', 'timecreated < ?', [$before]);
            // Without its file and its entry in the trail, a row for an export or a delivery is of no use.
            $DB->delete_records_select(
                'report_complianceplus_packets',
                "kind <> 'packet' AND status IN ('expired', 'failed') AND timecreated < ?",
                [$before]
            );
        }
    }
}
