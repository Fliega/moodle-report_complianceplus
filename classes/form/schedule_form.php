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

namespace report_complianceplus\form;

use report_complianceplus\local\alert\rule;
use report_complianceplus\local\clock_rule;
use report_complianceplus\local\exporter;
use report_complianceplus\local\webhook;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Creates or changes a delivery or an alert.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class schedule_form extends \moodleform {
    /**
     * Fields.
     */
    protected function definition(): void {
        $form = $this->_form;
        $data = $this->_customdata;
        $text = fn(string $key, mixed $a = null) => get_string($key, 'report_complianceplus', $a);
        foreach (['contextid' => PARAM_INT, 'id' => PARAM_INT, 'kind' => PARAM_ALPHA] as $name => $type) {
            $form->addElement('hidden', $name, $data[$name]);
            $form->setType($name, $type);
        }
        $form->addElement('text', 'name', get_string('name'), ['size' => 50, 'maxlength' => 255]);
        $form->setType('name', PARAM_RAW_TRIMMED);
        $form->addRule('name', get_string('required'), 'required', null, 'client');

        if ($data['kind'] === 'alert') {
            $this->alert_fields();
        } else {
            $form->addElement('autocomplete', 'reportid', $text('schedule_report'), array_map('s', $data['reports']));
            $form->addRule('reportid', get_string('required'), 'required', null, 'client');
            $form->addElement('select', 'format', $text('schedule_format'), exporter::formats());
            $form->addElement('advcheckbox', 'attach', $text('schedule_attach'));
            $form->addHelpButton('attach', 'schedule_attach', 'report_complianceplus');
        }

        $frequencies = [];
        foreach (array_keys(clock_rule::FREQUENCIES) as $frequency) {
            $frequencies[$frequency] = $text("frequency_$frequency");
        }
        $form->addElement('select', 'frequency', $text('schedule_frequency'), $frequencies);
        $form->setDefault('frequency', $data['kind'] === 'alert' ? 'daily' : 'weekly');
        $form->addElement('text', 'cron_expr', $text('schedule_cron'), ['size' => 20, 'maxlength' => 100]);
        $form->setType('cron_expr', PARAM_RAW_TRIMMED);
        $form->addHelpButton('cron_expr', 'schedule_cron', 'report_complianceplus');
        $form->hideIf('cron_expr', 'frequency', 'neq', 'cron');

        $form->addElement(
            'autocomplete',
            'recipients',
            $text('schedule_recipients'),
            array_map('s', $data['people']),
            ['multiple' => true, 'noselectionstring' => get_string('none')]
        );
        $form->addHelpButton('recipients', 'schedule_recipients', 'report_complianceplus');

        if (webhook::hosts()) {
            $form->addElement('text', 'webhook_url', $text('schedule_webhook'), ['size' => 60, 'maxlength' => 1000]);
            $form->setType('webhook_url', PARAM_RAW_TRIMMED);
            $form->addHelpButton('webhook_url', 'schedule_webhook', 'report_complianceplus');
            if ($data['kind'] === 'alert') {
                $form->addElement('advcheckbox', 'personal', $text('schedule_personal'));
                $form->addHelpButton('personal', 'schedule_personal', 'report_complianceplus');
                $form->hideIf('personal', 'webhook_url', 'eq', '');
            }
            if ($data['haswebhook']) {
                $form->addElement('advcheckbox', 'newsecret', $text('schedule_newsecret'));
            }
        } else {
            $form->addElement('static', 'nowebhook', $text('schedule_webhook'), $text('schedule_nowebhook'));
        }
        $form->addElement('advcheckbox', 'enabled', $text('schedule_enabled'));
        $form->setDefault('enabled', 1);
        $this->add_action_buttons();
    }

    /**
     * What an alert looks for.
     */
    private function alert_fields(): void {
        $form = $this->_form;
        $rules = [];
        foreach (rule::KINDS as $kind) {
            $rules[$kind] = get_string("rule_$kind", 'report_complianceplus');
        }
        $form->addElement('select', 'rule', get_string('schedule_rule', 'report_complianceplus'), $rules);
        $form->addElement('text', 'limit', get_string('schedule_limit', 'report_complianceplus'), ['size' => 5, 'maxlength' => 4]);
        $form->setType('limit', PARAM_INT);
        $form->setDefault('limit', 14);
        $form->addHelpButton('limit', 'schedule_limit', 'report_complianceplus');
        if ($this->_customdata['cohorts']) {
            $form->addElement(
                'autocomplete',
                'cohortid',
                get_string('cohort', 'cohort'),
                [0 => get_string('packet_allcohorts', 'report_complianceplus')] + array_map('s', $this->_customdata['cohorts'])
            );
        }
    }

    /**
     * Checks time, limit, address and that somebody receives something.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $error = fn(string $key, mixed $a = null) => get_string($key, 'report_complianceplus', $a);
        if (trim($data['name']) === '') {
            $errors['name'] = $error('error_noname');
        }
        $now = \core\di::get(\core\clock::class)->time();
        if (!clock_rule::next(clock_rule::expression($data['frequency'], $data['cron_expr'] ?? ''), $now)) {
            $errors['cron_expr'] = $error('error_cron');
        }
        if ($data['kind'] === 'alert') {
            $max = $data['rule'] === 'completionrate' ? 100 : 3660;
            if ($data['limit'] < 0 || $data['limit'] > $max || ($data['rule'] !== 'expiry' && $data['limit'] < 1)) {
                $errors['limit'] = $error('error_limit', $max);
            }
        }
        $url = trim($data['webhook_url'] ?? '');
        if ($url !== '' && ($problem = webhook::problem($url))) {
            $errors['webhook_url'] = $error($problem);
        }
        if (empty($data['recipients']) && $url === '') {
            $errors['recipients'] = $error('error_norecipient');
        } else if (count($data['recipients'] ?? []) > \report_complianceplus\local\schedule_store::MAXRECIPIENTS) {
            $errors['recipients'] = $error('error_toomany', \report_complianceplus\local\schedule_store::MAXRECIPIENTS);
        }
        return $errors;
    }
}
