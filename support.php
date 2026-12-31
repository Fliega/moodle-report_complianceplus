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
 * Support, roadmap and custom integrations.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_complianceplus\local\page;
use report_complianceplus\local\support;

// phpcs:ignore moodle.Files.RequireLogin.Missing -- The class page calls require_login() for the course of the request.
require(__DIR__ . '/../../config.php');

$context = page::start('support', optional_param('contextid', 0, PARAM_INT));
$links = [];
foreach (support::links() as $key => $url) {
    $links[] = ['url' => $url, 'name' => get_string("notice_link_$key", 'report_complianceplus'),
        'description' => get_string("support_$key", 'report_complianceplus')];
}
echo page::header('support', $context);
echo $OUTPUT->render_from_template('report_complianceplus/support', ['links' => $links]);
echo $OUTPUT->footer();
