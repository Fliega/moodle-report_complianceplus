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

#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\packet\builder::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\packet\document::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\signer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\file_store::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\audit_log::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\task\generate_audit_packet_task::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\task\cleanup_task::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\event\packet_exported::class)]
/**
 * Audit packets, exports in the background and the check of files.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_complianceplus\local\packet\builder
 * @covers     \report_complianceplus\local\packet\document
 * @covers     \report_complianceplus\local\signer
 * @covers     \report_complianceplus\local\file_store
 * @covers     \report_complianceplus\local\audit_log
 * @covers     \report_complianceplus\task\generate_audit_packet_task
 * @covers     \report_complianceplus\task\cleanup_task
 * @covers     \report_complianceplus\event\packet_exported
 */
final class packet_test extends \advanced_testcase {
    /** @var \stdClass Course of the packet. */
    private \stdClass $course;

    /**
     * A course with 3 learners; two have completed it.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['fullname' => 'Hygiene & Safety', 'enablecompletion' => 1]);
        $assign = $generator->create_module('assign', ['course' => $this->course->id, 'name' => 'Case p<0.05']);
        $plugin = $generator->get_plugin_generator('report_complianceplus');
        foreach ([['<b>Ann</b>', 10], ['Bén', 200], ['Cleo', null]] as [$name, $ago]) {
            $user = $generator->create_and_enrol($this->course, 'student', ['lastname' => 'Test']);
            // Directly, since Moodle cleans the name on most ways, but not in imports from other systems.
            $DB->set_field('user', 'firstname', $name, ['id' => $user->id]);
            if ($ago) {
                $plugin->create_completion(['userid' => $user->id, 'courseid' => $this->course->id, 'daysago' => $ago]);
            }
        }
        $time = time() - 4 * DAYSECS;
        $DB->insert_record('assign_submission', ['assignment' => $assign->id, 'userid' => $user->id, 'timecreated' => $time,
            'timemodified' => $time, 'status' => 'submitted', 'latest' => 1, 'attemptnumber' => 0, 'groupid' => 0]);
        $DB->insert_record('assign_grades', ['assignment' => $assign->id, 'userid' => $user->id, 'attemptnumber' => 0,
            'grade' => 70,
            'grader' => get_admin()->id, 'timecreated' => $time, 'timemodified' => $time + DAYSECS]);
    }

    /**
     * Orders a packet as the administrator and runs the task.
     *
     * @param array $params
     * @return array Row of the packet and path of the file
     */
    private function make(array $params = []): array {
        global $DB;
        $this->setAdminUser();
        $context = \context_course::instance($this->course->id);
        $record = file_store::request('packet', $context, packet\builder::clean($params + ['activities' => 1]));
        $this->redirectMessages();
        ob_start();
        $this->runAdhocTasks(\report_complianceplus\task\generate_audit_packet_task::class);
        $output = ob_get_clean();
        $this->setAdminUser();
        $record = $DB->get_record('report_complianceplus_packets', ['id' => $record->id]);
        $this->assertSame('ready', $record->status, $record->error . $output);
        $file = get_file_storage()->get_file($context->id, 'report_complianceplus', 'files', $record->id, '/', $record->filename);
        $path = make_request_directory() . '/packet.zip';
        $file->copy_content_to($path);
        return [$record, $path];
    }

