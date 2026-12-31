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
 * Audit trail: what left the site, when and to whom.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_complianceplus\local\audit_log;
use report_complianceplus\local\page;

// phpcs:ignore moodle.Files.RequireLogin.Missing -- The class page calls require_login() for the course of the request.
require(__DIR__ . '/../../config.php');

$pagenumber = max(0, optional_param('page', 0, PARAM_INT));
$type = optional_param('type', '', PARAM_ALPHA);
$context = page::start('log', optional_param('contextid', 0, PARAM_INT), array_filter(['type' => $type]));
[$entries, $total] = audit_log::page($context, $type, $pagenumber);
$types = [];
foreach (audit_log::TYPES as $key) {
    $types[] = ['key' => $key, 'name' => get_string("type_$key", 'report_complianceplus'), 'selected' => $key === $type];
}
$days = (int) get_config('report_complianceplus', 'logdays');
echo page::header('log', $context, '', get_string($days ? 'log_desc' : 'log_desc_forever', 'report_complianceplus', $days));
echo $OUTPUT->render_from_template('report_complianceplus/log', [
    'contextid' => $context->id,
    'url' => (new \core\url('/report/complianceplus/log.php'))->out(false),
    'types' => $types,
    'entries' => $entries,
    'hasentries' => (bool) $entries,
    'pages' => $OUTPUT->paging_bar($total, $pagenumber, audit_log::PERPAGE, $PAGE->url),
]);
echo $OUTPUT->footer();
