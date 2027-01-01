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

#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\query::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\access::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\field_registry::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\filter::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\credentials::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\presets::class)]
/**
 * Rows, fields and above all: who sees whom.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_complianceplus\local\query
 * @covers     \report_complianceplus\local\access
 * @covers     \report_complianceplus\local\field_registry
 * @covers     \report_complianceplus\local\filter
 * @covers     \report_complianceplus\local\credentials
 * @covers     \report_complianceplus\local\presets
 */
final class query_test extends \advanced_testcase {
    /** @var array People and courses. */
    private array $world;

    /**
     * Two courses. In the first one two groups are separate, one learner is in none, one is suspended and one has left.
     */
    protected function setUp(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['fullname' => 'A & B', 'enablecompletion' => 1, 'groupmode' => SEPARATEGROUPS]);
        $other = $generator->create_course(['fullname' => 'Other', 'enablecompletion' => 1]);
        $people = [];
        foreach (['ann', 'ben', 'cleo', 'dan', 'eve', 'zoe'] as $name) {
            $people[$name] = $generator->create_user(['firstname' => ucfirst($name), 'lastname' => 'Test', 'username' => $name,
                'email' => "$name@example.com"]);
        }
        foreach (['ann', 'ben', 'cleo'] as $name) {
            $generator->enrol_user($people[$name]->id, $course->id, 'student');
        }
        $generator->enrol_user($people['dan']->id, $course->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $generator->enrol_user($people['eve']->id, $course->id, 'student', 'manual', 0, time() - DAYSECS);
        $generator->enrol_user($people['zoe']->id, $other->id, 'student');
        $red = $generator->create_group(['courseid' => $course->id]);
        $blue = $generator->create_group(['courseid' => $course->id]);
        groups_add_member($red, $people['ann']);
        groups_add_member($blue, $people['ben']);
        foreach (['teacher' => $red, 'lonely' => null] as $name => $group) {
            $people[$name] = $generator->create_and_enrol($course, 'teacher', ['username' => $name]);
            if ($group) {
                groups_add_member($group, $people[$name]);
            }
        }
        $people['lead'] = $generator->create_and_enrol($course, 'editingteacher', ['username' => 'lead']);
        // A client manager opens reports on the whole site, but sees only members of the assigned cohort.
        $role = $generator->create_role();
        assign_capability(access::VIEW, CAP_ALLOW, $role, \context_system::instance());
        $people['client'] = $generator->create_user(['username' => 'client']);
        role_assign($role, $people['client']->id, \context_system::instance());
        $cohort = $generator->create_cohort(['name' => 'Clinic']);
        cohort_add_member($cohort->id, $people['ben']->id);
        cohort_add_member($cohort->id, $people['zoe']->id);
        $generator->get_plugin_generator('report_complianceplus')->create_scope(['userid' => $people['client']->id,
            'cohortid' => $cohort->id]);
        $this->world = ['course' => $course, 'other' => $other, 'cohort' => $cohort] + $people;
        accesslib_clear_all_caches_for_unit_testing();
    }

    /**
     * First column of a report.
     *
     * @param string $user
     * @param array $definition
     * @param \context|null $context
     * @return string[]
     */
    private function see(string $user, array $definition = [], ?\context $context = null): array {
        $definition += ['rowtype' => 'enrolment', 'columns' => [['key' => 'u_firstname']], 'sort' => [['key' => 'u_firstname']]];
        $id = $user === 'admin' ? get_admin()->id : $this->world[$user]->id;
        $query = new query(definition::clean($definition), new access((int) $id, $context ?? \context_system::instance()));
        $values = [];
        foreach ($query->rows() as $row) {
            $values[] = $row->f0;
        }
        $this->assertSame(count($values), $query->count());
        return $values;
    }

