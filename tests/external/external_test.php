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

namespace report_complianceplus\external;

use core_external\external_api;
use report_complianceplus\local\definition;

#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\external\base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\external\list_fields::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\external\list_reports::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\external\get_report_data::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\external\preview_report::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\external\save_report::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\external\delete_report::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\external\request_packet::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\external\get_packet::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\external\get_overview::class)]
/**
 * Web services: results, rights and refused input.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_complianceplus\external\base
 * @covers     \report_complianceplus\external\list_fields
 * @covers     \report_complianceplus\external\list_reports
 * @covers     \report_complianceplus\external\get_report_data
 * @covers     \report_complianceplus\external\preview_report
 * @covers     \report_complianceplus\external\save_report
 * @covers     \report_complianceplus\external\delete_report
 * @covers     \report_complianceplus\external\request_packet
 * @covers     \report_complianceplus\external\get_packet
 * @covers     \report_complianceplus\external\get_overview
 */
final class external_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \context Its context. */
    private \context $context;

    /** @var array People by role. */
    private array $people = [];

    /**
     * A course with one person of each role.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course(['fullname' => 'A & B', 'enablecompletion' => 1]);
        $this->context = \context_course::instance($this->course->id);
        foreach (['student', 'teacher', 'editingteacher'] as $role) {
            $this->people[$role] = $this->getDataGenerator()->create_and_enrol($this->course, $role, ['firstname' => $role]);
        }
    }

    /**
     * Calls a service like a browser does, with the check of parameters and results.
     *
     * @param string $name
     * @param array $args
     * @return array
     */
    private function call(string $name, array $args): array {
        $class = "\\report_complianceplus\\external\\$name";
        $result = $class::execute(...$args);
        return external_api::clean_returnvalue($class::execute_returns(), $result);
    }

    /**
     * Definition as JSON.
     *
     * @param array $more
     * @return string
     */
    private function definition(array $more = []): string {
        return json_encode($more + ['rowtype' => 'enrolment', 'columns' => [['key' => 'u_firstname'], ['key' => 'c_fullname']]]);
    }

    /**
     * Fields, preview, saving, reading and deleting.
     */
    public function test_report(): void {
        $this->setUser($this->people['editingteacher']);
        foreach (definition::ROWTYPES as $rowtype) {
            $groups = $this->call('list_fields', ['contextid' => $this->context->id, 'rowtype' => $rowtype])['groups'];
            $this->assertNotEmpty($groups);
        }
        $data = $this->call('preview_report', ['contextid' => $this->context->id, 'definition' => $this->definition()]);
        $this->assertSame(
            [1, [['student', 'A & B']], []],
            [$data['total'], array_column($data['rows'], 'values'), $data['missing']]
        );
        $saved = $this->call('save_report', ['contextid' => $this->context->id, 'id' => 0, 'name' => 'Mine', 'description' => '',
            'shared' => true, 'definition' => $this->definition()]);
        $this->assertStringContainsString("id=$saved[id]", $saved['url']);

        $this->setUser($this->people['teacher']);
        $reports = $this->call('list_reports', ['contextid' => $this->context->id])['reports'];
        $this->assertSame([$saved['id'], false], [$reports[0]['id'], $reports[0]['canedit']]);
        $sink = $this->redirectEvents();
        $data = $this->call('get_report_data', ['contextid' => $this->context->id, 'reportid' => $saved['id']]);
        $this->assertSame(1, $data['total']);
        $this->assertSame((int) $this->people['student']->id, $data['rows'][0]['userid']);
        $this->assertInstanceOf(\report_complianceplus\event\report_viewed::class, $sink->get_events()[0]);
        $data = $this->call('get_report_data', ['contextid' => $this->context->id, 'reportid' => 0, 'preset' => 'completion',
            'page' => 1]);
        $this->assertSame([1, []], [$data['total'], $data['rows']]);
        $this->assertSame(5, count($this->call('get_overview', ['contextid' => $this->context->id])['tiles']));

        $this->setUser($this->people['editingteacher']);
        $this->assertTrue($this->call('delete_report', ['id' => $saved['id']])['deleted']);
        $this->assertSame([], $this->call('list_reports', ['contextid' => $this->context->id])['reports']);
    }

    /**
     * What each role may not do.
     *
     * @return array
     */
    public static function refused(): array {
        return [
            ['student', 'list_reports', []],
            ['student', 'list_fields', ['rowtype' => 'user']],
            ['student', 'get_overview', []],
            ['student', 'get_report_data', ['reportid' => 0, 'preset' => 'completion']],
            ['teacher', 'preview_report', ['definition' => '']],
            ['teacher', 'save_report', ['id' => 0, 'name' => 'x', 'description' => '', 'shared' => false, 'definition' => '']],
            ['teacher', 'request_packet', []],
        ];
    }

    /**
     * Every service checks its right in the place.
     *
     * @dataProvider refused
     * @param string $role
     * @param string $name
     * @param array $args
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('refused')]
    public function test_refused(string $role, string $name, array $args): void {
        $this->setUser($this->people[$role]);
        if (isset($args['definition'])) {
            $args['definition'] = $this->definition();
        }
        $this->expectException(\required_capability_exception::class);
        $this->call($name, ['contextid' => $this->context->id] + $args);
    }

    /**
     * A right in one course opens nothing for the whole site.
     */
    public function test_other_place(): void {
        $this->setUser($this->people['editingteacher']);
        $this->expectException(\required_capability_exception::class);
        $this->call('list_reports', ['contextid' => 0]);
    }

    /**
     * A definition with a wrong condition or a foreign cohort is not saved.
     */
    public function test_wrong_definition(): void {
        global $DB;
        $this->setUser($this->people['editingteacher']);
        $cohort = $this->getDataGenerator()->create_cohort();
        $wrong = [
            $this->definition(['filters' => [['key' => 'e_timecreated', 'op' => 'before', 'value' => 'x']]]),
            $this->definition(['filters' => [['key' => 'e_timecreated', 'op' => 'contains', 'value' => 'x']]]),
            $this->definition(['columns' => [['key' => 'nothing']]]),
            $this->definition(['cohortid' => $cohort->id]),
            '[', '"x"', '',
        ];
        foreach ($wrong as $definition) {
            foreach (
                ['preview_report' => [], 'save_report' => ['id' => 0, 'name' => 'x', 'description' => '',
                    'shared' => true]] as $name => $args
            ) {
                if ($name === 'preview_report' && str_contains($definition, 'nothing')) {
                    continue;
                }
                try {
                    $this->call($name, ['contextid' => $this->context->id] + $args + ['definition' => $definition]);
                    $this->fail("$name has accepted $definition");
                } catch (\moodle_exception $e) {
                    $this->assertSame(0, $DB->count_records('report_complianceplus_defs'));
                }
            }
        }
    }

    /**
     * Files of other people look as if they did not exist.
     */
    public function test_packet(): void {
        global $DB;
        $this->setUser($this->people['editingteacher']);
        $packet = $this->call('request_packet', ['contextid' => $this->context->id, 'title' => 'x']);
        $this->assertSame('waiting', $packet['status']);
        $this->redirectMessages();
        ob_start();
        $this->runAdhocTasks(\report_complianceplus\task\generate_audit_packet_task::class);
        ob_end_clean();
        $this->setUser($this->people['editingteacher']);
        $file = $this->call('get_packet', ['id' => $packet['id']]);
        $this->assertSame(['ready', 1], [$file['status'], $file['rows']]);
        $this->assertStringContainsString('/webservice/pluginfile.php/', $file['url']);
        $this->assertSame(64, strlen($file['checksum']));
        $this->setAdminUser();
        $this->expectException(\dml_missing_record_exception::class);
        $this->call('get_packet', ['id' => $packet['id']]);
    }

    /**
     * Private reports of others, reports of another course and cohorts one does not know stay closed, whatever id is sent.
     */
    public function test_foreign_ids(): void {
        $plugin = $this->getDataGenerator()->get_plugin_generator('report_complianceplus');
        $other = $this->getDataGenerator()->create_course();
        $private = $plugin->create_report(['contextid' => $this->context->id, 'ownerid' => $this->people['editingteacher']->id]);
        $elsewhere = $plugin->create_report(['contextid' => \context_course::instance($other->id)->id, 'is_public' => 1]);
        $cohort = $this->getDataGenerator()->create_cohort();
        $second = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $save = ['contextid' => $this->context->id, 'name' => 'Mine now', 'description' => '', 'shared' => true,
            'definition' => $this->definition()];
        $this->setUser($second);
        $this->assertSame([], $this->call('list_reports', ['contextid' => $this->context->id])['reports']);
        $calls = [
            ['get_report_data', ['contextid' => $this->context->id, 'reportid' => $private->id]],
            ['get_report_data', ['contextid' => $this->context->id, 'reportid' => $elsewhere->id]],
            ['save_report', ['id' => $private->id] + $save],
            ['save_report', ['id' => $elsewhere->id] + $save],
            ['delete_report', ['id' => $private->id]],
            ['delete_report', ['id' => $elsewhere->id]],
            ['preview_report', ['contextid' => $this->context->id, 'definition' => $this->definition(['cohortid' => $cohort->id])]],
            ['request_packet', ['contextid' => $this->context->id, 'cohortid' => $cohort->id]],
        ];
        foreach ($calls as [$name, $args]) {
            try {
                $this->call($name, $args);
                $this->fail("$name " . json_encode($args));
            } catch (\moodle_exception $e) {
                $codes = ['error_noreport', 'error_cohort', 'requireloginerror', 'nopermissions'];
                $this->assertContains($e->errorcode, $codes, $name);
            }
        }
        global $DB;
        $this->assertEquals([$private, $elsewhere], array_values($DB->get_records('report_complianceplus_defs', null, 'id')));
    }

    /**
     * What people type arrives as they have typed it. Moodle's cleaning of texts would cut everything after "<".
     */
    public function test_typed_texts(): void {
        global $DB;
        $this->setUser($this->people['editingteacher']);
        $name = 'Risk p<0.05 & <b>late</b>';
        $saved = $this->call('save_report', ['contextid' => $this->context->id, 'id' => 0, 'name' => " $name\x07\n",
            'description' => "Only n<10,\nno others", 'shared' => false, 'definition' => $this->definition()]);
        $record = $DB->get_record('report_complianceplus_defs', ['id' => $saved['id']]);
        $this->assertSame([$name, 'Only n<10, no others'], [$record->name, $record->description]);
        $this->assertSame($name, $this->call('list_reports', ['contextid' => $this->context->id])['reports'][0]['name']);
        $packet = $this->call('request_packet', ['contextid' => $this->context->id, 'title' => $name]);
        $params = json_decode($DB->get_field('report_complianceplus_packets', 'params_json', ['id' => $packet['id']]));
        $this->assertSame($name, $params->title);

        $long = str_repeat('é', 300);
        $saved = $this->call('save_report', ['contextid' => $this->context->id, 'id' => $saved['id'], 'name' => $long,
            'description' => '', 'shared' => false, 'definition' => $this->definition()]);
        $this->assertSame(str_repeat('é', 255), $DB->get_field('report_complianceplus_defs', 'name', ['id' => $saved['id']]));
        $this->expectExceptionMessage(get_string('error_noname', 'report_complianceplus'));
        $this->call('save_report', ['contextid' => $this->context->id, 'id' => 0, 'name' => " \n ", 'description' => '',
            'shared' => false, 'definition' => $this->definition()]);
    }
}
