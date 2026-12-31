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

namespace report_complianceplus;

#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\support::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\validity::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\scope_store::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\hook\collect_fields::class)]
/**
 * Texts, capabilities, settings and links of the plugin.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_complianceplus\local\support
 * @covers     \report_complianceplus\local\validity
 * @covers     \report_complianceplus\local\scope_store
 * @covers     \report_complianceplus\hook\collect_fields
 */
final class plugin_test extends \advanced_testcase {
    /**
     * Every kind of thing with a name has its text.
     */
    public function test_texts(): void {
        $texts = get_string_manager();
        $keys = [];
        foreach (local\presets::KEYS as $key) {
            array_push($keys, "preset_$key", "preset_{$key}_desc");
        }
        foreach (local\definition::ROWTYPES as $key) {
            array_push($keys, "rowtype_$key", "rowtype_{$key}_desc");
            foreach (local\field_registry::fields($key) as $field) {
                $this->assertStringNotContainsString('[[', $field->label . implode($field->options));
                $keys[] = "group_$field->group";
                foreach ($field->operators() as $op) {
                    $keys[] = "op_$op";
                }
            }
        }
        foreach (local\alert\rule::KINDS as $key) {
            $keys[] = "rule_$key";
        }
        foreach (array_keys(local\clock_rule::FREQUENCIES) as $key) {
            $keys[] = "frequency_$key";
        }
        foreach (local\audit_log::TYPES as $key) {
            $keys[] = "type_$key";
        }
        foreach (array_keys(local\support::links()) as $key) {
            array_push($keys, "notice_link_$key", "support_$key");
        }
        foreach (['waiting', 'running', 'ready', 'failed', 'expired'] as $key) {
            $keys[] = "filestatus_$key";
        }
        foreach (array_unique($keys) as $key) {
            $this->assertTrue($texts->string_exists($key, 'report_complianceplus'), $key);
        }
    }

    /**
     * Links lead to the forms of the project and tell nothing about the site but versions.
     */
    public function test_support(): void {
        global $CFG;
        $this->resetAfterTest();
        $links = local\support::links();
        $this->assertStringContainsString('template=feature_request.yml', $links['feature']);
        $this->assertStringContainsString('template=custom_integration.yml', $links['integration']);
        $this->assertStringNotContainsString($CFG->wwwroot, implode($links));
        set_config('supportnotices', 1, 'report_complianceplus');
        $this->assertStringContainsString('Salesforce', local\support::notice('alerts', 'integration'));
        set_config('supportnotices', 0, 'report_complianceplus');
        $this->assertSame('', local\support::notice('alerts', 'integration'));
    }

    /**
     * Periods can be set only for courses in which the person holds the right.
     */
    public function test_validity(): void {
        global $DB;
        $this->resetAfterTest();
        $own = $this->getDataGenerator()->create_course(['fullname' => 'Own 100%']);
        $other = $this->getDataGenerator()->create_course();
        $manager = $this->getDataGenerator()->create_and_enrol($own, 'manager');
        $this->setUser($manager);
        $system = \context_system::instance();
        [$courses, $total] = local\validity::courses($system, '100%', 0);
        $this->assertSame([1, 'Own 100%'], [$total, $courses[0]['name']]);
        $this->assertSame(0, local\validity::courses($system, '200%', 0)[1]);
        $sink = $this->redirectEvents();
        $this->assertSame(1, local\validity::save_page([$own->id => '365', $other->id => '365'], $system));
        $this->assertSame([(string) $own->id], $DB->get_fieldset_select('report_complianceplus_validity', 'courseid', ''));
        $this->assertSame(['old' => null, 'new' => 365], $sink->get_events()[0]->other);
        $this->assertSame(0, local\validity::save_page([$own->id => '365'], $system));
        $this->assertSame(1, local\validity::save_page([$own->id => ''], $system));
        $this->assertSame(0, $DB->count_records('report_complianceplus_validity'));
        $this->expectException(\moodle_exception::class);
        local\validity::save_page([$own->id => '-1'], $system);
    }

    /**
     * Only people with the right for the whole site assign cohorts.
     */
    public function test_scopes(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user();
        $cohort = $this->getDataGenerator()->create_cohort(['name' => 'Clinic A & B']);
        $sink = $this->redirectEvents();
        local\scope_store::set((int) $user->id, (int) $cohort->id, true);
        local\scope_store::set((int) $user->id, (int) $cohort->id, true);
        $this->assertCount(1, $sink->get_events());
        $this->assertSame([1, ['Clinic A & B']], [local\scope_store::count(),
            array_values(local\scope_store::people(0, 10)[0]['cohorts'])]);
        $this->assertSame([(int) $cohort->id => 'Clinic A & B'], local\access::cohorts((int) $user->id));
        local\scope_store::set((int) $user->id, (int) $cohort->id, false);
        $this->assertSame(0, local\scope_store::count());
        $this->setUser($user);
        $this->expectException(\required_capability_exception::class);
        local\scope_store::set((int) $user->id, (int) $cohort->id, true);
    }

    /**
     * Another plugin can add a field, but not replace one that protects data.
     */
    public function test_hook(): void {
        $this->resetAfterTest();
        $field = fn(string $key) => new local\field($key, 'user', 'Extra', local\field::NUMBER, fn() => 'u.id + 1');
        $this->redirectHook(hook\collect_fields::class, fn(hook\collect_fields $hook) => $hook->add_field($field('extra_number')));
        $user = $this->getDataGenerator()->create_user();
        $query = new local\query(
            local\definition::clean(['rowtype' => 'user', 'learnersonly' => false,
            'columns' => [['key' => 'extra_number']],
            'filters' => [['key' => 'u_username', 'op' => 'is', 'value' => $user->username]]]),
            new local\access((int) get_admin()->id, \context_system::instance())
        );
        $this->assertEquals($user->id + 1, iterator_to_array($query->rows(), false)[0]->f0);
        $this->expectException(\coding_exception::class);
        (new hook\collect_fields('user', local\field_registry::fields('user')))->add_field($field('u_email'));
    }
}
