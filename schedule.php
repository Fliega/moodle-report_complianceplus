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
 * Creates or changes a delivery or an alert.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_complianceplus\form\schedule_form;
use report_complianceplus\local\access;
use report_complianceplus\local\formatter;
use report_complianceplus\local\page;
use report_complianceplus\local\report_store;
use report_complianceplus\local\schedule_store;
use report_complianceplus\local\webhook;

// phpcs:ignore moodle.Files.RequireLogin.Missing -- The class page calls require_login() for the course of the request.
require(__DIR__ . '/../../config.php');

$id = optional_param('id', 0, PARAM_INT);
$kind = optional_param('kind', 'alert', PARAM_ALPHA) === 'delivery' ? 'delivery' : 'alert';
// The kind belongs to the address, else somebody who has to log in again gets the form of an alert for a new delivery.
$params = $id ? ['id' => $id] : ['kind' => $kind];
$context = page::start('schedules', optional_param('contextid', 0, PARAM_INT), $params, 'schedule');
$record = $id ? schedule_store::get($id) : null;
if ($record && $record->contextid != $context->id) {
    throw new \moodle_exception('error_noreport', 'report_complianceplus');
}
$kind = $record->kind ?? $kind;
$back = new \core\url('/report/complianceplus/schedules.php', ['contextid' => $context->id]);
$reports = array_map(
    fn($report) => formatter::name($report->name, $context),
    report_store::visible($context, (int) $USER->id)
);
if ($kind === 'delivery' && !$reports) {
    redirect($back, get_string('schedule_noreports', 'report_complianceplus'), null, \core\output\notification::NOTIFY_WARNING);
}
$cohorts = access::cohorts((int) $USER->id);
if ($record && $record->cohortid && !isset($cohorts[$record->cohortid])) {
    $cohorts[(int) $record->cohortid] = get_string('cohort_unknown', 'report_complianceplus');
}
$form = new schedule_form($PAGE->url->out(false), ['contextid' => $context->id, 'id' => $id, 'kind' => $kind, 'reports' => $reports,
    'people' => schedule_store::candidates($context), 'cohorts' => $cohorts, 'haswebhook' => $record && webhook::ready($record)]);
if ($record) {
    $rule = json_decode((string) $record->threshold_json, true) ?: [];
    $form->set_data(['rule' => $rule['kind'] ?? '', 'limit' => $rule['limit'] ?? '',
        'recipients' => schedule_store::recipient_ids($id)] + (array) $record);
}
if ($form->is_cancelled()) {
    redirect($back);
}
$secret = null;
if ($data = $form->get_data()) {
    $data->kind = $kind;
    [, $secret] = schedule_store::save($record, $context, $data);
    if (!$secret) {
        redirect($back, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}
$title = get_string($kind . ($record ? '_edit' : '_new'), 'report_complianceplus');
$PAGE->set_title($title . \moodle_page::TITLE_SEPARATOR . get_string('pluginname', 'report_complianceplus'));
echo page::header('schedules', $context, $title);
if ($secret) {
    // Shown this one time only; the database holds it encrypted.
    echo $OUTPUT->render_from_template('report_complianceplus/secret', ['secret' => $secret, 'url' => $back->out(false)]);
} else {
    echo html_writer::div($form->render(), 'cplus-card cplus-form');
}
echo $OUTPUT->footer();
