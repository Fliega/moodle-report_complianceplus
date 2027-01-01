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

use invalid_parameter_exception;

/**
 * What a report shows: rows, columns, filters and order.
 *
 * Definitions come from the browser, from web services and from backup files, so every way in goes through clean().
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class definition {
    /** @var string[] What one row can stand for. */
    public const ROWTYPES = ['user', 'enrolment', 'activity', 'grade', 'credential'];
    /** @var int Largest number of columns. */
    public const MAXCOLUMNS = 40;
    /** @var int Largest number of filters. */
    public const MAXFILTERS = 20;
    /** @var int Largest number of characters or chosen values in a filter. */
    public const MAXVALUE = 200;

    /**
     * Only clean() makes objects.
     *
     * @param string $rowtype
     * @param array $columns
     * @param array $filters
     * @param array $sort
     * @param string $match
     * @param bool $learnersonly
     * @param int $cohortid
     */
    private function __construct(
        /** @var string One of ROWTYPES. */
        public readonly string $rowtype,
        /** @var array List of ['key' => string, 'label' => string]; an empty label takes that of the field. */
        public readonly array $columns,
        /** @var array List of ['key' => string, 'op' => string, 'value' => string|array]. */
        public readonly array $filters,
        /** @var array List of ['key' => string, 'dir' => 'asc'|'desc']. */
        public readonly array $sort,
        /** @var string all or any. */
        public readonly string $match,
        /** @var bool Leave out teachers and other staff. */
        public readonly bool $learnersonly,
        /** @var int Only members of this cohort; 0: no limit. */
        public readonly int $cohortid
    ) {
    }

    /**
     * Checks a definition from outside.
     *
     * @param array $raw Keys rowtype, columns, filters, sort, match, learnersonly, cohortid
     * @return self
     */
    public static function clean(array $raw): self {
        $rowtype = is_string($raw['rowtype'] ?? null) ? $raw['rowtype'] : '';
        if (!in_array($rowtype, self::ROWTYPES, true)) {
            throw new invalid_parameter_exception('rowtype');
        }
        $columns = [];
        foreach (self::items($raw, 'columns', self::MAXCOLUMNS) as $item) {
            $key = self::key($item);
            $label = is_string($item['label'] ?? null) ? self::text($item['label'], 100) : '';
            $columns[$key] = ['key' => $key, 'label' => $label];
        }
        if (!$columns) {
            throw new \moodle_exception('error_nocolumns', 'report_complianceplus');
        }
        $filters = [];
        foreach (self::items($raw, 'filters', self::MAXFILTERS) as $item) {
            $op = $item['op'] ?? '';
            if (!is_string($op) || !preg_match('/^[a-z]{2,15}$/', $op)) {
                throw new invalid_parameter_exception('op');
            }
            $value = $item['value'] ?? '';
            if (is_array($value)) {
                $value = array_slice(array_values(array_filter($value, 'is_scalar')), 0, self::MAXVALUE);
                $value = array_map(fn($entry) => self::text((string) $entry, self::MAXVALUE), $value);
            } else {
                $value = is_scalar($value) ? self::text((string) $value, self::MAXVALUE) : '';
            }
            $filters[] = ['key' => self::key($item), 'op' => $op, 'value' => $value];
        }
        $sort = [];
        foreach (self::items($raw, 'sort', 3) as $item) {
            $key = self::key($item);
            $sort[$key] = ['key' => $key, 'dir' => ($item['dir'] ?? '') === 'desc' ? 'desc' : 'asc'];
        }
        return new self(
            $rowtype,
            array_values($columns),
            $filters,
            array_values($sort),
            ($raw['match'] ?? '') === 'any' ? 'any' : 'all',
            (bool) ($raw['learnersonly'] ?? true),
            max(0, (int) ($raw['cohortid'] ?? 0))
        );
    }

    /**
     * Reads the definition of a stored report.
     *
     * @param \stdClass $record Row of report_complianceplus_defs
     * @return self
     */
    public static function from_record(\stdClass $record): self {
        $columns = json_decode($record->columns_json, true);
        $filters = json_decode($record->filters_json, true);
        return self::clean([
            'rowtype' => $record->rowtype,
            'columns' => $columns['items'] ?? [],
            'learnersonly' => $columns['learnersonly'] ?? true,
            'filters' => $filters['items'] ?? [],
            'match' => $filters['match'] ?? 'all',
            'sort' => json_decode($record->sort_json, true) ?: [],
            'cohortid' => $record->scope_type === 'cohort' ? $record->cohortid : 0,
        ]);
    }

    /**
     * Columns of the table report_complianceplus_defs.
     *
     * @return array
     */
    public function to_columns(): array {
        return [
            'rowtype' => $this->rowtype,
            'scope_type' => $this->cohortid ? 'cohort' : 'context',
            'cohortid' => $this->cohortid,
            'columns_json' => json_encode(['items' => $this->columns, 'learnersonly' => $this->learnersonly], JSON_THROW_ON_ERROR),
            'filters_json' => json_encode(['items' => $this->filters, 'match' => $this->match], JSON_THROW_ON_ERROR),
            'sort_json' => json_encode($this->sort, JSON_THROW_ON_ERROR),
        ];
    }

    /**
     * Data for the builder in the browser and for web services.
     *
     * @return array
     */
    public function export(): array {
        return ['rowtype' => $this->rowtype, 'columns' => $this->columns, 'filters' => $this->filters, 'sort' => $this->sort,
            'match' => $this->match, 'learnersonly' => $this->learnersonly, 'cohortid' => $this->cohortid];
    }

    /**
     * The same report in another order, for a click on a heading.
     *
     * @param string $key
     * @param string $dir
     * @return self
     */
    public function sorted(string $key, string $dir): self {
        return self::clean(['sort' => [['key' => $key, 'dir' => $dir]]] + $this->export());
    }

    /**
     * A list in the input, refused when it is too long: cutting it off would change the report in silence.
     *
     * @param array $raw
     * @param string $name
     * @param int $max
     * @return array
     */
    private static function items(array $raw, string $name, int $max): array {
        $items = $raw[$name] ?? [];
        if (!is_array($items)) {
            throw new invalid_parameter_exception($name);
        }
        if (count($items) > $max) {
            throw new \moodle_exception('error_toomany', 'report_complianceplus', '', $max);
        }
        return array_filter($items, 'is_array');
    }

    /**
     * Key of a field.
     *
     * @param array $item
     * @return string
     */
    private static function key(array $item): string {
        $key = $item['key'] ?? '';
        if (!is_string($key) || !preg_match('/^[a-z][a-z0-9_]{1,60}$/', $key)) {
            throw new invalid_parameter_exception('key');
        }
        return $key;
    }

    /**
     * Plain text of limited length without control characters.
     *
     * The types for texts of Moodle are not used: they cut "p<0.05" to "p". Every page and file escapes such texts.
     *
     * @param string $text
     * @param int $max
     * @return string
     */
    public static function text(string $text, int $max): string {
        $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', fix_utf8($text));
        return \core_text::substr(trim((string) $text), 0, $max);
    }
}
