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

use context;

/**
 * Decides whose data a person may see, as conditions for SQL.
 *
 * Every list, count, file, message and web service of the plugin takes its conditions from here. The rules:
 *
 * 1. The course: the person holds report/complianceplus:view in it, it lies in the place the report was opened in, and it is
 *    visible, or the person may see hidden courses.
 * 2. The learner: the person holds viewalllearners in that course and, where the course has separate groups, shares a
 *    group with the learner or may access all groups. Or the learner is in a cohort assigned to the person.
 * 3. The column: some columns need a capability of Moodle as well, such as moodle/grade:viewall. They stay empty in rows
 *    of courses where it is missing, and a filter on them does not match there, so that it cannot be used to guess.
 *
 * Nothing assigned means nobody, never everybody. The class works for any person, not only for the one who is signed in,
 * because deliveries and alerts are worked out in the background with the rights of each recipient.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access {
    /** @var string Open reports. */
    public const VIEW = 'report/complianceplus:view';
    /** @var string See all learners of a course. */
    public const VIEWALL = 'report/complianceplus:viewalllearners';
    /** @var string Create and change own reports. */
    public const BUILD = 'report/complianceplus:build';
    /** @var string Deliveries and alerts. */
    public const SCHEDULE = 'report/complianceplus:schedule';
    /** @var string Download results. */
    public const EXPORT = 'report/complianceplus:exportall';
    /** @var string Validity periods and reports of others. */
    public const CONFIGURE = 'report/complianceplus:configure';

    /** @var string Condition that is always true. */
    public const YES = '1 = 1';
    /** @var string Condition that is never true. */
    public const NO = '1 = 0';

    /** @var bool Administrators hold every capability. */
    private bool $admin;

    /** @var array Condition on the context table by capability: [sql, params], or null where it is held nowhere. */
    private array $trees = [];

    /**
     * Rights of one person in one place.
     *
     * @param int $userid
     * @param context $context System, category or course
     */
    public function __construct(
        /** @var int The person who looks at the data. */
        public readonly int $userid,
        /** @var context Where the report was opened. */
        public readonly context $context
    ) {
        $this->admin = is_siteadmin($userid);
    }

    /**
     * Whether the person holds a capability in the place itself.
     *
     * @param string $capability
     * @return bool
     */
    public function can(string $capability): bool {
        return has_capability($capability, $this->context, $this->userid);
    }

    /**
     * Courses in which the person holds a capability.
     *
     * @param param_bag $bag
     * @param string $column Column with the id of the course
     * @param string $capability
     * @return string
     */
    public function in_courses(param_bag $bag, string $column, string $capability): string {
        if ($this->admin) {
            return self::YES;
        }
        if (!array_key_exists($capability, $this->trees)) {
            // The helper of core respects overrides and prohibitions on every level below.
            [$sql, $params] = \core\access\get_user_capability_course_helper::get_sql($this->userid, $capability);
            $this->trees[$capability] = $sql ? [$sql, $params] : null;
        }
        if (!$this->trees[$capability]) {
            return self::NO;
        }
        $condition = $bag->positional(...$this->trees[$capability]);
        return "$column IN (SELECT x.instanceid FROM {context} x WHERE x.contextlevel = " . CONTEXT_COURSE . " AND ($condition))";
    }

    /**
     * Courses whose reports the person may open. A hidden course needs the right to see hidden courses as well.
     *
     * @param param_bag $bag
     * @param string $column Column with the id of the course
     * @return string
     */
    public function viewable(param_bag $bag, string $column): string {
        $view = $this->in_courses($bag, $column, self::VIEW);
        if ($view === self::NO) {
            return self::NO;
        }
        $hidden = $this->in_courses($bag, $column, 'moodle/course:viewhiddencourses');
        if ($hidden === self::YES) {
            return $view;
        }
        return "($view AND ($column IN (SELECT vc.id FROM {course} vc WHERE vc.visible = 1) OR $hidden))";
    }

    /**
     * Courses in which the person holds all of several capabilities.
     *
     * @param param_bag $bag
     * @param string $column
     * @param array $capabilities
     * @return string
     */
    public function in_courses_all(param_bag $bag, string $column, array $capabilities): string {
        $parts = [];
        foreach ($capabilities as $capability) {
            $part = $capability === self::VIEW ? $this->viewable($bag, $column) : $this->in_courses($bag, $column, $capability);
            if ($part === self::NO) {
                return self::NO;
            }
            if ($part !== self::YES) {
                $parts[] = $part;
            }
        }
        return $parts ? '(' . implode(' AND ', $parts) . ')' : self::YES;
    }

    /**
     * Courses that lie in the place the report was opened in. The front page is none.
     *
     * @param param_bag $bag
     * @param string $column
     * @return string
     */
    public function in_place(param_bag $bag, string $column): string {
        global $DB;
        if ($this->context->contextlevel == CONTEXT_COURSE) {
            return "$column = " . (int) $this->context->instanceid;
        }
        if ($this->context->contextlevel == CONTEXT_COURSECAT) {
            $like = $DB->sql_like('pc.path', $bag->add($DB->sql_like_escape($this->context->path) . '/%'));
            return "$column IN (SELECT pc.instanceid FROM {context} pc WHERE pc.contextlevel = " . CONTEXT_COURSE . " AND $like)";
        }
        return "$column <> " . (int) SITEID;
    }

    /**
     * Learners who are in a cohort assigned to the person.
     *
     * @param param_bag $bag
     * @param string $user Column with the id of the learner
     * @return string
     */
    private function in_assigned_cohorts(param_bag $bag, string $user): string {
        $viewer = $bag->add($this->userid);
        return "$user IN (SELECT acm.userid FROM {cohort_members} acm
                            JOIN {report_complianceplus_scopes} acs ON acs.cohortid = acm.cohortid
                           WHERE acs.userid = $viewer)";
    }

    /**
     * The person shares a group with the learner that takes part in activities and whose members are visible.
     *
     * @param param_bag $bag
     * @param string $user
     * @param string $course
     * @param string $grouping Expression for the grouping the activity is limited to; 0: none
     * @return string
     */
    private function shares_group(param_bag $bag, string $user, string $course, string $grouping): string {
        $viewer = $bag->add($this->userid);
        $visible = GROUPS_VISIBILITY_ALL . ', ' . GROUPS_VISIBILITY_MEMBERS;
        return "EXISTS (SELECT 1 FROM {groups} sg
                          JOIN {groups_members} mine ON mine.groupid = sg.id AND mine.userid = $viewer
                          JOIN {groups_members} theirs ON theirs.groupid = sg.id AND theirs.userid = $user
                         WHERE sg.courseid = $course AND sg.participation = 1 AND sg.visibility IN ($visible)
                               AND ($grouping = 0 OR EXISTS (SELECT 1 FROM {groupings_groups} sgg
                                     WHERE sgg.groupid = sg.id AND sgg.groupingid = $grouping)))";
    }

    /**
     * Learners the person may see in a course that was checked already.
     *
     * @param param_bag $bag
     * @param string $user Column with the id of the learner
     * @param string $course Alias of the course table
     * @param string $groupmode Expression for the group mode, for example of an activity
     * @param string $grouping Expression for its grouping
     * @return string
     */
    public function learner(
        param_bag $bag,
        string $user,
        string $course,
        string $groupmode = '',
        string $grouping = ''
    ): string {
        $all = $this->in_courses($bag, "$course.id", self::VIEWALL);
        if ($all === self::YES) {
            return self::YES;
        }
        $assigned = $this->in_assigned_cohorts($bag, $user);
        if ($all === self::NO) {
            return $assigned;
        }
        $groupmode = $groupmode ?: "$course.groupmode";
        $anygroup = $this->in_courses($bag, "$course.id", 'moodle/site:accessallgroups');
        $shared = $this->shares_group($bag, $user, "$course.id", $grouping ?: "$course.defaultgroupingid");
        return "(($all AND ($groupmode <> " . SEPARATEGROUPS . " OR $anygroup OR $shared)) OR $assigned)";
    }

    /**
     * Enrolments the person may see: ended and suspended ones need a capability of Moodle.
     *
     * @param param_bag $bag
     * @param string $course Column with the id of the course
     * @param string $active Condition for an active enrolment
     * @return string
     */
    public function enrolment(param_bag $bag, string $course, string $active): string {
        $suspended = $this->in_courses($bag, $course, 'moodle/course:viewsuspendedusers');
        return $suspended === self::YES ? self::YES : "($active OR $suspended)";
    }

    /**
     * People the person may see at all, where a row does not belong to a course.
     *
     * @param param_bag $bag
     * @param string $user
     * @return string
     */
    public function person(param_bag $bag, string $user): string {
        $system = $this->context->contextlevel == CONTEXT_SYSTEM;
        if ($system && $this->can(self::VIEW) && $this->can(self::VIEWALL) && $this->can('moodle/site:accessallgroups')) {
            return self::YES;
        }
        $active = self::active('aue', 'ae');
        $enrolled = "$user IN (SELECT aue.userid FROM {user_enrolments} aue
                                 JOIN {enrol} ae ON ae.id = aue.enrolid
                                 JOIN {course} ac ON ac.id = ae.courseid
                                WHERE " . $this->in_place($bag, 'ac.id') . '
                                      AND ' . $this->viewable($bag, 'ac.id') . '
                                      AND ' . $this->learner($bag, 'aue.userid', 'ac') . '
                                      AND ' . $this->enrolment($bag, 'ac.id', $active) . ')';
        if ($system && $this->can(self::VIEW)) {
            return "($enrolled OR " . $this->in_assigned_cohorts($bag, $user) . ')';
        }
        return $enrolled;
    }

    /**
     * People about whom the person may see a column that needs further capabilities, outside of a course.
     *
     * @param param_bag $bag
     * @param string $user
     * @param array $capabilities
     * @return string
     */
    public function person_with(param_bag $bag, string $user, array $capabilities): string {
        $system = \context_system::instance();
        $missing = array_filter($capabilities, fn($capability) => !has_capability($capability, $system, $this->userid));
        if (!$missing) {
            return self::YES;
        }
        $courses = $this->in_courses_all($bag, 'be.courseid', [self::VIEW, ...$capabilities]);
        if ($courses === self::NO) {
            return self::NO;
        }
        return "$user IN (SELECT bue.userid FROM {user_enrolments} bue
                            JOIN {enrol} be ON be.id = bue.enrolid
                            JOIN {course} bc ON bc.id = be.courseid
                           WHERE $courses AND " . $this->learner($bag, 'bue.userid', 'bc') . ')';
    }

    /**
     * Condition for an enrolment that counts today.
     *
     * @param string $enrolment Alias of user_enrolments
     * @param string $method Alias of enrol
     * @return string
     */
    public static function active(string $enrolment, string $method): string {
        // Rounded to minutes, so that the database can reuse the plan and the result does not change within one page.
        $now = (int) (floor(\core\di::get(\core\clock::class)->time() / 60) * 60);
        return "($enrolment.status = " . ENROL_USER_ACTIVE . " AND $method.status = " . ENROL_INSTANCE_ENABLED . "
                 AND $enrolment.timestart <= $now AND ($enrolment.timeend = 0 OR $enrolment.timeend > $now))";
    }

    /**
     * The nearest place in which a page may be opened: the system, a category or a course.
     *
     * @param int $contextid 0: the site
     * @return context
     */
    public static function place(int $contextid): context {
        $context = $contextid ? context::instance_by_id($contextid) : \context_system::instance();
        if (!in_array($context->contextlevel, [CONTEXT_SYSTEM, CONTEXT_COURSECAT, CONTEXT_COURSE])) {
            $context = $context->get_course_context();
        }
        return $context;
    }

    /**
     * Cohorts the person may choose for a report: those Moodle shows to the person and those assigned to the person.
     *
     * @param int $userid
     * @return array Names by id
     */
    public static function cohorts(int $userid): array {
        global $DB;
        $bag = new param_bag();
        $where = 'co.id IN (SELECT s.cohortid FROM {report_complianceplus_scopes} s WHERE s.userid = ' . $bag->add($userid) . ')';
        if (is_siteadmin($userid)) {
            $where = self::YES;
        } else {
            [$sql, $params] = \core\access\get_user_capability_course_helper::get_sql($userid, 'moodle/cohort:view');
            if ($sql) {
                $where .= ' OR co.contextid IN (SELECT x.id FROM {context} x WHERE x.contextlevel IN (' . CONTEXT_SYSTEM . ', '
                    . CONTEXT_COURSECAT . ') AND (' . $bag->positional($sql, $params) . '))';
            }
        }
        $records = $DB->get_records_sql("SELECT co.id, co.name, co.contextid FROM {cohort} co WHERE $where
                                       ORDER BY co.name, co.id", $bag->all(), 0, 2000);
        $names = [];
        foreach ($records as $record) {
            $names[(int) $record->id] = formatter::name($record->name);
        }
        return $names;
    }
}
