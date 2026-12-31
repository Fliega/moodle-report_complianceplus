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

namespace report_complianceplus\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use report_complianceplus\local\schedule_store;

/**
 * Personal data of the plugin.
 *
 * Everything is exported and deleted in the context of the site. Estimated times are about courses, but they are stored by
 * person, and a person asks for all of them at once.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var array Tables with the columns that name a person. */
    private const TABLES = [
        'usage' => ['userid'],
        'defs' => ['ownerid'],
        'sched' => ['ownerid'],
        'rcpts' => ['userid'],
        'hits' => ['subjectid', 'audience'],
        'logs' => ['userid'],
        'packets' => ['userid'],
        'scopes' => ['userid', 'usermodified'],
        'validity' => ['usermodified'],
    ];

    /**
     * Describes the stored data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $fields = [
            'usage' => ['userid', 'courseid', 'daykey', 'seconds', 'events', 'logins', 'firstevent', 'lastevent'],
            'defs' => ['ownerid', 'name', 'description', 'filters_json', 'timecreated', 'timemodified'],
            'sched' => ['ownerid', 'name', 'webhook_url', 'timecreated', 'timemodified'],
            'rcpts' => ['userid', 'schedid'],
            'hits' => ['subjectid', 'audience', 'timecreated'],
            'logs' => ['userid', 'delivery_type', 'row_count', 'checksum', 'timecreated'],
            'packets' => ['userid', 'reference', 'params_json', 'checksum', 'manifest_json', 'timecreated'],
            'scopes' => ['userid', 'cohortid', 'usermodified', 'timecreated'],
            'validity' => ['courseid', 'usermodified', 'timemodified'],
        ];
        foreach ($fields as $table => $names) {
            $collection->add_database_table(
                "report_complianceplus_$table",
                array_combine($names, array_map(fn($name) => "privacy:$name", $names)),
                "privacy:$table"
            );
        }
        $collection->add_subsystem_link('core_files', [], 'privacy:files');
        $collection->add_subsystem_link('core_message', [], 'privacy:messages');
        $collection->add_external_location_link('webhook', ['userid' => 'privacy:webhook_userid',
            'values' => 'privacy:webhook_values'], 'privacy:webhook');
        return $collection;
    }

    /**
     * Places with data of a person.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $list = new contextlist();
        foreach (self::TABLES as $table => $columns) {
            foreach ($columns as $column) {
                if ($DB->record_exists("report_complianceplus_$table", [$column => $userid])) {
                    $list->add_system_context();
                    return $list;
                }
            }
        }
        return $list;
    }

    /**
     * People with data in a place.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        if ($userlist->get_context()->contextlevel != CONTEXT_SYSTEM) {
            return;
        }
        foreach (self::TABLES as $table => $columns) {
            foreach ($columns as $column) {
                $sql = "SELECT $column AS person FROM {report_complianceplus_$table} WHERE $column > 0";
                $userlist->add_from_sql('person', $sql, []);
            }
        }
    }

    /**
     * Exports the data of a person.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel != CONTEXT_SYSTEM) {
                continue;
            }
            foreach (self::TABLES as $table => $columns) {
                $where = implode(' OR ', array_map(fn($column) => "$column = ?", $columns));
                $rows = [];
                foreach (
                    $DB->get_recordset_select(
                        "report_complianceplus_$table",
                        $where,
                        array_fill(0, count($columns), $userid),
                        'id'
                    ) as $record
                ) {
                    $rows[] = self::readable($record, $userid);
                }
                if ($rows) {
                    writer::with_context($context)->export_data([get_string('pluginname', 'report_complianceplus'),
                        get_string("privacy:$table", 'report_complianceplus')], (object) ['entries' => $rows]);
                }
            }
            foreach ($DB->get_records('report_complianceplus_packets', ['userid' => $userid, 'status' => 'ready']) as $record) {
                // Exports hold data of other people, so only the list of files is given, not their content.
                writer::with_context($context)->export_related_data(
                    [get_string('pluginname', 'report_complianceplus')],
                    "file-$record->id",
                    (object) ['filename' => $record->filename, 'reference' => $record->reference]
                );
            }
        }
    }

    /**
     * Makes a row readable and leaves other people and secrets out.
     *
     * @param \stdClass $record
     * @param int $userid
     * @return array
     */
    private static function readable(\stdClass $record, int $userid): array {
        $values = [];
        foreach ((array) $record as $name => $value) {
            if ($name === 'webhook_secret' || $name === 'id') {
                continue;
            }
            if (in_array($name, ['userid', 'ownerid', 'subjectid', 'audience', 'usermodified'])) {
                $value = $value == $userid ? transform::user($userid) : '-';
            } else if (
                (str_starts_with($name, 'time') || in_array($name, ['firstevent', 'lastevent', 'lastrun', 'nextrun', 'runtime']))
                    && $value
            ) {
                $value = transform::datetime($value);
            }
            $values[$name] = $value;
        }
        return $values;
    }

    /**
     * Deletes the data of everybody.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->contextlevel != CONTEXT_SYSTEM) {
            return;
        }
        foreach (['usage', 'hits', 'rcpts', 'scopes', 'logs'] as $table) {
            $DB->delete_records("report_complianceplus_$table");
        }
        foreach ($DB->get_fieldset_sql('SELECT DISTINCT userid FROM {report_complianceplus_packets}') as $userid) {
            self::erase_files((int) $userid);
        }
        // Reports and periods are the work of the organisation. They stay without a name.
        $DB->set_field('report_complianceplus_defs', 'ownerid', 0);
        $DB->execute('UPDATE {report_complianceplus_sched} SET ownerid = 0, enabled = 0');
        $DB->set_field('report_complianceplus_validity', 'usermodified', 0);
    }

    /**
     * Deletes the data of one person.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_SYSTEM) {
                self::erase_user((int) $contextlist->get_user()->id);
            }
        }
    }

    /**
     * Deletes the data of several people.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        if ($userlist->get_context()->contextlevel == CONTEXT_SYSTEM) {
            foreach ($userlist->get_userids() as $userid) {
                self::erase_user((int) $userid);
            }
        }
    }

    /**
     * Removes a person, also when the account is deleted.
     *
     * @param int $userid
     */
    public static function erase_user(int $userid): void {
        global $DB;
        $DB->delete_records('report_complianceplus_usage', ['userid' => $userid]);
        $DB->delete_records('report_complianceplus_rcpts', ['userid' => $userid]);
        $DB->delete_records('report_complianceplus_scopes', ['userid' => $userid]);
        $DB->delete_records_select(
            'report_complianceplus_hits',
            'subjectid = ? OR (audience = ? AND audience > 0)',
            [$userid, $userid]
        );
        self::erase_files($userid);
        // The trail keeps what was exported and when, without the name.
        $DB->set_field('report_complianceplus_logs', 'userid', 0, ['userid' => $userid]);
        foreach ($DB->get_fieldset_select('report_complianceplus_sched', 'id', 'ownerid = ?', [$userid]) as $id) {
            schedule_store::remove((int) $id);
        }
        // Shared reports are used by others; private ones only by the author.
        foreach ($DB->get_fieldset_select('report_complianceplus_defs', 'id', 'ownerid = ? AND is_public = 0', [$userid]) as $id) {
            foreach ($DB->get_fieldset_select('report_complianceplus_sched', 'id', 'reportid = ?', [$id]) as $schedid) {
                schedule_store::remove((int) $schedid);
            }
            $DB->delete_records('report_complianceplus_defs', ['id' => $id]);
        }
        $DB->set_field('report_complianceplus_defs', 'ownerid', 0, ['ownerid' => $userid]);
        $DB->set_field('report_complianceplus_scopes', 'usermodified', 0, ['usermodified' => $userid]);
        $DB->set_field('report_complianceplus_validity', 'usermodified', 0, ['usermodified' => $userid]);
    }

    /**
     * Deletes the files of a person. The checksums stay without a name, so that packets can still be checked.
     *
     * @param int $userid
     */
    private static function erase_files(int $userid): void {
        global $DB;
        foreach ($DB->get_records('report_complianceplus_packets', ['userid' => $userid]) as $record) {
            get_file_storage()->delete_area_files($record->contextid, 'report_complianceplus', 'files', $record->id);
            $manifest = $record->manifest_json ? json_decode($record->manifest_json, true) : null;
            if ($manifest) {
                // The facts name the person who has made the packet.
                unset($manifest['facts'], $manifest['title']);
            }
            $DB->update_record('report_complianceplus_packets', ['id' => $record->id, 'userid' => 0, 'status' => 'expired',
                'params_json' => null, 'manifest_json' => $manifest ? json_encode($manifest) : null, 'error' => null]);
        }
    }
}
