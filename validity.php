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
 * How long completion of a course is valid.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_complianceplus\local\page;
use report_complianceplus\local\support;
use report_complianceplus\local\validity;

// phpcs:ignore moodle.Files.RequireLogin.Missing -- The class page calls require_login() for the course of the request.
require(__DIR__ . '/../../config.php');

$search = trim(optional_param('search', '', PARAM_RAW));
$pagenumber = max(0, optional_param('page', 0, PARAM_INT));
$context = page::start('validity', optional_param('contextid', 0, PARAM_INT), array_filter(['search' => $search,
    'page' => $pagenumber]));
if (data_submitted()) {
    require_sesskey();
    $changed = validity::save_page(
        optional_param_array('days', [], PARAM_RAW_TRIMMED),
        $context,
        optional_param_array('was', [], PARAM_RAW_TRIMMED)
    );
    redirect(
        $PAGE->url,
        get_string('validity_saved', 'report_complianceplus', $changed),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}
[$courses, $total] = validity::courses($context, $search, $pagenumber);
echo page::header('validity', $context, '', get_string('validity_desc', 'report_complianceplus'));
echo $OUTPUT->render_from_template('report_complianceplus/validity', [
    'action' => $PAGE->url->out(false),
    'searchurl' => (new \core\url('/report/complianceplus/validity.php'))->out(false),
    'contextid' => $context->id,
    'sesskey' => sesskey(),
    'search' => $search,
    'showsearch' => $context->contextlevel != CONTEXT_COURSE,
    'courses' => $courses,
    'hascourses' => (bool) $courses,
    'max' => validity::MAXDAYS,
    'default' => validity::default_days() ? get_string('limitdays', 'report_complianceplus', validity::default_days())
        : get_string('value_noexpiry', 'report_complianceplus'),
    'notice' => support::notice('general', 'integration'),
    'pages' => $OUTPUT->paging_bar($total, $pagenumber, validity::PERPAGE, new \core\url($PAGE->url, ['page' => null])),
]);
echo $OUTPUT->footer();