    /**
     * Each person sees the learners that Moodle shows to this person elsewhere, and nobody else.
     */
    public function test_who_sees_whom(): void {
        $this->assertSame(['Ann', 'Ben', 'Cleo', 'Dan', 'Eve', 'Zoe'], $this->see('admin'));
        $this->assertSame(['Ann', 'Ben', 'Cleo', 'Dan', 'Eve'], $this->see('lead'));
        $this->assertSame(['Ann'], $this->see('teacher'));
        $this->assertSame([], $this->see('lonely'));
        $this->assertSame(['Ben', 'Zoe'], $this->see('client'));
        $this->assertSame([], $this->see('ann'));
        foreach (['user', 'activity', 'grade', 'credential'] as $rowtype) {
            $this->assertSame([], $this->see('ann', ['rowtype' => $rowtype]), $rowtype);
        }
        $user = ['rowtype' => 'user'];
        $this->assertSame(['Ann', 'Ben', 'Cleo', 'Dan', 'Eve', 'Zoe'], $this->see('admin', $user));
        $this->assertSame(['Ann'], $this->see('teacher', $user));
        $this->assertSame([], $this->see('lonely', $user));
        $this->assertSame(['Ben', 'Zoe'], $this->see('client', $user));
    }

    /**
     * Without assigned cohorts and without the right to see all learners nobody is shown.
     */
    public function test_nothing_assigned(): void {
        global $DB;
        $DB->delete_records('report_complianceplus_scopes');
        $this->assertSame([], $this->see('client'));
        $this->assertSame([], $this->see('client', ['rowtype' => 'user']));
    }

    /**
     * The place limits the courses, and a role that is taken away in one course works there only.
     */
    public function test_place_and_override(): void {
        $course = \context_course::instance($this->world['course']->id);
        $this->assertSame(['Ann', 'Ben', 'Cleo', 'Dan', 'Eve'], $this->see('admin', [], $course));
        $this->assertSame([], $this->see('admin', [], \context_coursecat::instance(
            $this->getDataGenerator()->create_category()->id
        )));
        $category = \context_coursecat::instance($this->world['course']->category);
        $this->assertCount(6, $this->see('admin', [], $category));

        $manager = $this->getDataGenerator()->create_user();
        $this->world['manager'] = $manager;
        $role = $this->getDataGenerator()->create_role(['archetype' => 'manager']);
        role_assign($role, $manager->id, $category);
        $this->assertCount(6, $this->see('manager'));
        assign_capability(access::VIEW, CAP_PROHIBIT, $role, $course);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertSame(['Zoe'], $this->see('manager'));
    }

