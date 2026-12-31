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
 * Takes a file that is to be checked.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class verify_form extends \moodleform {
    /**
     * Fields.
     */
    protected function definition(): void {
        $this->_form->addElement(
            'filepicker',
            'packet',
            get_string('verify_file', 'report_complianceplus'),
            null,
            ['accepted_types' => ['.zip', '.pdf', '.csv'], 'maxbytes' => get_max_upload_file_size()]
        );
        $this->_form->addRule('packet', get_string('required'), 'required', null, 'client');
        $this->add_action_buttons(false, get_string('verify_check', 'report_complianceplus'));
    }
}
