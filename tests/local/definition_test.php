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

#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\definition::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\formatter::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\exporter::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\clock_rule::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\report_store::class)]
/**
 * Definitions, values and files.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_complianceplus\local\definition
 * @covers     \report_complianceplus\local\formatter
 * @covers     \report_complianceplus\local\exporter
 * @covers     \report_complianceplus\local\clock_rule
 * @covers     \report_complianceplus\local\report_store
 */
final class definition_test extends \advanced_testcase {
    /**
     * What a definition refuses.
     *
     * @return array
     */
    public static function wrong(): array {
        $column = ['columns' => [['key' => 'u_fullname']]];
        return [
            'kind of row' => [['rowtype' => 'secret'] + $column],
            'no columns' => [['rowtype' => 'user', 'columns' => []]],
            'too many columns' => [['rowtype' => 'user', 'columns' => array_fill(0, 41, ['key' => 'u_email'])]],
            'key' => [['rowtype' => 'user', 'columns' => [['key' => 'u.password']]]],
            'key is a list' => [['rowtype' => 'user', 'columns' => [['key' => ['u_email']]]]],
            'operator' => [['rowtype' => 'user', 'filters' => [['key' => 'u_email', 'op' => '= 1 OR', 'value' => '']]] + $column],
            'columns are text' => [['rowtype' => 'user', 'columns' => 'u_email']],
        ];
    }

    /**
     * Definitions from outside are checked.
     *
     * @dataProvider wrong
     * @param array $raw
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('wrong')]
    public function test_wrong(array $raw): void {
        $this->expectException(\moodle_exception::class);
        definition::clean($raw);
    }

    /**
     * Nothing gets lost between the browser and the database.
     */
    public function test_round_trip(): void {
        $raw = ['rowtype' => 'enrolment', 'columns' => [['key' => 'u_fullname', 'label' => 'Ä <b>"']], 'filters' => [
            ['key' => 'e_status', 'op' => 'any', 'value' => ['active']]], 'sort' => [['key' => 'u_fullname', 'dir' => 'desc']],
            'match' => 'any', 'learnersonly' => false, 'cohortid' => 3];
        $definition = definition::clean($raw);
        $this->assertSame($raw, array_merge($raw, $definition->export()));
        $this->assertEquals($definition, definition::from_record((object) $definition->to_columns()));
        $this->assertSame([['key' => 'c_fullname', 'dir' => 'asc']], $definition->sorted('c_fullname', 'x')->sort);
    }

    /**
     * Formulas are switched off in spreadsheets, numbers stay numbers.
     */
    public function test_spreadsheet(): void {
        foreach (['=1+1', '+1+1', '-1+1', '@SUM(A1)', "\t=1", ' =1'] as $text) {
            $this->assertSame("'" . $text, formatter::spreadsheet($text));
        }
        foreach (['-5', 'Ann', '3:20', ''] as $text) {
            $this->assertSame($text, formatter::spreadsheet($text));
        }
        $html = formatter::row_callback('html');
        $this->assertSame(['&lt;b&gt;'], $html(['<b>'], true));
        $this->assertSame('100:05', formatter::duration(100 * HOURSECS + 5 * MINSECS + 59));
    }

    /**
     * Times of schedules.
     */
    public function test_clock(): void {
        $this->setTimezone('Europe/Berlin');
        $after = strtotime('2026-03-06 12:00');
        $next = fn($rule) => ($time = clock_rule::next($rule, $after)) ? date('Y-m-d H:i', $time) : null;
        $this->assertSame('2026-03-07 06:00', $next(clock_rule::expression('daily', '')));
        $this->assertSame('2026-03-09 06:00', $next(clock_rule::expression('weekly', '')));
        $this->assertSame('2026-04-01 06:00', $next(clock_rule::expression('monthly', '')));
        $this->assertSame('2026-03-06 13:00', $next(clock_rule::expression('hourly', '')));
        $this->assertSame('2026-03-06 12:05', $next('*/5 * * * *'));
        foreach (['', '* * * *', '61 * * * *', 'R * * * *', '* * * * 9', '0 6 * * *; rm'] as $wrong) {
            $this->assertNull($next($wrong), $wrong);
        }
    }

    /**
     * Private reports belong to one person; shared ones can be opened by everybody with access, and changed by few.
     */
    public function test_report_rights(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $lead = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($lead);
        $record = report_store::save(null, $context, ' Mine ', '', false, presets::definition('completion'));
        $this->assertSame('Mine', $record->name);
        $this->assertTrue(report_store::can_view($record, $context, (int) $lead->id));
        $this->assertFalse(report_store::can_view($record, $context, (int) $teacher->id));
        $record = report_store::save($record, $context, 'Ours', '', true, presets::definition('completion'));
        $this->assertTrue(report_store::can_view($record, $context, (int) $teacher->id));
        $this->assertFalse(report_store::can_view($record, $context, (int) $student->id));
        $this->assertFalse(report_store::can_edit($record, (int) $teacher->id));
        $this->assertTrue(report_store::can_edit($record, (int) get_admin()->id));
        $elsewhere = \context_course::instance($this->getDataGenerator()->create_course()->id);
        $this->assertFalse(report_store::can_view($record, $elsewhere, (int) get_admin()->id));

        $this->setUser($teacher);
        try {
            report_store::save($record, $context, 'Stolen', '', true, presets::definition('completion'));
            $this->fail('A teacher has changed the report of somebody else.');
        } catch (\required_capability_exception $e) {
            $this->assertSame('Ours', $DB->get_field('report_complianceplus_defs', 'name', ['id' => $record->id]));
        }
        $this->expectException(\required_capability_exception::class);
        report_store::delete($record);
    }

    /**
     * Files in the formats that the plugin offers.
     */
    public function test_files(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['fullname' => 'A & B <3']);
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $DB->update_record('user', ['id' => $user->id, 'firstname' => '=HYPERLINK("x")', 'lastname' => '<b>Ann</b> p<0.05']);
        $this->setAdminUser();
        $definition = definition::clean(['rowtype' => 'enrolment', 'columns' => [
            ['key' => 'u_firstname', 'label' => '=1+1'], ['key' => 'u_lastname', 'label' => '<img src=x onerror=alert(1)>'],
            ['key' => 'c_fullname'], ['key' => 'e_timecreated'],
        ]]);
        $query = new query($definition, new access((int) get_admin()->id, \context_system::instance()));
        $this->assertNotEmpty(exporter::formats());
        foreach (array_keys(exporter::formats()) as $format) {
            [$path, $rows] = exporter::write($query, 'a/b & c', $format);
            $this->assertSame(1, $rows);
            $this->assertGreaterThan(20, filesize($path), $format);
            if ($format === 'csv') {
                $text = file_get_contents($path);
                $this->assertStringContainsString("'=HYPERLINK", $text);
                $this->assertStringContainsString("'=1+1", $text);
                $this->assertStringContainsString('A & B <3', $text);
                $this->assertStringContainsString('<b>Ann</b> p<0.05', $text);
            } else if ($format === 'html') {
                $this->assertStringNotContainsString('<b>Ann</b>', file_get_contents($path));
                $this->assertStringNotContainsString('<img', file_get_contents($path));
            }
        }
    }
}
