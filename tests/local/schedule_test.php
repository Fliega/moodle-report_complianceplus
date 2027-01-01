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

#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\schedule_store::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\delivery::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\messenger::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\webhook::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\alert\rule::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\alert\monitor::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\task\scheduled_delivery_task::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\task\threshold_monitor_task::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\event\threshold_triggered::class)]
/**
 * Deliveries, alerts and webhooks.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_complianceplus\local\schedule_store
 * @covers     \report_complianceplus\local\delivery
 * @covers     \report_complianceplus\local\messenger
 * @covers     \report_complianceplus\local\webhook
 * @covers     \report_complianceplus\local\alert\rule
 * @covers     \report_complianceplus\local\alert\monitor
 * @covers     \report_complianceplus\task\scheduled_delivery_task
 * @covers     \report_complianceplus\task\threshold_monitor_task
 * @covers     \report_complianceplus\event\threshold_triggered
 */
final class schedule_test extends \advanced_testcase {
    /** @var \stdClass Course with separate groups. */
    private \stdClass $course;

    /** @var array People by name. */
    private array $people = [];

    /** @var \core\clock Clock of the test. */
    private $clock;

    /**
     * Two groups with a teacher each; both learners have not opened the course for 20 days.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->clock = $this->mock_clock_with_frozen(time());
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['fullname' => 'A & B', 'enablecompletion' => 1, 'groupmode' => SEPARATEGROUPS]);
        foreach (['red', 'blue'] as $name) {
            $group = $generator->create_group(['courseid' => $this->course->id]);
            foreach (['student', 'teacher'] as $role) {
                $user = $generator->create_and_enrol(
                    $this->course,
                    $role,
                    ['firstname' => "$name$role"],
                    'manual',
                    time() - 20 * DAYSECS
                );
                groups_add_member($group, $user);
                $this->people["$name$role"] = $user;
            }
        }
        global $DB;
        $DB->set_field('user_enrolments', 'timecreated', time() - 20 * DAYSECS);
        $this->setAdminUser();
    }

    /**
     * Creates a delivery or an alert for both teachers.
     *
     * @param array $data
     * @return array Row and secret
     */
    private function schedule(array $data): array {
        return schedule_store::save(null, \context_course::instance($this->course->id), (object) ($data + ['kind' => 'alert',
            'name' => 'Check <1>', 'frequency' => 'hourly', 'rule' => 'inactive', 'limit' => 14, 'enabled' => 1,
            'recipients' => [$this->people['redteacher']->id, $this->people['blueteacher']->id]]));
    }

    /**
     * Runs the task one hour later.
     *
     * @param string $task
     * @return array Messages
     */
    private function run_task(string $task = 'threshold_monitor_task'): array {
        $this->clock->bump(HOURSECS + 1);
        $messages = $this->redirectMessages();
        ob_start();
        (new ("\\report_complianceplus\\task\\$task")())->execute();
        ob_end_clean();
        $this->setAdminUser();
        return $messages->get_messages();
    }

    /**
     * Each recipient is told once about the own learners, and again when a case comes back.
     */
    public function test_alert(): void {
        global $DB;
        $events = $this->redirectEvents();
        [$sched] = $this->schedule([]);
        $messages = $this->run_task();
        $this->assertCount(2, $messages);
        foreach ($messages as $message) {
            $color = $message->useridto == $this->people['redteacher']->id ? 'red' : 'blue';
            $this->assertStringContainsString("{$color}student", $message->fullmessagehtml);
            $this->assertStringNotContainsString(($color === 'red' ? 'blue' : 'red') . 'student', $message->fullmessagehtml);
            $this->assertStringContainsString('Check', $message->subject);
        }
        $triggered = array_filter($events->get_events(), fn($event) => $event instanceof
            \report_complianceplus\event\threshold_triggered);
        $this->assertCount(1, $triggered);
        $this->assertSame(2, reset($triggered)->other['findings']);
        $this->assertStringContainsString('status_ok:2', $DB->get_field('report_complianceplus_sched', 'laststatus', []));
        $this->assertCount(0, $this->run_task());

        // The learner comes back, and stays away again later.
        $student = $this->people['redstudent']->id;
        $DB->insert_record('user_lastaccess', ['userid' => $student, 'courseid' => $this->course->id,
            'timeaccess' => $this->clock->time()]);
        $this->assertCount(0, $this->run_task());
        $DB->set_field('user_lastaccess', 'timeaccess', $this->clock->time() - 15 * DAYSECS, ['userid' => $student]);
        $messages = $this->run_task();
        $this->assertSame([(int) $this->people['redteacher']->id], array_map(fn($message) => (int) $message->useridto, $messages));
        schedule_store::delete($sched);
        $this->assertSame(0, $DB->count_records('report_complianceplus_hits'));
    }

