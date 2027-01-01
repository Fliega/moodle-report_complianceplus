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

use context;

/**
 * What all pages of the plugin have in common: place, rights, tabs.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page {
    /** @var array Tabs with the capability that is needed to open them. */
    private const TABS = [
        'index' => access::VIEW,
        'packets' => access::EXPORT,
        'schedules' => access::SCHEDULE,
        'validity' => access::CONFIGURE,
        'scopes' => access::CONFIGURE,
        'log' => access::CONFIGURE,
        'support' => access::VIEW,
    ];

    /**
     * Checks the rights and sets up the page.
     *
     * @param string $tab Key of the tab the page belongs to
     * @param int $contextid
     * @param array $params Further parameters of the address
     * @param string $script Name of the script, when it is not that of the tab
     * @return context
     */
    public static function start(string $tab, int $contextid, array $params = [], string $script = ''): context {
        global $PAGE;
        $context = access::place($contextid);
        $url = new \core\url('/report/complianceplus/' . ($script ?: $tab) . '.php', ['contextid' => $context->id] + $params);
        $PAGE->set_url($url);
        if ($context->contextlevel == CONTEXT_COURSE) {
            if ($context->instanceid == SITEID) {
                // The front page has no learners of its own.
                redirect(new \core\url($url, ['contextid' => \context_system::instance()->id]));
            }
            require_login(get_course($context->instanceid), false);
        } else {
            $PAGE->set_context($context);
            require_login(null, false);
        }
        require_capability(self::TABS[$tab], $context);
        if ($tab === 'scopes') {
            require_capability(access::CONFIGURE, \context_system::instance());
        }
        $PAGE->set_context($context);
        $PAGE->set_pagelayout('report');
        $PAGE->add_body_class('path-report-complianceplus');
        $name = get_string('pluginname', 'report_complianceplus');
        $PAGE->set_title(get_string("tab_$tab", 'report_complianceplus') . \moodle_page::TITLE_SEPARATOR . $name);
        $PAGE->set_heading($context->contextlevel == CONTEXT_SYSTEM ? $name : $context->get_context_name(false, false, true));
        return $context;
    }

    /**
     * Header with tabs.
     *
     * @param string $tab
     * @param context $context
     * @param string $title Plain text; empty: name of the tab
     * @param string $subtitle Plain text
     * @return string HTML
     */
    public static function header(string $tab, context $context, string $title = '', string $subtitle = ''): string {
        global $OUTPUT;
        $tabs = [];
        foreach (self::TABS as $key => $capability) {
            // Whose learners somebody may see is decided for the whole site only.
            if (!has_capability($capability, $context) || ($key === 'scopes' && $context->contextlevel != CONTEXT_SYSTEM)) {
                continue;
            }
            $tabs[] = ['name' => get_string("tab_$key", 'report_complianceplus'), 'active' => $key === $tab,
                'url' => (new \core\url("/report/complianceplus/$key.php", ['contextid' => $context->id]))->out(false)];
        }
        return $OUTPUT->header() . $OUTPUT->render_from_template('report_complianceplus/header', [
            'tabs' => $tabs,
            'title' => $title !== '' ? $title : get_string("tab_$tab", 'report_complianceplus'),
            'subtitle' => $subtitle,
            'scope' => self::scope($context),
        ]);
    }

    /**
     * Name of the place a page, packet or message is about, as plain text.
     *
     * @param \context $context
     * @return string
     */
    public static function scope(\context $context): string {
        global $DB;
        // The names Moodle gives to contexts are cut at a "<", as in "Safe medication <2 mg".
        return match ((int) $context->contextlevel) {
            CONTEXT_SYSTEM => get_string('scope_site', 'report_complianceplus'),
            CONTEXT_COURSE => get_string('course') . ': '
                . formatter::name((string) $DB->get_field('course', 'fullname', ['id' => $context->instanceid]), $context),
            CONTEXT_COURSECAT => get_string('category') . ': '
                . formatter::name((string) $DB->get_field('course_categories', 'name', ['id' => $context->instanceid]), $context),
            default => $context->get_context_name(true, false, false),
        };
    }
}
