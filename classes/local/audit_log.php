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
 * Who received which data and when.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class audit_log {
    /** @var string[] What can be found in the trail. */
    public const TYPES = ['packet', 'export', 'delivery', 'alert', 'webhook', 'service', 'download'];

    /** @var int Entries on a page. */
    public const PERPAGE = 50;

    /**
     * Adds an entry.
     *
     * @param \context $context
     * @param string $type export, packet, delivery, alert, webhook
     * @param string $status sent, ready, failed, skipped
     * @param int $userid Who received it; 0 for a webhook
     * @param int $rows
     * @param array $more Keys reportid, schedid, packetid, checksum, detail
     */
    public static function add(\context $context, string $type, string $status, int $userid, int $rows, array $more = []): void {
        global $DB;
        $detail = isset($more['detail']) ? \core_text::substr($more['detail'], 0, 255) : null;
        $DB->insert_record('report_complianceplus_logs', ['detail' => $detail] + $more + [
            'contextid' => $context->id, 'delivery_type' => $type, 'status' => $status, 'userid' => $userid, 'row_count' => $rows,
            'timecreated' => \core\di::get(\core\clock::class)->time()]);
    }

    /**
     * Entries of a place and everything below it, newest first.
     *
     * @param \context $context
     * @param string $type One of TYPES, or empty for all
     * @param int $page
     * @return array Rows for the template, and their number
     */
    public static function page(\context $context, string $type, int $page): array {
        global $DB;
        $where = '1 = 1';
        $params = [];
        if ($context->contextlevel != CONTEXT_SYSTEM) {
            $where = 'l.contextid IN (SELECT x.id FROM {context} x WHERE x.id = :contextid OR '
                . $DB->sql_like('x.path', ':path') . ')';
            $params = ['contextid' => $context->id, 'path' => $DB->sql_like_escape($context->path) . '/%'];
        }
        if (in_array($type, self::TYPES, true)) {
            $where .= ' AND l.delivery_type = :type';
            $params['type'] = $type;
        }
        $total = $DB->count_records_sql("SELECT COUNT(1) FROM {report_complianceplus_logs} l WHERE $where", $params);
        $names = implode(', ', array_map(fn($name) => "u.$name", \core_user\fields::get_name_fields()));
        $records = $DB->get_records_sql("SELECT l.*, d.name AS reportname, s.name AS schedname, p.reference, u.deleted, $names
            FROM {report_complianceplus_logs} l
            LEFT JOIN {report_complianceplus_defs} d ON d.id = l.reportid
            LEFT JOIN {report_complianceplus_sched} s ON s.id = l.schedid
            LEFT JOIN {report_complianceplus_packets} p ON p.id = l.packetid
            LEFT JOIN {user} u ON u.id = l.userid
            WHERE $where ORDER BY l.timecreated DESC, l.id DESC", $params, $page * self::PERPAGE, self::PERPAGE);
        $plain = fn($name) => formatter::name($name);
        $rows = [];
        foreach ($records as $record) {
            $rows[] = [
                'time' => formatter::date((int) $record->timecreated),
                'type' => get_string("type_$record->delivery_type", 'report_complianceplus'),
                'status' => get_string("logstatus_$record->status", 'report_complianceplus'),
                'failed' => $record->status === 'failed',
                'person' => $record->userid && $record->deleted !== null && !$record->deleted ? fullname($record) : '-',
                'name' => implode(', ', array_filter([$record->reference,
                $plain((string) ($record->schedname ?? $record->reportname)),
                    $record->detail])),
                'rows' => format_float($record->row_count, 0),
                'checksum' => (string) $record->checksum,
                'short' => substr((string) $record->checksum, 0, 12),
            ];
        }
        return [$rows, $total];
    }
}
