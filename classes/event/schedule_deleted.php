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
 * Somebody deleted a delivery or an alert.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class schedule_deleted extends \core\event\base {
    /**
     * Fixed properties.
     */
    protected function init(): void {
        $this->data['crud'] = 'd';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'report_complianceplus_sched';
    }

    /**
     * Name for people.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('event_schedule_deleted', 'report_complianceplus');
    }

    /**
     * Description for the log.
     *
     * @return string
     */
    public function get_description(): string {
        return "The user with id '$this->userid' has deleted the delivery or alert with id '$this->objectid'.";
    }

    /**
     * Page the event belongs to.
     *
     * @return \core\url
     */
    public function get_url(): \core\url {
        return new \core\url('/report/complianceplus/schedules.php', ['contextid' => $this->contextid]);
    }

    /**
     * Rows of this table have no counterpart in a restored course.
     *
     * @return array
     */
    public static function get_objectid_mapping(): array {
        return ['db' => 'report_complianceplus_sched', 'restore' => \core\event\base::NOT_MAPPED];
    }
}
