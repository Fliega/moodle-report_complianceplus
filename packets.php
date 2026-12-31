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
 * Audit packets and ordered files.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_complianceplus\form\packet_form;
use report_complianceplus\local\access;
use report_complianceplus\local\file_store;
use report_complianceplus\local\formatter;
use report_complianceplus\local\packet\builder;
use report_complianceplus\local\page;
use report_complianceplus\local\support;

// phpcs:ignore moodle.Files.RequireLogin.Missing -- The class page calls require_login() for the course of the request.
require(__DIR__ . '/../../config.php');

$context = page::start('packets', optional_param('contextid', 0, PARAM_INT));
$form = new packet_form($PAGE->url->out(false), ['contextid' => $context->id, 'cohorts' => access::cohorts((int) $USER->id)]);
if ($data = $form->get_data()) {
    $day = fn($time) => $time ? userdate($time, '%Y-%m-%d', 99, false, false) : '';
    file_store::request('packet', $context, builder::clean(['from' => $day($data->from), 'to' => $day($data->to)] + (array) $data));
    redirect($PAGE->url, get_string('packet_ordered', 'report_complianceplus'), null, \core\output\notification::NOTIFY_SUCCESS);
}
$files = [];
$waiting = false;
foreach (file_store::of_user((int) $USER->id) as $record) {
    $open = in_array($record->status, ['waiting', 'running']);
    $waiting = $waiting || $open;
    $params = json_decode((string) $record->params_json, true) ?: [];
    $files[] = [
        'id' => $record->id,
        'reference' => $record->reference,
        'name' => $params['title'] ?? $params['name'] ?? (string) $record->filename,
        'kind' => get_string("type_$record->kind", 'report_complianceplus'),
        'status' => get_string("filestatus_$record->status", 'report_complianceplus'),
        'open' => $open,
        'error' => (string) $record->error,
        'rows' => $record->status === 'ready' || $record->status === 'expired' ? format_float($record->row_count, 0) : '',
        'created' => formatter::date((int) $record->timecreated),
        'expires' => $record->status === 'ready' ? formatter::date((int) $record->timeexpires) : '',
        'url' => file_store::can_download($record, (int) $USER->id) ? file_store::url($record)->out(false) : '',
        'checksum' => (string) $record->checksum,
    ];
}
if ($waiting) {
    $PAGE->requires->js_call_amd('report_complianceplus/files', 'init');
}
echo page::header('packets', $context, '', get_string('packets_desc', 'report_complianceplus'));
echo $OUTPUT->render_from_template('report_complianceplus/packets', [
    'form' => $form->render(),
    'files' => $files,
    'hasfiles' => (bool) $files,
    'verifyurl' => (new \core\url('/report/complianceplus/verify.php'))->out(false),
    'notice' => support::notice('packets', 'feature'),
]);
echo $OUTPUT->footer();
