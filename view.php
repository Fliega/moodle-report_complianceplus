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
 * Shows a report.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_complianceplus\local\access;
use report_complianceplus\local\exporter;
use report_complianceplus\local\page;
use report_complianceplus\local\query;
use report_complianceplus\local\report_store;
use report_complianceplus\local\request;
use report_complianceplus\local\table;

// phpcs:ignore moodle.Files.RequireLogin.Missing -- The class page calls require_login() for the course of the request.
require(__DIR__ . '/../../config.php');

$page = max(0, optional_param('page', 0, PARAM_INT));
$request = request::read('view');
$context = $request->context;
$query = new query($request->definition, new access((int) $USER->id, $context));
if ($request->record && !$page) {
    report_store::trigger(\report_complianceplus\event\report_viewed::class, $request->record, $context);
}
$total = $query->count();
$last = max(0, (int) ceil($total / table::PERPAGE) - 1);
$page = min($page, $last);

$own = $request->record ? ['id' => $request->record->id] : ['preset' => $request->preset];
$canbuild = has_capability(access::BUILD, $context);
$edit = $request->record && report_store::can_edit($request->record, (int) $USER->id);
$formats = [];
foreach (has_capability(access::EXPORT, $context) ? exporter::formats() : [] as $key => $name) {
    $formats[] = ['key' => $key, 'name' => $name];
}
$hidden = [['name' => 'sesskey', 'value' => sesskey()], ['name' => 'contextid', 'value' => $context->id]];
foreach ($request->params as $name => $value) {
    $hidden[] = ['name' => $name, 'value' => $value];
}
$base = new \core\url('/report/complianceplus/view.php', ['contextid' => $context->id] + $own);

$PAGE->set_title($request->name() . \moodle_page::TITLE_SEPARATOR . get_string('pluginname', 'report_complianceplus'));
echo page::header('index', $context, $request->name(), $request->description());
echo $OUTPUT->render_from_template('report_complianceplus/view', [
    'table' => table::context($query, $page, $base),
    'count' => get_string('rows', 'report_complianceplus', format_float($total, 0)),
    'editurl' => $edit ? (new \core\url('/report/complianceplus/edit.php', ['contextid' => $context->id] + $own))->out(false) : '',
    'copyurl' => $canbuild ? (new \core\url('/report/complianceplus/edit.php', ['contextid' => $context->id]
        + ($request->record ? ['copy' => $request->record->id] : ['preset' => $request->preset])))->out(false) : '',
    'exporturl' => (new \core\url('/report/complianceplus/export.php'))->out(false),
    'formats' => $formats,
    'hasformats' => (bool) $formats,
    'hidden' => $hidden,
    'missing' => (bool) $query->missing,
    'pages' => $OUTPUT->paging_bar($total, $page, table::PERPAGE, $request->url('view')),
]);
echo $OUTPUT->footer();
