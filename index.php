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
 * Start page: figures, ready-made reports and saved reports.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_complianceplus\local\access;
use report_complianceplus\local\formatter;
use report_complianceplus\local\page;
use report_complianceplus\local\presets;
use report_complianceplus\local\report_store;

// phpcs:ignore moodle.Files.RequireLogin.Missing -- The class page calls require_login() for the course of the request.
require(__DIR__ . '/../../config.php');

$context = page::start('index', optional_param('contextid', 0, PARAM_INT));
$canbuild = has_capability(access::BUILD, $context);
$url = fn(string $script, array $params = []) => (new \core\url(
    "/report/complianceplus/$script.php",
    ['contextid' => $context->id] + $params
))->out(false);

if (optional_param('delete', 0, PARAM_INT) && data_submitted()) {
    require_sesskey();
    $id = required_param('delete', PARAM_INT);
    // After a second click on "Delete" there is nothing left to do.
    if ($DB->record_exists('report_complianceplus_defs', ['id' => $id])) {
        report_store::delete(report_store::get($id, $context, (int) $USER->id));
    }
    redirect($PAGE->url, get_string('report_deleted', 'report_complianceplus'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$reports = [];
$records = report_store::visible($context, (int) $USER->id);
$owners = [];
foreach ($DB->get_records_list('user', 'id', array_unique(array_column($records, 'ownerid'))) as $owner) {
    $owners[$owner->id] = fullname($owner);
}
foreach ($records as $record) {
    $name = formatter::name($record->name, $context);
    $reports[] = [
        'id' => $record->id,
        'name' => $name,
        'description' => formatter::name((string) $record->description, $context),
        'rowtype' => get_string("rowtype_$record->rowtype", 'report_complianceplus'),
        'owner' => $owners[$record->ownerid] ?? '-',
        'shared' => (bool) $record->is_public,
        'modified' => formatter::date((int) $record->timemodified),
        'url' => $url('view', ['id' => $record->id]),
        'editurl' => report_store::can_edit($record, (int) $USER->id) ? $url('edit', ['id' => $record->id]) : '',
        'copyurl' => $canbuild ? $url('edit', ['copy' => $record->id]) : '',
        // The dialogue of Moodle takes HTML.
        'confirm' => get_string('report_delete_confirm', 'report_complianceplus', s($name)),
    ];
}
$presets = [];
foreach (presets::KEYS as $key) {
    $presets[] = [
        'key' => $key,
        'name' => get_string("preset_$key", 'report_complianceplus'),
        'url' => $url('view', ['preset' => $key]),
        'description' => get_string("preset_{$key}_desc", 'report_complianceplus'),
    ];
}
$assigned = has_capability(access::VIEWALL, $context)
    || $DB->record_exists('report_complianceplus_scopes', ['userid' => $USER->id]);
$until = (int) get_config('report_complianceplus', 'usageuntil');

$PAGE->requires->js_call_amd('report_complianceplus/overview', 'init');
echo page::header('index', $context);
echo $OUTPUT->render_from_template('report_complianceplus/index', [
    'contextid' => $context->id,
    'sesskey' => sesskey(),
    'action' => $PAGE->url->out(false),
    'newurl' => $canbuild ? $url('edit') : '',
    'presets' => $presets,
    'reports' => $reports,
    'hasreports' => (bool) $reports,
    'nolearners' => !$assigned,
    'seattime' => $until ? get_string('seattime_until', 'report_complianceplus', formatter::date($until))
        : get_string('seattime_never', 'report_complianceplus'),
]);
echo $OUTPUT->footer();
