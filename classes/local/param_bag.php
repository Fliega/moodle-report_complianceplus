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
 * Collects the values of one SQL statement under names that are used only once.
 *
 * Moodle does not allow a named placeholder twice in one statement, and the same column can appear in the list of
 * columns, in a filter and in the order. Every use asks the bag for a new name instead of sharing one.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class param_bag {
    /** @var array Values by name. */
    private array $params = [];

    /**
     * Stores a value.
     *
     * @param mixed $value
     * @return string Placeholder for the statement
     */
    public function add(mixed $value): string {
        $name = 'cplus' . count($this->params);
        $this->params[$name] = $value;
        return ':' . $name;
    }

    /**
     * Takes over a piece of SQL that core has made with question marks.
     *
     * @param string $sql
     * @param array $values
     * @return string The same SQL with named placeholders
     */
    public function positional(string $sql, array $values): string {
        $values = array_values($values);
        $index = 0;
        return preg_replace_callback('/\?/', function () use ($values, &$index): string {
            return $this->add($values[$index++]);
        }, $sql);
    }

    /**
     * Takes over a piece of SQL that core has made with named placeholders.
     *
     * @param string $sql
     * @param array $values
     * @return string The same SQL with names of this bag
     */
    public function named(string $sql, array $values): string {
        return preg_replace_callback('/(?<!:):([a-z][a-z0-9_]*)/i', function (array $match) use ($values): string {
            return $this->add($values[$match[1]]);
        }, $sql);
    }

    /**
     * An IN condition.
     *
     * @param array $values
     * @param bool $equal False for NOT IN
     * @return string For example "IN (:a, :b)"; an empty list matches nothing (or everything for NOT IN)
     */
    public function in(array $values, bool $equal = true): string {
        if (!$values) {
            return $equal ? 'IN (NULL)' : 'IS NOT NULL';
        }
        return ($equal ? 'IN (' : 'NOT IN (') . implode(', ', array_map(fn($value) => $this->add($value), $values)) . ')';
    }

    /**
     * All values.
     *
     * @return array
     */
    public function all(): array {
        return $this->params;
    }
}
