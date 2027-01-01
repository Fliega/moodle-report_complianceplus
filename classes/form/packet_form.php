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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Orders an audit packet.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class packet_form extends \moodleform {
    /**
     * Fields.
     */
    protected function definition(): void {
        $form = $this->_form;
        $form->addElement('hidden', 'contextid', $this->_customdata['contextid']);
        $form->setType('contextid', PARAM_INT);

        $form->addElement('text', 'title', get_string('packet_name', 'report_complianceplus'), ['size' => 50, 'maxlength' => 200]);
        $form->setType('title', PARAM_RAW_TRIMMED);
        $form->setDefault('title', get_string('packet_title', 'report_complianceplus'));

        if ($this->_customdata['cohorts']) {
            $form->addElement(
                'autocomplete',
                'cohortid',
                get_string('cohort', 'cohort'),
                [0 => get_string('packet_allcohorts', 'report_complianceplus')] + array_map('s', $this->_customdata['cohorts'])
            );
        }
        $options = ['optional' => true];
        $form->addElement('date_selector', 'from', get_string('packet_from', 'report_complianceplus'), $options);
        $form->addElement('date_selector', 'to', get_string('packet_to', 'report_complianceplus'), $options);
        $form->addHelpButton('from', 'packet_from', 'report_complianceplus');
        $form->addElement('advcheckbox', 'onlycompleted', get_string('packet_onlycompleted', 'report_complianceplus'));
        $form->addElement('advcheckbox', 'activities', get_string('packet_activities', 'report_complianceplus'));
        $form->setDefault('activities', 1);
        $this->add_action_buttons(false, get_string('packet_create', 'report_complianceplus'));
    }

    /**
     * Checks the period.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!empty($data['from']) && !empty($data['to']) && $data['from'] > $data['to']) {
            $errors['to'] = get_string('error_period', 'report_complianceplus');
        }
        return $errors;
    }
}
