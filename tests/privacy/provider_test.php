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

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use report_complianceplus\local\audit_log;
use report_complianceplus\local\file_store;
use report_complianceplus\local\schedule_store;
use report_complianceplus\local\validity;

#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\privacy\provider::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\observer::class)]
/**
 * Personal data, and what is left when somebody or something is deleted.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_complianceplus\privacy\provider
 * @covers     \report_complianceplus\observer
 */
final class provider_test extends \advanced_testcase {
    /** @var \stdClass[] Two people. */
    private array $people = [];

    /** @var \stdClass Course. */
    private \stdClass $course;

    /**
     * Data of all kinds for two people.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $plugin = $generator->get_plugin_generator('report_complianceplus');
        $this->course = $generator->create_course();
        $context = \context_course::instance($this->course->id);
        $cohort = $generator->create_cohort();
        foreach (['ann', 'ben'] as $name) {
            $user = $this->people[$name] = $generator->create_and_enrol($this->course, 'manager', ['username' => $name]);
            $this->setUser($user);
            $plugin->create_usage(['userid' => $user->id, 'courseid' => $this->course->id, 'daykey' => 20260101]);
            $plugin->create_report(['ownerid' => $user->id, 'name' => "private $name", 'contextid' => $context->id]);
            $report = $plugin->create_report(['ownerid' => $user->id, 'name' => "shared $name", 'is_public' => 1,
                'contextid' => $context->id]);
            $plugin->create_scope(['userid' => $user->id, 'cohortid' => $cohort->id]);
            schedule_store::save(null, $context, (object) ['kind' => 'delivery', 'name' => $name, 'frequency' => 'daily',
                'reportid' => $report->id, 'format' => 'csv', 'enabled' => 1, 'recipients' => [$user->id]]);
            $packet = file_store::request('packet', $context, ['title' => "of $name"]);
            $path = make_request_directory() . '/file.zip';
            file_put_contents($path, $name);
            file_store::finish($packet, $path, 1, ['reference' => $packet->reference, 'facts' => ['Created by' => $name],
                'title' => 'x', 'files' => []]);
            audit_log::add($context, 'packet', 'ready', (int) $user->id, 1);
        }
        validity::set((int) $this->course->id, 100);
    }

    /**
     * Number of rows that name a person.
     *
     * @param int $userid
     * @return int[] By table
     */
    private function rows(int $userid): array {
        global $DB;
        $count = [];
        foreach (
            ['usage' => 'userid', 'defs' => 'ownerid', 'sched' => 'ownerid', 'rcpts' => 'userid', 'logs' => 'userid',
                'packets' => 'userid', 'scopes' => 'userid', 'validity' => 'usermodified'] as $table => $column
        ) {
            $count[$table] = $DB->count_records("report_complianceplus_$table", [$column => $userid]);
        }
        return $count;
    }

    /**
     * Everything is described, found and exported.
     */
    public function test_export(): void {
        global $DB;
        $collection = provider::get_metadata(new \core_privacy\local\metadata\collection('report_complianceplus'));
        $texts = get_string_manager();
        $tables = [];
        foreach ($collection->get_collection() as $item) {
            $this->assertTrue($texts->string_exists($item->get_summary(), 'report_complianceplus'), $item->get_summary());
            foreach ($item->get_privacy_fields() ?? [] as $text) {
                $this->assertTrue($texts->string_exists($text, 'report_complianceplus'), $text);
            }
            if ($item instanceof \core_privacy\local\metadata\types\database_table) {
                $tables[] = $item->get_name();
                $this->assertSame([], array_diff(
                    array_keys($item->get_privacy_fields()),
                    array_keys($DB->get_columns($item->get_name()))
                ));
            }
        }
        $this->assertCount(9, $tables);
        $ann = $this->people['ann'];
        $this->assertSame(
            [(string) SYSCONTEXTID],
            array_map('strval', provider::get_contexts_for_userid((int) $ann->id)->get_contextids())
        );
        $nobody = $this->getDataGenerator()->create_user();
        $this->assertCount(0, provider::get_contexts_for_userid((int) $nobody->id));
        $list = new userlist(\context_system::instance(), 'report_complianceplus');
        provider::get_users_in_context($list);
        $this->assertContains((int) $ann->id, $list->get_userids());

        provider::export_user_data(new approved_contextlist($ann, 'report_complianceplus', [SYSCONTEXTID]));
        $data = writer::with_context(\context_system::instance())->get_data([get_string('pluginname', 'report_complianceplus'),
            get_string('privacy:defs', 'report_complianceplus')]);
        $this->assertSame(['private ann', 'shared ann'], array_column($data->entries, 'name'));
        $schedules = writer::with_context(\context_system::instance())->get_data([get_string('pluginname', 'report_complianceplus'),
            get_string('privacy:sched', 'report_complianceplus')]);
        $this->assertArrayNotHasKey('webhook_secret', $schedules->entries[0]);
    }

