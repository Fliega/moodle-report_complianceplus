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
}
