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
 * One column that can be shown, filtered and sorted.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class field {
    /** @var string Plain text. */
    public const TEXT = 'text';
    /** @var string Time stamp; empty for 0. */
    public const DATE = 'date';
    /** @var string Number. */
    public const NUMBER = 'number';
    /** @var string Number from 0 to 100. */
    public const PERCENT = 'percent';
    /** @var string 0 or 1. */
    public const BOOL = 'bool';
    /** @var string One of the keys in options. */
    public const ENUM = 'enum';
    /** @var string Seconds, shown as hours and minutes. */
    public const DURATION = 'duration';
    /** @var string Seconds, shown and filtered as days. */
    public const DAYS = 'days';

    /**
     * Describes a column.
     *
     * @param string $key
     * @param string $group
     * @param string $label
     * @param string $type
     * @param \Closure $sql
     * @param array $joins
     * @param array $capabilities
     * @param array $options
     * @param \Closure|null $members
     */
    public function __construct(
        /** @var string Stored in definitions, so it never changes. */
        public readonly string $key,
        /** @var string Heading in the list of columns, key of a language string "group_...". */
        public readonly string $group,
        /** @var string Plain text, not escaped. */
        public readonly string $label,
        /** @var string One of the constants. */
        public readonly string $type,
        /** @var \Closure Takes a param_bag and the access rules and returns an SQL expression. */
        public readonly \Closure $sql,
        /** @var array Names of joins the expression needs. */
        public readonly array $joins = [],
        /** @var array Capabilities of Moodle that are needed besides those of the plugin. */
        public readonly array $capabilities = [],
        /** @var array Texts by value, for ENUM. */
        public readonly array $options = [],
        /** @var \Closure|null For columns that list several things: takes a bag and ids, returns a condition for "any of". */
        public readonly ?\Closure $members = null
    ) {
    }

    /**
     * Operators a filter on this column offers.
     *
     * @return string[]
     */
    public function operators(): array {
        if ($this->members) {
            return ['any', 'none'];
        }
        return match ($this->type) {
            self::TEXT => ['contains', 'notcontains', 'is', 'isnot', 'starts', 'empty', 'notempty'],
            self::DATE => ['last', 'next', 'olderthan', 'before', 'after', 'empty', 'notempty'],
            self::BOOL => ['yes', 'no'],
            self::ENUM => ['any', 'none'],
            default => ['atleast', 'atmost', 'equals', 'empty', 'notempty'],
        };
    }
}
