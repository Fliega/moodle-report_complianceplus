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
use core\message\message;
use stdClass;

/**
 * Messages to people, in their language and time zone.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class messenger {
    /**
     * Runs something as another person would see it, inside of a task.
     *
     * @param stdClass $user
     * @param \Closure $work
     * @return mixed Result of the closure
     */
    public static function as_user(stdClass $user, \Closure $work): mixed {
        \core\cron::setup_user($user);
        try {
            return $work();
        } finally {
            \core\cron::setup_user();
        }
    }

    /**
     * Sends a message.
     *
     * @param string $type Key in db/messages.php
     * @param stdClass $user
     * @param string $subject Plain text
     * @param string $html
     * @param \core\url $url
     * @param string $urlname
     * @param \stored_file|null $file
     */
    public static function send(
        string $type,
        stdClass $user,
        string $subject,
        string $html,
        \core\url $url,
        string $urlname,
        ?\stored_file $file = null
    ): void {
        $message = new message();
        $message->component = 'report_complianceplus';
        $message->name = $type;
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $subject;
        $message->fullmessagehtml = $html;
        $message->fullmessage = html_to_text($html);
        $message->fullmessageformat = FORMAT_HTML;
        $message->smallmessage = $subject;
        $message->notification = 1;
        $message->contexturl = $url->out(false);
        $message->contexturlname = $urlname;
        $message->courseid = SITEID;
        if ($file) {
            $message->attachment = $file;
            $message->attachname = $file->get_filename();
        }
        if (!message_send($message)) {
            throw new \moodle_exception('error_message', 'report_complianceplus');
        }
    }

    /**
     * Tells somebody that a requested file is ready, or that it could not be made.
     *
     * @param stdClass $user
     * @param stdClass $record Row of report_complianceplus_packets
     */
    public static function file(stdClass $user, stdClass $record): void {
        $ready = $record->status === 'ready';
        $a = (object) ['reference' => $record->reference, 'rows' => $record->row_count, 'error' => s((string) $record->error),
            'expires' => $ready ? formatter::date((int) $record->timeexpires) : ''];
        $url = new \core\url('/report/complianceplus/packets.php', ['contextid' => $record->contextid]);
        $text = get_string($ready ? 'message_fileready' : 'message_filefailed', 'report_complianceplus', $a);
        self::send(
            'fileready',
            $user,
            get_string(
                $ready ? 'message_fileready_subject' : 'message_filefailed_subject',
                'report_complianceplus',
                $a
            ),
            "<p>$text</p>" . self::link($url, get_string('packets', 'report_complianceplus')),
            $url,
            get_string('packets', 'report_complianceplus')
        );
    }

    /**
     * Sends a report.
     *
     * @param stdClass $user
     * @param stdClass $sched
     * @param stdClass|null $record File; null: the report has no rows
     * @param \stored_file|null $file The file itself, when it is attached
     */
    public static function delivery(stdClass $user, stdClass $sched, ?stdClass $record, ?\stored_file $file): void {
        $name = formatter::name($sched->name);
        $a = (object) ['name' => s($name), 'rows' => $record->row_count ?? 0,
            'expires' => $record ? formatter::date((int) $record->timeexpires) : ''];
        $url = $record ? file_store::url($record)
            : new \core\url('/report/complianceplus/view.php', ['id' => $sched->reportid]);
        $text = get_string($record ? 'message_delivery' : 'message_delivery_empty', 'report_complianceplus', $a);
        $urlname = get_string($record ? 'download' : 'openreport', $record ? 'moodle' : 'report_complianceplus');
        self::send('delivery', $user, $name, "<p>$text</p>" . self::link($url, $urlname), $url, $urlname, $file);
    }

    /**
     * Sends the new findings of an alert.
     *
     * @param stdClass $user
     * @param stdClass $sched
     * @param alert\rule $rule
     * @param context $context
     * @param array $findings Those that are listed
     * @param int $total
     */
    public static function alert(
        stdClass $user,
        stdClass $sched,
        alert\rule $rule,
        context $context,
        array $findings,
        int $total
    ): void {
        $name = formatter::name($sched->name);
        $html = '<p>' . s(get_string("rule_$rule->kind", 'report_complianceplus')) . ': '
            . get_string($rule->kind === 'completionrate' ? 'limitpercent' : 'limitdays', 'report_complianceplus', $rule->limit)
            . '<br>' . s(page::scope($context)) . '</p>';
        $headings = $rule->headings();
        $html .= '<table border="1" cellpadding="4" cellspacing="0"><tr>'
            . implode('', array_map(fn($heading) => '<th align="left">' . s($heading) . '</th>', $headings)) . '</tr>';
        foreach ($findings as $finding) {
            $html .= '<tr>' . implode('', array_map(
                fn($key) => '<td>' . s($finding->values[$key] ?? '') . '</td>',
                array_keys($headings)
            )) . '</tr>';
        }
        $html .= '</table>';
        if ($total > count($findings)) {
            $html .= '<p>' . get_string('message_more', 'report_complianceplus', $total - count($findings)) . '</p>';
        }
        $url = new \core\url('/report/complianceplus/index.php', ['contextid' => $context->id]);
        $urlname = get_string('pluginname', 'report_complianceplus');
        $subject = get_string('message_alert_subject', 'report_complianceplus', (object) ['name' => $name, 'count' => $total]);
        self::send('alert', $user, $subject, $html . self::link($url, $urlname), $url, $urlname);
    }

    /**
     * A link as a paragraph.
     *
     * @param \core\url $url
     * @param string $text
     * @return string
     */
    private static function link(\core\url $url, string $text): string {
        return '<p>' . \html_writer::link($url, s($text)) . '</p>';
    }
}
