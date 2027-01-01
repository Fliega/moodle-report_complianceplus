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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Steps for the pages of the report.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_report_complianceplus extends behat_base {
    /**
     * Pages by name: index, edit, packets, schedules, validity, scopes, log, support, verify. The instance is the short name of
     * a course, or "site".
     *
     * @param string $type
     * @param string $identifier
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        $pages = ['index', 'edit', 'packets', 'schedules', 'validity', 'scopes', 'log', 'support', 'verify'];
        if (!in_array(strtolower($type), $pages, true)) {
            throw new Exception("There is no page '$type'.");
        }
        $context = $identifier === 'site' ? context_system::instance()
            : context_course::instance($this->get_course_id($identifier));
        return new moodle_url('/report/complianceplus/' . strtolower($type) . '.php', ['contextid' => $context->id]);
    }

    /**
     * Asks for pages as the person who is logged in. They are not opened, because Behat takes the page of a refusal for a fault.
     *
     * @Then /^CompliancePlus should (open|refuse) these pages:$/
     * @param string $expected
     * @param \Behat\Gherkin\Node\TableNode $table Columns page and instance
     */
    public function should_open_or_refuse_these_pages(string $expected, \Behat\Gherkin\Node\TableNode $table): void {
        foreach ($table->getHash() as $row) {
            $url = $this->resolve_page_instance_url($row['page'], $row['instance'])->out(false);
            $answer = (string) $this->evaluate_script('(function() { const ask = new XMLHttpRequest(); ask.open("GET", '
                . json_encode($url) . ', false); ask.send(); return ask.responseText; })()');
            // Moodle refuses in several ways: a message, the page for enrolment, a note about a hidden course. The content of
            // the plugin is in none of them.
            if (($expected === 'open') !== str_contains($answer, 'class="cplus-')) {
                $message = "CompliancePlus did not $expected the page {$row['page']} of {$row['instance']}.";
                throw new \Behat\Mink\Exception\ExpectationException($message, $this->getSession());
            }
        }
    }

    /**
     * Ends the login of a person, as after a long break.
     *
     * @When the login of :username ends for CompliancePlus
     * @param string $username
     */
    public function the_login_ends(string $username): void {
        \core\session\manager::destroy_user_sessions($this->get_user_id_by_identifier($username));
    }
}
