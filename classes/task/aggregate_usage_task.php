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

use report_complianceplus\local\usage_aggregator;

/**
 * Adds new log entries to the estimated time in courses.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aggregate_usage_task extends \core\task\scheduled_task {
    /**
     * Name for administrators.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_aggregate_usage', 'report_complianceplus');
    }

    /**
     * Does the work.
     */
    public function execute(): void {
        $done = (new usage_aggregator())->run(600);
        mtrace($done ? '  Up to date.' : '  More entries follow in the next run.');
    }
}
