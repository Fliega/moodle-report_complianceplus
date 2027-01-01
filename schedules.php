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
 * Deliveries and alerts.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_complianceplus\local\alert\rule;
use report_complianceplus\local\formatter;
use report_complianceplus\local\page;
use report_complianceplus\local\schedule_store;
use report_complianceplus\local\support;
use report_complianceplus\local\webhook;

// phpcs:ignore moodle.Files.RequireLogin.Missing -- The class page calls require_login() for the course of the request.
require(__DIR__ . '/../../config.php');

$context = page::start('schedules', optional_param('contextid', 0, PARAM_INT));
if (data_submitted() && ($action = optional_param('action', '', PARAM_ALPHA))) {
    require_sesskey();
    $id = required_param('id', PARAM_INT);
    if ($action === 'delete' && !$DB->record_exists('report_complianceplus_sched', ['id' => $id])) {
        // The second of two clicks, or somebody else was faster.
        redirect($PAGE->url, get_string('schedule_deleted', 'report_complianceplus'));
    }
    $sched = schedule_store::get($id);
    $message = 'schedule_deleted';
    if ($action === 'delete') {
        schedule_store::delete($sched);
    } else if ($action === 'pause' || $action === 'resume') {
        schedule_store::enable($sched, $action === 'resume');
        $message = $action === 'resume' ? 'schedule_resumed' : 'schedule_paused';
    } else if ($action === 'test') {
        try {
            webhook::send($sched, \context::instance_by_id($sched->contextid), 'test', 0, []);
            $message = 'schedule_tested';
        } catch (\moodle_exception $e) {
            redirect($PAGE->url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
        }
    }
    redirect($PAGE->url, get_string($message, 'report_complianceplus'), null, \core\output\notification::NOTIFY_SUCCESS);
}
$url = fn(array $params) => (new \core\url(
    '/report/complianceplus/schedule.php',
    ['contextid' => $context->id] + $params
))->out(false);
$records = schedule_store::visible($context, (int) $USER->id);
$reports = $DB->get_records_menu('report_complianceplus_defs', null, '', 'id, name');
$people = $DB->get_records_sql_menu('SELECT schedid, COUNT(1) FROM {report_complianceplus_rcpts} GROUP BY schedid');
$groups = ['alert' => [], 'delivery' => []];
foreach ($records as $record) {
    $rule = $record->kind === 'alert' ? rule::from_record($record) : null;
    $unit = $rule?->kind === 'completionrate' ? 'limitpercent' : 'limitdays';
    $name = formatter::name($record->name, $context);
    $groups[$record->kind][] = [
        'id' => $record->id,
        'name' => $name,
        'what' => $rule ? get_string("rule_$rule->kind", 'report_complianceplus') . ': '
            . get_string($unit, 'report_complianceplus', $rule->limit)
            : formatter::name($reports[$record->reportid] ?? '-', $context),
        'frequency' => $record->frequency === 'cron' ? $record->cron_expr
            : get_string("frequency_$record->frequency", 'report_complianceplus'),
        'recipients' => $people[$record->id] ?? 0,
        'webhook' => webhook::ready($record),
        'enabled' => (bool) $record->enabled,
        'next' => $record->enabled ? formatter::date((int) $record->nextrun) : '',
        'last' => $record->lastrun ? formatter::date((int) $record->lastrun) : '',
        'status' => schedule_store::status($record),
        'problem' => (bool) preg_match('/^status_(failed|norights)/', (string) $record->laststatus),
        'editurl' => $url(['id' => $record->id]),
        // The dialogue of Moodle takes HTML.
        'confirm' => get_string('schedule_delete_confirm', 'report_complianceplus', s($name)),
    ];
}
echo page::header('schedules', $context, '', get_string('schedules_desc', 'report_complianceplus'));
echo $OUTPUT->render_from_template('report_complianceplus/schedules', [
    'action' => $PAGE->url->out(false),
    'sesskey' => sesskey(),
    'groups' => [
        ['title' => get_string('alerts', 'report_complianceplus'), 'empty' => get_string('alerts_none', 'report_complianceplus'),
            'items' => $groups['alert'], 'hasitems' => (bool) $groups['alert'], 'newurl' => $url(['kind' => 'alert']),
            'new' => get_string('alert_new', 'report_complianceplus')],
        ['title' => get_string('deliveries', 'report_complianceplus'),
        'empty' => get_string('deliveries_none', 'report_complianceplus'),
            'items' => $groups['delivery'], 'hasitems' => (bool) $groups['delivery'], 'newurl' => $url(['kind' => 'delivery']),
            'new' => get_string('delivery_new', 'report_complianceplus')],
    ],
    'notice' => support::notice('alerts', 'integration'),
]);
echo $OUTPUT->footer();