    /**
     * Every rule finds its cases.
     */
    public function test_rules(): void {
        $plugin = $this->getDataGenerator()->get_plugin_generator('report_complianceplus');
        $access = new access((int) get_admin()->id, \context_course::instance($this->course->id));
        $find = fn(string $kind, int $limit) => iterator_to_array((new alert\rule($kind, $limit, 0))->find($access), false);
        $this->assertCount(2, $find('notcompleted', 19));
        $this->assertCount(0, $find('notcompleted', 21));
        $this->assertCount(0, $find('completionrate', 50));
        $plugin->create_completion(['userid' => $this->people['redstudent']->id, 'courseid' => $this->course->id, 'daysago' => 95]);
        $plugin->create_validity(['courseid' => $this->course->id, 'days' => 100]);
        $this->assertCount(1, $find('notcompleted', 19));
        $this->assertCount(1, $find('inactive', 14));
        $this->assertSame('1 / 2 (50 %)', $find('completionrate', 50)[0]->values['rate']);
        $this->assertCount(0, $find('completionrate', 51));
        $this->assertCount(1, $find('expiry', 5));
        $this->assertCount(0, $find('expiry', 3));
        $this->assertCount(0, $find('grading', 1));
        $this->assertSame(['u_fullname', 'c_fullname', 'x_expires', 'x_daysleft', 'r_name'], array_keys(
            (new alert\rule('expiry', 1, 0))->headings()
        ));
        $this->expectException(\invalid_parameter_exception::class);
        new alert\rule('completionrate', 101, 0);
    }

    /**
     * A report goes to each recipient with the own learners. After a failure only the rest is sent.
     */
    public function test_delivery(): void {
        global $DB;
        $report = $this->getDataGenerator()->get_plugin_generator('report_complianceplus')->create_report(
            ['contextid' => \context_course::instance($this->course->id)->id, 'is_public' => 1, 'name' => 'Weekly']
        );
        [$sched] = $this->schedule(['kind' => 'delivery', 'reportid' => $report->id, 'format' => 'csv', 'attach' => 1]);
        $messages = $this->run_task('scheduled_delivery_task');
        $this->assertCount(2, $messages);
        $files = $DB->get_records('report_complianceplus_packets', ['schedid' => $sched->id], 'id');
        $this->assertCount(2, $files);
        foreach ($files as $file) {
            $this->assertSame(['ready', '1'], [$file->status, (string) $file->row_count]);
            $this->assertTrue(file_store::can_download($file, (int) $file->userid));
            $this->assertFalse(file_store::can_download($file, (int) get_admin()->id));
        }
        // As if the second one had failed.
        $DB->set_field('report_complianceplus_packets', 'status', 'failed', ['id' => $file->id]);
        $sched = $DB->get_record('report_complianceplus_sched', ['id' => $sched->id]);
        $sched->runtime = $file->runtime;
        $sink = $this->redirectMessages();
        $this->assertSame(2, delivery::run($sched));
        $this->assertSame([(int) $file->userid], array_map(fn($message) => (int) $message->useridto, $sink->get_messages()));
    }

    /**
     * People who may not open reports receive nothing, and a schedule stops when its owner loses the right.
     */
    public function test_rights(): void {
        global $DB;
        [$sched] = $this->schedule(['recipients' => [$this->people['redstudent']->id, $this->people['redteacher']->id]]);
        $this->assertSame([(int) $this->people['redteacher']->id], schedule_store::recipient_ids((int) $sched->id));
        role_unassign_all(['userid' => $this->people['redteacher']->id]);
        $this->assertSame([], schedule_store::recipients($sched));

        $DB->set_field('report_complianceplus_sched', 'ownerid', $this->people['blueteacher']->id);
        $this->assertCount(0, $this->run_task());
        $sched = $DB->get_record('report_complianceplus_sched', ['id' => $sched->id]);
        $this->assertSame(['0', 'status_norights'], [(string) $sched->enabled, $sched->laststatus]);
        $this->setUser($this->people['blueteacher']);
        $this->expectException(\required_capability_exception::class);
        $this->schedule([]);
    }

