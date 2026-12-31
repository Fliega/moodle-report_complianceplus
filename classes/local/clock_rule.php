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
 * When a schedule runs next. The rules for the five fields are those of Moodle's own scheduled tasks.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clock_rule {
    /** @var string[] Choices of the form with their cron expression; "cron" takes one that was typed. */
    public const FREQUENCIES = ['hourly' => '0 * * * *', 'daily' => '0 6 * * *', 'weekly' => '0 6 * * 1', 'monthly' => '0 6 1 * *',
        'cron' => ''];

    /**
     * The expression of a schedule.
     *
     * @param string $frequency
     * @param string $expression
     * @return string
     */
    public static function expression(string $frequency, string $expression): string {
        return self::FREQUENCIES[$frequency] ?: trim($expression);
    }

    /**
     * The next time after a moment, in the time zone of the server.
     *
     * @param string $expression Minute, hour, day, month, day of the week
     * @param int $after
     * @return int|null Null when the expression is not valid
     */
    public static function next(string $expression, int $after): ?int {
        $fields = preg_split('/\s+/', trim($expression));
        if (count($fields) !== 5) {
            return null;
        }
        $task = new class extends \core\task\scheduled_task {
            /**
             * Never shown.
             *
             * @return string
             */
            public function get_name(): string {
                return '';
            }

            /**
             * Never run: only the calculation of the next time is used.
             */
            public function execute(): void {
            }
        };
        foreach (['minute', 'hour', 'day', 'month', 'day_of_week'] as $index => $name) {
            if (!preg_match('#^[0-9*/,\-]{1,60}$#', $fields[$index])) {
                return null;
            }
            $task->{"set_$name"}($fields[$index]);
            if (!$task->is_valid($name === 'day_of_week' ? 'dayofweek' : $name)) {
                return null;
            }
        }
        $next = $task->get_next_scheduled_time($after);
        return $next > $after ? $next : null;
    }
}
