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
 * Checks whether a packet is unchanged. Everybody with an account may ask: the answer tells no more than the file itself.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_complianceplus\form\verify_form;
use report_complianceplus\local\formatter;
use report_complianceplus\local\signer;

require(__DIR__ . '/../../config.php');

require_login(null, false);
if (isguestuser()) {
    throw new \moodle_exception('noguest');
}
$PAGE->set_context(\context_system::instance());
$PAGE->set_url('/report/complianceplus/verify.php');
$PAGE->set_pagelayout('report');
$PAGE->add_body_class('path-report-complianceplus');
$PAGE->set_title(get_string('verify', 'report_complianceplus'));
$PAGE->set_heading(get_string('pluginname', 'report_complianceplus'));

$form = new verify_form();
$result = null;
if ($form->get_data() && ($path = $form->save_temp_file('packet'))) {
    $check = signer::check($path);
    unlink($path);
    $packet = $check['packet'];
    $result = [
        'good' => $check['result'] === 'match',
        'changed' => $check['result'] === 'changed',
        'title' => get_string("verify_$check[result]", 'report_complianceplus'),
        'text' => get_string("verify_$check[result]_desc", 'report_complianceplus'),
        'reference' => $packet ? $packet->reference : '',
        'created' => $packet ? formatter::date((int) $packet->timecreated) : '',
        'files' => array_map(fn($file) => ['name' => $file[0], 'good' => $file[1]], $check['files']),
        'hasfiles' => (bool) $check['files'],
    ];
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('report_complianceplus/verify', ['form' => $form->render(), 'result' => $result]);
echo $OUTPUT->footer();
