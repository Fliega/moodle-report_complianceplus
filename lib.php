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
 * Functions that Moodle calls.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_complianceplus\local\access;
use report_complianceplus\local\audit_log;
use report_complianceplus\local\file_store;

/**
 * Link in the reports of a course.
 *
 * @param navigation_node $navigation
 * @param stdClass $course
 * @param context $context
 */
function report_complianceplus_extend_navigation_course(navigation_node $navigation, stdClass $course, context $context): void {
    if ($course->id != SITEID && has_capability(access::VIEW, $context)) {
        $navigation->add(
            get_string('pluginname', 'report_complianceplus'),
            new \core\url('/report/complianceplus/index.php', ['contextid' => $context->id]),
            navigation_node::TYPE_SETTING,
            null,
            'report_complianceplus',
            new pix_icon('i/report', '')
        );
    }
}

/**
 * Link in the menu of a category, for people who are responsible for a department.
 *
 * @param navigation_node $navigation
 * @param context $context
 */
function report_complianceplus_extend_navigation_category_settings(navigation_node $navigation, context $context): void {
    if (has_capability(access::VIEW, $context)) {
        $navigation->add(
            get_string('pluginname', 'report_complianceplus'),
            new \core\url('/report/complianceplus/index.php', ['contextid' => $context->id]),
            navigation_node::TYPE_SETTING,
            null,
            'report_complianceplus',
            new pix_icon('i/report', '')
        );
    }
}

/**
 * Sends a finished file to the person who has asked for it.
 *
 * @param stdClass $course
 * @param stdClass|null $cm
 * @param context $context
 * @param string $filearea
 * @param array $args Id of the request and name of the file
 * @param bool $forcedownload
 * @param array $options
 * @return bool False when there is no such file
 */
function report_complianceplus_pluginfile(
    $course,
    $cm,
    $context,
    string $filearea,
    array $args,
    bool $forcedownload,
    array $options = []
): bool {
    global $DB, $USER;
    require_login();
    $record = $DB->get_record('report_complianceplus_packets', ['id' => (int) array_shift($args), 'contextid' => $context->id]);
    if ($filearea !== 'files' || !$record || !file_store::can_download($record, (int) $USER->id)) {
        return false;
    }
    $file = get_file_storage()->get_file($context->id, 'report_complianceplus', 'files', $record->id, '/', (string) end($args));
    if (!$file || $file->is_directory()) {
        return false;
    }
    audit_log::add($context, 'download', 'sent', (int) $USER->id, (int) $record->row_count, ['packetid' => $record->id,
        'checksum' => $record->checksum]);
    // Always as a download: a report in HTML must not run on the address of the site.
    send_stored_file($file, 0, 0, true, $options);
}
