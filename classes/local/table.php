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
 * One page of a report as data for the template "table".
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class table {
    /** @var int Rows on a page. */
    public const PERPAGE = 50;

    /** @var array Colours of states that ask for attention or are good news. */
    private const TONES = ['overdue' => 'danger', 'window30' => 'warning', 'window60' => 'info', 'window90' => 'info',
        'valid' => 'success', 'completed' => 'success', 'done' => 'success', 'donepassed' => 'success', 'passed' => 'success',
        'failed' => 'danger', 'donefailed' => 'danger', 'suspended' => 'secondary', 'ended' => 'secondary'];

    /**
     * Headings with links for sorting, and cells.
     *
     * @param query $query
     * @param int $page
     * @param \core\url $url Address of the page without page and order
     * @return array
     */
    public static function context(query $query, int $page, \core\url $url): array {
        $formatter = new formatter();
        $sort = $query->definition->sort[0] ?? ['key' => '', 'dir' => 'asc'];
        $columns = [];
        foreach ($query->headings() as $key => $label) {
            $sorted = $sort['key'] === $key;
            $dir = $sorted && $sort['dir'] === 'asc' ? 'desc' : 'asc';
            $columns[] = [
                'label' => $label,
                'number' => self::is_number($query->field($key)),
                'url' => (new \core\url($url, ['sort' => $key, 'dir' => $dir]))->out(false),
                'order' => $sorted ? ($sort['dir'] === 'asc' ? 'ascending' : 'descending') : 'none',
                'up' => $sorted && $sort['dir'] === 'asc',
                'down' => $sorted && $sort['dir'] === 'desc',
            ];
        }
        $rows = [];
        $keys = array_keys($query->headings());
        foreach ($query->rows($page * self::PERPAGE, self::PERPAGE) as $row) {
            $cells = [];
            foreach ($keys as $index => $key) {
                $field = $query->field($key);
                $value = $row->{"f$index"};
                $cells[] = [
                    'text' => $formatter->value($field, $value),
                    'number' => self::is_number($field),
                    'tone' => $field->type === field::ENUM ? self::TONES[(string) $value] ?? '' : '',
                    'url' => self::link($key, $row),
                    'first' => $index === 0,
                ];
            }
            $rows[] = ['cells' => $cells];
        }
        return ['columns' => $columns, 'rows' => $rows, 'hasrows' => (bool) $rows];
    }

    /**
     * Whether a column stands at the right side.
     *
     * @param field $field
     * @return bool
     */
    private static function is_number(field $field): bool {
        return in_array($field->type, [field::NUMBER, field::PERCENT, field::DURATION, field::DAYS]);
    }

    /**
     * Address behind a cell: the profile of the learner, the course or the activity.
     *
     * @param string $key
     * @param \stdClass $row
     * @return string
     */
    private static function link(string $key, \stdClass $row): string {
        $url = match (true) {
            $key === 'u_fullname' && $row->rowcourseid > 0 => new \core\url(
                '/user/view.php',
                ['id' => $row->rowuserid, 'course' => $row->rowcourseid]
            ),
            $key === 'u_fullname' => new \core\url('/user/profile.php', ['id' => $row->rowuserid]),
            $key === 'c_fullname' && $row->rowcourseid > 0 => new \core\url('/course/view.php', ['id' => $row->rowcourseid]),
            default => null,
        };
        return $url ? $url->out(false) : '';
    }
}