    /**
     * Data of one person goes, that of the other stays. Shared reports stay without a name.
     */
    public function test_delete(): void {
        global $DB;
        [$ann, $ben] = [$this->people['ann'], $this->people['ben']];
        $before = $this->rows((int) $ben->id);
        provider::delete_data_for_user(new approved_contextlist($ann, 'report_complianceplus', [SYSCONTEXTID]));
        $this->assertSame([0], array_values(array_unique($this->rows((int) $ann->id))));
        $this->assertSame($before, $this->rows((int) $ben->id));
        $this->assertTrue($DB->record_exists('report_complianceplus_defs', ['name' => 'shared ann', 'ownerid' => 0]));
        $this->assertFalse($DB->record_exists('report_complianceplus_defs', ['name' => 'private ann']));
        // The checksum stays, the name in the list of facts does not.
        $packet = $DB->get_record('report_complianceplus_packets', ['userid' => 0]);
        $this->assertStringNotContainsString('ann', $packet->manifest_json);
        $this->assertSame(hash('sha256', 'ann'), $packet->checksum);
        $files = $DB->count_records_select('files', "component = 'report_complianceplus' AND filename <> '.'");
        $this->assertSame(1, $files);

        provider::delete_data_for_users(new approved_userlist(\context_system::instance(), 'report_complianceplus', [$ben->id]));
        $this->assertSame([0], array_values(array_unique($this->rows((int) $ben->id))));
    }

    /**
     * Data of everybody goes.
     */
    public function test_delete_all(): void {
        provider::delete_data_for_all_users_in_context(\context_course::instance($this->course->id));
        $this->assertGreaterThan(0, array_sum($this->rows((int) $this->people['ann']->id)));
        provider::delete_data_for_all_users_in_context(\context_system::instance());
        foreach ($this->people as $person) {
            $this->assertSame(0, array_sum($this->rows((int) $person->id)));
        }
    }

    /**
     * Deleting an account, a cohort or a course leaves nothing behind that belongs to it.
     */
    public function test_observers(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/cohort/lib.php');
        // Observers of the plugin wait for the end of the transaction, which a test otherwise keeps open.
        $this->preventResetByRollback();
        $this->setAdminUser();
        delete_user($this->people['ann']);
        $this->assertSame(0, array_sum($this->rows((int) $this->people['ann']->id)));
        $this->assertSame(1, $DB->count_records('report_complianceplus_scopes'));
        cohort_delete_cohort($DB->get_record('cohort', []));
        $this->assertSame(0, $DB->count_records('report_complianceplus_scopes'));
        delete_course($this->course, false);
        foreach (['defs', 'sched', 'rcpts', 'usage', 'validity'] as $table) {
            $this->assertSame(0, $DB->count_records("report_complianceplus_$table"), $table);
        }
        $this->assertSame(0, $DB->count_records('files', ['component' => 'report_complianceplus']));
        $this->assertSame(2, $DB->count_records('report_complianceplus_logs'));
    }
}
