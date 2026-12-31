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

namespace report_complianceplus\local\alert;

use report_complianceplus\local\access;
use report_complianceplus\local\audit_log;
use report_complianceplus\local\messenger;
use report_complianceplus\local\schedule_store;
use report_complianceplus\local\webhook;
use stdClass;

/**
 * Checks an alert and tells each recipient only what is new to them.
 *
 * What was sent is stored by recipient. An entry goes away when the condition is no longer met, so that the same learner
 * can be reported again later. Entries are written only after the message was sent: a mail server that is down delays the
 * alert and does not swallow it.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class monitor {
    /** @var string */
    private const HITS = 'report_complianceplus_hits';

    /** @var int Findings listed in one message. The rest is given as a number, with a link to the report. */
    private const LISTED = 50;

    /**
     * Runs one alert.
     *
     * @param stdClass $sched Row of report_complianceplus_sched
     * @return int Number of new findings over all recipients
     */
    public static function run(stdClass $sched): int {
        $context = \context::instance_by_id($sched->contextid);
        $rule = rule::from_record($sched);
        $total = 0;
        $subjects = [];
        $problems = [];
        foreach (schedule_store::recipients($sched) as $recipient) {
            try {
                $result = messenger::as_user($recipient, function () use ($sched, $rule, $context, $recipient): array {
                    $access = new access((int) $recipient->id, $context);
                    return self::tell($sched, $rule, $access, (int) $recipient->id, function (array $new) use (
                        $sched,
                        $rule,
                        $recipient,
                        $context
): void {
                        messenger::alert($recipient, $sched, $rule, $context, array_slice($new, 0, self::LISTED), count($new));
                        audit_log::add($context, 'alert', 'sent', (int) $recipient->id, count($new), ['schedid' => $sched->id]);
                    });
                });
                $total += count($result);
                $subjects += $result;
            } catch (\Throwable $e) {
                // One person whose mail cannot be sent must not keep the others from getting theirs.
                $problems[] = $e;
            }
        }
        if (webhook::ready($sched)) {
            try {
                $new = self::tell(
                    $sched,
                    $rule,
                    new access((int) $sched->ownerid, $context),
                    0,
                    fn(array $new) => webhook::alert($sched, $rule, $context, $new)
                );
                $subjects += $new;
                $total += count($new);
            } catch (\Throwable $e) {
                $problems[] = $e;
            }
        }
        if ($total) {
            $event = \report_complianceplus\event\threshold_triggered::create(['context' => $context, 'objectid' => $sched->id,
                'userid' => 0, 'other' => ['kind' => $rule->kind, 'limit' => $rule->limit, 'findings' => $total,
                    'userids' => array_slice(array_values(array_unique(array_filter($subjects))), 0, 100)]]);
            $event->trigger();
        }
        if ($problems) {
            throw $problems[0];
        }
        return $total;
    }

    /**
     * Finds what is new for one recipient and hands it over.
     *
     * @param stdClass $sched
     * @param rule $rule
     * @param access $access
     * @param int $audience User id; 0 for the webhook
     * @param \Closure $send Takes the list of new findings
     * @return array User ids by hash of the new findings
     */
    private static function tell(stdClass $sched, rule $rule, access $access, int $audience, \Closure $send): array {
        global $DB;
        $known = $DB->get_records_menu(self::HITS, ['schedid' => $sched->id, 'audience' => $audience], '', 'itemhash, id');
        $new = $rows = $users = [];
        $now = \core\di::get(\core\clock::class)->time();
        foreach ($rule->find($access) as $finding) {
            if (isset($known[$finding->hash])) {
                unset($known[$finding->hash]);
            } else if (!isset($rows[$finding->hash])) {
                $new[] = $finding;
                $users[$finding->hash] = $finding->userid;
                $rows[$finding->hash] = ['schedid' => $sched->id, 'audience' => $audience, 'itemhash' => $finding->hash,
                    'subjectid' => $finding->userid, 'timecreated' => $now];
            }
        }
        if ($new) {
            $send($new);
            $DB->insert_records(self::HITS, array_values($rows));
        }
        // What is left was not found again.
        foreach (array_chunk(array_values($known), 1000) as $ids) {
            $DB->delete_records_list(self::HITS, 'id', $ids);
        }
        return $users;
    }
}
