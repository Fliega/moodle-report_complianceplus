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
