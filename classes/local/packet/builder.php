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

namespace report_complianceplus\local\packet;

use report_complianceplus\local\access;
use report_complianceplus\local\credentials;
use report_complianceplus\local\definition;
use report_complianceplus\local\exporter;
use report_complianceplus\local\field;
use report_complianceplus\local\formatter;
use report_complianceplus\local\page;
use report_complianceplus\local\presets;
use report_complianceplus\local\query;
use report_complianceplus\local\signer;
use report_complianceplus\local\validity;

/**
 * Builds an audit packet: PDF files for people, CSV files for machines and a signed list of all files.
 *
 * Learners are read in portions. For each portion the activities of the same people are read with one further query, so the
 * number of queries does not depend on the number of activities, and the memory does not depend on the number of learners.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class builder {
    /** @var int Learners and courses read at once. */
    private const PORTION = 100;

    /** @var int Rows in one PDF. Larger documents are slow to open and to write. */
    private const PERDOCUMENT = 200;

    /** @var string Folder for the files. */
    private string $folder;

    /** @var string[] Names of finished files. */
    private array $files = [];

    /** @var array Turnaround times in seconds and waiting work by course and grader. */
    private array $grading = [];

    /** @var int Rows with a learner in a course. */
    private int $rows = 0;

    /**
     * Prepares a packet.
     *
     * @param \stdClass $record Row of report_complianceplus_packets
     * @param access $access Rights of the person who asked for it
     * @param array $params Keys title, cohortid, from, to (YYYY-MM-DD or empty), onlycompleted, activities
     */
    public function __construct(
        /** @var \stdClass The request. */
        private readonly \stdClass $record,
        /** @var access Whose rights apply. */
        private readonly access $access,
        /** @var array What to include. */
        private readonly array $params
    ) {
        $this->folder = make_request_directory();
    }

    /**
     * Checks what somebody has asked for.
     *
     * @param array $params
     * @return array
     */
    public static function clean(array $params): array {
        global $USER;
        $clean = [
            'title' => \core_text::substr(trim(clean_param($params['title'] ?? '', PARAM_TEXT)), 0, 200),
            'cohortid' => (int) ($params['cohortid'] ?? 0), 'from' => '', 'to' => '',
            'onlycompleted' => !empty($params['onlycompleted']), 'activities' => !empty($params['activities']),
        ];
        if ($clean['cohortid'] && !isset(access::cohorts((int) $USER->id)[$clean['cohortid']])) {
            throw new \moodle_exception('error_cohort', 'report_complianceplus');
        }
        foreach (['from', 'to'] as $name) {
            $day = (string) ($params[$name] ?? '');
            if ($day !== '') {
                if (
                    !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $match)
                        || !checkdate((int) $match[2], (int) $match[3], (int) $match[1])
                ) {
                    throw new \moodle_exception('error_date', 'report_complianceplus');
                }
                $clean[$name] = $day;
            }
        }
        if ($clean['from'] !== '' && $clean['to'] !== '' && $clean['from'] > $clean['to']) {
            throw new \moodle_exception('error_period', 'report_complianceplus');
        }
        return $clean;
    }

    /**
     * Filters shared by all lists of the packet.
     *
     * @return array
     */
    private function filters(): array {
        $filters = [];
        if (!empty($this->params['onlycompleted'])) {
            $filters[] = ['key' => 'cc_status', 'op' => 'any', 'value' => ['completed']];
        }
        // Both days belong to the period, while "after" and "before" leave the given day out.
        if (!empty($this->params['from'])) {
            $day = (new \DateTimeImmutable($this->params['from']))->modify('-1 day')->format('Y-m-d');
            $filters[] = ['key' => 'cc_timecompleted', 'op' => 'after', 'value' => $day];
        }
        if (!empty($this->params['to'])) {
            $day = (new \DateTimeImmutable($this->params['to']))->modify('+1 day')->format('Y-m-d');
            $filters[] = ['key' => 'cc_timecompleted', 'op' => 'before', 'value' => $day];
        }
        return $filters;
    }

    /**
     * Definition of one list.
     *
     * @param string $rowtype
     * @param string[] $columns
     * @param array $filters
     * @return definition
     */
    private function definition(string $rowtype, array $columns, array $filters): definition {
        return definition::clean([
            'rowtype' => $rowtype,
            'columns' => array_map(fn($column) => ['key' => $column], $columns),
            'filters' => $filters,
            'sort' => [['key' => 'u_lastname'], ['key' => 'u_firstname']],
            'cohortid' => $this->params['cohortid'] ?? 0,
        ]);
    }

    /**
     * The learners of the packet, also used for the number shown before it is requested.
     *
     * @return query
     */
    public function learners(): query {
        return new query($this->definition('enrolment', ['u_lastname', 'u_firstname', 'u_idnumber', 'u_email',
            ...presets::profile_keys(), 'c_fullname', 'c_shortname', 'e_method', 'e_timecreated', 'e_status', 'cc_status',
            'cc_timecompleted', 'g_grade', 'g_max', 'g_percent', 'g_passed', 'a_firstaccess', 'a_lastaccess', 'a_activedays',
            'a_seattime', 'x_expires', 'x_daysleft', 'x_window'], $this->filters()), $this->access);
    }

    /**
     * Makes the packet.
     *
     * @return array [string path of the ZIP, int rows, array manifest]
     */
    public function build(): array {
        $learners = $this->learners();
        $csv = $this->csv('learners.csv', $learners->headings());
        $activitydefinition = $this->definition('activity', ['u_lastname', 'u_firstname', 'u_idnumber', 'c_fullname', 'm_name',
            'm_type', 'm_state', 'm_timecompleted', 'g_grade', 'g_max', 'g_percent', 'g_passed', 'm_attempts', 'm_submitted',
            'm_graded', 'm_grader', 'm_turnaround', 'm_waiting'], $this->filters());
        $withactivities = !empty($this->params['activities']);
        $activitycsv = null;
        $pdf = null;
        $part = 0;
        $portion = [];
        // The empty array at the end hands over the last portion, and makes a document also when nobody was found.
        foreach ($this->portions($learners) as $portion) {
            $activities = [];
            if ($withactivities) {
                $query = new query(
                    $activitydefinition,
                    $this->access,
                    array_values(array_unique(array_column($portion, 'rowuserid')))
                );
                $activitycsv ??= $this->csv('activities.csv', $query->headings());
                $activities = $this->activities($query, $activitycsv, $portion);
            }
            foreach ($portion as $row) {
                if (!$pdf || $pdf->sections() >= self::PERDOCUMENT) {
                    $pdf?->save();
                    $pdf = $this->document(++$part);
                }
                $values = $this->text($learners, $row, new formatter(true));
                fputcsv($csv, array_map([formatter::class, 'spreadsheet'], array_values($values)), ',', '"', '');
                $pdf->learner(
                    $learners->headings(),
                    $this->text($learners, $row, new formatter()),
                    $activities["$row->rowuserid-$row->rowcourseid"] ?? null
                );
                $this->rows++;
            }
        }
        $pdf ??= $this->document(++$part);
        $pdf->save();
        fclose($csv);
        if ($activitycsv) {
            fclose($activitycsv);
            $this->grading_csv();
        }
        $this->credentials_csv();
        $manifest = $this->manifest();
        file_put_contents(
            "$this->folder/manifest.json",
            json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
        return [$this->zip(), $this->rows, $manifest];
    }

    /**
     * Rows in portions.
     *
     * @param query $query
     * @return \Generator
     */
    private function portions(query $query): \Generator {
        $portion = [];
        foreach ($query->rows() as $row) {
            $portion[] = $row;
            if (count($portion) === self::PORTION) {
                yield $portion;
                $portion = [];
            }
        }
        if ($portion) {
            yield $portion;
        }
    }

    /**
     * Writes the activities of one portion and returns them for the document.
     *
     * @param query $query
     * @param resource $csv
     * @param array $portion Rows of learners. A person whose courses are split over two portions must not be written twice.
     * @return array Lists of texts by "user-course"
     */
    private function activities(query $query, $csv, array $portion): array {
        $wanted = [];
        foreach ($portion as $row) {
            $wanted["$row->rowuserid-$row->rowcourseid"] = true;
        }
        $keys = array_flip(array_keys($query->headings()));
        $result = [];
        foreach ($query->rows() as $row) {
            $id = "$row->rowuserid-$row->rowcourseid";
            if (!isset($wanted[$id])) {
                continue;
            }
            $values = $this->text($query, $row, new formatter(true));
            fputcsv($csv, array_map([formatter::class, 'spreadsheet'], array_values($values)), ',', '"', '');
            $result[$id][] = $this->text($query, $row, new formatter());
            $this->count_grading(
                $values['c_fullname'],
                $values['m_grader'],
                $row->{'f' . $keys['m_turnaround']},
                $row->{'f' . $keys['m_waiting']}
            );
        }
        return $result;
    }

    /**
     * Values of a row by key of the field.
     *
     * @param query $query
     * @param \stdClass $row
     * @param formatter $formatter
     * @return string[]
     */
    private function text(query $query, \stdClass $row, formatter $formatter): array {
        $values = [];
        foreach (array_keys($query->headings()) as $index => $key) {
            $field = $query->field($key);
            $values[$key] = $formatter->value($field, $row->{"f$index"});
        }
        return $values;
    }

    /**
     * Notes how long a mark took, or that one is missing.
     *
     * @param string $course
     * @param string $grader
     * @param mixed $turnaround Seconds or null
     * @param mixed $waiting Seconds or null
     */
    private function count_grading(string $course, string $grader, mixed $turnaround, mixed $waiting): void {
        if ($turnaround !== null) {
            $this->grading[$course][$grader]['times'][] = (int) $turnaround;
        }
        if ($waiting !== null) {
            $this->grading[$course]['']['waiting'][] = (int) $waiting;
        }
    }

    /**
     * Writes the times of grading by course and person.
     */
    private function grading_csv(): void {
        $csv = $this->csv('grading.csv', array_map(
            fn($name) => get_string("packet_$name", 'report_complianceplus'),
            ['course', 'grader', 'graded', 'mean', 'median', 'longest', 'waiting', 'waitinglongest']
        ));
        foreach ($this->grading as $course => $graders) {
            foreach ($graders as $grader => $figures) {
                $times = $figures['times'] ?? [];
                $waiting = $figures['waiting'] ?? [];
                sort($times);
                $count = count($times);
                $median = $count ? ($times[intdiv($count - 1, 2)] + $times[intdiv($count, 2)]) / 2 : null;
                $days = fn($seconds) => $seconds === null ? '' : (string) round($seconds / DAYSECS, 1);
                $row = [(string) $course, (string) $grader, $count, $days($count ? array_sum($times) / $count : null),
                    $days($median),
                    $days($count ? max($times) : null), count($waiting), $days($waiting ? max($waiting) : null)];
                fputcsv($csv, array_map(fn($value) => formatter::spreadsheet((string) $value), $row), ',', '"', '');
            }
        }
        fclose($csv);
    }

    /**
     * Writes badges and certificates of the learners.
     */
    private function credentials_csv(): void {
        if (!empty($this->params['from']) || !empty($this->params['to']) || !empty($this->params['onlycompleted'])) {
            // The filters are about completed courses. Site badges of other learners would not belong to the packet.
            $ids = [];
            foreach ($this->learners()->rows() as $row) {
                $ids[(int) $row->rowuserid] = true;
            }
            $portions = array_chunk(array_keys($ids), 1000);
        } else {
            $portions = [[]];
        }
        $definition = $this->definition(
            'credential',
            ['u_lastname', 'u_firstname', 'u_idnumber', 'r_name', 'r_source', 'c_fullname',
            'r_issued',
            'x_expires',
            'x_daysleft',
            'x_window'],
            []
        );
        $csv = $this->csv('credentials.csv', (new query($definition, $this->access))->headings());
        foreach ($portions as $ids) {
            foreach (exporter::rows(new query($definition, $this->access, $ids)) as $row) {
                fputcsv($csv, array_map([formatter::class, 'spreadsheet'], $row), ',', '"', '');
            }
        }
        fclose($csv);
    }

    /**
     * Starts a CSV file.
     *
     * @param string $name
     * @param array $headings
     * @return resource
     */
    private function csv(string $name, array $headings) {
        $file = fopen("$this->folder/$name", 'wb');
        // Excel recognises UTF-8 only by this mark.
        fwrite($file, "\xEF\xBB\xBF");
        fputcsv($file, array_map([formatter::class, 'spreadsheet'], array_values($headings)), ',', '"', '');
        $this->files[] = $name;
        return $file;
    }

    /**
     * Starts a PDF with its first page.
     *
     * @param int $part
     * @return document
     */
    private function document(int $part): document {
        $name = sprintf('packet-%02d.pdf', $part);
        $this->files[] = $name;
        $document = new document("$this->folder/$name", $this->record->reference);
        $document->cover($this->title(), $this->facts($part), self::method());
        return $document;
    }

    /**
     * Title of the packet.
     *
     * @return string
     */
    private function title(): string {
        $title = trim((string) ($this->params['title'] ?? ''));
        return $title !== '' ? $title : get_string('packet_title', 'report_complianceplus');
    }

    /**
     * What the packet covers.
     *
     * @param int $part 0: for the manifest
     * @return string[] Texts by label
     */
    private function facts(int $part = 0): array {
        global $DB, $SITE;
        $person = \core_user::get_user($this->access->userid, '*', MUST_EXIST);
        $names = access::cohorts($this->access->userid);
        $cohort = (int) ($this->params['cohortid'] ?? 0);
        $dates = array_filter([$this->params['from'] ?? '', $this->params['to'] ?? '']);
        $label = fn(string $name) => get_string("packet_$name", 'report_complianceplus');
        $facts = [
            $label('site') => formatter::name($SITE->fullname),
            $label('scope') => page::scope($this->access->context),
            $label('cohort') => $cohort ? ($names[$cohort] ?? "#$cohort") : $label('allcohorts'),
            $label('period') => $dates ? ($this->params['from'] ?: '...') . ' - ' . ($this->params['to'] ?: '...')
            : $label('always'),
            $label('who') => empty($this->params['onlycompleted']) ? $label('everybody') : $label('completedonly'),
            $label('created') => formatter::date((int) \core\di::get(\core\clock::class)->time(), true) . ' '
                . \core_date::get_user_timezone(),
            $label('createdby') => fullname($person),
        ];
        return $part > 1 ? $facts + [$label('part') => (string) $part] : $facts;
    }

    /**
     * How the figures are made, so that a reader outside of the site can judge them.
     *
     * @return string[]
     */
    public static function method(): array {
        $until = (int) get_config('report_complianceplus', 'usageuntil');
        return [
            get_string('packet_method_seattime', 'report_complianceplus', (object) [
                'minutes' => (int) (get_config('report_complianceplus', 'sessiontimeout') ?: 30),
                'until' => $until ? formatter::date($until, true) : get_string('never')]),
            get_string('packet_method_expiry', 'report_complianceplus', validity::default_days()),
            get_string('packet_method_grading', 'report_complianceplus'),
            get_string('packet_method_rights', 'report_complianceplus'),
            get_string(
                'packet_method_check',
                'report_complianceplus',
                (new \core\url('/report/complianceplus/verify.php'))->out(false)
            ),
        ];
    }

    /**
     * Signed list of all files.
     *
     * @return array
     */
    private function manifest(): array {
        global $CFG;
        $files = [];
        foreach ($this->files as $name) {
            $files[] = ['name' => $name, 'sha256' => hash_file('sha256', "$this->folder/$name"),
                'size' => filesize("$this->folder/$name")];
        }
        $manifest = [
            'reference' => $this->record->reference,
            'title' => $this->title(),
            'site' => $CFG->wwwroot,
            'created' => gmdate('Y-m-d\TH:i:s\Z', \core\di::get(\core\clock::class)->time()),
            'facts' => $this->facts(),
            'rows' => $this->rows,
            'sources' => credentials::sources(),
            'method' => self::method(),
            'files' => $files,
        ];
        return $manifest + ['signature' => signer::sign($manifest)];
    }

    /**
     * Puts all files into one.
     *
     * @return string Path
     */
    private function zip(): string {
        $path = make_request_directory() . '/' . $this->record->reference . '.zip';
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE) !== true) {
            throw new \moodle_exception('cannotcreatetempdir');
        }
        foreach ([...$this->files, 'manifest.json'] as $name) {
            $zip->addFile("$this->folder/$name", $name);
        }
        if (!$zip->close()) {
            throw new \moodle_exception('cannotcreatetempdir');
        }
        return $path;
    }
}
