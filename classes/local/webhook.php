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
use stdClass;

/**
 * Signed messages to other systems.
 *
 * Only addresses on hosts that an administrator has listed are used; the list is empty at first. Moodle's own rules for
 * outgoing requests apply as well. The receiver checks the signature: HMAC-SHA256 with the secret over the time stamp, a
 * full stop and the body.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class webhook {
    /** @var array Options of a request. The curl class of Moodle does not check certificates unless it is told to. */
    public const OPTIONS = [
        'CURLOPT_SSL_VERIFYPEER' => 1,
        'CURLOPT_SSL_VERIFYHOST' => 2,
        'CURLOPT_PROTOCOLS' => CURLPROTO_HTTPS,
        'CURLOPT_FOLLOWLOCATION' => 0,
        'CURLOPT_CONNECTTIMEOUT' => 5,
        'CURLOPT_TIMEOUT' => 15,
    ];

    /** @var int Findings in one request. */
    private const PORTION = 500;

    /**
     * Hosts on the list of the administrator.
     *
     * @return string[]
     */
    public static function hosts(): array {
        $lines = preg_split('/[\s,]+/', \core_text::strtolower((string) get_config('report_complianceplus', 'webhookhosts')));
        return array_values(array_filter($lines));
    }

    /**
     * Why an address cannot be used.
     *
     * @param string $url
     * @return string|null Key of a language string; null: it can be used
     */
    public static function problem(string $url): ?string {
        $parts = parse_url($url);
        if (!$parts || empty($parts['host']) || clean_param($url, PARAM_URL) !== $url || isset($parts['user'])) {
            return 'error_url';
        }
        if (strtolower($parts['scheme'] ?? '') !== 'https') {
            return 'error_https';
        }
        return in_array(strtolower($parts['host']), self::hosts(), true) ? null : 'error_host';
    }

    /**
     * Whether a schedule has an address.
     *
     * @param stdClass $sched
     * @return bool
     */
    public static function ready(stdClass $sched): bool {
        return (string) $sched->webhook_url !== '';
    }

    /**
     * Reports new findings of an alert.
     *
     * @param stdClass $sched
     * @param alert\rule $rule
     * @param context $context
     * @param array $findings
     */
    public static function alert(stdClass $sched, alert\rule $rule, context $context, array $findings): void {
        $portions = array_chunk($findings, self::PORTION);
        foreach ($portions as $index => $portion) {
            self::send($sched, $context, 'threshold.triggered', count($portion), [
                'rule' => ['kind' => $rule->kind, 'limit' => $rule->limit],
                'part' => $index + 1,
                'parts' => count($portions),
                'total' => count($findings),
                'findings' => array_map(fn($finding) => ['id' => $finding->hash, 'userid' => $finding->userid,
                    'courseid' => $finding->courseid] + ($sched->personal ? ['values' => $finding->values] : []), $portion),
            ]);
        }
    }

    /**
     * Reports that a delivery was sent.
     *
     * @param stdClass $sched
     * @param context $context
     * @param int $recipients
     */
    public static function delivery(stdClass $sched, context $context, int $recipients): void {
        self::send($sched, $context, 'report.delivered', $recipients, ['reportid' => (int) $sched->reportid,
            'recipients' => $recipients]);
    }

    /**
     * Sends a request with one try. The next run of the schedule tries again.
     *
     * @param stdClass $sched
     * @param context $context
     * @param string $type
     * @param int $rows For the audit trail
     * @param array $data
     */
    public static function send(stdClass $sched, context $context, string $type, int $rows, array $data): void {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        if ($problem = self::problem((string) $sched->webhook_url)) {
            throw new \moodle_exception($problem, 'report_complianceplus');
        }
        $time = \core\di::get(\core\clock::class)->time();
        $id = \core\uuid::generate();
        $body = json_encode(['id' => $id, 'type' => $type, 'time' => gmdate('Y-m-d\TH:i:s\Z', $time), 'site' => $CFG->wwwroot,
            'schedule' => ['id' => (int) $sched->id, 'name' => $sched->name], 'context' => ['id' => (int) $context->id,
                'level' => (int) $context->contextlevel, 'instanceid' => (int) $context->instanceid],
            'data' => $data], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $signature = self::sign($body, $time, \core\encryption::decrypt($sched->webhook_secret));
        $curl = new \curl();
        $curl->setHeader(['Content-Type: application/json', "X-CompliancePlus-Delivery: $id",
            "X-CompliancePlus-Signature: t=$time,v1=$signature"]);
        $curl->post($sched->webhook_url, $body, self::OPTIONS);
        $status = (int) ($curl->get_info()['http_code'] ?? 0);
        $good = !$curl->get_errno() && $status >= 200 && $status < 300;
        // The answer of the other side can hold anything, so only its status is kept.
        audit_log::add(
            $context,
            'webhook',
            $good ? 'sent' : 'failed',
            0,
            $rows,
            ['schedid' => $sched->id, 'detail' => "HTTP $status"]
        );
        if (!$good) {
            throw new \moodle_exception('error_webhook', 'report_complianceplus', '', $status);
        }
    }

    /**
     * Signature of a message.
     *
     * @param string $body
     * @param int $time
     * @param string $secret
     * @return string
     */
    public static function sign(string $body, int $time, string $secret): string {
        return hash_hmac('sha256', "$time.$body", $secret);
    }
}
