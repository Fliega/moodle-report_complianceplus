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

namespace report_complianceplus\local;

/**
 * Badges and certificates of all plugins that issue them, as one table.
 *
 * Verification codes are left out: whoever has the code of a certificate can open the document.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class credentials {
    /**
     * Sources that are installed.
     *
     * @return string[]
     */
    public static function sources(): array {
        global $DB;
        $tables = $DB->get_tables();
        $sources = ['badge'];
        foreach (
            ['tool_certificate' => 'tool_certificate_issues', 'customcert' => 'customcert_issues',
                'certledger' => 'tool_certledger_issues'] as $source => $table
        ) {
            if (in_array($table, $tables, true)) {
                $sources[] = $source;
            }
        }
        return $sources;
    }

    /**
     * SELECT with source, issueid, userid, courseid (0: the site), timeissued, timeexpires (0: never) and name.
     *
     * @param bool $badges Whether to include badges
     * @return string
     */
    public static function union(bool $badges = true): string {
        $parts = [];
        foreach (self::sources() as $source) {
            if ($source === 'badge' && !$badges) {
                continue;
            }
            $parts[] = match ($source) {
                'badge' => "SELECT 'badge' AS source, bi.id AS issueid, bi.userid, COALESCE(b.courseid, 0) AS courseid,
                        bi.dateissued AS timeissued, COALESCE(bi.dateexpire, 0) AS timeexpires, b.name
                   FROM {badge_issued} bi JOIN {badge} b ON b.id = bi.badgeid",
                'tool_certificate' => "SELECT 'tool_certificate' AS source, ti.id AS issueid, ti.userid,
                        COALESCE(ti.courseid, 0) AS courseid, ti.timecreated AS timeissued, COALESCE(ti.expires, 0) AS timeexpires,
                        tt.name
                   FROM {tool_certificate_issues} ti JOIN {tool_certificate_templates} tt ON tt.id = ti.templateid",
                'customcert' => "SELECT 'customcert' AS source, ci.id AS issueid, ci.userid, cu.course AS courseid,
                        ci.timecreated AS timeissued, 0 AS timeexpires, cu.name
                   FROM {customcert_issues} ci JOIN {customcert} cu ON cu.id = ci.customcertid",
                'certledger' => "SELECT 'certledger' AS source, li.id AS issueid, li.userid, 0 AS courseid, li.timeissued,
                        li.timeexpires, lt.name
                   FROM {tool_certledger_issues} li JOIN {tool_certledger_templates} lt ON lt.id = li.templateid
                  WHERE li.status = 'active' AND li.userid > 0",
            };
        }
        return $parts ? implode(' UNION ALL ', $parts)
            : "SELECT 'badge' AS source, 0 AS issueid, 0 AS userid, 0 AS courseid, 0 AS timeissued, 0 AS timeexpires, '' AS name
                 FROM {badge} WHERE 1 = 0";
    }
}
