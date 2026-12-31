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

use report_complianceplus\local\alert\monitor;
use report_complianceplus\local\schedule_store;

/**
 * Checks alerts that are due.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class threshold_monitor_task extends \core\task\scheduled_task {
    /**
     * Name for administrators.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_threshold_monitor', 'report_complianceplus');
    }

    /**
     * Does the work.
     */
    public function execute(): void {
        schedule_store::run_due('alert', 600, fn($sched) => monitor::run($sched));
    }
}