    /**
     * Creates a delivery of a shared report to both teachers.
     *
     * @return \stdClass Row with the planned time
     */
    private function planned_delivery(): \stdClass {
        $report = $this->getDataGenerator()->get_plugin_generator('report_complianceplus')->create_report(
            ['contextid' => \context_course::instance($this->course->id)->id, 'is_public' => 1, 'name' => 'Weekly']
        );
        [$sched] = $this->schedule(['kind' => 'delivery', 'reportid' => $report->id, 'format' => 'csv']);
        $sched->runtime = $sched->nextrun;
        return $sched;
    }

    /**
     * Cron was stopped while a file was being written: the person still gets the report, and the others not twice.
     */
    public function test_delivery_after_a_crash(): void {
        global $DB;
        $sched = $this->planned_delivery();
        $context = \context_course::instance($this->course->id);
        [$red, $blue] = [(int) $this->people['redteacher']->id, (int) $this->people['blueteacher']->id];
        $more = ['schedid' => $sched->id, 'reportid' => $sched->reportid, 'runtime' => $sched->runtime];
        $left = file_store::create('delivery', $context, $red, $more);
        $done = file_store::create('delivery', $context, $blue, $more);
        $DB->set_field('report_complianceplus_packets', 'status', 'expired', ['id' => $done->id]);
        $sink = $this->redirectMessages();
        $this->assertSame(2, delivery::run($sched));
        $this->assertSame([$red], array_map(fn($message) => (int) $message->useridto, $sink->get_messages()));
        // The unfinished file is given up, so that it does not look as if it were still being made.
        $this->assertSame('failed', $DB->get_field('report_complianceplus_packets', 'status', ['id' => $left->id]));
        $this->assertSame(2, delivery::run($sched));
        $this->assertCount(1, $sink->get_messages());
    }

    /**
     * Files that a delivery has left unfinished do not keep a person from ordering a packet.
     */
    public function test_deliveries_do_not_fill_the_queue(): void {
        $context = \context_course::instance($this->course->id);
        for ($index = 0; $index < file_store::MAXWAITING; $index++) {
            file_store::create('delivery', $context, (int) get_admin()->id);
        }
        $this->assertSame('waiting', file_store::request('packet', $context, [])->status);
    }

    /**
     * A fault inside of the plugin is explained to the recipient without paths or SQL. The rest gets the report.
     */
    public function test_delivery_with_a_fault(): void {
        global $DB;
        $sched = $this->planned_delivery();
        $red = (int) $this->people['redteacher']->id;
        $this->redirectHook(\report_complianceplus\hook\collect_fields::class, function ($hook) use ($red) {
            $hook->add_field(new field('extra_fault', 'user', 'Extra', field::NUMBER, function ($bag, $access) use ($red): string {
                if ($access->userid === $red) {
                    throw new \RuntimeException('Cannot read /var/www/private/key.php');
                }
                return '1';
            }));
        });
        $DB->set_field(
            'report_complianceplus_defs',
            'columns_json',
            json_encode(['items' => [['key' => 'u_fullname', 'label' => ''], ['key' => 'extra_fault', 'label' => '']]]),
            ['id' => $sched->reportid]
        );
        $messages = $this->run_task('scheduled_delivery_task');
        $this->assertSame([(int) $this->people['blueteacher']->id], array_map(fn($message) => (int) $message->useridto, $messages));
        $error = $DB->get_field('report_complianceplus_packets', 'error', ['userid' => $red]);
        $this->assertSame(get_string('error_unexpected', 'report_complianceplus'), $error);
        $stored = $DB->get_record('report_complianceplus_sched', ['id' => $sched->id]);
        $this->assertStringNotContainsString('/var/www', $stored->laststatus . schedule_store::status($stored));
    }

    /**
     * A delivery that always fails is given up after four tries and planned for its next regular time.
     */
    public function test_giving_up(): void {
        global $DB;
        [$sched] = $this->schedule(['frequency' => 'monthly']);
        $DB->set_field('report_complianceplus_sched', 'nextrun', $this->clock->time() - 1, ['id' => $sched->id]);
        $planned = $this->clock->time() - 1;
        $seen = 0;
        $fail = function (\stdClass $sched) use (&$seen, $planned): void {
            $seen++;
            $this->assertEquals($planned, $sched->runtime);
            throw new \moodle_exception('error_message', 'report_complianceplus');
        };
        ob_start();
        foreach ([10, 20, 40] as $index => $minutes) {
            schedule_store::run_due('alert', 60, $fail);
            // Nothing happens before the pause is over.
            schedule_store::run_due('alert', 60, $fail);
            $row = $DB->get_record('report_complianceplus_sched', ['id' => $sched->id]);
            $this->assertEquals([$index + 1, $this->clock->time() + $minutes * MINSECS], [$row->failures, $row->nextrun]);
            $this->clock->bump($minutes * MINSECS);
        }
        schedule_store::run_due('alert', 60, $fail);
        ob_end_clean();
        $row = $DB->get_record('report_complianceplus_sched', ['id' => $sched->id]);
        $this->assertSame(4, $seen);
        $this->assertEquals([0, 0, 1], [$row->failures, $row->runtime, $row->enabled]);
        $this->assertEquals(clock_rule::next($row->cron_expr, $this->clock->time()), $row->nextrun);
        $this->assertStringStartsWith('status_failed:', $row->laststatus);
    }

