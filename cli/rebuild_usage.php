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

/**
 * Calculates the estimated time in courses again, for example after a change of the session timeout.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unknown] = cli_get_params(['help' => false, 'confirm' => false], ['h' => 'help']);
if ($unknown || $options['help'] || !$options['confirm']) {
    cli_writeln('Deletes the estimated times and calculates them again from the log.

Days whose log entries were deleted meanwhile are lost.

Options:
--confirm   Do it
-h, --help  This text

Example: php report/complianceplus/cli/rebuild_usage.php --confirm');
    exit($unknown ? 1 : 0);
}

\core\cron::setup_user();
$lock = \core\lock\lock_config::get_lock_factory('cron')->get_lock(
    '\\' . \report_complianceplus\task\aggregate_usage_task::class,
    30
);
if (!$lock) {
    cli_error('The scheduled task is running. Try again later.');
}
\report_complianceplus\local\usage_aggregator::reset();
do {
    $done = (new \report_complianceplus\local\usage_aggregator())->run(30);
    cli_write('.');
} while (!$done);
$lock->release();
cli_writeln('');
cli_writeln('Finished.');
