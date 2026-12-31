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
 * Writes the result of a report into a file.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class exporter {
    /** @var string[] Formats offered here; others that are installed may print what they get as HTML. */
    private const FORMATS = ['csv', 'excel', 'ods', 'json', 'pdf', 'html'];

    /**
     * Formats that are switched on.
     *
     * @return string[] Names by key
     */
    public static function formats(): array {
        $formats = [];
        foreach (\core_plugin_manager::instance()->get_plugins_of_type('dataformat') as $name => $info) {
            if (in_array($name, self::FORMATS) && $info->is_enabled()) {
                $formats[$name] = get_string('dataformat', "dataformat_$name");
            }
        }
        return $formats;
    }

    /**
     * Rows as text.
     *
     * @param query $query
     * @return \Generator Arrays in the order of the headings
     */
    public static function rows(query $query): \Generator {
        $formatter = new formatter(true);
        $fields = array_map(fn($key) => $query->field($key), array_keys($query->headings()));
        foreach ($query->rows() as $row) {
            $values = [];
            foreach ($fields as $index => $field) {
                $values[] = $formatter->value($field, $row->{"f$index"});
            }
            yield $values;
        }
    }

    /**
     * Headings, made safe for the format. Moodle prints them into the HTML file as they are, and people can type their own.
     *
     * @param query $query
     * @param string $format
     * @return string[]
     */
    private static function headings(query $query, string $format): array {
        return $format === 'html' ? array_map('s', array_values($query->headings()))
            : formatter::row_callback($format)(array_values($query->headings()), false);
    }

    /**
     * Sends the file to the browser and ends the request.
     *
     * @param query $query
     * @param string $name
     * @param string $format
     */
    public static function send(query $query, string $name, string $format): never {
        \core\dataformat::download_data(
            self::filename($name),
            $format,
            self::headings($query, $format),
            self::rows($query),
            formatter::row_callback($format)
        );
        die();
    }

    /**
     * Writes the file to a temporary place.
     *
     * @param query $query
     * @param string $name
     * @param string $format
     * @return array [string path, int rows]
     */
    public static function write(query $query, string $name, string $format): array {
        $count = 0;
        $rows = (function () use ($query, &$count): \Generator {
            foreach (self::rows($query) as $row) {
                $count++;
                yield $row;
            }
        })();
        $path = \core\dataformat::write_data(
            self::filename($name),
            $format,
            self::headings($query, $format),
            $rows,
            formatter::row_callback($format)
        );
        return [$path, $count];
    }

    /**
     * Name of a file with the date.
     *
     * @param string $name
     * @return string
     */
    public static function filename(string $name): string {
        $name = clean_filename(str_replace(' ', '_', \core_text::substr($name, 0, 80)));
        return ($name ?: 'report') . '_' . userdate(\core\di::get(\core\clock::class)->time(), '%Y-%m-%d', 99, false, false);
    }
}
