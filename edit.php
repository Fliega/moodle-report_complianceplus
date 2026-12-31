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
 * Report builder.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_complianceplus\local\access;
use report_complianceplus\local\definition;
use report_complianceplus\local\page;
use report_complianceplus\local\presets;
use report_complianceplus\local\report_store;

// phpcs:ignore moodle.Files.RequireLogin.Missing -- The class page calls require_login() for the course of the request.
require(__DIR__ . '/../../config.php');

$id = optional_param('id', 0, PARAM_INT);
$copy = optional_param('copy', 0, PARAM_INT);
$preset = optional_param('preset', '', PARAM_ALPHA);
$context = page::start('index', optional_param('contextid', 0, PARAM_INT), array_filter(['id' => $id, 'copy' => $copy,
    'preset' => $preset]), 'edit');
$record = null;
$name = $description = '';
$definition = ['rowtype' => 'enrolment', 'columns' => [], 'filters' => [], 'sort' => [], 'match' => 'all', 'learnersonly' => true,
    'cohortid' => 0];
if ($id || $copy) {
    $record = report_store::get($id ?: $copy, $context, (int) $USER->id);
    $definition = definition::from_record($record)->export();
    $name = $id ? $record->name : get_string('copyof', 'report_complianceplus', $record->name);
    $description = (string) $record->description;
} else if (in_array($preset, presets::KEYS, true)) {
    $definition = presets::definition($preset)->export();
    $name = get_string("preset_$preset", 'report_complianceplus');
}
if ($id && !report_store::can_edit($record, (int) $USER->id)) {
    throw new \required_capability_exception($context, access::BUILD, 'nopermissions', '');
} else if (!$id) {
    require_capability(access::BUILD, $context);
}
$cohorts = [];
$names = access::cohorts((int) $USER->id);
$chosen = (int) $definition['cohortid'];
if ($chosen && !isset($names[$chosen])) {
    // Somebody else has chosen it. It stays, without its name.
    $names[$chosen] = get_string('cohort_unknown', 'report_complianceplus');
}
foreach ($names as $cohortid => $cohort) {
    $cohorts[] = ['id' => $cohortid, 'name' => $cohort, 'selected' => $cohortid === $chosen];
}
$rowtypes = [];
foreach (definition::ROWTYPES as $rowtype) {
    $rowtypes[] = ['key' => $rowtype, 'name' => get_string("rowtype_$rowtype", 'report_complianceplus'),
        'description' => get_string("rowtype_{$rowtype}_desc", 'report_complianceplus'),
        'selected' => $rowtype === $definition['rowtype']];
}
$back = $id ? new \core\url('/report/complianceplus/view.php', ['id' => $id, 'contextid' => $context->id])
    : new \core\url('/report/complianceplus/index.php', ['contextid' => $context->id]);
$title = get_string($id ? 'builder_edit' : 'builder_new', 'report_complianceplus');

$PAGE->requires->js_call_amd('report_complianceplus/builder', 'init');
$PAGE->set_title($title . \moodle_page::TITLE_SEPARATOR . get_string('pluginname', 'report_complianceplus'));
echo page::header('index', $context, $title, get_string('builder_desc', 'report_complianceplus'));
echo $OUTPUT->render_from_template('report_complianceplus/builder', [
    'id' => $id,
    'contextid' => $context->id,
    'name' => $name,
    'description' => $description,
    'shared' => $id ? (bool) $record->is_public : false,
    'definition' => json_encode($definition, JSON_THROW_ON_ERROR),
    'rowtypes' => $rowtypes,
    'cohorts' => $cohorts,
    'hascohorts' => (bool) $cohorts,
    'learnersonly' => $definition['learnersonly'],
    'matchany' => $definition['match'] === 'any',
    'backurl' => $back->out(false),
]);
echo $OUTPUT->footer();
