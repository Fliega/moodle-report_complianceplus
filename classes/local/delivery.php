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

use context;
use stdClass;

/**
 * Sends a saved report to its recipients.
 *
 * Each recipient gets the rows they may see themselves, not those of the person who has set up the delivery.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class delivery {
    /**
     * Runs one delivery.
     *
     * @param stdClass $sched Row of report_complianceplus_sched with the planned time in runtime
     * @return int Number of people who received it
     */
    public static function run(stdClass $sched): int {
        global $DB;
        $context = context::instance_by_id($sched->contextid);
        $report = $DB->get_record('report_complianceplus_defs', ['id' => $sched->reportid], '*', MUST_EXIST);
        if (!report_store::can_view($report, $context, (int) $sched->ownerid)) {
            throw new \moodle_exception('error_noreport', 'report_complianceplus');
        }
        $definition = definition::from_record($report);
        // What an interrupted run has left unfinished was never sent. It is made again below.
        $DB->set_field_select(
            'report_complianceplus_packets',
            'status',
            'failed',
            "schedid = ? AND status IN ('waiting', 'running')",
            [$sched->id]
        );
        $sent = 0;
        $problem = null;
        foreach (schedule_store::recipients($sched) as $recipient) {
            // After a failed run only those who got nothing are left.
            $done = ['schedid' => $sched->id, 'runtime' => $sched->runtime, 'userid' => $recipient->id];
            if (
                $DB->record_exists_select(
                    'report_complianceplus_packets',
                    "schedid = :schedid AND runtime = :runtime AND userid = :userid
                        AND status IN ('ready', 'expired')",
                    $done
                )
            ) {
                $sent++;
                continue;
            }
            try {
                messenger::as_user($recipient, fn() => self::send($sched, $context, $definition, $recipient));
                $sent++;
            } catch (\Throwable $e) {
                $problem = $e;
            }
        }
        if ($problem) {
            throw $problem;
        }
        if (webhook::ready($sched)) {
            webhook::delivery($sched, $context, $sent);
        }
        return $sent;
    }

    /**
     * Makes the file for one person and sends it.
     *
     * @param stdClass $sched
     * @param context $context
     * @param definition $definition
     * @param stdClass $recipient
     */
    private static function send(stdClass $sched, context $context, definition $definition, stdClass $recipient): void {
        $record = file_store::create('delivery', $context, (int) $recipient->id, ['schedid' => $sched->id,
            'reportid' => $sched->reportid, 'runtime' => $sched->runtime]);
        try {
            $query = new query($definition, new access((int) $recipient->id, $context));
            [$path, $rows] = exporter::write($query, $sched->name, $sched->format ?: 'csv');
            $file = file_store::finish($record, $path, $rows);
            messenger::delivery($recipient, $sched, $rows ? $record : null, $rows && $sched->attach ? $file : null);
        } catch (\Throwable $e) {
            // The recipient reads this. Faults of the code or the server are for the log of the task only.
            file_store::fail($record, $e instanceof \moodle_exception ? $e->getMessage()
                : get_string('error_unexpected', 'report_complianceplus'));
            audit_log::add($context, 'delivery', 'failed', (int) $recipient->id, 0, ['schedid' => $sched->id,
                'reportid' => $sched->reportid, 'packetid' => $record->id]);
            throw $e;
        }
        audit_log::add($context, 'delivery', 'sent', (int) $recipient->id, $rows, ['schedid' => $sched->id,
            'reportid' => $sched->reportid, 'packetid' => $record->id, 'checksum' => $record->checksum]);
    }
}
