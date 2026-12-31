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
 * Web services.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'report_complianceplus_list_fields' => [
        'classname' => \report_complianceplus\external\list_fields::class,
        'description' => 'Fields that the report builder offers',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'report/complianceplus:view',
    ],
    'report_complianceplus_list_reports' => [
        'classname' => \report_complianceplus\external\list_reports::class,
        'description' => 'Reports that can be opened',
        'type' => 'read',
        'ajax' => false,
        'capabilities' => 'report/complianceplus:view',
    ],
    'report_complianceplus_get_report_data' => [
        'classname' => \report_complianceplus\external\get_report_data::class,
        'description' => 'One page of a report',
        'type' => 'read',
        'ajax' => false,
        'capabilities' => 'report/complianceplus:view',
    ],
    'report_complianceplus_preview_report' => [
        'classname' => \report_complianceplus\external\preview_report::class,
        'description' => 'First rows of a report that is being built',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'report/complianceplus:build',
    ],
    'report_complianceplus_save_report' => [
        'classname' => \report_complianceplus\external\save_report::class,
        'description' => 'Create or change a report',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'report/complianceplus:build',
    ],
    'report_complianceplus_delete_report' => [
        'classname' => \report_complianceplus\external\delete_report::class,
        'description' => 'Delete a report',
        'type' => 'write',
        'ajax' => false,
        'capabilities' => 'report/complianceplus:build',
    ],
    'report_complianceplus_request_packet' => [
        'classname' => \report_complianceplus\external\request_packet::class,
        'description' => 'Order an audit packet',
        'type' => 'write',
        'ajax' => false,
        'capabilities' => 'report/complianceplus:exportall',
    ],
    'report_complianceplus_get_packet' => [
        'classname' => \report_complianceplus\external\get_packet::class,
        'description' => 'State and address of an ordered file',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'report/complianceplus:exportall',
    ],
    'report_complianceplus_get_overview' => [
        'classname' => \report_complianceplus\external\get_overview::class,
        'description' => 'Figures of the start page',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'report/complianceplus:view',
    ],
];
