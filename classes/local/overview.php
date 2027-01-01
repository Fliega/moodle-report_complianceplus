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
 * Figures at the top of the start page.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class overview {
    /** @var string[] Ready-made reports whose number of rows is shown. */
    private const TILES = ['completion', 'overdue', 'expiring', 'inactive', 'waiting'];

    /**
     * Counts, kept for a quarter of an hour because they read many rows on large sites.
     *
     * @param access $access
     * @return array List of ['key', 'label', 'value', 'url', 'alert']
     */
    public static function tiles(access $access): array {
        $cache = \cache::make('report_complianceplus', 'overview');
        $key = $access->userid . '_' . $access->context->id;
        $counts = $cache->get($key);
        if (!$counts) {
            $counts = [];
            foreach (self::TILES as $tile) {
                $counts[$tile] = (new query(presets::definition($tile), $access))->count();
            }
            $cache->set($key, $counts);
        }
        $tiles = [];
        foreach ($counts as $tile => $count) {
            $tiles[] = [
                'key' => $tile,
                'label' => get_string("tile_$tile", 'report_complianceplus', $tile === 'waiting' ? presets::grading_days()
                    : presets::INACTIVEDAYS),
                'value' => $count,
                'url' => (new \core\url(
                    '/report/complianceplus/view.php',
                    ['preset' => $tile, 'contextid' => $access->context->id]
                ))->out(false),
                'alert' => $count > 0 && in_array($tile, ['overdue', 'waiting']),
            ];
        }
        return $tiles;
    }

    /**
     * The most urgent thing to do.
     *
     * @param array $tiles
     * @return array Keys text and url; url is empty when nothing is to do
     */
    public static function next_step(array $tiles): array {
        $tiles = array_column($tiles, null, 'key');
        foreach (['overdue', 'waiting', 'expiring', 'inactive'] as $key) {
            if ($tiles[$key]['value'] > 0) {
                $value = $tiles[$key]['value'];
                $text = get_string("next_$key" . ($value === 1 ? '_one' : ''), 'report_complianceplus', $value);
                return ['text' => $text, 'url' => $tiles[$key]['url']];
            }
        }
        // The text "All done" would be wrong where nothing is measured.
        $key = $tiles['completion']['value'] ? 'next_none' : 'next_nolearners';
        return ['text' => get_string($key, 'report_complianceplus'), 'url' => ''];
    }
}
