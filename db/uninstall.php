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
 * Steps before the plugin is removed.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Deletes the files of the plugin. They lie in the contexts of courses and categories, which stay.
 *
 * @return bool
 */
function xmldb_report_complianceplus_uninstall(): bool {
    global $DB;
    $contexts = $DB->get_fieldset_sql("SELECT DISTINCT contextid FROM {files} WHERE component = 'report_complianceplus'");
    foreach ($contexts as $contextid) {
        get_file_storage()->delete_area_files((int) $contextid, 'report_complianceplus');
    }
    return true;
}