    /**
     * Files of a packet by name.
     *
     * @param string $path
     * @return string[]
     */
    private function files(string $path): array {
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path));
        $files = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $files[$zip->getNameIndex($index)] = $zip->getFromIndex($index);
        }
        $zip->close();
        return $files;
    }

    /**
     * A packet holds everything the specification names, and its trail.
     */
    public function test_content(): void {
        global $DB;
        $events = $this->redirectEvents();
        [$record, $path] = $this->make(['title' => 'Board <1>']);
        $files = $this->files($path);
        $this->assertSame(
            ['activities.csv', 'credentials.csv', 'grading.csv', 'learners.csv', 'manifest.json', 'packet-01.pdf'],
            $this->sorted($files)
        );
        $this->assertStringStartsWith('%PDF', $files['packet-01.pdf']);
        $this->assertSame(3, (int) $record->row_count);
        $this->assertSame(4, substr_count($files['learners.csv'], "\n"));
        $this->assertStringContainsString('Hygiene & Safety', $files['learners.csv']);
        $this->assertStringContainsString('Bén', $files['learners.csv']);
        $this->assertStringContainsString('Case p<0.05', $files['activities.csv']);
        $this->assertStringContainsString('Hygiene & Safety', $files['grading.csv']);
        $this->assertStringContainsString(',1,1,1,1,0,', $files['grading.csv']);
        $manifest = json_decode($files['manifest.json'], true);
        $this->assertSame($record->reference, $manifest['reference']);
        $this->assertSame(hash('sha256', $files['learners.csv']), $manifest['files'][0]['sha256']);

        $exported = array_filter($events->get_events(), fn($event) =>
            $event instanceof \report_complianceplus\event\packet_exported);
        $this->assertCount(1, $exported);
        $this->assertSame(
            ['packetid' => (int) $record->id, 'type' => 'packet', 'rows' => 3, 'format' => 'zip'],
            reset($exported)->other
        );
        $this->assertTrue($DB->record_exists('report_complianceplus_logs', ['packetid' => $record->id, 'status' => 'ready',
            'checksum' => hash_file('sha256', $path)]));
    }

    /**
     * Names in a fixed order.
     *
     * @param array $files
     * @return string[]
     */
    private function sorted(array $files): array {
        $names = array_keys($files);
        sort($names);
        return $names;
    }

    /**
     * Period and completed courses narrow a packet. Both days belong to the period.
     */
    public function test_period(): void {
        [$record] = $this->make(['onlycompleted' => 1]);
        $this->assertSame(2, (int) $record->row_count);
        $day = userdate(time() - 10 * DAYSECS, '%Y-%m-%d', 99, false, false);
        [$record] = $this->make(['from' => $day, 'to' => $day]);
        $this->assertSame(1, (int) $record->row_count);
        [$record] = $this->make(['to' => '2001-01-01']);
        $this->assertSame(0, (int) $record->row_count);
        foreach ([['from' => '2026-02-30'], ['from' => '2026-02-02', 'to' => '2026-02-01'], ['cohortid' => 99999]] as $wrong) {
            try {
                packet\builder::clean($wrong);
                $this->fail(json_encode($wrong));
            } catch (\moodle_exception $e) {
                $this->assertInstanceOf(\moodle_exception::class, $e);
            }
        }
    }

    /**
     * An unchanged packet is recognised, every change to it as well, and other files are not.
     */
    public function test_verify(): void {
        global $DB;
        [$record, $path] = $this->make();
        $this->assertSame('match', signer::check($path)['result']);
        $single = make_request_directory() . '/learners.csv';
        file_put_contents($single, $this->files($path)['learners.csv']);
        $check = signer::check($single);
        $this->assertSame(['match', $record->id], [$check['result'], $check['packet']->id]);
        file_put_contents($single, 'x', FILE_APPEND);
        $this->assertSame('unknown', signer::check($single)['result']);

        $change = function (\Closure $edit) use ($path): array {
            $copy = make_request_directory() . '/copy.zip';
            copy($path, $copy);
            $zip = new \ZipArchive();
            $zip->open($copy);
            $edit($zip);
            $zip->close();
            return signer::check($copy);
        };
        $manifest = json_decode($this->files($path)['manifest.json'], true);
        $forged = ['rows' => 99] + $manifest;
        $this->assertSame('changed', $change(fn($zip) => $zip->addFromString('learners.csv', 'forged'))['result']);
        $this->assertSame('changed', $change(fn($zip) => $zip->addFromString('manifest.json', json_encode($forged)))['result']);
        $this->assertSame('changed', $change(fn($zip) => $zip->addFromString('extra.txt', 'x'))['result']);
        $this->assertSame('changed', $change(fn($zip) => $zip->deleteName('grading.csv'))['result']);
        $this->assertSame('unknown', $change(fn($zip) => $zip->deleteName('manifest.json'))['result']);
        // Zipped again: another file, the same content. The signature still holds, also when the row of the packet is gone.
        $again = $change(fn($zip) => $zip->setArchiveComment('again'));
        $this->assertSame('match', $again['result']);
        $DB->delete_records('report_complianceplus_packets');
        $this->assertSame('match', signer::check($path)['result']);
    }

    /**
     * Somebody who has lost the right since the request gets nothing.
     */
    public function test_rights_lost(): void {
        global $DB;
        $lead = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $context = \context_course::instance($this->course->id);
        $this->setUser($lead);
        $record = file_store::request('packet', $context, packet\builder::clean([]));
        role_unassign_all(['userid' => $lead->id]);
        $this->redirectMessages();
        $this->runAdhocTasks(\report_complianceplus\task\generate_audit_packet_task::class);
        $record = $DB->get_record('report_complianceplus_packets', ['id' => $record->id]);
        $this->assertSame('failed', $record->status);
        $this->assertFalse(file_store::can_download($record, (int) $lead->id));
    }

    /**
     * Files belong to one person, end with the right to export, and are deleted after some days.
     */
    public function test_download_and_expiry(): void {
        global $DB;
        [$record] = $this->make();
        $lead = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->assertTrue(file_store::can_download($record, (int) get_admin()->id));
        $this->assertFalse(file_store::can_download($record, (int) $lead->id));
        $record->userid = $lead->id;
        $this->assertTrue(file_store::can_download($record, (int) $lead->id));
        role_unassign_all(['userid' => $lead->id]);
        $this->assertFalse(file_store::can_download($record, (int) $lead->id));

        $this->mock_clock_with_frozen(time() + 31 * DAYSECS);
        (new \report_complianceplus\task\cleanup_task())->execute();
        $this->assertSame('expired', $DB->get_field('report_complianceplus_packets', 'status', ['id' => $record->id]));
        $this->assertTrue(get_file_storage()->is_area_empty($record->contextid, 'report_complianceplus', 'files', $record->id));
        $this->assertTrue($DB->record_exists('report_complianceplus_logs', ['packetid' => $record->id]));
        set_config('logdays', 10, 'report_complianceplus');
        (new \report_complianceplus\task\cleanup_task())->execute();
        $this->assertFalse($DB->record_exists('report_complianceplus_logs', ['packetid' => $record->id]));
        // The packet itself stays known, so that it can still be checked.
        $this->assertTrue($DB->record_exists('report_complianceplus_packets', ['id' => $record->id]));
    }

    /**
     * Nobody can fill the queue, and students cannot order anything.
     */
    public function test_queue(): void {
        $this->setAdminUser();
        $context = \context_course::instance($this->course->id);
        for ($index = 0; $index < file_store::MAXWAITING; $index++) {
            file_store::request('packet', $context, []);
        }
        try {
            file_store::request('packet', $context, []);
            $this->fail('The queue has no limit.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_waiting', $e->errorcode);
        }
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $this->expectException(\required_capability_exception::class);
        file_store::request('packet', $context, []);
    }

    /**
     * A large export is made with the report as it was ordered.
     */
    public function test_export(): void {
        global $DB;
        $this->setAdminUser();
        $context = \context_course::instance($this->course->id);
        $record = file_store::request('export', $context, ['name' => 'Big', 'format' => 'csv',
            'definition' => presets::definition('completion')->sorted('u_fullname', 'desc')->export()]);
        $messages = $this->redirectMessages();
        $this->runAdhocTasks(\report_complianceplus\task\generate_audit_packet_task::class);
        $record = $DB->get_record('report_complianceplus_packets', ['id' => $record->id]);
        $this->assertSame(['ready', '3'], [$record->status, (string) $record->row_count]);
        $this->assertCount(1, $messages->get_messages());
        $this->assertStringContainsString($record->reference, $messages->get_messages()[0]->subject);
        [$entries, $total] = audit_log::page(\context_system::instance(), 'export', 0);
        $this->assertSame([1, 'Ready'], [$total, $entries[0]['status']]);
        $this->assertSame(0, audit_log::page(
            \context_coursecat::instance($this->getDataGenerator()->create_category()->id),
            '',
            0
        )[1]);
        $this->assertSame(1, audit_log::page($context, '', 0)[1]);
    }
}
