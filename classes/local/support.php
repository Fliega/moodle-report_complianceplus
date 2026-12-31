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
 * Links to the project on GitHub.
 *
 * Nothing is sent before somebody follows a link. The forms are filled in with version numbers only.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class support {
    /** @var string */
    private const REPOSITORY = 'https://github.com/Fliega/moodle-report_complianceplus';

    /**
     * All links.
     *
     * @return string[] By name
     */
    public static function links(): array {
        global $CFG;
        $info = \core_plugin_manager::instance()->get_plugin_info('report_complianceplus');
        $versions = ['plugin' => (string) $info->release, 'moodle' => preg_replace('/ .*/', '', $CFG->release)];
        $form = fn(string $template) => (new \core\url(
            self::REPOSITORY . '/issues/new',
            ['template' => $template] + $versions
        ))->out(false);
        return [
            'feature' => $form('feature_request.yml'),
            'integration' => $form('custom_integration.yml'),
            'bug' => $form('bug_report.yml'),
            'sponsor' => 'https://github.com/sponsors/Fliega',
            'roadmap' => self::REPOSITORY . '/issues?q=' . rawurlencode('is:issue is:open label:enhancement'),
            'documentation' => self::REPOSITORY . '#readme',
        ];
    }

    /**
     * A short note at the foot of a page.
     *
     * @param string $key Text notice_<key>
     * @param string $link Name of the link
     * @return string HTML; empty when the administrator has switched the notes off
     */
    public static function notice(string $key, string $link): string {
        global $OUTPUT;
        if (!get_config('report_complianceplus', 'supportnotices')) {
            return '';
        }
        return $OUTPUT->render_from_template('report_complianceplus/notice', [
            'text' => get_string("notice_$key", 'report_complianceplus'),
            'url' => self::links()[$link],
            'link' => get_string("notice_link_$link", 'report_complianceplus'),
        ]);
    }
}
