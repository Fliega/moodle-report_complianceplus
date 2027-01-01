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
 * Deliveries and alerts: storing them, who receives them, and which ones are due.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class schedule_store {
    /** @var string */
    private const TABLE = 'report_complianceplus_sched';

    /** @var int People one schedule can write to. */
    public const MAXRECIPIENTS = 100;

    /** @var int Tries for one run before it is given up. */
    private const TRIES = 4;

    /**
     * Schedules a person can see in a place: all with "configure", else the own ones.
     *
     * @param context $context
     * @param int $userid
     * @return stdClass[]
     */
    public static function visible(context $context, int $userid): array {
        global $DB;
        $where = ['contextid' => $context->id];
        if (!has_capability(access::CONFIGURE, $context, $userid)) {
            $where['ownerid'] = $userid;
        }
        return $DB->get_records(self::TABLE, $where, 'kind, name, id');
    }

    /**
     * One schedule that the person who is signed in may change.
     *
     * @param int $id
     * @return stdClass
     */
    public static function get(int $id): stdClass {
        global $DB, $USER;
        $record = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        $context = context::instance_by_id($record->contextid);
        require_capability(access::SCHEDULE, $context);
        if ($record->ownerid != $USER->id) {
            require_capability(access::CONFIGURE, $context);
        }
        return $record;
    }

    /**
     * Stores a schedule from the form.
     *
     * @param stdClass|null $record Existing schedule
     * @param context $context
     * @param stdClass $data Checked by the form
     * @return array [stdClass record, string|null new signing secret, shown once]
     */
    public static function save(?stdClass $record, context $context, stdClass $data): array {
        global $DB, $USER;
        require_capability(access::SCHEDULE, $context);
        $now = \core\di::get(\core\clock::class)->time();
        $expression = clock_rule::expression($data->frequency, $data->cron_expr ?? '');
        $next = clock_rule::next($expression, $now);
        if (!$next) {
            throw new \moodle_exception('error_cron', 'report_complianceplus');
        }
        $values = [
            'kind' => $data->kind, 'name' => definition::text($data->name, 255), 'reportid' => $data->reportid ?? 0,
            'cohortid' => $data->cohortid ?? 0, 'frequency' => $data->frequency, 'cron_expr' => $expression,
            'format' => $data->format ?? null, 'attach' => (int) !empty($data->attach), 'personal' => (int) !empty($data->personal),
            'enabled' => (int) !empty($data->enabled), 'nextrun' => $next, 'runtime' => 0, 'failures' => 0, 'timemodified' => $now,
            'threshold_json' => $data->kind === 'alert'
                ? json_encode(['kind' => $data->rule, 'limit' => (int) $data->limit], JSON_THROW_ON_ERROR) : null,
        ];
        $secret = null;
        $url = trim((string) ($data->webhook_url ?? ''));
        if ($url === '') {
            $values += ['webhook_url' => null, 'webhook_secret' => null];
        } else if (!$record || $record->webhook_url !== $url || !empty($data->newsecret)) {
            // A secret belongs to one address. Another address must not receive messages signed with the old one.
            if ($problem = webhook::problem($url)) {
                throw new \moodle_exception($problem, 'report_complianceplus');
            }
            $secret = bin2hex(random_bytes(24));
            $values += ['webhook_url' => $url, 'webhook_secret' => \core\encryption::encrypt($secret)];
        }
        $changed = $record && ($record->threshold_json !== $values['threshold_json'] || $record->cohortid != $values['cohortid']);
        // The data goes out with the rights of the owner, so whoever changes the schedule answers for it from now on.
        $values['ownerid'] = $USER->id;
        $transaction = $DB->start_delegated_transaction();
        if ($record) {
            $DB->update_record(self::TABLE, ['id' => $record->id] + $values);
            $id = (int) $record->id;
        } else {
            $id = $DB->insert_record(self::TABLE, $values + ['contextid' => $context->id, 'timecreated' => $now]);
        }
        $allowed = self::candidates($context);
        $recipients = array_intersect(array_map('intval', $data->recipients ?? []), array_keys($allowed));
        $DB->delete_records('report_complianceplus_rcpts', ['schedid' => $id]);
        $DB->insert_records('report_complianceplus_rcpts', array_map(
            fn($userid) => ['schedid' => $id, 'userid' => $userid],
            array_slice(array_values(array_unique($recipients)), 0, self::MAXRECIPIENTS)
        ));
        if ($changed) {
            // Another limit is another question; what was reported before says nothing about it.
            $DB->delete_records('report_complianceplus_hits', ['schedid' => $id]);
        }
        $transaction->allow_commit();
        $saved = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        \report_complianceplus\event\schedule_saved::create(['context' => $context, 'objectid' => $id,
            'other' => ['kind' => $saved->kind, 'recipients' => count($recipients), 'webhook' => $url !== '']])->trigger();
        return [$saved, $secret];
    }

    /**
     * People who can be recipients in a place: those who may open reports there.
     *
     * @param context $context
     * @return string[] Names by id
     */
    public static function candidates(context $context): array {
        global $DB, $CFG;
        $fields = 'u.id, ' . implode(', ', array_map(fn($name) => "u.$name", \core_user\fields::get_name_fields()));
        $people = get_users_by_capability($context, access::VIEW, $fields, 'u.lastname, u.firstname, u.id', 0, 1000);
        // Administrators hold every capability without a role.
        $people += $DB->get_records_list(
            'user',
            'id',
            explode(',', $CFG->siteadmins),
            'lastname, firstname, id',
            str_replace('u.', '', $fields)
        );
        return array_map(fn($person) => fullname($person), $people);
    }

    /**
     * Recipients who may still receive something. The rights are asked at the moment of sending.
     *
     * @param stdClass $sched
     * @return stdClass[] Users
     */
    public static function recipients(stdClass $sched): array {
        global $DB;
        $context = context::instance_by_id($sched->contextid);
        $people = $DB->get_records_sql('SELECT u.* FROM {user} u JOIN {report_complianceplus_rcpts} r ON r.userid = u.id
                                         WHERE r.schedid = ? AND u.deleted = 0 AND u.suspended = 0 ORDER BY u.id', [$sched->id]);
        return array_filter($people, fn($person) => has_capability(access::VIEW, $context, $person));
    }

    /**
     * Ids of the chosen recipients.
     *
     * @param int $id
     * @return int[]
     */
    public static function recipient_ids(int $id): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select('report_complianceplus_rcpts', 'userid', 'schedid = ?', [$id]));
    }

    /**
     * Deletes a delivery or an alert for a person whose rights get() has checked.
     *
     * @param stdClass $sched
     */
    public static function delete(stdClass $sched): void {
        self::remove((int) $sched->id);
        \report_complianceplus\event\schedule_deleted::create(['context' => context::instance_by_id($sched->contextid),
            'objectid' => $sched->id])->trigger();
    }

    /**
     * Resumes or pauses. Like every change it makes the person the owner, since the data goes out with the rights of the owner.
     *
     * @param stdClass $sched
     * @param bool $on What is wanted. A second click asks for the same and changes nothing.
     */
    public static function enable(stdClass $sched, bool $on): void {
        global $DB, $USER;
        if ((bool) $sched->enabled === $on) {
            return;
        }
        $now = \core\di::get(\core\clock::class)->time();
        $DB->update_record(self::TABLE, ['id' => $sched->id, 'enabled' => (int) $on, 'ownerid' => $USER->id,
            'timemodified' => $now, 'nextrun' => clock_rule::next($sched->cron_expr, $now) ?? $now + DAYSECS, 'runtime' => 0,
            'failures' => 0]);
        \report_complianceplus\event\schedule_saved::create(['context' => context::instance_by_id($sched->contextid),
            'objectid' => $sched->id, 'other' => ['kind' => $sched->kind,
            'recipients' => count(self::recipient_ids((int) $sched->id)),
                'webhook' => webhook::ready($sched)]])->trigger();
    }

    /**
     * Deletes a schedule with everything that belongs to it. The caller has checked the rights.
     *
     * @param int $id
     */
    public static function remove(int $id): void {
        global $DB;
        $DB->delete_records('report_complianceplus_rcpts', ['schedid' => $id]);
        $DB->delete_records('report_complianceplus_hits', ['schedid' => $id]);
        $DB->delete_records(self::TABLE, ['id' => $id]);
    }

    /**
     * Runs everything that is due.
     *
     * @param string $kind delivery or alert
     * @param int $seconds Time after which no further one is started
     * @param \Closure $work Takes the row
     */
    public static function run_due(string $kind, int $seconds, \Closure $work): void {
        global $DB;
        $end = hrtime(true) + $seconds * 1000000000;
        $now = \core\di::get(\core\clock::class)->time();
        $ids = $DB->get_fieldset_select(
            self::TABLE,
            'id',
            'kind = ? AND enabled = 1 AND nextrun <= ? ORDER BY nextrun, id',
            [$kind, $now]
        );
        foreach ($ids as $id) {
            if (hrtime(true) > $end) {
                mtrace('  The rest follows in the next run.');
                return;
            }
            // Read again: somebody may have changed or deleted it while the others were running.
            $sched = $DB->get_record(self::TABLE, ['id' => $id, 'enabled' => 1]);
            if ($sched && $sched->nextrun <= $now) {
                self::run($sched, $now, $work);
            }
        }
    }

    /**
     * Runs one schedule and notes the result.
     *
     * @param stdClass $sched
     * @param int $now
     * @param \Closure $work
     */
    private static function run(stdClass $sched, int $now, \Closure $work): void {
        global $DB;
        // The planned time stays the same over all tries, so that nobody receives a delivery twice.
        $sched->runtime = $sched->runtime ?: $sched->nextrun;
        $DB->set_field(self::TABLE, 'runtime', $sched->runtime, ['id' => $sched->id]);
        $update = ['id' => $sched->id, 'lastrun' => $now, 'runtime' => 0, 'failures' => 0,
            'nextrun' => clock_rule::next($sched->cron_expr, $now) ?? $now + DAYSECS];
        try {
            $context = context::instance_by_id($sched->contextid);
            if (
                !has_capability(access::SCHEDULE, $context, $sched->ownerid)
                    || !$DB->record_exists('user', ['id' => $sched->ownerid, 'deleted' => 0, 'suspended' => 0])
            ) {
                $update = ['enabled' => 0, 'laststatus' => 'status_norights'] + $update;
            } else {
                $count = $work($sched);
                $update['laststatus'] = "status_ok:$count";
            }
        } catch (\Throwable $e) {
            mtrace("  Schedule $sched->id: " . $e->getMessage());
            $update['laststatus'] = 'status_failed:'
                . \core_text::substr($e instanceof \moodle_exception ? $e->errorcode : 'error', 0, 100);
            if ($sched->failures + 1 < self::TRIES) {
                $wait = 10 * MINSECS * 2 ** $sched->failures;
                $update = ['nextrun' => $now + $wait, 'runtime' => $sched->runtime, 'failures' => $sched->failures + 1] + $update;
            }
        }
        // Changes made on the page while it ran win over the plan of this run.
        if ($DB->get_field(self::TABLE, 'timemodified', ['id' => $sched->id]) == $sched->timemodified) {
            $DB->update_record(self::TABLE, $update);
        }
    }

    /**
     * Result of the last run for people.
     *
     * @param stdClass $sched
     * @return string
     */
    public static function status(stdClass $sched): string {
        if (!$sched->laststatus) {
            return get_string('status_never', 'report_complianceplus');
        }
        [$key, $detail] = explode(':', $sched->laststatus . ':');
        if ($key === 'status_failed') {
            $detail = get_string_manager()->string_exists($detail, 'report_complianceplus')
                ? get_string($detail, 'report_complianceplus', '') : $detail;
        }
        return get_string($key, 'report_complianceplus', $detail);
    }
}