    /**
     * Somebody pauses an alert while it is running. The pause stays.
     */
    public function test_change_during_a_run(): void {
        global $DB;
        [$sched] = $this->schedule([]);
        $this->clock->bump(HOURSECS + 1);
        schedule_store::run_due('alert', 60, function (\stdClass $running): int {
            schedule_store::enable($running, false);
            return 0;
        });
        $this->assertEquals(0, $DB->get_field('report_complianceplus_sched', 'enabled', ['id' => $sched->id]));
    }

    /**
     * Two clicks on "Pause" pause, and do not switch the alert on again.
     */
    public function test_pause_twice(): void {
        global $DB;
        [$sched] = $this->schedule([]);
        $events = $this->redirectEvents();
        foreach ([false, false, true, true] as $on) {
            schedule_store::enable($DB->get_record('report_complianceplus_sched', ['id' => $sched->id]), $on);
            $this->assertEquals((int) $on, $DB->get_field('report_complianceplus_sched', 'enabled', ['id' => $sched->id]));
        }
        $this->assertCount(2, $events->get_events());
    }

    /**
     * Who hears about whom: groups, no group, a group only for messages, an assigned cohort, all groups.
     */
    public function test_alert_by_reader(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $generator = $this->getDataGenerator();
        $people = ['nogroup' => $generator->create_and_enrol($this->course, 'teacher'),
            'chat' => $generator->create_and_enrol($this->course, 'teacher'),
            'lead' => $generator->create_and_enrol($this->course, 'editingteacher'),
            'client' => $generator->create_user()];
        // The group is there for messages only and takes part in no activity.
        $chat = $generator->create_group(['courseid' => $this->course->id, 'participation' => 0]);
        groups_add_member($chat, $people['chat']);
        groups_add_member($chat, $this->people['redstudent']);
        $role = $generator->create_role();
        $context = \context_course::instance($this->course->id);
        assign_capability(access::VIEW, CAP_ALLOW, $role, \context_system::instance());
        role_assign($role, $people['client']->id, $context);
        $cohort = $generator->create_cohort();
        cohort_add_member($cohort->id, $this->people['bluestudent']->id);
        $generator->get_plugin_generator('report_complianceplus')->create_scope(['userid' => $people['client']->id,
            'cohortid' => $cohort->id]);
        accesslib_clear_all_caches_for_unit_testing();
        $this->schedule(['recipients' => array_column($people, 'id')]);
        $told = [];
        foreach ($this->run_task() as $message) {
            $name = array_search($message->useridto, array_column($people, 'id'));
            $told[array_keys($people)[$name]] = [str_contains($message->fullmessagehtml, 'redstudent'),
                str_contains($message->fullmessagehtml, 'bluestudent')];
        }
        ksort($told);
        $this->assertSame(['client' => [false, true], 'lead' => [true, true]], $told);
        $this->assertSame(3, $DB->count_records('report_complianceplus_hits'));
    }

    /**
     * Somebody who completes the course, or whose account is deleted, between two runs is not reported.
     */
    public function test_alert_after_completion(): void {
        $plugin = $this->getDataGenerator()->get_plugin_generator('report_complianceplus');
        $this->schedule(['rule' => 'notcompleted', 'recipients' => [get_admin()->id]]);
        $plugin->create_completion(['userid' => $this->people['redstudent']->id, 'courseid' => $this->course->id, 'daysago' => 0]);
        $messages = $this->run_task();
        $this->assertCount(1, $messages);
        $this->assertStringNotContainsString('redstudent', $messages[0]->fullmessagehtml);
        $this->assertStringContainsString('bluestudent', $messages[0]->fullmessagehtml);
        delete_user($this->people['bluestudent']);
        $this->assertCount(0, $this->run_task());
    }

