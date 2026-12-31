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
 * Settings and the link under Site administration > Reports.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_complianceplus\local\access;

defined('MOODLE_INTERNAL') || die();

$ADMIN->add('reports', new admin_externalpage(
    'report_complianceplus_index',
    new lang_string('pluginname', 'report_complianceplus'),
    new \core\url('/report/complianceplus/index.php'),
    access::VIEW
));

if ($ADMIN->fulltree) {
    $name = 'report_complianceplus/';
    $text = fn(string $key): lang_string => new lang_string($key, 'report_complianceplus');

    $settings->add(new admin_setting_heading($name . 'seattime', $text('setting_seattime'), $text('setting_seattime_desc')));
    $settings->add(new admin_setting_configtext(
        $name . 'sessiontimeout',
        $text('setting_sessiontimeout'),
        $text('setting_sessiontimeout_desc'),
        30,
        '/^([1-9]|[1-9][0-9]|1[0-9][0-9]|2[0-3][0-9]|240)$/',
        5
    ));
    $settings->add(new admin_setting_configtext(
        $name . 'usagehistory',
        $text('setting_usagehistory'),
        $text('setting_usagehistory_desc'),
        730,
        '/^[1-9][0-9]{0,3}$/',
        5
    ));

    $settings->add(new admin_setting_heading($name . 'limits', $text('setting_limits'), ''));
    $settings->add(new admin_setting_configtext(
        $name . 'defaultvalidity',
        $text('setting_defaultvalidity'),
        $text('setting_defaultvalidity_desc'),
        0,
        '/^([0-9]{1,3}|[12][0-9]{3}|3[0-5][0-9]{2}|36[0-5][0-9]|3660)$/',
        5
    ));
    $settings->add(new admin_setting_configtext(
        $name . 'gradingdays',
        $text('setting_gradingdays'),
        $text('setting_gradingdays_desc'),
        7,
        '/^[1-9][0-9]{0,2}$/',
        5
    ));
    $settings->add(new admin_setting_configtext(
        $name . 'directrows',
        $text('setting_directrows'),
        $text('setting_directrows_desc'),
        5000,
        '/^[1-9][0-9]{0,5}$/',
        7
    ));

    $settings->add(new admin_setting_heading($name . 'privacy', $text('setting_privacy'), ''));
    $settings->add(new admin_setting_configtext(
        $name . 'filedays',
        $text('setting_filedays'),
        $text('setting_filedays_desc'),
        30,
        '/^[1-9][0-9]{0,3}$/',
        5
    ));
    $settings->add(new admin_setting_configtext(
        $name . 'logdays',
        $text('setting_logdays'),
        $text('setting_logdays_desc'),
        2555,
        '/^(0|[1-9][0-9]{0,4})$/',
        5
    ));
    $settings->add(new admin_setting_configtextarea(
        $name . 'webhookhosts',
        $text('setting_webhookhosts'),
        $text('setting_webhookhosts_desc'),
        '',
        PARAM_RAW_TRIMMED,
        60,
        4
    ));

    $settings->add(new admin_setting_heading(
        $name . 'project',
        $text('setting_project'),
        \report_complianceplus\local\support::notice('general', 'integration')
    ));
    $settings->add(new admin_setting_configcheckbox(
        $name . 'supportnotices',
        $text('setting_supportnotices'),
        $text('setting_supportnotices_desc'),
        1
    ));
}
