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
 * Signs the list of files in a packet and checks files that come back.
 *
 * The signature uses a random key of the site. It proves that this site made the list; it is not a personal signature.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class signer {
    /** @var int Largest unpacked size of one file that is checked. */
    private const MAXSIZE = 1073741824;

    /**
     * The key of the site, made at the first use.
     *
     * @return string
     */
    private static function key(): string {
        $key = get_config('report_complianceplus', 'signingkey');
        if (!$key) {
            $lock = \core\lock\lock_config::get_lock_factory('report_complianceplus')->get_lock('signingkey', 10);
            if (!$lock) {
                throw new \moodle_exception('locktimeout');
            }
            try {
                // Somebody else may have made it while this request waited.
                global $DB;
                $key = $DB->get_field('config_plugins', 'value', ['plugin' => 'report_complianceplus', 'name' => 'signingkey']);
                if (!$key) {
                    $key = bin2hex(random_bytes(32));
                    set_config('signingkey', $key, 'report_complianceplus');
                }
            } finally {
                $lock->release();
            }
        }
        return $key;
    }

    /**
     * Signature of a manifest.
     *
     * @param array $manifest Without the key "signature"
     * @return string
     */
    public static function sign(array $manifest): string {
        return hash_hmac('sha256', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), self::key());
    }

    /**
     * Checks a file somebody has uploaded.
     *
     * @param string $path
     * @return array Keys result (match, changed, unknown), packet (row or null) and files (list of [name, bool])
     */
    public static function check(string $path): array {
        global $DB;
        $hash = hash_file('sha256', $path);
        $packet = $DB->get_record_select('report_complianceplus_packets', 'checksum = ?', [$hash], '*', IGNORE_MULTIPLE);
        if ($packet) {
            return ['result' => 'match', 'packet' => $packet, 'files' => []];
        }
        // A single file taken out of a packet.
        $like = $DB->sql_like('manifest_json', '?');
        $packet = $DB->get_record_select('report_complianceplus_packets', $like, ["%$hash%"], '*', IGNORE_MULTIPLE);
        if ($packet) {
            return ['result' => 'match', 'packet' => $packet, 'files' => []];
        }
        return self::check_archive($path) ?? ['result' => 'unknown', 'packet' => null, 'files' => []];
    }

    /**
     * Checks a ZIP that is not the original one: it may have been packed again with the same files, or changed.
     *
     * @param string $path
     * @return array|null Null when it is not a packet of this site
     */
    private static function check_archive(string $path): ?array {
        global $DB;
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return null;
        }
        try {
            $text = $zip->getFromName('manifest.json', 1048576);
            $manifest = $text ? json_decode($text, true) : null;
            if (!is_array($manifest) || !is_string($manifest['signature'] ?? null) || !is_string($manifest['reference'] ?? null)) {
                return null;
            }
            $signature = $manifest['signature'];
            unset($manifest['signature']);
            $packet = $DB->get_record('report_complianceplus_packets', ['reference' => $manifest['reference']]) ?: null;
            $good = hash_equals(self::sign($manifest), $signature);
            $files = [['manifest.json', $good]];
            foreach (is_array($manifest['files'] ?? null) ? array_slice($manifest['files'], 0, 500) : [] as $file) {
                $same = is_string($file['name'] ?? null) && is_string($file['sha256'] ?? null)
                    && hash_equals($file['sha256'], self::hash_entry($zip, $file['name']));
                $files[] = [(string) ($file['name'] ?? ''), $same];
                $good = $good && $same;
            }
            // Something added to the packet is a change as well.
            $good = $good && $zip->numFiles === count($files);
            return ['result' => $good ? 'match' : 'changed', 'packet' => $packet, 'files' => $files];
        } finally {
            $zip->close();
        }
    }

    /**
     * SHA-256 of a file in a ZIP, read in portions.
     *
     * @param \ZipArchive $zip
     * @param string $name
     * @return string Empty when it is missing or too large
     */
    private static function hash_entry(\ZipArchive $zip, string $name): string {
        $stat = $zip->statName($name);
        $stream = $stat && $stat['size'] <= self::MAXSIZE ? $zip->getStream($name) : false;
        if (!$stream) {
            return '';
        }
        $hash = hash_init('sha256');
        $size = 0;
        // The size in the header can be wrong on purpose, so the real one is counted.
        while (!feof($stream) && $size <= self::MAXSIZE) {
            $data = (string) fread($stream, 1048576);
            $size += strlen($data);
            hash_update($hash, $data);
        }
        fclose($stream);
        return $size > self::MAXSIZE ? '' : hash_final($hash);
    }
}
