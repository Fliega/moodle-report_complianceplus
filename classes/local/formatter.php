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
 * Turns values of the database into text.
 *
 * The results are plain text. Templates escape them once, files are written by the functions at the end of this class.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class formatter {
    /**
     * Prepares the texts.
     *
     * @param bool $export True for files: dates that can be sorted, numbers with a full stop, no thousands
     */
    public function __construct(
        /** @var bool Whether the values go into a file. */
        private readonly bool $export = false
    ) {
    }

    /**
     * One value.
     *
     * @param field $field
     * @param mixed $value As read from the database
     * @return string
     */
    public function value(field $field, mixed $value): string {
        if ($value === null || $value === '') {
            return '';
        }
        return match ($field->type) {
            field::DATE => $value > 0 ? self::date((int) $value, $this->export) : '',
            field::NUMBER => $this->number((float) $value, 2),
            field::PERCENT => $this->number((float) $value, 1) . ($this->export ? '' : ' %'),
            field::BOOL => get_string($value ? 'yes' : 'no'),
            field::ENUM => $field->options[$value] ?? (string) $value,
            field::DURATION => self::duration((int) $value),
            field::DAYS => (string) (int) floor($value / DAYSECS),
            default => self::name((string) $value),
        };
    }

    /**
     * Text people have typed, as plain text: names of courses, reports, cohorts, badges.
     *
     * Only names with several languages need the filters. The cleaning of format_string() would cut "p<0.05" to "p".
     * Templates and exports escape the result.
     *
     * @param string $value
     * @param \context|null $context Null: the whole site
     * @return string
     */
    public static function name(string $value, ?\context $context = null): string {
        if (!preg_match('/<span[^>]+(multilang|lang=)|<lang\b|\{mlang\b/i', $value)) {
            return $value;
        }
        return format_string($value, true, ['context' => $context ?? \context_system::instance(), 'escape' => false]);
    }

    /**
     * Date and time.
     *
     * @param int $time
     * @param bool $sortable
     * @return string
     */
    public static function date(int $time, bool $sortable = false): string {
        return $sortable ? userdate($time, '%Y-%m-%d %H:%M', 99, false, false)
            : userdate($time, get_string('strftimedatetimeshort', 'langconfig'));
    }

    /**
     * Number without unnecessary zeros.
     *
     * @param float $value
     * @param int $decimals
     * @return string
     */
    private function number(float $value, int $decimals): string {
        return $this->export ? (string) round($value, $decimals) : format_float($value, $decimals, true, true);
    }

    /**
     * Hours and minutes, for example 12:05.
     *
     * @param int $seconds
     * @return string
     */
    public static function duration(int $seconds): string {
        return sprintf('%d:%02d', intdiv($seconds, HOURSECS), intdiv($seconds % HOURSECS, MINSECS));
    }

    /**
     * Keeps spreadsheet programs from running a value as a formula.
     *
     * @param string $value
     * @return string
     */
    public static function spreadsheet(string $value): string {
        // A minus in front of a number is harmless, and quotation marks would turn the number into text.
        return preg_match('/^\s*[=+\-@]|^[\t\r]/', $value) && !is_numeric($value) ? "'" . $value : $value;
    }

    /**
     * The callback that core calls for every row of a file.
     *
     * @param string $dataformat
     * @return \Closure
     */
    public static function row_callback(string $dataformat): \Closure {
        $spreadsheet = in_array($dataformat, ['csv', 'excel', 'ods']);
        return function (array $row, bool $supportshtml) use ($spreadsheet): array {
            if ($supportshtml) {
                return array_map('s', $row);
            }
            return $spreadsheet ? array_map([self::class, 'spreadsheet'], $row) : $row;
        };
    }
}
