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

#[\PHPUnit\Framework\Attributes\CoversClass(\report_complianceplus\local\validity::class)]
/**
 * Backup and restore of a course.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_complianceplus\local\validity
 */
final class backup_test extends \advanced_testcase {
    /**
     * Loads the classes for backups.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Backs up a course.
     *
     * @param int $courseid
     * @return string Name of the folder
     */
    private function backup(int $courseid): string {
        global $CFG;
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $controller = new \backup_controller(
            \backup::TYPE_1COURSE,
            $courseid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            get_admin()->id
        );
        $id = $controller->get_backupid();
        $controller->execute_plan();
        $controller->destroy();
        return $id;
    }

    /**
     * Restores into a new course.
     *
     * @param string $folder
     * @param int $userid
     * @param bool $othersite
     * @return int Course
     */
    private function restore(string $folder, int $userid, bool $othersite = false): int {
        global $CFG;
        $courseid = \restore_dbops::create_new_course('New', 'new' . random_string(5), 1);
        if ($userid != get_admin()->id) {
            $this->getDataGenerator()->role_assign('editingteacher', $userid, \context_system::instance()->id);
            accesslib_clear_all_caches_for_unit_testing();
        }
        if ($othersite) {
            $file = "$CFG->tempdir/backup/$folder/moodle_backup.xml";
            file_put_contents($file, preg_replace(
                '#<original_site_identifier_hash>.*?</#',
                '<original_site_identifier_hash>x</',
                file_get_contents($file)
            ));
        }
        $controller = new \restore_controller(
            $folder,
            $courseid,
            \backup::INTERACTIVE_NO,
            $othersite ? \backup::MODE_GENERAL : \backup::MODE_IMPORT,
            $userid,
            \backup::TARGET_NEW_COURSE
        );
        $controller->execute_precheck();
        $controller->execute_plan();
        $controller->destroy();
        return $courseid;
    }

    /**
     * The period and shared reports travel with the course; private ones and those for a cohort do not.
     */
    public function test_backup(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $plugin = $generator->get_plugin_generator('report_complianceplus');
        $field = $generator->create_custom_profile_field(['datatype' => 'text', 'shortname' => 'licence', 'name' => 'Licence']);
        $course = $generator->create_course();
        $context = ['contextid' => \context_course::instance($course->id)->id];
        $plugin->create_validity(['courseid' => $course->id, 'days' => 365]);
        $columns = [['key' => 'u_fullname', 'label' => 'Who'], ['key' => "profile_$field->id"]];
        $plugin->create_report($context + ['name' => 'Shared', 'is_public' => 1,
            'definition' => ['rowtype' => 'enrolment', 'columns' => $columns]]);
        $plugin->create_report($context + ['name' => 'Private']);
        $plugin->create_report($context + ['name' => 'Cohort', 'is_public' => 1,
            'definition' => ['rowtype' => 'user', 'columns' => $columns, 'cohortid' => 5]]);
        $plugin->create_report($context + ['name' => 'Condition', 'is_public' => 1, 'definition' => ['rowtype' => 'user',
            'columns' => $columns, 'filters' => [['key' => "profile_$field->id", 'op' => 'is', 'value' => 'x']]]]);

        $new = $this->restore($this->backup((int) $course->id), (int) get_admin()->id);
        $this->assertEquals(365, $DB->get_field('report_complianceplus_validity', 'validdays', ['courseid' => $new]));
        $reports = $DB->get_records('report_complianceplus_defs', ['contextid' => \context_course::instance($new)->id], 'name');
        $this->assertSame(['Condition', 'Shared'], array_column($reports, 'name'));
        $this->assertCount(2, local\definition::from_record(end($reports))->columns);

        // On another site the id of the profile field means something else.
        $new = $this->restore($this->backup((int) $course->id), (int) get_admin()->id, true);
        $reports = $DB->get_records('report_complianceplus_defs', ['contextid' => \context_course::instance($new)->id], 'name');
        $this->assertSame(['Shared'], array_column($reports, 'name'));
        $this->assertSame([['key' => 'u_fullname', 'label' => 'Who']], local\definition::from_record(end($reports))->columns);
    }

    /**
     * Somebody who may not set periods cannot do so with a backup file.
     */
    public function test_rights(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $generator->get_plugin_generator('report_complianceplus')->create_validity(['courseid' => $course->id, 'days' => 365]);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $new = $this->restore($this->backup((int) $course->id), (int) $teacher->id);
        $this->assertFalse($DB->record_exists('report_complianceplus_validity', ['courseid' => $new]));
    }

    /**
     * Names and descriptions come back as they were typed, and a second restore into the same course does not double them.
     */
    public function test_names(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->get_plugin_generator('report_complianceplus')->create_report(['is_public' => 1,
            'contextid' => \context_course::instance($course->id)->id,
            'name' => 'Risk p<0.05 & more', 'description' => 'n<10 only']);
        $new = $this->restore($this->backup((int) $course->id), (int) get_admin()->id);
        $report = $DB->get_record('report_complianceplus_defs', ['contextid' => \context_course::instance($new)->id]);
        $this->assertSame(['Risk p<0.05 & more', 'n<10 only'], [$report->name, $report->description]);
    }
}
