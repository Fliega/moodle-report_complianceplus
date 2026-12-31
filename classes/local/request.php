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

use context;

/**
 * The report that the address of a page names: a saved or a ready-made one, with the chosen order.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class request {
    /**
     * Only read() makes objects.
     *
     * @param context $context
     * @param definition $definition
     * @param \stdClass|null $record
     * @param string $preset
     * @param array $params
     */
    private function __construct(
        /** @var context Place whose data is shown. */
        public readonly context $context,
        /** @var definition What is shown. */
        public readonly definition $definition,
        /** @var \stdClass|null Saved report. */
        public readonly ?\stdClass $record,
        /** @var string Key of a ready-made report, or empty. */
        public readonly string $preset,
        /** @var array Parameters that lead to the same report again. */
        public readonly array $params
    ) {
    }

    /**
     * Reads id or preset, contextid, sort and dir, and checks the rights.
     *
     * @param string $script Name of the script for the address of the page
     * @return self
     */
    public static function read(string $script): self {
        global $DB, $USER;
        $id = optional_param('id', 0, PARAM_INT);
        $preset = optional_param('preset', '', PARAM_ALPHA);
        $contextid = optional_param('contextid', 0, PARAM_INT);
        $sort = optional_param('sort', '', PARAM_ALPHANUMEXT);
        $dir = optional_param('dir', 'asc', PARAM_ALPHA) === 'desc' ? 'desc' : 'asc';
        if ($id && !$contextid) {
            // Links in messages name only the report. It is shown where it was made.
            $contextid = (int) $DB->get_field('report_complianceplus_defs', 'contextid', ['id' => $id], MUST_EXIST);
        }
        $params = ($id ? ['id' => $id] : ['preset' => $preset]) + ($sort !== '' ? ['sort' => $sort, 'dir' => $dir] : []);
        $context = page::start('index', $contextid, $params, $script);
        $record = null;
        if ($id) {
            $record = report_store::get($id, $context, (int) $USER->id);
            $definition = definition::from_record($record);
        } else {
            if (!in_array($preset, presets::KEYS, true)) {
                throw new \moodle_exception('error_noreport', 'report_complianceplus');
            }
            $definition = presets::definition($preset);
        }
        if ($sort !== '') {
            $definition = $definition->sorted($sort, $dir);
        }
        return new self($context, $definition, $record, $id ? '' : $preset, $params);
    }

    /**
     * Name of the report as plain text.
     *
     * @return string
     */
    public function name(): string {
        return $this->record ? formatter::name($this->record->name, $this->context)
            : get_string("preset_$this->preset", 'report_complianceplus');
    }

    /**
     * Description of the report as plain text.
     *
     * @return string
     */
    public function description(): string {
        return $this->record ? formatter::name((string) $this->record->description, $this->context)
            : get_string("preset_{$this->preset}_desc", 'report_complianceplus');
    }

    /**
     * Address of a page about this report.
     *
     * @param string $script
     * @param array $more
     * @return \core\url
     */
    public function url(string $script, array $more = []): \core\url {
        return new \core\url("/report/complianceplus/$script.php", ['contextid' => $this->context->id] + $this->params + $more);
    }
}
