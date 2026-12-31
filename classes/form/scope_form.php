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
 * Assigns cohorts to a person.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scope_form extends \moodleform {
    /**
     * Fields.
     */
    protected function definition(): void {
        $form = $this->_form;
        $form->addElement('autocomplete', 'userid', get_string('scopes_person', 'report_complianceplus'), [], [
            'ajax' => 'core_user/form_user_selector',
            'valuehtmlcallback' => function ($userid): string {
                $user = \core_user::get_user((int) $userid);
                return $user && !$user->deleted ? s(fullname($user)) : '';
            },
        ]);
        $form->addRule('userid', get_string('required'), 'required', null, 'client');
        $form->addElement('cohort', 'cohortids', get_string('cohorts', 'cohort'), ['multiple' => true]);
        $form->addRule('cohortids', get_string('required'), 'required', null, 'client');
        $this->add_action_buttons(false, get_string('scopes_assign', 'report_complianceplus'));
    }
}
