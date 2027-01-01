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
 * Files made in the background: audit packets, large exports and deliveries.
 *
 * A file holds what one person was allowed to see at that moment. It therefore belongs to that person alone, and it is
 * deleted after some days. The row with the checksums stays, so that a packet can be checked years later.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class file_store {
    /** @var string */
    private const TABLE = 'report_complianceplus_packets';

    /** @var int Requests of one person that may wait at the same time. */
    public const MAXWAITING = 5;

    /**
     * Asks for a file that is made in the background.
     *
     * @param string $kind packet or export
     * @param context $context
     * @param array $params
     * @param int $reportid
     * @return stdClass
     */
    public static function request(string $kind, context $context, array $params, int $reportid = 0): stdClass {
        global $DB, $USER;
        require_capability(access::EXPORT, $context);
        $lock = \core\lock\lock_config::get_lock_factory('report_complianceplus')->get_lock("request$USER->id", 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $waiting = $DB->count_records_select(
                self::TABLE,
                "userid = ? AND kind <> 'delivery' AND status IN ('waiting', 'running')",
                [$USER->id]
            );
            if ($waiting >= self::MAXWAITING) {
                throw new \moodle_exception('error_waiting', 'report_complianceplus', '', self::MAXWAITING);
            }
            $record = self::create($kind, $context, (int) $USER->id, ['params_json' => json_encode($params, JSON_THROW_ON_ERROR),
                'reportid' => $reportid]);
        } finally {
            $lock->release();
        }
        $task = new \report_complianceplus\task\generate_audit_packet_task();
        $task->set_custom_data(['id' => (int) $record->id]);
        $task->set_userid($USER->id);
        \core\task\manager::queue_adhoc_task($task);
        return $record;
    }

    /**
     * Adds a row.
     *
     * @param string $kind
     * @param context $context
     * @param int $userid
     * @param array $more
     * @return stdClass
     */
    public static function create(string $kind, context $context, int $userid, array $more = []): stdClass {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $reference = 'CP-' . userdate($now, '%Y%m%d', 99, false, false) . '-' . strtoupper(bin2hex(random_bytes(5)));
        $id = $DB->insert_record(self::TABLE, $more + ['kind' => $kind, 'reference' => $reference, 'contextid' => $context->id,
            'userid' => $userid, 'status' => 'waiting', 'timecreated' => $now]);
        return $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Stores a finished file.
     *
     * @param stdClass $record
     * @param string $path
     * @param int $rows
     * @param array|null $manifest
     * @return \stored_file
     */
    public static function finish(stdClass $record, string $path, int $rows, ?array $manifest = null): \stored_file {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $days = max(1, (int) (get_config('report_complianceplus', 'filedays') ?: 30));
        $fs = get_file_storage();
        // A second try after an interruption replaces what the first one has left.
        $fs->delete_area_files($record->contextid, 'report_complianceplus', 'files', $record->id);
        $file = $fs->create_file_from_pathname(['contextid' => $record->contextid, 'component' => 'report_complianceplus',
            'filearea' => 'files', 'itemid' => $record->id, 'filepath' => '/', 'filename' => basename($path),
            'userid' => $record->userid], $path);
        $record->status = 'ready';
        $record->row_count = $rows;
        $record->filename = $file->get_filename();
        $record->checksum = hash_file('sha256', $path);
        $record->manifest_json = $manifest ? json_encode($manifest, JSON_THROW_ON_ERROR) : null;
        $record->timefinished = $now;
        $record->timeexpires = $now + $days * DAYSECS;
        $DB->update_record(self::TABLE, $record);
        return $file;
    }

    /**
     * Notes that a file could not be made.
     *
     * @param stdClass $record
     * @param string $error Text for the person who asked for it
     */
    public static function fail(stdClass $record, string $error): void {
        global $DB;
        $record->status = 'failed';
        $record->error = \core_text::substr($error, 0, 255);
        $record->timefinished = \core\di::get(\core\clock::class)->time();
        $DB->update_record(self::TABLE, $record);
    }

    /**
     * Files of a person, newest first.
     *
     * @param int $userid
     * @param int $limit
     * @return stdClass[]
     */
    public static function of_user(int $userid, int $limit = 50): array {
        global $DB;
        return $DB->get_records(self::TABLE, ['userid' => $userid], 'timecreated DESC, id DESC', '*', 0, $limit);
    }

    /**
     * Whether a person may download a file now. The right is asked again, because it can be lost after the file was made.
     *
     * @param stdClass $record
     * @param int $userid
     * @return bool
     */
    public static function can_download(stdClass $record, int $userid): bool {
        $context = context::instance_by_id($record->contextid, IGNORE_MISSING);
        $now = \core\di::get(\core\clock::class)->time();
        return $context && $record->status === 'ready' && $record->timeexpires > $now && $record->userid == $userid
            && has_capability($record->kind === 'delivery' ? access::VIEW : access::EXPORT, $context, $userid);
    }

    /**
     * Address of the file.
     *
     * @param stdClass $record
     * @return \core\url
     */
    public static function url(stdClass $record): \core\url {
        return \core\url::make_pluginfile_url(
            $record->contextid,
            'report_complianceplus',
            'files',
            $record->id,
            '/',
            $record->filename,
            true
        );
    }

    /**
     * Deletes files whose time is over. Their rows stay for later checks.
     */
    public static function expire(): void {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $records = $DB->get_records_select(self::TABLE, "status = 'ready' AND timeexpires <= ?", [$now], 'id', '*', 0, 1000);
        foreach ($records as $record) {
            get_file_storage()->delete_area_files($record->contextid, 'report_complianceplus', 'files', $record->id);
            $DB->set_field(self::TABLE, 'status', 'expired', ['id' => $record->id]);
        }
        // Requests whose task has vanished would block new ones for ever.
        $DB->set_field_select(
            self::TABLE,
            'status',
            'failed',
            "status IN ('waiting', 'running') AND timecreated < ?",
            [$now - 2 * DAYSECS]
        );
    }
}