    /**
     * Groups count as in the activity itself, together with its grouping.
     */
    public function test_groups_of_activities(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $this->world['course'];
        $DB->set_field('course', 'groupmode', NOGROUPS, ['id' => $course->id]);
        $generator->create_module('assign', ['course' => $course->id, 'name' => 'Open', 'groupmode' => NOGROUPS]);
        $grouping = $generator->create_grouping(['courseid' => $course->id]);
        $generator->create_module('assign', ['course' => $course->id, 'name' => 'Closed', 'groupmode' => SEPARATEGROUPS,
            'groupingid' => $grouping->id]);
        $filter = fn($name) => ['rowtype' => 'activity', 'filters' => [['key' => 'm_name', 'op' => 'is', 'value' => $name]]];
        $this->assertSame(['Ann', 'Ben', 'Cleo'], $this->see('teacher', $filter('Open')));
        // The group they share is not part of the grouping of the activity.
        $this->assertSame([], $this->see('teacher', $filter('Closed')));
        $group = $DB->get_field_sql('SELECT groupid FROM {groups_members} WHERE userid = ?', [$this->world['ann']->id]);
        $generator->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $group]);
        $this->assertSame(['Ann'], $this->see('teacher', $filter('Closed')));
    }

    /**
     * Email needs its own right, for the column as well as for a condition that would tell it.
     */
    public function test_identity_fields(): void {
        global $DB;
        $email = ['columns' => [['key' => 'u_email']]];
        $this->assertContains('ann@example.com', $this->see('lead', $email));
        $guess = ['filters' => [['key' => 'u_email', 'op' => 'starts', 'value' => 'ann@']]];
        $this->assertSame(['Ann'], $this->see('lead', $guess));
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/site:viewuseridentity', CAP_PROHIBIT, $role, \context_system::instance(), true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertSame([null], array_unique($this->see('lead', $email)));
        $this->assertSame([], $this->see('lead', $guess));
        $this->assertSame([], $this->see('lead', ['filters' => [['key' => 'u_email', 'op' => 'empty', 'value' => '']]]));
    }

    /**
     * Hidden grades stay hidden, also in the total of the course and in conditions.
     */
    public function test_hidden_grades(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $course = $this->world['course'];
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id, 'grade' => 100]);
        $item = \grade_item::fetch(['itemmodule' => 'quiz', 'iteminstance' => $quiz->id, 'courseid' => $course->id]);
        $item->update_final_grade($this->world['ann']->id, 80);
        grade_regrade_final_grades($course->id);
        $total = ['columns' => [['key' => 'g_percent']], 'filters' => [['key' => 'u_firstname', 'op' => 'is', 'value' => 'Ann']]];
        $this->assertEquals([80], $this->see('teacher', $total));
        $activity = ['rowtype' => 'activity'] + $total;
        $this->assertEquals([80], $this->see('teacher', $activity));

        $item->set_hidden(1);
        $role = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('moodle/grade:viewhidden', CAP_PROHIBIT, $role, \context_system::instance(), true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertSame([null], $this->see('teacher', $activity));
        $this->assertSame([null], $this->see('teacher', $total));
        $high = ['filters' => [['key' => 'g_percent', 'op' => 'atleast', 'value' => '50']]];
        $this->assertSame([], $this->see('teacher', $high));
        $this->assertEquals([80], $this->see('lead', $total));
        $names = array_unique($this->see('teacher', ['rowtype' => 'grade', 'columns' => [['key' => 'i_type']]]));
        $this->assertSame(['course'], array_values($names));
    }

    /**
     * The total of a course counts against the work that was marked, as in the gradebook.
     */
    public function test_total_with_missing_marks(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $course = $this->world['course'];
        foreach ([15, null] as $mark) {
            $item = new \grade_item($this->getDataGenerator()->create_grade_item([
                'courseid' => $course->id,
                'grademax' => 20,
            ]), false);
            if ($mark !== null) {
                $item->update_final_grade($this->world['ann']->id, $mark);
            }
        }
        grade_regrade_final_grades($course->id);
        $ann = [['key' => 'u_firstname', 'op' => 'is', 'value' => 'Ann']];
        foreach (['g_percent' => 75, 'g_max' => 20] as $key => $expected) {
            $this->assertEquals([$expected], $this->see('lead', ['columns' => [['key' => $key]], 'filters' => $ann]), $key);
        }
    }

    /**
     * Hidden activities need the right to see them.
     */
    public function test_hidden_activities(): void {
        global $DB;
        $this->getDataGenerator()->create_module('assign', ['course' => $this->world['course']->id, 'visible' => 0]);
        $this->assertCount(5, $this->see('lead', ['rowtype' => 'activity']));
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/course:viewhiddenactivities', CAP_PROHIBIT, $role, \context_system::instance(), true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertSame([], $this->see('lead', ['rowtype' => 'activity']));
    }

    /**
     * Two enrolments of one learner make one row, and the active one wins.
     */
    public function test_enrolled_twice(): void {
        $plugin = enrol_get_plugin('self');
        $course = $this->world['course'];
        $id = $plugin->add_instance($course, ['status' => ENROL_INSTANCE_ENABLED]);
        global $DB;
        $instance = $DB->get_record('enrol', ['id' => $id]);
        $plugin->enrol_user($instance, $this->world['ann']->id);
        $plugin->enrol_user($instance, $this->world['dan']->id);
        $status = ['columns' => [['key' => 'e_status']], 'filters' => [['key' => 'u_firstname', 'op' => 'is', 'value' => 'Dan']]];
        $this->assertSame(['active'], $this->see('lead', $status));
        $this->assertSame(['Ann', 'Ben', 'Cleo', 'Dan', 'Eve'], $this->see('lead'));
    }

    /**
     * A course that is hidden stays hidden for people who may not see hidden courses, in rows as well as in totals.
     */
    public function test_hidden_courses(): void {
        global $DB;
        $courses = ['rowtype' => 'user', 'columns' => [['key' => 't_courses']],
            'filters' => [['key' => 'u_firstname', 'op' => 'is', 'value' => 'Ben']]];
        $this->assertEquals([1], $this->see('client', $courses));
        $DB->set_field('course', 'visible', 0, ['id' => $this->world['course']->id]);
        $this->assertSame(['Zoe'], $this->see('client'));
        $this->assertEquals([0], $this->see('client', $courses));
        $this->assertSame([], $this->see('client', ['rowtype' => 'activity']));
        // Teachers of the course work in it before it opens.
        $this->assertSame(['Ann', 'Ben', 'Cleo', 'Dan', 'Eve'], $this->see('lead'));
        $this->assertSame(['Ann'], $this->see('teacher'));
        $role = $DB->get_field_sql('SELECT roleid FROM {role_assignments} WHERE userid = ?', [$this->world['client']->id]);
        assign_capability('moodle/course:viewhiddencourses', CAP_ALLOW, $role, \context_system::instance());
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertSame(['Ben', 'Zoe'], $this->see('client'));
    }

    /**
     * Course fields for the staff that edits a course are not shown to other readers.
     */
    public function test_course_fields_for_teachers(): void {
        $generator = $this->getDataGenerator();
        $category = $generator->create_custom_field_category([])->get('id');
        $keys = [];
        foreach (['all' => 2, 'staff' => 1] as $name => $visibility) {
            $field = $generator->create_custom_field(['categoryid' => $category, 'type' => 'text', 'shortname' => $name,
                'configdata' => ['visibility' => $visibility]]);
            $keys[$name] = 'custom_' . $field->get('id');
        }
        $values = ['customfield_all' => 'open', 'customfield_staff' => 'budget 7'];
        update_course((object) (['id' => $this->world['course']->id] + $values));
        foreach (['enrolment', 'credential'] as $rowtype) {
            if ($rowtype === 'credential') {
                $this->badge();
            }
            $see = fn($user, $name) => array_values(array_unique($this->see($user, ['rowtype' => $rowtype,
                'columns' => [['key' => $keys[$name]]], 'learnersonly' => false,
                'filters' => [['key' => 'u_firstname', 'op' => 'is', 'value' => 'Ann']]])));
            $this->assertSame(['open'], $see('teacher', 'all'), $rowtype);
            $this->assertSame([null], $see('teacher', 'staff'), $rowtype);
            $this->assertSame(['budget 7'], $see('lead', 'staff'), $rowtype);
        }
    }

    /**
     * Gives Ann a badge of the course.
     */
    private function badge(): void {
        global $DB;
        $id = $DB->insert_record('badge', ['name' => 'First aid', 'courseid' => $this->world['course']->id, 'type' => 2,
            'timecreated' => 1, 'timemodified' => 1, 'usercreated' => 2, 'usermodified' => 2, 'issuername' => 'x',
            'issuerurl' => 'x', 'messagesubject' => 'x', 'message' => 'x', 'status' => 1]);
        $DB->insert_record('badge_issued', ['badgeid' => $id, 'userid' => $this->world['ann']->id, 'uniquehash' => 'x',
            'dateissued' => 1000]);
    }

    /**
     * A grade that was hidden until yesterday is visible today, in the total and in the list of the gradebook.
     */
    public function test_hidden_until(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $course = $this->world['course'];
        $item = new \grade_item($this->getDataGenerator()->create_grade_item(['courseid' => $course->id, 'grademax' => 100,
            'itemname' => 'Oral exam']), false);
        $item->update_final_grade($this->world['ann']->id, 80);
        grade_regrade_final_grades($course->id);
        $role = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('moodle/grade:viewhidden', CAP_PROHIBIT, $role, \context_system::instance(), true);
        accesslib_clear_all_caches_for_unit_testing();
        $total = ['columns' => [['key' => 'g_percent']]];
        $items = ['rowtype' => 'grade', 'columns' => [['key' => 'g_percent']],
            'filters' => [['key' => 'i_type', 'op' => 'any', 'value' => ['manual']]]];
        $states = [[time() + DAYSECS, [null], []], [time() - DAYSECS, [80], [80]], [1, [null], []]];
        foreach ($states as [$until, $expected, $row]) {
            $DB->set_field('grade_items', 'hidden', $until, ['id' => $item->id]);
            $this->assertEquals($expected, $this->see('teacher', $total));
            $this->assertEquals($row, $this->see('teacher', $items));
        }
        $DB->set_field('grade_items', 'hidden', 0, ['id' => $item->id]);
        foreach ([[time() + DAYSECS, null], [time() - DAYSECS, 80]] as [$until, $expected]) {
            $DB->set_field('grade_grades', 'hidden', $until, ['itemid' => $item->id, 'userid' => $this->world['ann']->id]);
            $this->assertEquals([$expected], $this->see('teacher', $total));
            $this->assertEquals([$expected], $this->see('teacher', $items));
        }
    }

    /**
     * "After" starts with the next day of the reader, also in the night in which the clocks change.
     */
    public function test_days_and_time_zones(): void {
        global $DB;
        $this->setTimezone('Australia/Perth');
        $DB->set_field('user', 'timezone', 'Europe/Zurich', ['id' => $this->world['lead']->id]);
        $this->setUser($DB->get_record('user', ['id' => $this->world['lead']->id]));
        // The 25 October 2026 has 25 hours in Zurich.
        $zone = new \DateTimeZone('Europe/Zurich');
        $times = ['ann' => '2026-10-24 23:59:59', 'ben' => '2026-10-25 23:30:00', 'cleo' => '2026-10-26 00:00:00'];
        foreach ($times as $name => $time) {
            $enrolled = (new \DateTime($time, $zone))->getTimestamp();
            $DB->set_field('user_enrolments', 'timecreated', $enrolled, ['userid' => $this->world[$name]->id]);
        }
        $names = ['key' => 'u_firstname', 'op' => 'isnot', 'value' => 'Dan'];
        $see = fn($op, $day) => array_values(array_intersect($this->see('lead', ['filters' => [$names,
            ['key' => 'e_timecreated', 'op' => $op, 'value' => $day]]]), ['Ann', 'Ben', 'Cleo']));
        $this->assertSame(['Ann'], $see('before', '2026-10-25'));
        $this->assertSame(['Cleo'], $see('after', '2026-10-25'));
        $this->assertSame(['Ben', 'Cleo'], $see('after', '2026-10-24'));
        $this->assertSame([], $see('after', '2026-10-26'));
    }

    /**
     * Rows on several pages: nobody twice, nobody missing, also when all have the same value in the sorted column.
     */
    public function test_many_people(): void {
        $generator = $this->getDataGenerator();
        for ($index = 0; $index < 120; $index++) {
            $user = $generator->create_and_enrol($this->world['course'], 'student', ['city' => 'Bern']);
            $ids[] = (int) $user->id;
        }
        $access = new access((int) $this->world['lead']->id, \context_course::instance($this->world['course']->id));
        $definition = definition::clean(['rowtype' => 'enrolment', 'columns' => [['key' => 'u_lastname']],
            'sort' => [['key' => 'c_fullname', 'dir' => 'desc']]]);
        $query = new query($definition, $access);
        $seen = [];
        for ($page = 0; $page < 6; $page++) {
            foreach ($query->rows($page * 25, 25) as $row) {
                $seen[] = (int) $row->rowuserid;
            }
        }
        $this->assertCount(125, $seen);
        $this->assertCount(125, array_unique($seen));
        $this->assertSame([], array_diff($ids, $seen));
        $this->assertSame(125, $query->count());
    }

    /**
     * Every field can be shown, sorted and used in every condition it offers.
     *
     * @dataProvider rowtypes
     * @param string $rowtype
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('rowtypes')]
    public function test_every_field(string $rowtype): void {
        $generator = $this->getDataGenerator();
        $generator->create_custom_profile_field(['datatype' => 'text', 'shortname' => 'licence', 'name' => 'Licence']);
        $generator->create_custom_profile_field(['datatype' => 'checkbox', 'shortname' => 'first', 'name' => 'First aid']);
        $generator->create_custom_profile_field(['datatype' => 'datetime', 'shortname' => 'until', 'name' => 'Until']);
        $category = $generator->create_custom_field_category([])->get('id');
        foreach (['text', 'date', 'checkbox', 'select'] as $type) {
            $generator->create_custom_field(['categoryid' => $category, 'type' => $type, 'shortname' => "cf$type",
                'configdata' => ['options' => "One\nTwo", 'visibility' => 2]]);
        }
        $this->getDataGenerator()->create_module('assign', ['course' => $this->world['course']->id]);
        $fields = field_registry::fields($rowtype);
        $this->assertGreaterThan(15, count($fields));
        foreach (['admin', 'lead', 'client'] as $user) {
            $columns = array_map(fn($key) => ['key' => $key], array_keys($fields));
            foreach (array_chunk($columns, 40) as $chunk) {
                $this->see($user, ['rowtype' => $rowtype, 'columns' => $chunk]);
            }
        }
        foreach ($fields as $key => $field) {
            foreach ($field->operators() as $op) {
                $value = match (true) {
                    in_array($op, ['before', 'after']) => '2026-02-28',
                    in_array($op, ['any', 'none']) => $field->members ? ['1'] : [(string) array_key_first($field->options), ''],
                    default => '3',
                };
                foreach (['admin', 'lead'] as $user) {
                    $this->see($user, ['rowtype' => $rowtype, 'sort' => [['key' => $key, 'dir' => 'desc']],
                        'filters' => [['key' => $key, 'op' => $op, 'value' => $value]]]);
                }
            }
        }
    }

    /**
     * All kinds of rows.
     *
     * @return array
     */
    public static function rowtypes(): array {
        return array_combine(definition::ROWTYPES, array_map(fn($type) => [$type], definition::ROWTYPES));
    }

    /**
     * Expiry, days left and renewal windows.
     */
    public function test_recertification(): void {
        $plugin = $this->getDataGenerator()->get_plugin_generator('report_complianceplus');
        $course = $this->world['course'];
        $plugin->create_validity(['courseid' => $course->id, 'days' => 100]);
        foreach (['ann' => 101, 'ben' => 80, 'cleo' => 50, 'dan' => 20, 'eve' => 5] as $name => $ago) {
            $plugin->create_completion(['userid' => $this->world[$name]->id, 'courseid' => $course->id, 'daysago' => $ago]);
        }
        $window = ['columns' => [['key' => 'x_window']]];
        $this->assertSame(['overdue', 'window30', 'window60', 'window90', 'valid'], $this->see('lead', $window));
        $left = ['columns' => [['key' => 'x_daysleft']], 'filters' => [['key' => 'x_daysleft', 'op' => 'atmost', 'value' => '20']]];
        $this->assertCount(2, $this->see('lead', $left));
        $this->assertSame(['Ann'], $this->see('lead', ['filters' => [['key' => 'x_overdue', 'op' => 'yes', 'value' => '']]]));
        // Without an own period the course takes that of the site.
        set_config('defaultvalidity', 0, 'report_complianceplus');
        $plugin->create_completion(['userid' => $this->world['zoe']->id, 'courseid' => $this->world['other']->id, 'daysago' => 9]);
        $this->assertSame(['Zoe'], $this->see(
            'admin',
            ['filters' => [['key' => 'x_window', 'op' => 'any', 'value' => ['noexpiry']]]]
        ));
        set_config('defaultvalidity', 5, 'report_complianceplus');
        $this->assertSame(['Ann', 'Zoe'], $this->see(
            'admin',
            ['filters' => [['key' => 'x_overdue', 'op' => 'yes', 'value' => '']]]
        ));
    }

    /**
     * Badges of a course follow the course, badges of the site the assigned learners.
     */
    public function test_credentials(): void {
        global $DB;
        $badges = $this->getDataGenerator()->get_plugin_generator('core_badges');
        $expires = time() + 10 * DAYSECS;
        foreach ([[1, null, 'Site'], [2, $this->world['course']->id, 'Course']] as [$type, $courseid, $name]) {
            $badge = $badges->create_badge(['name' => $name, 'type' => $type, 'courseid' => $courseid, 'status' => 1]);
            foreach (['ann', 'ben'] as $person) {
                $DB->insert_record('badge_issued', ['badgeid' => $badge->id, 'userid' => $this->world[$person]->id,
                    'uniquehash' => "$name$person", 'dateissued' => time(), 'dateexpire' => $expires]);
            }
        }
        $names = ['rowtype' => 'credential', 'columns' => [['key' => 'r_name'], ['key' => 'u_firstname']],
            'sort' => [['key' => 'r_name'], ['key' => 'u_firstname']]];
        $this->assertSame(['Course', 'Course', 'Site', 'Site'], $this->see('admin', $names));
        $this->assertSame(['Course', 'Site'], $this->see('teacher', $names));
        $this->assertSame([], $this->see('lonely', $names));
        $this->assertSame(['Course', 'Site'], $this->see('client', $names));
        $this->assertCount(4, $this->see('admin', ['rowtype' => 'credential',
            'filters' => [['key' => 'x_window', 'op' => 'any', 'value' => ['window30']]]]));
    }

    /**
     * Work that waits for a grade, and the time grading took. Anonymous marking is not undone.
     */
    public function test_grading(): void {
        global $DB;
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->world['course']->id, 'grade' => 100]);
        $now = time();
        foreach (['ann' => 10, 'ben' => 3] as $name => $days) {
            $DB->insert_record('assign_submission', ['assignment' => $assign->id, 'userid' => $this->world[$name]->id,
                'timecreated' => $now - $days * DAYSECS - 60, 'timemodified' => $now - $days * DAYSECS - 60,
                'status' => 'submitted',
                'latest' => 1, 'attemptnumber' => 0, 'groupid' => 0]);
        }
        $waiting = ['rowtype' => 'activity', 'filters' => [['key' => 'm_waiting', 'op' => 'atleast', 'value' => '7']]];
        $this->assertSame(['Ann'], $this->see('lead', $waiting));
        $DB->insert_record('assign_grades', ['assignment' => $assign->id, 'userid' => $this->world['ann']->id, 'attemptnumber' => 0,
            'grade' => 70, 'grader' => $this->world['lead']->id, 'timecreated' => $now, 'timemodified' => $now - 6 * DAYSECS]);
        $this->assertSame([], $this->see('lead', $waiting));
        $grader = ['rowtype' => 'activity', 'columns' => [['key' => 'm_grader']],
            'filters' => [['key' => 'm_turnaround', 'op' => 'equals', 'value' => '4']]];
        $this->assertSame([fullname($this->world['lead'])], $this->see('lead', $grader));
        $DB->set_field('assign', 'blindmarking', 1, ['id' => $assign->id]);
        $this->assertSame([], $this->see('lead', $grader));
        $this->assertSame([], $this->see(
            'lead',
            ['filters' => [['key' => 'm_waiting', 'op' => 'atleast', 'value' => '0']]] + $waiting
        ));
    }

    /**
     * Totals of a person count only courses in which the viewer may see this person.
     */
    public function test_totals(): void {
        $plugin = $this->getDataGenerator()->get_plugin_generator('report_complianceplus');
        $this->getDataGenerator()->enrol_user($this->world['ann']->id, $this->world['other']->id, 'student');
        foreach (['course', 'other'] as $name) {
            $plugin->create_usage(['userid' => $this->world['ann']->id, 'courseid' => $this->world[$name]->id,
                'daykey' => 20260101]);
        }
        $time = fn($key) => ['rowtype' => 'user', 'columns' => [['key' => $key]],
            'filters' => [['key' => 'u_firstname', 'op' => 'is', 'value' => 'Ann']]];
        $this->assertEquals([1200], $this->see('admin', $time('a_seattime')));
        $this->assertEquals([600], $this->see('teacher', $time('a_seattime')));
        $this->assertEquals([1], $this->see('teacher', $time('t_courses')));
        $this->assertEquals([1], $this->see('admin', $time('a_activedays')));
    }

    /**
     * A cohort narrows a report, one of two conditions is enough on request, and an unknown field matches nothing.
     */
    public function test_cohort_match_and_missing(): void {
        $this->assertSame(['Ben', 'Zoe'], $this->see('admin', ['cohortid' => $this->world['cohort']->id]));
        $filters = [['key' => 'u_firstname', 'op' => 'is', 'value' => 'Ann'],
            ['key' => 'c_fullname', 'op' => 'is', 'value' => 'Other']];
        $this->assertSame([], $this->see('admin', ['filters' => $filters]));
        $this->assertSame(['Ann', 'Zoe'], $this->see('admin', ['filters' => $filters, 'match' => 'any']));
        $this->assertSame([], $this->see('admin', ['filters' => [['key' => 'profile_99999', 'op' => 'is', 'value' => 'x']]]));
        // A wildcard is a letter like any other.
        $this->assertSame([], $this->see('admin', ['filters' => [['key' => 'u_firstname', 'op' => 'contains', 'value' => '%']]]));
    }

    /**
     * Members of cohorts that the viewer does not know are neither named nor confirmed.
     */
    public function test_unknown_cohorts(): void {
        $filter = ['filters' => [['key' => 'u_cohorts', 'op' => 'any', 'value' => [(string) $this->world['cohort']->id]]]];
        $this->assertSame(['Ben', 'Zoe'], $this->see('admin', $filter));
        $this->assertSame([], $this->see('lead', $filter));
        $this->assertSame([null], array_unique($this->see('lead', ['columns' => [['key' => 'u_cohorts']]])));
        $this->assertContains('Clinic', $this->see('admin', ['columns' => [['key' => 'u_cohorts']]]));
    }

    /**
     * All ready-made reports and the figures of the start page work for each kind of person.
     */
    public function test_presets_and_overview(): void {
        foreach (['admin', 'lead', 'client', 'ann'] as $user) {
            $access = new access(
                (int) ($user === 'admin' ? get_admin()->id : $this->world[$user]->id),
                \context_system::instance()
            );
            foreach (presets::KEYS as $key) {
                $query = new query(presets::definition($key), $access);
                $this->assertSame([], $query->missing, $key);
                $this->assertCount($query->count(), iterator_to_array($query->rows(), false));
            }
            $tiles = overview::tiles($access);
            $this->assertCount(5, $tiles);
            $this->assertNotSame('', overview::next_step($tiles)['text']);
            $expected = ['admin' => 4, 'lead' => 3, 'client' => 2, 'ann' => 0][$user];
            $this->assertSame($expected, $tiles[0]['value'], $user);
        }
    }
}
