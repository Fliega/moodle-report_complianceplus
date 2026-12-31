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

/**
 * Fills a test site with the hospital of the test plan: 240 learners, 12 courses, submissions, grades, badges and a log.
 *
 * It writes straight into tables of Moodle to be fast. Never run it on a site with real people.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/badgeslib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/cohort/lib.php');
require_once($CFG->dirroot . '/group/lib.php');

[$options] = cli_get_params(['password' => '', 'help' => false], ['h' => 'help']);
if ($options['help'] || $options['password'] === '') {
    cli_writeln("Demo data for a TEST site.\n");
    cli_writeln('  php report/complianceplus/tests/manual/demo.php --password=<password of the test users>');
    exit($options['help'] ? 0 : 1);
}
if ($DB->record_exists('course', ['shortname' => 'HYG1'])) {
    cli_error('The demo courses exist already.');
}
raise_memory_limit(MEMORY_HUGE);
\core\session\manager::set_user(get_admin());
mt_srand(7);
$generator = new testing_data_generator();
$now = time();
set_config('enablecompletion', 1);
set_config('enablebadges', 1);

$person = fn(string $username, string $first, string $last, array $more = []) => $generator->create_user($more + [
    'username' => $username, 'password' => $options['password'], 'firstname' => $first, 'lastname' => $last,
    'email' => "$username@example.com",
]);
$firstnames = ['Lena', 'Jonas', 'Amara', 'Mateo', 'Priya', 'Elif', 'Noah', 'Sofia', 'Kwame', 'Yuki', 'Chloé', 'Björn', 'Zofia'];
$lastnames = ['Berg', 'Keller', 'Osei', 'Vargas', 'Nair', 'Demir', 'Rossi', "O'Neil & Sons", '小龍', 'Lind', 'p<0.05'];
$hospitals = ['Lakeside Hospital', 'North Clinic', 'Harbour Care'];
$field = $generator->create_custom_profile_field(['datatype' => 'text', 'shortname' => 'licence', 'name' => 'Licence number']);
$learners = [];
for ($i = 1; $i <= 240; $i++) {
    $learners[] = $person("learner$i", $firstnames[$i % 13], $lastnames[$i * 7 % 11], ['idnumber' => 'RN-' . (20000 + $i * 37),
        'institution' => $hospitals[$i % 3], 'city' => 'Springfield', 'country' => 'US'])->id;
    $DB->insert_record('user_info_data', ['userid' => end($learners), 'fieldid' => $field->id, 'data' => 'LIC' . (7000 + $i),
        'dataformat' => 0]);
}
$teacher = $person('teacher1', 'Mara', 'Lindqvist');
$tutor = $person('tutor1', 'Theo', 'Okafor');
$client = $person('client1', 'Dana', 'Whitfield');
$manager = $person('manager1', 'Ruth', 'Castellanos');
$nobody = $person('nobody1', 'Ola', 'Empty');

$system = context_system::instance();
role_assign($DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST), $manager->id, $system->id);
$role = $generator->create_role(['shortname' => 'clientmanager', 'name' => 'Client manager']);
foreach (['view', 'build', 'schedule', 'exportall'] as $name) {
    assign_capability("report/complianceplus:$name", CAP_ALLOW, $role, $system->id);
}
role_assign($role, $client->id, $system->id);
role_assign($role, $nobody->id, $system->id);
foreach ($hospitals as $i => $name) {
    $cohort = $generator->create_cohort(['name' => $name, 'idnumber' => "C$i"]);
    foreach ($learners as $j => $id) {
        if (($j + 1) % 3 == $i) {
            cohort_add_member($cohort->id, $id);
        }
    }
    if ($name === 'North Clinic') {
        \report_complianceplus\local\scope_store::set((int) $client->id, (int) $cohort->id, true);
    }
}

$titles = ['Infection control & hand hygiene' => 365, 'Fire safety' => 365, 'Basic life support' => 730,
    'Data protection for clinical staff' => 365, 'Safe medication <2 mg doses' => 365, 'Manual handling' => 730,
    'Workplace violence prevention' => null, 'Ethics in nursing' => null, 'Wound care update' => 1095,
    'Pain management' => null, 'Diabetes care' => 730, 'Radiation protection' => 1825];
$category = $generator->create_category(['name' => 'Mandatory training']);
$education = $generator->create_category(['name' => 'Continuing education']);
$enrol = enrol_get_plugin('manual');
$student = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
$logs = [];
$number = 0;
foreach ($titles as $title => $days) {
    $number++;
    $course = $generator->create_course(['fullname' => $title, 'shortname' => "HYG$number", 'enablecompletion' => 1,
        'category' => $number <= 7 ? $category->id : $education->id, 'groupmode' => $number == 1 ? SEPARATEGROUPS : NOGROUPS,
        'visible' => $number == 10 ? 0 : 1]);
    if ($days) {
        \report_complianceplus\local\validity::set((int) $course->id, $days);
    }
    if ($number <= 3) {
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
    }
    $groups = [];
    if ($number == 1) {
        $generator->enrol_user($tutor->id, $course->id, 'teacher');
        foreach (['Morning shift', 'Night shift'] as $name) {
            $groups[] = $generator->create_group(['courseid' => $course->id, 'name' => $name])->id;
        }
        groups_add_member($groups[0], $tutor->id);
    }
    $assignment = $generator->create_module('assign', ['course' => $course->id, 'name' => 'Case report', 'completion' => 1]);
    $quiz = $generator->create_module('quiz', ['course' => $course->id, 'name' => 'Final test', 'grade' => 100, 'completion' => 1]);
    $item = grade_item::fetch(['itemmodule' => 'quiz', 'iteminstance' => $quiz->id, 'courseid' => $course->id]);
    $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
    $people = array_values(array_filter($learners, fn($j) => ($j + $number) % 12 < 7, ARRAY_FILTER_USE_KEY));
    foreach ($people as $n => $id) {
        $start = $now - mt_rand(20, 480) * DAYSECS;
        $enrol->enrol_user($instance, $id, $student, $start, 0, $n % 29 == 5 ? ENROL_USER_SUSPENDED : null);
        if ($groups) {
            groups_add_member($groups[$n % 2], $id);
        }
        $last = $now - mt_rand(0, 60) * DAYSECS;
        if ($n % 10 < 7) {
            $last = min($now - HOURSECS, $start + mt_rand(5, 60) * DAYSECS);
            $DB->insert_record('course_completions', ['userid' => $id, 'course' => $course->id, 'timeenrolled' => $start,
                'timestarted' => $start, 'timecompleted' => $last, 'reaggregate' => 0]);
        }
        if ($n % 10 == 9) {
            // One in ten has never opened the course.
            continue;
        }
        $DB->insert_record('user_lastaccess', ['userid' => $id, 'courseid' => $course->id, 'timeaccess' => $last]);
        for ($session = 0; $session < 3; $session++) {
            $time = max($start, $last - $session * 3 * DAYSECS - 2 * HOURSECS);
            $logs[] = [$id, 0, $time - 20];
            for ($step = 0; $step < 8; $step++) {
                $logs[] = [$id, $course->id, $time];
                $time += mt_rand(20, 700);
            }
        }
        $sent = $now - mt_rand(1, 40) * DAYSECS;
        $DB->insert_record('assign_submission', ['assignment' => $assignment->id, 'userid' => $id, 'timecreated' => $sent,
            'timemodified' => $sent, 'status' => 'submitted', 'latest' => 1, 'attemptnumber' => 0, 'groupid' => 0]);
        if ($n % 4) {
            $DB->insert_record('assign_grades', ['assignment' => $assignment->id, 'userid' => $id, 'attemptnumber' => 0,
                'grade' => mt_rand(40, 100), 'grader' => $teacher->id, 'timecreated' => $sent,
                'timemodified' => min($now, $sent + mt_rand(1, 14) * DAYSECS)]);
        }
        $item->update_final_grade($id, mt_rand(35, 100), 'demo');
    }
    $DB->set_field('grade_items', 'gradepass', 60, ['id' => $item->id]);
    if ($number <= 4) {
        $badge = $generator->get_plugin_generator('core_badges')->create_badge(['name' => "Certified: $title",
            'type' => BADGE_TYPE_COURSE, 'courseid' => $course->id, 'status' => BADGE_STATUS_ACTIVE]);
        foreach (array_slice($people, 0, 60) as $n => $id) {
            $DB->insert_record('badge_issued', ['badgeid' => $badge->id, 'userid' => $id, 'uniquehash' => sha1("$badge->id-$id"),
                'dateissued' => $now - (300 - $n) * DAYSECS, 'dateexpire' => $now + ($n * 3 - 20) * DAYSECS, 'visible' => 1]);
        }
    }
    cli_writeln("$title: " . count($people) . ' learners');
}

usort($logs, fn($a, $b) => $a[2] <=> $b[2]);
$DB->insert_records('logstore_standard_log', array_map(fn($log) => [
    'eventname' => $log[1] ? '\core\event\course_viewed' : '\core\event\user_loggedin', 'component' => 'core',
    'action' => $log[1] ? 'viewed' : 'loggedin', 'target' => $log[1] ? 'course' : 'user', 'crud' => 'r', 'edulevel' => 2,
    'contextid' => $system->id, 'contextlevel' => CONTEXT_SYSTEM, 'contextinstanceid' => 0, 'userid' => $log[0],
    'courseid' => $log[1], 'anonymous' => 0, 'timecreated' => $log[2], 'origin' => 'web',
], $logs));
cli_writeln(count($logs) . ' log entries. Now run: php report/complianceplus/cli/rebuild_usage.php --confirm');
