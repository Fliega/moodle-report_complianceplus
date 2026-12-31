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
use report_complianceplus\event;
use stdClass;

/**
 * Saved reports and who may open or change them.
 *
 * A report lives in a place (site, category, course). It can be opened there and in every place below, where it shows only
 * the data of that place. Sharing a report shares its columns and filters, never the data its author sees.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_store {
    /** @var string */
    private const TABLE = 'report_complianceplus_defs';

    /**
     * Reports that can be opened in a place.
     *
     * @param context $context
     * @param int $userid
     * @return stdClass[] By id
     */
    public static function visible(context $context, int $userid): array {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal($context->get_parent_context_ids(true), SQL_PARAMS_NAMED);
        $records = $DB->get_records_sql("SELECT d.* FROM {report_complianceplus_defs} d WHERE d.contextid $in
                                       ORDER BY d.name, d.id", $params, 0, 1000);
        return array_filter($records, fn($record) => self::can_view($record, $context, $userid));
    }

    /**
     * One report, checked for a person.
     *
     * @param int $id
     * @param context|null $context Where it is opened; null: where it lives
     * @param int $userid
     * @return stdClass
     */
    public static function get(int $id, ?context $context, int $userid): stdClass {
        global $DB;
        $record = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        $context ??= context::instance_by_id($record->contextid);
        if (!self::can_view($record, $context, $userid)) {
            throw new \moodle_exception('error_noreport', 'report_complianceplus');
        }
        return $record;
    }

    /**
     * Whether a person may open a report in a place.
     *
     * @param stdClass $record
     * @param context $context
     * @param int $userid
     * @return bool
     */
    public static function can_view(stdClass $record, context $context, int $userid): bool {
        if (
            !in_array($record->contextid, $context->get_parent_context_ids(true))
                || !has_capability(access::VIEW, $context, $userid)
        ) {
            return false;
        }
        return $record->is_public || $record->ownerid == $userid
            || has_capability(access::CONFIGURE, context::instance_by_id($record->contextid), $userid);
    }

    /**
     * Whether a person may change or delete a report.
     *
     * @param stdClass $record
     * @param int $userid
     * @return bool
     */
    public static function can_edit(stdClass $record, int $userid): bool {
        $context = context::instance_by_id($record->contextid, IGNORE_MISSING);
        if (!$context) {
            return false;
        }
        return ($record->ownerid == $userid && has_capability(access::BUILD, $context, $userid))
            || has_capability(access::CONFIGURE, $context, $userid);
    }

    /**
     * Stores a report for the person who is signed in.
     *
     * @param stdClass|null $record Existing report, or null for a new one
     * @param context $context Place of a new report
     * @param string $name
     * @param string $description Plain text
     * @param bool $public
     * @param definition $definition
     * @return stdClass
     */
    public static function save(
        ?stdClass $record,
        context $context,
        string $name,
        string $description,
        bool $public,
        definition $definition
    ): stdClass {
        global $DB, $USER;
        if ($record ? !self::can_edit($record, $USER->id) : !has_capability(access::BUILD, $context)) {
            throw new \required_capability_exception($context, access::BUILD, 'nopermissions', '');
        }
        $name = \core_text::substr(trim($name), 0, 255);
        if ($name === '') {
            throw new \moodle_exception('error_noname', 'report_complianceplus');
        }
        $cohort = $definition->cohortid;
        if ($cohort && (!$record || $record->cohortid != $cohort) && !isset(access::cohorts($USER->id)[$cohort])) {
            throw new \moodle_exception('error_cohort', 'report_complianceplus');
        }
        $now = \core\di::get(\core\clock::class)->time();
        $values = ['name' => $name, 'description' => \core_text::substr(trim($description), 0, 2000),
            'is_public' => (int) $public, 'timemodified' => $now] + $definition->to_columns();
        if ($record) {
            $DB->update_record(self::TABLE, ['id' => $record->id] + $values);
            $id = (int) $record->id;
        } else {
            $id = $DB->insert_record(
                self::TABLE,
                $values + ['contextid' => $context->id, 'ownerid' => $USER->id, 'timecreated' => $now]
            );
        }
        $saved = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        $class = $record ? event\report_updated::class : event\report_created::class;
        self::trigger($class, $saved, context::instance_by_id($saved->contextid));
        return $saved;
    }

    /**
     * Deletes a report and the deliveries that send it.
     *
     * @param stdClass $record
     */
    public static function delete(stdClass $record): void {
        global $DB, $USER;
        $context = context::instance_by_id($record->contextid);
        if (!self::can_edit($record, $USER->id)) {
            throw new \required_capability_exception($context, access::BUILD, 'nopermissions', '');
        }
        foreach ($DB->get_fieldset_select('report_complianceplus_sched', 'id', 'reportid = ?', [$record->id]) as $id) {
            schedule_store::remove((int) $id);
        }
        $DB->delete_records(self::TABLE, ['id' => $record->id]);
        self::trigger(event\report_deleted::class, $record, $context);
    }

    /**
     * Records that something happened to a report.
     *
     * @param string $class Class of the event
     * @param stdClass $record
     * @param context $context
     */
    public static function trigger(string $class, stdClass $record, context $context): void {
        $event = $class::create(['context' => $context, 'objectid' => $record->id]);
        $event->add_record_snapshot(self::TABLE, $record);
        $event->trigger();
    }
}
