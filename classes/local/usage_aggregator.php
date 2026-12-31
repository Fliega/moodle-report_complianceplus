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

/**
 * Estimates the time people spend in courses from the log of Moodle.
 *
 * The time between two actions of a person counts for the course of the first one, as long as it is not longer than the
 * session timeout. The last action of a session counts nothing, because nobody knows how long the page was read. All
 * actions of a person are one line in time, so two courses open side by side do not count twice. This makes the figure a
 * careful minimum.
 *
 * The log is read once, in portions by id, and only the sums by person, course and day are kept. Reports therefore never
 * read the log, and the figures stay when the log is deleted after some months.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class usage_aggregator {
    /** @var string */
    private const TABLE = 'report_complianceplus_usage';

    /** @var int Log entries read at once. */
    private const PORTION = 20000;

    /** @var int The newest entries wait, because requests that still run can add rows with a lower id. */
    private const DELAY = 300;

    /** @var int Longest pause in seconds that counts. */
    private int $timeout;

    /** @var \DateTimeZone Time zone of the site, which decides where a day starts. */
    private \DateTimeZone $timezone;

    /** @var array Last action by user: [time, course]. */
    private array $last = [];

    /** @var array Sums that are not stored yet, by "user-course-day". */
    private array $sums = [];

    /**
     * Reads the settings.
     */
    public function __construct() {
        $minutes = (int) (get_config('report_complianceplus', 'sessiontimeout') ?: 30);
        $this->timeout = min(240, max(1, $minutes)) * MINSECS;
        $this->timezone = \core_date::get_server_timezone_object();
    }

    /**
     * Name of the log table, or null when the site keeps no log in the database.
     *
     * @return string|null
     */
    public static function log_table(): ?string {
        $readers = get_log_manager()->get_readers('\core\log\sql_internal_table_reader');
        $reader = reset($readers);
        return $reader ? $reader->get_internal_log_table_name() : null;
    }

    /**
     * Reads new entries until none is left or the time is over.
     *
     * @param int $seconds
     * @return bool True when everything was read
     */
    public function run(int $seconds): bool {
        global $DB;
        $table = self::log_table();
        if (!$table) {
            return true;
        }
        $end = hrtime(true) + $seconds * 1000000000;
        $now = \core\di::get(\core\clock::class)->time();
        $from = get_config('report_complianceplus', 'usagelogid');
        if ($from === false) {
            // First run: start with the oldest entry that is wanted.
            $days = max(1, (int) (get_config('report_complianceplus', 'usagehistory') ?: 730));
            $from = (int) $DB->get_field_sql("SELECT MIN(id) FROM {{$table}} WHERE timecreated >= ?", [$now - $days * DAYSECS]) - 1;
        }
        $from = max(0, (int) $from);
        $to = (int) $DB->get_field_sql("SELECT MAX(id) FROM {{$table}} WHERE timecreated <= ?", [$now - self::DELAY]);
        while ($from < $to) {
            $entries = $DB->get_records_select(
                $table,
                'id > ? AND id <= ?',
                [$from, $to],
                'id',
                'id, userid, courseid, timecreated, eventname, origin, realuserid',
                0,
                self::PORTION
            );
            if (!$entries) {
                $from = $to;
            } else {
                $from = (int) array_key_last($entries);
                $this->read($entries);
            }
            // Sums and position are stored together, so that an interrupted run neither loses nor repeats entries.
            $transaction = $DB->start_delegated_transaction();
            $this->store();
            set_config('usagelogid', $from, 'report_complianceplus');
            $transaction->allow_commit();
            if (hrtime(true) > $end) {
                break;
            }
        }
        if ($from >= $to) {
            set_config('usageuntil', $now - self::DELAY, 'report_complianceplus');
        }
        return $from >= $to;
    }

    /**
     * Forgets all sums, for example after a change of the session timeout. The next run starts again.
     */
    public static function reset(): void {
        global $DB;
        $DB->delete_records(self::TABLE);
        unset_config('usagelogid', 'report_complianceplus');
        unset_config('usageuntil', 'report_complianceplus');
    }

    /**
     * Adds one portion of the log to the sums.
     *
     * @param array $entries
     */
    private function read(array $entries): void {
        $entries = array_filter($entries, function ($entry): bool {
            // Not counted: visitors, scripts, restored logs, and staff who are signed in as the learner.
            return $entry->userid > 0 && !isguestuser($entry->userid) && empty($entry->realuserid)
                && !in_array($entry->origin, ['cli', 'restore']);
        });
        // Entries of parallel requests can be stored in another order than they happened.
        usort($entries, fn($a, $b) => [$a->timecreated, $a->id] <=> [$b->timecreated, $b->id]);
        $this->load_last(array_unique(array_column($entries, 'userid')));
        foreach ($entries as $entry) {
            $user = (int) $entry->userid;
            $course = $entry->courseid > 0 && $entry->courseid != SITEID ? (int) $entry->courseid : 0;
            $time = (int) $entry->timecreated;
            if (isset($this->last[$user])) {
                [$before, $where] = $this->last[$user];
                $gap = $time - $before;
                if ($gap > 0 && $gap <= $this->timeout) {
                    $this->sum($user, $where, $before)->seconds += $gap;
                }
            }
            $sum = $this->sum($user, $course, $time);
            $sum->events++;
            $sum->logins += $entry->eventname === '\core\event\user_loggedin' ? 1 : 0;
            $sum->firstevent = min($sum->firstevent ?: $time, $time);
            $sum->lastevent = max($sum->lastevent, $time);
            $this->last[$user] = [max($time, $this->last[$user][0] ?? 0), $course];
        }
    }

    /**
     * Last actions of people whose earlier entries were read before.
     *
     * @param array $userids
     */
    private function load_last(array $userids): void {
        global $DB;
        $userids = array_filter($userids, fn($id) => !isset($this->last[$id]));
        foreach (array_chunk($userids, 1000) as $chunk) {
            [$in, $params] = $DB->get_in_or_equal($chunk);
            $rows = $DB->get_recordset_sql("SELECT us.userid, us.courseid, us.lastevent FROM {report_complianceplus_usage} us
                JOIN (SELECT userid, MAX(lastevent) AS latest FROM {report_complianceplus_usage} WHERE userid $in GROUP BY userid) l
                     ON l.userid = us.userid AND l.latest = us.lastevent", $params);
            foreach ($rows as $row) {
                $this->last[(int) $row->userid] = [(int) $row->lastevent, (int) $row->courseid];
            }
            $rows->close();
        }
    }

    /**
     * The sum for a person, a course and the day of a moment.
     *
     * @param int $user
     * @param int $course
     * @param int $time
     * @return \stdClass
     */
    private function sum(int $user, int $course, int $time): \stdClass {
        $day = (int) (new \DateTimeImmutable("@$time"))->setTimezone($this->timezone)->format('Ymd');
        return $this->sums["$user-$course-$day"] ??= (object) ['userid' => $user, 'courseid' => $course, 'daykey' => $day,
            'seconds' => 0, 'events' => 0, 'logins' => 0, 'firstevent' => 0, 'lastevent' => 0];
    }

    /**
     * Writes the sums into the table.
     */
    private function store(): void {
        global $DB;
        foreach (array_chunk($this->sums, 500) as $chunk) {
            // Rows of the same people and days that exist already.
            [$users, $params] = $DB->get_in_or_equal(array_unique(array_column($chunk, 'userid')));
            $params[] = min(array_column($chunk, 'daykey'));
            $existing = [];
            foreach ($DB->get_records_select(self::TABLE, "userid $users AND daykey >= ?", $params) as $row) {
                $existing["$row->userid-$row->courseid-$row->daykey"] = $row;
            }
            $new = [];
            foreach ($chunk as $sum) {
                $row = $existing["$sum->userid-$sum->courseid-$sum->daykey"] ?? null;
                if (!$row) {
                    $new[] = $sum;
                    continue;
                }
                $DB->update_record(self::TABLE, [
                    'id' => $row->id,
                    'seconds' => $row->seconds + $sum->seconds,
                    'events' => $row->events + $sum->events,
                    'logins' => $row->logins + $sum->logins,
                    'firstevent' => $sum->firstevent ? min($row->firstevent ?: $sum->firstevent, $sum->firstevent)
                    : $row->firstevent,
                    'lastevent' => max($row->lastevent, $sum->lastevent),
                ]);
            }
            $DB->insert_records(self::TABLE, $new);
        }
        $this->sums = [];
        // The list of last actions would grow with the number of people on a first run.
        if (count($this->last) > 50000) {
            $this->last = [];
        }
    }
}
