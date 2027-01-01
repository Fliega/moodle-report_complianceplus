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

/**
 * All columns by kind of row, with their SQL.
 *
 * Table aliases: u user, c course, ue and e the enrolment, cc course completion, gic and ggc the course total, cm and m
 * the activity, cmc its completion, gi and gg a grade, cr a badge or certificate. The class query provides the tables of
 * the row, join() the optional ones.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class field_registry {
    /** @var array Fields by kind of row; reset() empties it. */
    private static array $cache = [];

    /** @var field[] Fields collected so far. */
    private array $fields = [];

    /** @var int The present moment, the same for a whole statement. */
    private int $now;

    /**
     * Fields of one kind of row.
     *
     * @param string $rowtype
     * @return field[] By key
     */
    public static function fields(string $rowtype): array {
        $id = $rowtype . current_language();
        if (!isset(self::$cache[$id]) || PHPUNIT_TEST) {
            self::$cache[$id] = (new self())->collect($rowtype);
        }
        return self::$cache[$id];
    }

    /**
     * Fields that a person can use in at least one course.
     *
     * @param string $rowtype
     * @param access $access
     * @return field[] By key
     */
    public static function available(string $rowtype, access $access): array {
        return array_filter(self::fields($rowtype), function (field $field) use ($access): bool {
            return !$field->capabilities
                || $access->in_courses_all(new param_bag(), 'c.id', $field->capabilities) !== access::NO;
        });
    }

    /**
     * An optional join.
     *
     * @param string $name
     * @return string
     */
    public static function join(string $name): string {
        // Profile and course fields carry the id of the field in the name.
        if (preg_match('/^(profile|custom)(\d+)$/', $name, $match)) {
            $id = (int) $match[2];
            return $match[1] === 'profile'
                ? "LEFT JOIN {user_info_data} pf$id ON pf$id.userid = u.id AND pf$id.fieldid = $id"
                : "LEFT JOIN {customfield_data} cf$id ON cf$id.instanceid = c.id AND cf$id.fieldid = $id";
        }
        return [
            'category' => 'LEFT JOIN {course_categories} cat ON cat.id = c.category',
            'completion' => 'LEFT JOIN {course_completions} cc ON cc.course = c.id AND cc.userid = u.id',
            'validity' => 'LEFT JOIN {report_complianceplus_validity} va ON va.courseid = c.id',
            'total' => "LEFT JOIN {grade_items} gic ON gic.courseid = c.id AND gic.itemtype = 'course'
                        LEFT JOIN {grade_grades} ggc ON ggc.itemid = gic.id AND ggc.userid = u.id",
            'lastaccess' => 'LEFT JOIN {user_lastaccess} la ON la.courseid = c.id AND la.userid = u.id',
            'activitycompletion' => 'LEFT JOIN {course_modules_completion} cmc ON cmc.coursemoduleid = cm.id AND cmc.userid = u.id',
            'activitygrade' => "LEFT JOIN {grade_items} gi ON gi.courseid = c.id AND gi.itemtype = 'mod' AND gi.itemmodule = m.name
                                     AND gi.iteminstance = cm.instance AND gi.itemnumber = 0
                                LEFT JOIN {grade_grades} gg ON gg.itemid = gi.id AND gg.userid = u.id",
            'submission' => "LEFT JOIN {assign} asg ON m.name = 'assign' AND asg.id = cm.instance
                             LEFT JOIN {assign_submission} sub ON sub.assignment = asg.id AND sub.userid = u.id
                                  AND sub.latest = 1 AND sub.status = 'submitted'
                             LEFT JOIN {assign_grades} ag ON ag.assignment = sub.assignment AND ag.userid = sub.userid
                                  AND ag.attemptnumber = sub.attemptnumber AND ag.grade >= 0",
            'marker' => 'LEFT JOIN {user} mk ON mk.id = ag.grader AND mk.deleted = 0',
            'gradecategory' => "LEFT JOIN {grade_categories} gcn ON gi.itemtype = 'category' AND gcn.id = gi.iteminstance",
        ][$name];
    }

    /**
     * Collects the fields.
     *
     * @param string $rowtype
     * @return field[]
     */
    private function collect(string $rowtype): array {
        $this->now = \core\di::get(\core\clock::class)->time();
        $this->user_fields();
        if ($rowtype === 'user') {
            $this->user_totals();
        } else {
            $this->course_fields();
        }
        if (in_array($rowtype, ['enrolment', 'activity', 'grade'])) {
            $this->enrolment_fields();
            $this->completion_fields();
            $this->engagement_fields();
        }
        match ($rowtype) {
            'enrolment' => $this->total_fields(),
            'activity' => $this->activity_fields(),
            'grade' => $this->grade_fields(),
            'credential' => $this->credential_fields(),
            default => null,
        };
        $hook = new \report_complianceplus\hook\collect_fields($rowtype, $this->fields);
        \core\di::get(\core\hook\manager::class)->dispatch($hook);
        return $hook->get_fields();
    }

    /**
     * Adds a field with the label field_<key>.
     *
     * @param string $key
     * @param string $group
     * @param string $type
     * @param string|\Closure $sql
     * @param array $joins
     * @param array $capabilities
     * @param array $options Values of an ENUM; their texts are value_<value>
     * @param \Closure|null $members
     */
    private function add(
        string $key,
        string $group,
        string $type,
        string|\Closure $sql,
        array $joins = [],
        array $capabilities = [],
        array $options = [],
        ?\Closure $members = null
    ): void {
        if (array_is_list($options)) {
            $options = array_combine($options, array_map(
                fn($value) => get_string("value_$value", 'report_complianceplus'),
                $options
            ));
        }
        $this->put(
            $key,
            $group,
            get_string("field_$key", 'report_complianceplus'),
            $type,
            $sql,
            $joins,
            $capabilities,
            $options,
            $members
        );
    }

    /**
     * Adds a field with its own label.
     *
     * @param string $key
     * @param string $group
     * @param string $label
     * @param string $type
     * @param string|\Closure $sql
     * @param array $joins
     * @param array $capabilities
     * @param array $options
     * @param \Closure|null $members
     */
    private function put(
        string $key,
        string $group,
        string $label,
        string $type,
        string|\Closure $sql,
        array $joins,
        array $capabilities,
        array $options = [],
        ?\Closure $members = null
    ): void {
        $closure = is_string($sql) ? fn() => $sql : $sql;
        $this->fields[$key] = new field($key, $group, $label, $type, $closure, $joins, $capabilities, $options, $members);
    }

    /**
     * Learner: core fields, profile fields and cohorts.
     */
    private function user_fields(): void {
        global $CFG, $DB;
        $this->add('u_fullname', 'user', field::TEXT, function (param_bag $bag): string {
            return $bag->named(...\core_user\fields::get_sql_fullname('u'));
        });
        $this->add('u_firstname', 'user', field::TEXT, 'u.firstname');
        $this->add('u_lastname', 'user', field::TEXT, 'u.lastname');
        $identity = ['moodle/site:viewuseridentity'];
        foreach (['email', 'username', 'idnumber', 'institution', 'department', 'city'] as $name) {
            $this->add("u_$name", 'user', field::TEXT, "u.$name", [], $this->hidden($name, $identity));
        }
        $countries = get_string_manager()->get_list_of_countries(true);
        $this->add('u_country', 'user', field::ENUM, 'u.country', [], $this->hidden('country', $identity), $countries);
        $this->add('u_lastaccess', 'user', field::DATE, 'u.lastaccess', [], $this->hidden('lastaccess', []));
        $this->add('u_timecreated', 'user', field::DATE, 'u.timecreated', [], $identity);
        $this->add('u_suspended', 'user', field::BOOL, 'u.suspended', [], $identity);

        // Only cohorts the viewer knows. The name of a cohort can tell more about a person than the viewer should learn.
        $known = fn(access $access) => array_keys(access::cohorts($access->userid));
        $this->add('u_cohorts', 'user', field::TEXT, function (param_bag $bag, access $access) use ($DB, $known): string {
            return '(SELECT ' . $DB->sql_group_concat('co0.name', ', ', 'co0.name') . ' FROM {cohort_members} cm0
                       JOIN {cohort} co0 ON co0.id = cm0.cohortid
                      WHERE cm0.userid = u.id AND co0.id ' . $bag->in($known($access)) . ')';
        }, [], ['moodle/cohort:view'], [], fn(param_bag $bag, array $ids, access $access) => 'u.id IN (SELECT cm0.userid
            FROM {cohort_members} cm0 WHERE cm0.cohortid ' . $bag->in(array_intersect($ids, $known($access))) . ')');

        require_once($CFG->dirroot . '/user/profile/lib.php');
        foreach ($DB->get_records('user_info_field', null, 'sortorder, id') as $record) {
            $this->profile_field($record);
        }
    }

    /**
     * Capabilities for a user field that the site may hide.
     *
     * @param string $name
     * @param array $capabilities
     * @return array
     */
    private function hidden(string $name, array $capabilities): array {
        global $CFG;
        if (in_array($name, explode(',', (string) ($CFG->hiddenuserfields ?? '')))) {
            $capabilities[] = 'moodle/course:viewhiddenuserfields';
        }
        return $capabilities;
    }

    /**
     * A custom profile field.
     *
     * @param \stdClass $record Row of user_info_field
     */
    private function profile_field(\stdClass $record): void {
        global $DB;
        // The same rule as on the profile page: private and invisible fields need the right to see all details.
        $capability = in_array((string) $record->visible, [PROFILE_VISIBLE_ALL, PROFILE_VISIBLE_TEACHERS], true)
            ? 'moodle/site:viewuseridentity' : 'moodle/user:viewalldetails';
        $id = (int) $record->id;
        $text = $DB->sql_compare_text("pf$id.data", 255);
        $number = $DB->sql_cast_char2int("pf$id.data", true);
        [$type, $sql] = match ($record->datatype) {
            'checkbox' => [field::BOOL, "CASE WHEN $text = '1' THEN 1 ELSE 0 END"],
            'datetime' => [field::DATE, "CASE WHEN $text IS NULL OR $text = '' THEN 0 ELSE $number END"],
            default => [field::TEXT, $text],
        };
        $label = formatter::name($record->name);
        $this->put("profile_$id", 'profile', $label, $type, $sql, ["profile$id"], [$capability]);
    }

    /**
     * Course, category and custom course fields.
     */
    private function course_fields(): void {
        global $DB;
        $this->add('c_fullname', 'course', field::TEXT, 'c.fullname');
        $this->add('c_shortname', 'course', field::TEXT, 'c.shortname');
        $this->add('c_idnumber', 'course', field::TEXT, 'c.idnumber');
        $this->add('c_category', 'course', field::TEXT, 'cat.name', ['category']);
        $this->add('c_startdate', 'course', field::DATE, 'c.startdate');
        $this->add('c_enddate', 'course', field::DATE, 'c.enddate');
        $this->add('c_visible', 'course', field::BOOL, 'c.visible');
        foreach (\core_course\customfield\course_handler::create()->get_fields() as $custom) {
            // Fields that are visible to nobody stay out of reports. Those for teachers need the same right as on the course page.
            $visibility = (int) ($custom->get_configdata_property('visibility')
                ?? \core_course\customfield\course_handler::VISIBLETOALL);
            if ($visibility === \core_course\customfield\course_handler::NOTVISIBLE) {
                continue;
            }
            $capabilities = $visibility === \core_course\customfield\course_handler::VISIBLETOTEACHERS
                ? ['moodle/course:update'] : [];
            $id = (int) $custom->get('id');
            $options = [];
            switch ($custom->get('type')) {
                case 'text':
                    [$type, $sql] = [field::TEXT, "cf$id.charvalue"];
                    break;
                case 'number':
                    [$type, $sql] = [field::NUMBER, "cf$id.decvalue"];
                    break;
                case 'date':
                    [$type, $sql] = [field::DATE, "cf$id.intvalue"];
                    break;
                case 'checkbox':
                    [$type, $sql] = [field::BOOL, "cf$id.intvalue"];
                    break;
                case 'select':
                    $lines = preg_split('/\s*\n\s*/', trim((string) $custom->get_configdata_property('options')));
                    foreach ($lines as $index => $line) {
                        $options['o' . ($index + 1)] = formatter::name($line);
                    }
                    [$type, $sql] = [field::ENUM, "CASE WHEN cf$id.intvalue > 0 THEN "
                        . $DB->sql_concat("'o'", $DB->sql_cast_to_char("cf$id.intvalue")) . ' ELSE NULL END'];
                    break;
                default:
                    continue 2;
            }
            $label = formatter::name($custom->get('name'));
            $this->put("custom_$id", 'course', $label, $type, $sql, ["custom$id"], $capabilities, $options);
        }
    }

    /**
     * Enrolment, groups.
     */
    private function enrolment_fields(): void {
        global $DB;
        $now = $this->now;
        $this->add('e_status', 'enrolment', field::ENUM, "CASE
            WHEN ue.status <> 0 OR e.status <> 0 THEN 'suspended'
            WHEN ue.timeend > 0 AND ue.timeend <= $now THEN 'ended'
            WHEN ue.timestart > $now THEN 'notstarted' ELSE 'active' END", [], [], ['active', 'suspended', 'ended', 'notstarted']);
        $methods = [];
        foreach (array_keys(\core_component::get_plugin_list('enrol')) as $method) {
            $methods[$method] = get_string('pluginname', "enrol_$method");
        }
        $this->add('e_method', 'enrolment', field::ENUM, 'e.enrol', [], [], $methods);
        $this->add('e_timecreated', 'enrolment', field::DATE, 'ue.timecreated');
        $this->add('e_timestart', 'enrolment', field::DATE, 'ue.timestart');
        $this->add('e_timeend', 'enrolment', field::DATE, 'ue.timeend');
        $this->add('e_days', 'enrolment', field::DAYS, "($now - CASE WHEN ue.timestart > ue.timecreated THEN ue.timestart
            ELSE ue.timecreated END)");
        $this->add('e_groups', 'enrolment', field::TEXT, function () use ($DB): string {
            // Groups that hide their members stay hidden here too.
            return '(SELECT ' . $DB->sql_group_concat('gr.name', ', ', 'gr.name') . ' FROM {groups_members} grm
                       JOIN {groups} gr ON gr.id = grm.groupid WHERE grm.userid = u.id AND gr.courseid = c.id
                            AND gr.visibility = ' . GROUPS_VISIBILITY_ALL . ')';
        });
    }

    /**
     * Course completion and recertification.
     */
    private function completion_fields(): void {
        $this->add(
            'cc_status',
            'completion',
            field::ENUM,
            "CASE
            WHEN cc.timecompleted > 0 THEN 'completed' WHEN c.enablecompletion = 0 THEN 'nottracked'
            WHEN cc.timestarted > 0 THEN 'inprogress' ELSE 'notyetstarted' END",
            ['completion'],
            [],
            ['completed', 'inprogress', 'notyetstarted', 'nottracked']
        );
        $this->add('cc_timecompleted', 'completion', field::DATE, 'cc.timecompleted', ['completion']);
        $this->add('cc_progress', 'completion', field::PERCENT, '((SELECT COUNT(1) FROM {course_modules_completion} pd
              JOIN {course_modules} pm ON pm.id = pd.coursemoduleid WHERE pm.course = c.id AND pm.completion > 0
                   AND pm.deletioninprogress = 0 AND pd.userid = u.id AND pd.completionstate IN (1, 2)) * 100.0
            / NULLIF((SELECT COUNT(1) FROM {course_modules} pt WHERE pt.course = c.id AND pt.completion > 0
                   AND pt.deletioninprogress = 0), 0))');
        $this->add('cc_days', 'completion', field::DAYS, 'CASE WHEN cc.timecompleted > ue.timecreated
            THEN cc.timecompleted - ue.timecreated ELSE NULL END', ['completion']);
        $expires = validity::expiry_sql();
        $this->expiry_fields($expires, ['completion', 'validity'], "WHEN COALESCE(cc.timecompleted, 0) = 0 THEN 'notcompleted'");
        $this->add('x_valid', 'recertification', field::NUMBER, validity::days_sql(), ['validity']);
    }

    /**
     * Expiry date, days left, state and renewal window.
     *
     * @param string $expires Expression for the time of expiry; NULL or 0: never
     * @param array $joins
     * @param string $first Further branch of the CASE expression
     */
    private function expiry_fields(string $expires, array $joins, string $first = ''): void {
        $now = $this->now;
        [$d30, $d60, $d90] = [$now + 30 * DAYSECS, $now + 60 * DAYSECS, $now + 90 * DAYSECS];
        $this->add('x_expires', 'recertification', field::DATE, $expires, $joins);
        $this->add('x_daysleft', 'recertification', field::DAYS, "CASE WHEN COALESCE($expires, 0) > 0 THEN $expires - $now
            ELSE NULL END", $joins);
        $this->add('x_overdue', 'recertification', field::BOOL, "CASE WHEN COALESCE($expires, 0) > 0 AND $expires <= $now
            THEN 1 ELSE 0 END", $joins);
        $options = ['overdue', 'window30', 'window60', 'window90', 'valid', 'noexpiry'];
        $this->add(
            'x_window',
            'recertification',
            field::ENUM,
            "CASE $first WHEN COALESCE($expires, 0) = 0 THEN 'noexpiry'
            WHEN $expires <= $now THEN 'overdue' WHEN $expires <= $d30 THEN 'window30' WHEN $expires <= $d60 THEN 'window60'
            WHEN $expires <= $d90 THEN 'window90' ELSE 'valid' END",
            $joins,
            [],
            $first === '' ? $options : [...$options, 'notcompleted']
        );
    }

    /**
     * Activity in the course, from the table that the scheduled task fills.
     */
    private function engagement_fields(): void {
        $usage = fn(string $what) => "(SELECT $what FROM {report_complianceplus_usage} us
                                        WHERE us.userid = u.id AND us.courseid = c.id)";
        $this->add('a_firstaccess', 'engagement', field::DATE, $usage('MIN(us.firstevent)'), [], $this->hidden('firstaccess', []));
        $this->add('a_lastaccess', 'engagement', field::DATE, 'la.timeaccess', ['lastaccess'], $this->hidden('lastaccess', []));
        // Somebody who has never opened the course counts from the day of the enrolment.
        $start = 'CASE WHEN ue.timestart > ue.timecreated THEN ue.timestart ELSE ue.timecreated END';
        $this->add(
            'a_inactive',
            'engagement',
            field::DAYS,
            "({$this->now} - COALESCE(la.timeaccess, $start))",
            ['lastaccess'],
            $this->hidden('lastaccess', [])
        );
        $this->add('a_activedays', 'engagement', field::NUMBER, $usage('COUNT(1)'));
        $this->add('a_seattime', 'engagement', field::DURATION, 'COALESCE(' . $usage('SUM(us.seconds)') . ', 0)');
        $this->add('a_events', 'engagement', field::NUMBER, 'COALESCE(' . $usage('SUM(us.events)') . ', 0)');
        $this->add('a_logins', 'engagement', field::NUMBER, 'COALESCE((SELECT SUM(us.logins)
            FROM {report_complianceplus_usage} us WHERE us.userid = u.id AND us.courseid = 0), 0)');
    }

    /**
     * Figures over all courses, for one row per learner.
     *
     * They count only courses in which the viewer may see this learner, else a total would tell about the other courses.
     */
    private function user_totals(): void {
        $scope = function (param_bag $bag, access $access, string $capability = ''): string {
            $active = access::active('tue', 'te');
            return $access->in_place($bag, 'tc.id') . ' AND ' . $access->viewable($bag, 'tc.id')
                . ' AND ' . $access->learner($bag, 'tue.userid', 'tc') . ' AND ' . $access->enrolment($bag, 'tc.id', $active);
        };
        $courses = fn(param_bag $bag, access $access) => 'SELECT tc.id FROM {user_enrolments} tue
            JOIN {enrol} te ON te.id = tue.enrolid
            JOIN {course} tc ON tc.id = te.courseid WHERE tue.userid = u.id AND ' . $scope($bag, $access);
        $usage = fn(string $what) => fn(param_bag $bag, access $access) => "(SELECT $what FROM {report_complianceplus_usage} us
            WHERE us.userid = u.id AND us.courseid IN (" . $courses($bag, $access) . '))';
        $this->add('t_courses', 'completion', field::NUMBER, fn(param_bag $bag, access $access) =>
            '(SELECT COUNT(1) FROM {course} ec WHERE ec.id IN (' . $courses($bag, $access) . '))');
        $this->add('t_completed', 'completion', field::NUMBER, fn(param_bag $bag, access $access) =>
            '(SELECT COUNT(1) FROM {course_completions} tcc WHERE tcc.userid = u.id AND tcc.timecompleted > 0
                     AND tcc.course IN (' . $courses($bag, $access) . '))');
        $this->add('t_overdue', 'recertification', field::NUMBER, fn(param_bag $bag, access $access) =>
            '(SELECT COUNT(1) FROM {course_completions} cc JOIN {course} oc ON oc.id = cc.course
                LEFT JOIN {report_complianceplus_validity} va ON va.courseid = oc.id
               WHERE cc.userid = u.id AND ' . validity::expiry_sql() . " <= {$this->now}
                     AND oc.id IN (" . $courses($bag, $access) . '))');
        $this->add('a_activedays', 'engagement', field::NUMBER, $usage('COUNT(DISTINCT us.daykey)'));
        $this->add('a_seattime', 'engagement', field::DURATION, $usage('COALESCE(SUM(us.seconds), 0)'));
        $this->add('a_logins', 'engagement', field::NUMBER, 'COALESCE((SELECT SUM(us.logins)
            FROM {report_complianceplus_usage} us WHERE us.userid = u.id AND us.courseid = 0), 0)');
        $this->add('t_badges', 'credentials', field::NUMBER, "(SELECT COUNT(1) FROM {badge_issued} bi
            JOIN {badge} b ON b.id = bi.badgeid AND b.type = 1 WHERE bi.userid = u.id)", [], ['moodle/badges:viewawarded']);
    }

    /**
     * Condition for a grade or grade item that is not hidden: 1 is hidden for good, a larger number the time until which it is.
     *
     * @param string $column
     * @param int $now
     * @return string
     */
    public static function shown(string $column, int $now): string {
        return "($column = 0 OR ($column > 1 AND $column <= $now))";
    }

    /**
     * A grade that may be hidden from the viewer.
     *
     * @param string $item Alias of grade_items
     * @param string $grade Alias of grade_grades
     * @param string $sql Expression
     * @param bool $total Whether it sums up others
     * @return \Closure
     */
    private function grade(string $item, string $grade, string $sql, bool $total = false): \Closure {
        return function (param_bag $bag, access $access) use ($item, $grade, $sql, $total): string {
            $hidden = $access->in_courses($bag, 'c.id', 'moodle/grade:viewhidden');
            if ($hidden === access::YES) {
                return $sql;
            }
            $shown = self::shown("COALESCE($item.hidden, 0)", $this->now) . ' AND '
                . self::shown("COALESCE($grade.hidden, 0)", $this->now);
            if ($total) {
                // A total gives a hidden part away when the other parts are known.
                $shown .= ' AND NOT EXISTS (SELECT 1 FROM {grade_items} hgi WHERE hgi.courseid = c.id
                                                   AND NOT ' . self::shown('hgi.hidden', $this->now) . ')
                            AND NOT EXISTS (SELECT 1 FROM {grade_grades} hgg JOIN {grade_items} hgj ON hgj.id = hgg.itemid
                                             WHERE hgj.courseid = c.id AND hgg.userid = u.id
                                                   AND NOT ' . self::shown('hgg.hidden', $this->now) . ')';
            }
            return "CASE WHEN ($shown) OR $hidden THEN $sql ELSE NULL END";
        };
    }

    /**
     * Grade, percentage, passed and time of grading.
     *
     * @param string $item
     * @param string $grade
     * @param array $joins
     * @param bool $total
     */
    private function grade_columns(string $item, string $grade, array $joins, bool $total): void {
        $capability = ['moodle/grade:viewall'];
        $this->add(
            'g_grade',
            'grades',
            field::NUMBER,
            $this->grade($item, $grade, "$grade.finalgrade", $total),
            $joins,
            $capability
        );
        // Totals have a maximum of their own for each person, because work that is not marked yet may be left out.
        $istotal = "$item.itemtype IN ('course', 'category') AND $item.calculation IS NULL";
        $max = "CASE WHEN $istotal THEN $grade.rawgrademax ELSE $item.grademax END";
        $min = "CASE WHEN $istotal THEN $grade.rawgrademin ELSE $item.grademin END";
        $own = $this->grade($item, $grade, $max, $total);
        $highest = fn(param_bag $bag, access $access): string => "COALESCE({$own($bag, $access)}, $item.grademax)";
        $this->add('g_max', 'grades', field::NUMBER, $highest, $joins, $capability);
        $this->add('g_percent', 'grades', field::PERCENT, $this->grade(
            $item,
            $grade,
            "($grade.finalgrade - ($min)) * 100.0 / NULLIF(($max) - ($min), 0)",
            $total
        ), $joins, $capability);
        $this->add(
            'g_passed',
            'grades',
            field::ENUM,
            $this->grade($item, $grade, "CASE WHEN $grade.finalgrade IS NULL THEN 'notgraded'
            WHEN $item.gradepass IS NULL OR $item.gradepass = 0 THEN 'nopassgrade'
            WHEN $grade.finalgrade >= $item.gradepass THEN 'passed' ELSE 'failed' END", $total),
            $joins,
            $capability,
            ['passed', 'failed', 'notgraded', 'nopassgrade']
        );
    }

    /**
     * Course total and grading by the staff of the course.
     */
    private function total_fields(): void {
        global $DB;
        $this->grade_columns('gic', 'ggc', ['total'], true);
        $this->add(
            'b_badges',
            'credentials',
            field::TEXT,
            '(SELECT ' . $DB->sql_group_concat('b.name', ', ', 'b.name') . '
            FROM {badge_issued} bi JOIN {badge} b ON b.id = bi.badgeid WHERE bi.userid = u.id AND b.courseid = c.id)',
            [],
            ['moodle/badges:viewawarded']
        );
        $this->add('b_certificates', 'credentials', field::NUMBER, '(SELECT COUNT(1) FROM (' . credentials::union(false) . ') ci
            WHERE ci.userid = u.id AND ci.courseid = c.id)');
    }

    /**
     * One activity of a learner.
     */
    private function activity_fields(): void {
        global $DB;
        $types = $names = [];
        $tables = $DB->get_tables();
        foreach ($DB->get_records_menu('modules', ['visible' => 1], 'name', 'id, name') as $name) {
            if (in_array($name, $tables, true) && get_string_manager()->string_exists('pluginname', $name)) {
                $types[$name] = get_string('modulename', $name);
                // The name is in the table of each module. Only the branch of the row is worked out.
                $names[] = "WHEN '$name' THEN (SELECT n.name FROM {{$name}} n WHERE n.id = cm.instance)";
            }
        }
        $this->add('m_name', 'activity', field::TEXT, 'CASE m.name ' . implode(' ', $names) . ' ELSE NULL END');
        $this->add('m_type', 'activity', field::ENUM, 'm.name', [], [], $types);
        $this->add('m_idnumber', 'activity', field::TEXT, 'cm.idnumber');
        // State 4 means failed with a hidden grade. It is shown as not completed, as on the page of the course.
        $this->add(
            'm_state',
            'activity',
            field::ENUM,
            "CASE WHEN cm.completion = 0 THEN 'nottracked'
            WHEN cmc.completionstate = 1 THEN 'done' WHEN cmc.completionstate = 2 THEN 'donepassed'
            WHEN cmc.completionstate = 3 THEN 'donefailed' ELSE 'notdone' END",
            ['activitycompletion'],
            [],
            ['done', 'donepassed', 'donefailed', 'notdone', 'nottracked']
        );
        $this->add('m_timecompleted', 'activity', field::DATE, 'CASE WHEN cmc.completionstate IN (1, 2, 3) THEN cmc.timemodified
            ELSE NULL END', ['activitycompletion']);
        $this->add('m_expected', 'activity', field::DATE, 'cm.completionexpected');
        $this->grade_columns('gi', 'gg', ['activitygrade'], false);
        $this->add('m_attempts', 'activity', field::NUMBER, self::attempts_sql(), [], ['moodle/grade:viewall']);
        $quiz = fn(string $what) => "(SELECT $what FROM {quiz_attempts} qa WHERE qa.quiz = cm.instance AND qa.userid = u.id
            AND qa.preview = 0 AND qa.state = 'finished')";
        $grading = ['moodle/grade:viewall'];
        $this->add('m_submitted', 'grading', field::DATE, "CASE m.name WHEN 'assign' THEN sub.timemodified
            WHEN 'quiz' THEN {$quiz('MAX(qa.timefinish)')} ELSE NULL END", ['submission'], $grading);
        // With anonymous marking the time of grading would tell whose work was marked.
        $open = '(asg.blindmarking = 0 OR asg.revealidentities = 1)';
        $this->add('m_graded', 'grading', field::DATE, "CASE WHEN $open AND ag.timemodified >= sub.timemodified
            THEN ag.timemodified ELSE NULL END", ['submission'], $grading);
        $this->add('m_turnaround', 'grading', field::DAYS, "CASE WHEN $open AND ag.timemodified >= sub.timemodified
            THEN ag.timemodified - sub.timemodified ELSE NULL END", ['submission'], $grading);
        $this->add('m_grader', 'grading', field::TEXT, function (param_bag $bag) use ($open): string {
            $name = $bag->named(...\core_user\fields::get_sql_fullname('mk'));
            return "CASE WHEN $open AND mk.id IS NOT NULL THEN $name ELSE NULL END";
        }, ['submission', 'marker'], $grading);
        $waiting = self::waiting_sql();
        $this->add(
            'm_waiting',
            'grading',
            field::DAYS,
            "CASE WHEN $waiting > 0 THEN {$this->now} - $waiting ELSE NULL END",
            ['submission'],
            $grading
        );
    }

    /**
     * Time since when something waits for a mark: a submitted assignment, or a quiz attempt with a question marked by hand.
     *
     * @return string
     */
    public static function waiting_sql(): string {
        return "(CASE m.name WHEN 'assign' THEN CASE WHEN asg.grade <> 0 AND (asg.blindmarking = 0 OR asg.revealidentities = 1)
                AND (ag.id IS NULL OR ag.timemodified < sub.timemodified) THEN sub.timemodified ELSE NULL END
            WHEN 'quiz' THEN (SELECT MIN(qw.timefinish) FROM {quiz_attempts} qw WHERE qw.quiz = cm.instance AND qw.userid = u.id
                AND qw.preview = 0 AND qw.state = 'finished' AND qw.sumgrades IS NULL) ELSE NULL END)";
    }

    /**
     * Number of attempts, for activities that count them.
     *
     * @return string
     */
    public static function attempts_sql(): string {
        global $DB;
        $sources = [
            'quiz' => ['quiz_attempts', "n.quiz = cm.instance AND n.userid = u.id AND n.preview = 0 AND n.state = 'finished'"],
            'assign' => ['assign_submission', "n.assignment = cm.instance AND n.userid = u.id AND n.status = 'submitted'"],
            'lesson' => ['lesson_grades', 'n.lessonid = cm.instance AND n.userid = u.id'],
            'scorm' => ['scorm_attempt', 'n.scormid = cm.instance AND n.userid = u.id'],
            'h5pactivity' => ['h5pactivity_attempts', 'n.h5pactivityid = cm.instance AND n.userid = u.id'],
        ];
        $tables = $DB->get_tables();
        $sql = '';
        foreach ($sources as $name => [$table, $where]) {
            if (in_array($table, $tables, true)) {
                $sql .= " WHEN '$name' THEN (SELECT COUNT(1) FROM {{$table}} n WHERE $where)";
            }
        }
        return "CASE m.name $sql ELSE NULL END";
    }

    /**
     * One item of the gradebook.
     */
    private function grade_fields(): void {
        $this->add('i_name', 'grades', field::TEXT, function (param_bag $bag): string {
            $total = $bag->add(get_string('coursetotal', 'grades'));
            return "CASE gi.itemtype WHEN 'course' THEN $total WHEN 'category' THEN gcn.fullname ELSE gi.itemname END";
        }, ['gradecategory']);
        $this->add('i_type', 'grades', field::ENUM, 'gi.itemtype', [], [], ['mod', 'category', 'course', 'manual']);
        $this->grade_columns('gi', 'gg', [], false);
        $this->add(
            'i_timegraded',
            'grades',
            field::DATE,
            $this->grade('gi', 'gg', 'gg.timemodified'),
            [],
            ['moodle/grade:viewall']
        );
    }

    /**
     * One badge or certificate.
     */
    private function credential_fields(): void {
        $this->add('r_name', 'credentials', field::TEXT, 'cr.name');
        $this->add('r_source', 'credentials', field::ENUM, 'cr.source', [], [], credentials::sources());
        $this->add('r_issued', 'credentials', field::DATE, 'cr.timeissued');
        $this->expiry_fields('cr.timeexpires', []);
    }
}
