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
 * Conditions of the filters.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class filter {
    /**
     * SQL for one filter.
     *
     * @param param_bag $bag
     * @param field $field
     * @param array $filter Keys op and value
     * @param access $access
     * @return string
     */
    public static function condition(param_bag $bag, field $field, array $filter, access $access): string {
        $op = $filter['op'];
        $value = $filter['value'];
        if (!in_array($op, $field->operators(), true)) {
            throw new \invalid_parameter_exception("filter {$field->key}: $op");
        }
        if ($op === 'any' || $op === 'none') {
            $values = array_map('strval', (array) $value);
            if ($field->members) {
                $members = ($field->members)($bag, array_map('intval', $values), $access);
                return $op === 'any' ? $members : "NOT ($members)";
            }
            $values = array_values(array_intersect($values, array_map('strval', array_keys($field->options))));
            // The empty text stands for rows without a value, which no comparison would find.
            $sql = fn() => "COALESCE(" . ($field->sql)($bag, $access) . ", '')";
            return $sql() . ' ' . $bag->in($values, $op === 'any');
        }
        $sql = fn(): string => (string) ($field->sql)($bag, $access);
        if ($op === 'empty' || $op === 'notempty') {
            $blank = match ($field->type) {
                field::TEXT => '(' . $sql() . ' IS NULL OR ' . $sql() . " = '')",
                field::DATE => 'COALESCE(' . $sql() . ', 0) = 0',
                default => $sql() . ' IS NULL',
            };
            return $op === 'empty' ? $blank : "NOT ($blank)";
        }
        $value = is_array($value) ? (string) reset($value) : $value;
        return match ($field->type) {
            field::TEXT => self::text($bag, $sql, $op, $value),
            field::DATE => self::date($bag, $sql, $op, $value),
            field::BOOL => 'COALESCE(' . $sql() . ', 0) = ' . ($op === 'yes' ? 1 : 0),
            default => self::number($bag, $field->type, $sql, $op, $value),
        };
    }

    /**
     * Comparisons of text, without regard to case.
     *
     * @param param_bag $bag
     * @param \Closure $sql
     * @param string $op
     * @param string $value
     * @return string
     */
    private static function text(param_bag $bag, \Closure $sql, string $op, string $value): string {
        global $DB;
        $pattern = $DB->sql_like_escape($value);
        $pattern = match ($op) {
            'contains', 'notcontains' => "%$pattern%",
            'starts' => "$pattern%",
            default => $pattern,
        };
        $not = $op === 'notcontains' || $op === 'isnot';
        // Rows without a value do not contain the text, so they belong into the result of "does not contain".
        return $DB->sql_like("COALESCE(" . $sql() . ", '')", $bag->add($pattern), false, true, $not);
    }

    /**
     * Comparisons of dates. Days are full days before or after this moment.
     *
     * @param param_bag $bag
     * @param \Closure $sql
     * @param string $op
     * @param string $value Number of days, or a date as YYYY-MM-DD
     * @return string
     */
    private static function date(param_bag $bag, \Closure $sql, string $op, string $value): string {
        $now = \core\di::get(\core\clock::class)->time();
        if ($op === 'before' || $op === 'after') {
            if (
                !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match) || !checkdate(
                    (int) $match[2],
                    (int) $match[3],
                    (int) $match[1]
                )
            ) {
                throw new \moodle_exception('error_date', 'report_complianceplus');
            }
            $day = make_timestamp((int) $match[1], (int) $match[2], (int) $match[3]);
            // The condition "after" starts with the next day.
            return $op === 'before' ? '(' . $sql() . ' > 0 AND ' . $sql() . ' < ' . $bag->add($day) . ')'
                : $sql() . ' >= ' . $bag->add(make_timestamp((int) $match[1], (int) $match[2], (int) $match[3] + 1));
        }
        $days = self::amount($value) * DAYSECS;
        return match ($op) {
            'last' => '(' . $sql() . ' >= ' . $bag->add((int) ($now - $days)) . ' AND ' . $sql() . ' <= ' . $bag->add($now) . ')',
            'next' => '(' . $sql() . ' >= ' . $bag->add($now) . ' AND ' . $sql() . ' <= ' . $bag->add((int) ($now + $days)) . ')',
            default => '(' . $sql() . ' > 0 AND ' . $sql() . ' < ' . $bag->add((int) ($now - $days)) . ')',
        };
    }

    /**
     * Comparisons of numbers. Durations are entered in minutes, periods in days.
     *
     * @param param_bag $bag
     * @param string $type
     * @param \Closure $sql
     * @param string $op
     * @param string $value
     * @return string
     */
    private static function number(param_bag $bag, string $type, \Closure $sql, string $op, string $value): string {
        $number = self::amount($value, true);
        if ($type === field::DURATION || $type === field::DAYS) {
            $unit = $type === field::DURATION ? MINSECS : DAYSECS;
            // Shown values are rounded down, so "at most 5 days" includes 5 days and 23 hours.
            $from = (int) floor($number * $unit);
            return match ($op) {
                'atleast' => $sql() . ' >= ' . $bag->add($from),
                'atmost' => $sql() . ' < ' . $bag->add($from + $unit),
                default => '(' . $sql() . ' >= ' . $bag->add($from) . ' AND ' . $sql() . ' < ' . $bag->add($from + $unit) . ')',
            };
        }
        return match ($op) {
            'atleast' => $sql() . ' >= ' . $bag->add($number),
            'atmost' => $sql() . ' <= ' . $bag->add($number),
            // Half a hundredth is the precision of the numbers on the page.
            default => 'ABS(' . $sql() . ' - ' . $bag->add($number) . ') < 0.005',
        };
    }

    /**
     * A number somebody has typed.
     *
     * @param string $value
     * @param bool $negative Whether it may be below 0
     * @return float
     */
    private static function amount(string $value, bool $negative = false): float {
        $number = unformat_float($value, true);
        if ($number === false || $number === null || abs($number) > 1000000 || (!$negative && $number < 0)) {
            throw new \moodle_exception('error_number', 'report_complianceplus');
        }
        return (float) $number;
    }
}
