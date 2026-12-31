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

namespace report_complianceplus\hook;

use report_complianceplus\local\field;

/**
 * Lets another plugin add columns to the report builder.
 *
 * The SQL of a field gets a param_bag for its values and the access rules of the viewer. Columns that need a capability
 * name it, and the report builder empties them where it is missing.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Lets other plugins add columns to the report builder of CompliancePlus.')]
#[\core\attribute\tags('report')]
class collect_fields {
    /**
     * Called for each kind of row.
     *
     * @param string $rowtype
     * @param field[] $fields
     */
    public function __construct(
        /** @var string user, enrolment, activity, grade or credential. */
        public readonly string $rowtype,
        /** @var field[] By key. */
        private array $fields
    ) {
    }

    /**
     * Adds a column. Existing ones cannot be replaced, since their conditions protect data.
     *
     * @param field $field The key should start with a short name of your plugin
     */
    public function add_field(field $field): void {
        if (isset($this->fields[$field->key]) || !preg_match('/^[a-z][a-z0-9_]{1,60}$/', $field->key)) {
            throw new \coding_exception("The key $field->key is not valid or already used.");
        }
        $this->fields[$field->key] = $field;
    }

    /**
     * All columns.
     *
     * @return field[]
     */
    public function get_fields(): array {
        return $this->fields;
    }
}
