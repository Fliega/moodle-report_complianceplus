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

use report_complianceplus\local\access;
use report_complianceplus\local\audit_log;
use report_complianceplus\local\definition;
use report_complianceplus\local\exporter;
use report_complianceplus\local\file_store;
use report_complianceplus\local\messenger;
use report_complianceplus\local\packet\builder;
use report_complianceplus\local\query;
use report_complianceplus\local\report_store;

/**
 * Makes an audit packet or a large export for one person.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generate_audit_packet_task extends \core\task\adhoc_task {
    /**
     * Name for administrators.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_generate_audit_packet', 'report_complianceplus');
    }

    /**
     * A packet that failed is reported to the person, who can ask again. Trying it over and over would not help.
     *
     * @return bool
     */
    public function retry_until_success(): bool {
        return false;
    }

    /**
     * Does the work.
     */
    public function execute(): void {
        global $DB;
        $record = $DB->get_record('report_complianceplus_packets', ['id' => $this->get_custom_data()->id]);
        if (!$record || !in_array($record->status, ['waiting', 'running'])) {
            return;
        }
        $user = \core_user::get_user($record->userid, '*', MUST_EXIST);
        $context = \context::instance_by_id($record->contextid, IGNORE_MISSING);
        // The rights can be gone since the request.
        if (
            !$context || $user->deleted || $user->suspended || !has_capability(access::EXPORT, $context, $user)
                || !has_capability(access::VIEW, $context, $user)
        ) {
            file_store::fail($record, get_string('error_rightslost', 'report_complianceplus'));
            return;
        }
        $DB->set_field('report_complianceplus_packets', 'status', 'running', ['id' => $record->id]);
        raise_memory_limit(MEMORY_EXTRA);
        try {
            messenger::as_user($user, fn() => $this->make($record, $context));
        } catch (\Throwable $e) {
            mtrace('  ' . $e->getMessage() . "\n" . format_backtrace($e->getTrace(), true));
            file_store::fail($record, $e instanceof \moodle_exception ? $e->getMessage()
                : get_string('error_unexpected', 'report_complianceplus'));
            audit_log::add($context, $record->kind, 'failed', (int) $user->id, 0, ['packetid' => $record->id]);
        }
        messenger::as_user($user, fn() => messenger::file($user, $record));
    }

    /**
     * Makes the file.
     *
     * @param \stdClass $record
     * @param \context $context
     */
    private function make(\stdClass $record, \context $context): void {
        $access = new access((int) $record->userid, $context);
        $params = json_decode($record->params_json, true, 512, JSON_THROW_ON_ERROR);
        if ($record->kind === 'packet') {
            [$path, $rows, $manifest] = (new builder($record, $access, $params))->build();
            file_store::finish($record, $path, $rows, $manifest);
        } else {
            if ($record->reportid) {
                // Somebody may have stopped sharing the report since the request.
                report_store::get((int) $record->reportid, $context, (int) $record->userid);
            }
            $definition = definition::clean($params['definition']);
            [$path, $rows] = exporter::write(new query($definition, $access), $params['name'], $params['format']);
            file_store::finish($record, $path, $rows);
        }
        audit_log::add($context, $record->kind, 'ready', (int) $record->userid, $rows, ['packetid' => $record->id,
            'reportid' => $record->reportid, 'checksum' => $record->checksum]);
        \report_complianceplus\event\packet_exported::create(['context' => $context,
            'userid' => $record->userid, 'other' => ['packetid' => (int) $record->id, 'type' => $record->kind, 'rows' => $rows,
                'format' => $params['format'] ?? 'zip']])->trigger();
    }
}
