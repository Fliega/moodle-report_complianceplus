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

namespace report_complianceplus\local;

#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\usage_aggregator::class)]
/**
 * Estimated time from the log.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_complianceplus\local\usage_aggregator
 */
final class usage_aggregator_test extends \advanced_testcase {
    /**
     * Writes log entries.
     *
     * @param int $userid
     * @param array $entries List of [minute, courseid] or [minute, courseid, more columns]
     */
    private function log(int $userid, array $entries): void {
        global $DB;
        // Yesterday at 10:00 in the time zone of the server.
        $start = usergetmidnight(time(), 99) - 14 * HOURSECS;
        foreach ($entries as $entry) {
            $DB->insert_record('logstore_standard_log', ($entry[2] ?? []) + ['eventname' => '\core\event\course_viewed',
                'component' => 'core', 'action' => 'viewed', 'target' => 'course', 'crud' => 'r', 'edulevel' => 2, 'contextid' => 1,
                'contextlevel' => 50, 'contextinstanceid' => $entry[1], 'userid' => $userid, 'courseid' => $entry[1],
                'anonymous' => 0, 'timecreated' => $start + $entry[0] * MINSECS, 'origin' => 'web']);
        }
    }

    /**
     * Sums by course.
     *
     * @param int $userid
     * @return array Seconds, events and logins by course
     */
    private function sums(int $userid): array {
        global $DB;
        $rows = $DB->get_records_sql('SELECT courseid, SUM(seconds) AS s, SUM(events) AS e, SUM(logins) AS l
            FROM {report_complianceplus_usage} WHERE userid = ? GROUP BY courseid ORDER BY courseid', [$userid]);
        return array_map(fn($row) => [(int) $row->s, (int) $row->e, (int) $row->l], $rows);
    }

    /**
     * Gaps up to the timeout count for the course of the first action; longer ones and the last action do not count.
     */
    public function test_sessions(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        get_log_manager(true);
        $DB->delete_records('logstore_standard_log');
        $login = ['eventname' => '\core\event\user_loggedin'];
        $this->log(5, [[0, 0, $login], [1, 7], [11, 7], [20, 8], [100, 7], [130, 7]]);
        $this->log(6, [[0, 7, ['realuserid' => 2]], [5, 7, ['origin' => 'cli']], [6, 7, ['origin' => 'restore']]]);
        set_config('sessiontimeout', 30, 'report_complianceplus');
        $this->assertTrue((new usage_aggregator())->run(5));
        $this->assertSame([0 => [60, 1, 1], 7 => [49 * 60, 4, 0], 8 => [0, 1, 0]], $this->sums(5));
        $this->assertSame([], $this->sums(6));

        // Later entries go on where the last run has stopped, also in the middle of a session.
        $this->log(5, [[140, 8], [141, 8]]);
        $this->assertTrue((new usage_aggregator())->run(5));
        $this->assertTrue((new usage_aggregator())->run(5));
        $this->assertSame([0 => [60, 1, 1], 7 => [59 * 60, 4, 0], 8 => [60, 3, 0]], $this->sums(5));

        // Another timeout needs a new calculation.
        set_config('sessiontimeout', 10, 'report_complianceplus');
        usage_aggregator::reset();
        (new usage_aggregator())->run(5);
        $this->assertSame([19 * 60 + 600, 4, 0], $this->sums(5)[7]);
        $this->assertGreaterThan(0, get_config('report_complianceplus', 'usageuntil'));
    }

    /**
     * Without an internal log there is nothing to count, and nothing breaks.
     */
    public function test_without_log(): void {
        $this->resetAfterTest();
        set_config('enabled_stores', '', 'tool_log');
        get_log_manager(true);
        $this->assertNull(usage_aggregator::log_table());
        $this->assertTrue((new usage_aggregator())->run(1));
        get_log_manager(true);
    }
}
