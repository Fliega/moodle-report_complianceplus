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
 * Sends a report as a file, or orders it when it is large.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_complianceplus\event\packet_exported;
use report_complianceplus\local\access;
use report_complianceplus\local\audit_log;
use report_complianceplus\local\exporter;
use report_complianceplus\local\file_store;
use report_complianceplus\local\query;
use report_complianceplus\local\request;

// phpcs:ignore moodle.Files.RequireLogin.Missing -- The class page calls require_login() for the course of the request.
require(__DIR__ . '/../../config.php');

require_sesskey();
$request = request::read('export');
$context = $request->context;
require_capability(access::EXPORT, $context);
$format = required_param('format', PARAM_ALPHA);
if (!isset(exporter::formats()[$format])) {
    throw new \moodle_exception('error_format', 'report_complianceplus');
}
$query = new query($request->definition, new access((int) $USER->id, $context));
$count = $query->count();
$reportid = (int) ($request->record->id ?? 0);
if ($count > max(1, (int) get_config('report_complianceplus', 'directrows'))) {
    file_store::request('export', $context, ['name' => $request->name(), 'format' => $format,
        'definition' => $request->definition->export()], $reportid);
    redirect(
        new \core\url('/report/complianceplus/packets.php', ['contextid' => $context->id]),
        get_string('export_ordered', 'report_complianceplus'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}
audit_log::add(
    $context,
    'export',
    'sent',
    (int) $USER->id,
    $count,
    ['reportid' => $reportid, 'detail' => "$format: {$request->name()}"]
);
packet_exported::create([
    'context' => $context,
    'other' => ['packetid' => 0, 'type' => 'export', 'rows' => $count, 'format' => $format],
])->trigger();
\core\session\manager::write_close();
exporter::send($query, $request->name(), $format);