    /**
     * Names arrive as they are written, in HTML as well as in plain text.
     */
    public function test_names_in_messages(): void {
        global $DB;
        $DB->update_record('user', ['id' => $this->people['redstudent']->id, 'firstname' => '<b>Ann</b>', 'lastname' => 'O\'Neil']);
        $this->schedule(['name' => 'Risk p<0.05 & "late"', 'recipients' => [get_admin()->id]]);
        [$message] = $this->run_task();
        $this->assertStringContainsString('Risk p<0.05 & "late"', $message->subject);
        $this->assertStringContainsString('&lt;b&gt;Ann&lt;/b&gt; O&#039;Neil', $message->fullmessagehtml);
        $this->assertStringContainsString('<td>A &amp; B</td>', $message->fullmessagehtml);
        $this->assertStringContainsString("<b>Ann</b> O'Neil", $message->fullmessage);
        $this->assertStringContainsString('A & B', $message->fullmessage);
    }

    /**
     * Webhooks go only to allowed hosts over https.
     */
    public function test_webhook_address(): void {
        $this->assertSame('error_host', webhook::problem('https://hooks.example.com/x'));
        set_config('webhookhosts', "hooks.example.com\nother.example.com", 'report_complianceplus');
        $this->assertNull(webhook::problem('https://hooks.example.com/x?y=1'));
        $this->assertNull(webhook::problem('https://HOOKS.example.com/x'));
        $this->assertSame('error_https', webhook::problem('http://hooks.example.com/x'));
        $this->assertSame('error_url', webhook::problem('https://user:pass@hooks.example.com/x'));
        foreach (
            ['https://hooks.example.com.evil.org/', 'https://evil.org/#hooks.example.com', 'https://127.0.0.1/',
                'javascript:alert(1)', 'https://'] as $url
        ) {
            $this->assertNotNull(webhook::problem($url), $url);
        }
    }

    /**
     * An alert reaches the other system signed and without names; a refused message is tried again.
     */
    public function test_webhook(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/filelib.php');
        set_config('webhookhosts', 'hooks.example.com', 'report_complianceplus');
        [$sched, $secret] = $this->schedule(['recipients' => [], 'webhook_url' => 'https://hooks.example.com/x']);
        $this->assertSame(48, strlen($secret));
        $this->assertStringNotContainsString($secret, $sched->webhook_secret);
        // The administrator blocks the host for all of Moodle, so the message fails before it leaves.
        set_config('curlsecurityblockedhosts', 'hooks.example.com');
        $this->run_task();
        $this->assertDebuggingCalled();
        $sched = $DB->get_record('report_complianceplus_sched', ['id' => $sched->id]);
        // Nothing is marked as told.
        $this->assertStringStartsWith('status_failed:error_webhook', $sched->laststatus);
        $this->assertSame([1, 0], [(int) $sched->failures, $DB->count_records('report_complianceplus_hits')]);
        $this->assertGreaterThan($this->clock->time() + 9 * MINSECS, $sched->nextrun);
        $this->assertNotSame('', schedule_store::status($sched));
        // A server that only claims to be the host must not get the message.
        $this->assertSame([1, 2], [webhook::OPTIONS['CURLOPT_SSL_VERIFYPEER'], webhook::OPTIONS['CURLOPT_SSL_VERIFYHOST']]);
        $this->assertSame(hash_hmac('sha256', '5.{}', 'key'), webhook::sign('{}', 5, 'key'));

        set_config('curlsecurityblockedhosts', '');
        \curl::mock_response('ok');
        $this->run_task();
        $this->assertSame(2, $DB->count_records('report_complianceplus_hits', ['audience' => 0]));
        $this->assertSame(['failed', 'sent'], $DB->get_fieldset_select(
            'report_complianceplus_logs',
            'status',
            'delivery_type = ? ORDER BY id',
            ['webhook']
        ));
        $sched = $DB->get_record('report_complianceplus_sched', ['id' => $sched->id]);
        $this->assertSame('status_ok:2', $sched->laststatus);

        // The secret stays with the address and changes with it.
        $context = \context_course::instance($this->course->id);
        $data = (object) ['kind' => 'alert', 'name' => 'x', 'frequency' => 'daily', 'rule' => 'inactive', 'limit' => 14,
            'enabled' => 1, 'recipients' => [], 'webhook_url' => 'https://hooks.example.com/x'];
        [$same, $none] = schedule_store::save($sched, $context, $data);
        $this->assertNull($none);
        $this->assertSame($sched->webhook_secret, $same->webhook_secret);
        $data->webhook_url = 'https://hooks.example.com/y';
        [, $new] = schedule_store::save($same, $context, $data);
        $this->assertNotSame($secret, $new);
        $data->webhook_url = '';
        [$gone] = schedule_store::save($same, $context, $data);
        $this->assertNull($gone->webhook_secret);
    }
}
