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
 * Whose learners a person may see.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_complianceplus\form\scope_form;
use report_complianceplus\local\page;
use report_complianceplus\local\scope_store;
use report_complianceplus\local\support;

// phpcs:ignore moodle.Files.RequireLogin.Missing -- The class page calls require_login() for the course of the request.
require(__DIR__ . '/../../config.php');

$pagenumber = max(0, optional_param('page', 0, PARAM_INT));
$context = page::start('scopes', 0, $pagenumber ? ['page' => $pagenumber] : []);
if (data_submitted() && optional_param('remove', 0, PARAM_INT)) {
    require_sesskey();
    scope_store::set(required_param('remove', PARAM_INT), required_param('cohortid', PARAM_INT), false);
    redirect($PAGE->url, get_string('scopes_removed', 'report_complianceplus'), null, \core\output\notification::NOTIFY_SUCCESS);
}
$form = new scope_form($PAGE->url->out(false));
if ($data = $form->get_data()) {
    foreach ((array) $data->cohortids as $cohortid) {
        scope_store::set((int) $data->userid, (int) $cohortid, true);
    }
    redirect($PAGE->url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}
$people = array_map(function (array $row): array {
    $cohorts = [];
    foreach ($row['cohorts'] as $id => $name) {
        $cohorts[] = ['id' => $id, 'name' => $name, 'remove' => get_string(
            'scopes_remove',
            'report_complianceplus',
            (object) ['cohort' => $name, 'person' => $row['person']]
        )];
    }
    return ['cohorts' => $cohorts] + $row;
}, scope_store::people($pagenumber * 50, 50));
echo page::header('scopes', $context, '', get_string('scopes_desc', 'report_complianceplus'));
echo $OUTPUT->render_from_template('report_complianceplus/scopes', [
    'form' => $form->render(),
    'action' => $PAGE->url->out(false),
    'sesskey' => sesskey(),
    'people' => $people,
    'haspeople' => (bool) $people,
    'notice' => support::notice('general', 'integration'),
    'pages' => $OUTPUT->paging_bar(scope_store::count(), $pagenumber, 50, new \core\url('/report/complianceplus/scopes.php')),
]);
echo $OUTPUT->footer();
