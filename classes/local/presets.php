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
 * Ready-made reports. They can be opened as they are, or be the start of an own report.
 *
 * The figures on the start page use the same definitions as the lists behind them, so both always agree.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class presets {
    /** @var string[] Keys in the order of the page; names are preset_<key>, descriptions preset_<key>_desc. */
    public const KEYS = ['completion', 'expiring', 'overdue', 'inactive', 'waiting', 'audit', 'activities', 'grades',
        'credentials'];

    /** @var int Days without activity before a learner counts as inactive. */
    public const INACTIVEDAYS = 30;

    /**
     * Definition of a ready-made report.
     *
     * @param string $key
     * @return definition
     */
    public static function definition(string $key): definition {
        $active = ['key' => 'e_status', 'op' => 'any', 'value' => ['active']];
        $open = ['key' => 'cc_status', 'op' => 'none', 'value' => ['completed', 'nottracked']];
        $window = ['key' => 'x_window', 'op' => 'any', 'value' => ['window30', 'window60', 'window90']];
        [$rowtype, $columns, $filters, $sort] = match ($key) {
            'completion' => ['enrolment', ['u_fullname', 'u_email', 'c_fullname', 'e_status', 'cc_status', 'cc_progress',
                'cc_timecompleted', 'g_percent', 'a_lastaccess'], [$active], ['u_fullname' => 'asc']],
            'expiring' => ['enrolment', ['u_fullname', 'u_email', 'c_fullname', 'cc_timecompleted', 'x_expires', 'x_daysleft',
                'x_window'], [$active, $window], ['x_expires' => 'asc']],
            'overdue' => ['enrolment', ['u_fullname', 'u_email', 'c_fullname', 'cc_timecompleted', 'x_expires', 'x_daysleft'],
                [$active, ['key' => 'x_overdue', 'op' => 'yes', 'value' => '']], ['x_expires' => 'asc']],
            'inactive' => ['enrolment', ['u_fullname', 'u_email', 'c_fullname', 'a_lastaccess', 'a_inactive', 'cc_progress'],
                [$active, $open, ['key' => 'a_inactive', 'op' => 'atleast', 'value' => (string) self::INACTIVEDAYS]],
                ['a_inactive' => 'desc']],
            'waiting' => ['activity', ['c_fullname', 'm_name', 'm_type', 'u_fullname', 'm_submitted', 'm_waiting'],
                [['key' => 'm_waiting', 'op' => 'atleast', 'value' => (string) self::grading_days()]], ['m_waiting' => 'desc']],
            'audit' => ['enrolment', ['u_fullname', 'u_idnumber', ...self::profile_keys(), 'c_fullname', 'e_timecreated',
                'cc_timecompleted', 'g_percent', 'g_passed', 'a_seattime', 'a_activedays', 'x_expires'],
                [['key' => 'cc_status', 'op' => 'any', 'value' => ['completed']]], ['u_fullname' => 'asc']],
            'activities' => ['activity', ['u_fullname', 'c_fullname', 'm_name', 'm_type', 'm_state', 'm_timecompleted',
            'm_attempts',
                'g_percent'], [$active], ['u_fullname' => 'asc']],
            'grades' => ['grade', ['u_fullname', 'c_fullname', 'i_name', 'i_type', 'g_grade', 'g_max', 'g_percent', 'g_passed',
                'i_timegraded'], [$active], ['u_fullname' => 'asc']],
            'credentials' => ['credential', ['u_fullname', 'u_email', 'r_name', 'r_source', 'c_fullname', 'r_issued', 'x_expires',
                'x_window'], [], ['r_issued' => 'desc']],
        };
        return definition::clean([
            'rowtype' => $rowtype,
            'columns' => array_map(fn($column) => ['key' => $column], $columns),
            'filters' => $filters,
            'sort' => array_map(fn($name, $dir) => ['key' => $name, 'dir' => $dir], array_keys($sort), $sort),
        ]);
    }

    /**
     * Days after which waiting work counts as late.
     *
     * @return int
     */
    public static function grading_days(): int {
        return max(1, (int) (get_config('report_complianceplus', 'gradingdays') ?: 7));
    }

    /**
     * The first profile fields of the site, where licence numbers and employers are usually kept.
     *
     * @return string[]
     */
    public static function profile_keys(): array {
        global $DB;
        $ids = array_keys($DB->get_records('user_info_field', null, 'sortorder, id', 'id', 0, 8));
        return array_map(fn($id) => "profile_$id", $ids);
    }
}
