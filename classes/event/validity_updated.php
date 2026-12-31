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

namespace report_complianceplus\event;

/**
 * Somebody changed how long the completion of a course is valid. Other keys: old and new, in days.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class validity_updated extends \core\event\base {
    /**
     * Fixed properties.
     */
    protected function init(): void {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Name for people.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('event_validity_updated', 'report_complianceplus');
    }

    /**
     * Description for the log.
     *
     * @return string
     */
    public function get_description(): string {
        return "The user with id '$this->userid' has changed how long completion of the course with id '$this->courseid' is valid.";
    }

    /**
     * Page the event belongs to.
     *
     * @return \core\url
     */
    public function get_url(): \core\url {
        return new \core\url('/report/complianceplus/validity.php', ['contextid' => $this->contextid]);
    }

    /**
     * Nothing in "other" is an id that a restore could map.
     *
     * @return bool
     */
    public static function get_other_mapping(): bool {
        return false;
    }
}
