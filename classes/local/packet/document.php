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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/pdflib.php');

/**
 * One PDF of an audit packet.
 *
 * Everything is written as text cells. HTML is not used, because TCPDF would load addresses found in it.
 *
 * @package    report_complianceplus
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class document {
    /** @var \pdf */
    private \pdf $pdf;

    /** @var int Learners written so far. */
    private int $sections = 0;

    /**
     * Starts the document.
     *
     * @param string $path Where it is saved
     * @param string $reference Printed on each page
     */
    public function __construct(
        /** @var string Where the file is saved. */
        private readonly string $path,
        string $reference
    ) {
        $this->pdf = new class ($reference) extends \pdf {
            /**
             * Starts an A4 page in landscape.
             *
             * @param string $reference
             */
            public function __construct(
                /** @var string Printed on each page. */
                private readonly string $reference
            ) {
                parent::__construct('L', 'mm', 'A4', true, 'UTF-8');
            }

            // phpcs:disable moodle.NamingConventions.ValidFunctionName.LowercaseMethod
            /**
             * Reference and page number.
             */
            public function Footer(): void {
                $this->SetY(-12);
                $this->SetFont('freesans', '', 7);
                $this->Cell(
                    0,
                    5,
                    $this->reference . '   ' . $this->getAliasNumPage() . ' / ' . $this->getAliasNbPages(),
                    0,
                    0,
                    'R'
                );
            }
            // phpcs:enable
        };
        $this->pdf->setPrintHeader(false);
        $this->pdf->SetMargins(12, 12, 12);
        $this->pdf->SetAutoPageBreak(true, 15);
        $this->pdf->SetTitle($reference);
        $this->pdf->SetCreator('Moodle');
        $this->pdf->AddPage();
    }

    /**
     * Number of learners in the document.
     *
     * @return int
     */
    public function sections(): int {
        return $this->sections;
    }

    /**
     * First page.
     *
     * @param string $title
     * @param string[] $facts Texts by label
     * @param string[] $method Notes on the figures
     */
    public function cover(string $title, array $facts, array $method): void {
        $this->write($title, 18, 'B', 9);
        $this->pdf->Ln(3);
        foreach ($facts as $label => $text) {
            $this->pair($label, $text, 60, 217);
        }
        $this->pdf->Ln(5);
        $this->write(get_string('packet_method', 'report_complianceplus'), 11, 'B', 6);
        foreach ($method as $note) {
            $this->write($note, 9, '', 5);
            $this->pdf->Ln(1);
        }
        $this->pdf->AddPage();
    }

    /**
     * One learner in one course.
     *
     * @param string[] $headings By key of the field
     * @param string[] $values
     * @param array|null $activities Null: activities are not part of the packet, or there are none
     */
    public function learner(array $headings, array $values, ?array $activities): void {
        $this->sections++;
        // The heading and the facts stay together on a page.
        if ($this->pdf->GetY() > 140) {
            $this->pdf->AddPage();
        }
        $name = trim($values['u_firstname'] . ' ' . $values['u_lastname']);
        $this->pdf->SetFillColor(232, 238, 245);
        $this->font("$name $values[c_fullname]", 11, 'B');
        $this->pdf->MultiCell(273, 7, "$name  |  $values[c_fullname]", 0, 'L', true, 1, null, null, true, 0, false, true, 0, 'M');
        unset($headings['u_firstname'], $headings['u_lastname'], $headings['c_fullname']);
        // Three columns of label and text. Empty fields would only take space.
        $pairs = [];
        foreach ($headings as $key => $label) {
            if ($values[$key] !== '') {
                $pairs[] = [$label, $values[$key]];
            }
        }
        foreach (array_chunk($pairs, 3) as $line) {
            $height = 5;
            foreach ($line as [$label, $text]) {
                $this->font($text, 8);
                $height = max($height, $this->pdf->getStringHeight(50, $text), $this->pdf->getStringHeight(41, $label));
            }
            $this->space($height);
            foreach ($line as [$label, $text]) {
                $this->pdf->SetTextColor(90);
                $this->font($label, 8);
                $this->pdf->MultiCell(41, $height, $label, 0, 'L', false, 0);
                $this->pdf->SetTextColor(0);
                $this->font($text, 8);
                $this->pdf->MultiCell(50, $height, $text, 0, 'L', false, 0);
            }
            $this->pdf->Ln($height);
        }
        if ($activities) {
            $this->activities($activities);
        }
        $this->pdf->Ln(4);
    }

    /**
     * Table of activities.
     *
     * @param array $activities
     */
    private function activities(array $activities): void {
        $columns = ['m_name' => 75, 'm_type' => 28, 'm_state' => 38, 'm_timecompleted' => 32, 'g_percent' => 20, 'm_attempts' => 18,
            'm_submitted' => 32, 'm_turnaround' => 30];
        $this->pdf->Ln(1);
        $this->row(array_combine(
            array_keys($columns),
            array_map(fn($key) => get_string("field_$key", 'report_complianceplus'), array_keys($columns))
        ), $columns, 'B');
        foreach ($activities as $activity) {
            $this->row($activity, $columns);
        }
    }

    /**
     * One line of a table, as high as its longest cell.
     *
     * @param array $values
     * @param array $columns Widths by key
     * @param string $style
     */
    private function row(array $values, array $columns, string $style = ''): void {
        $height = 4.5;
        foreach ($columns as $key => $width) {
            $this->font((string) $values[$key], 7.5, $style);
            $height = max($height, $this->pdf->getStringHeight($width, (string) $values[$key]));
        }
        $this->space($height);
        $this->pdf->SetDrawColor(190);
        foreach ($columns as $key => $width) {
            $this->font((string) $values[$key], 7.5, $style);
            $text = (string) $values[$key];
            $this->pdf->MultiCell($width, $height, $text, 'B', 'L', false, 0, null, null, true, 0, false, true, $height, 'M');
        }
        $this->pdf->Ln($height);
    }

    /**
     * Label and text side by side.
     *
     * @param string $label
     * @param string $text
     * @param int $left
     * @param int $right
     */
    private function pair(string $label, string $text, int $left, int $right): void {
        $this->font($text, 10);
        $height = max(6, $this->pdf->getStringHeight($right, $text));
        $this->space($height);
        $this->font($label, 10, 'B');
        $this->pdf->MultiCell($left, $height, $label, 0, 'L', false, 0);
        $this->font($text, 10);
        $this->pdf->MultiCell($right, $height, $text, 0, 'L', false, 1);
    }

    /**
     * A paragraph.
     *
     * @param string $text
     * @param float $size
     * @param string $style
     * @param float $height
     */
    private function write(string $text, float $size, string $style, float $height): void {
        $this->font($text, $size, $style);
        $this->pdf->MultiCell(0, $height, $text, 0, 'L', false, 1);
    }

    /**
     * Starts a new page when a line does not fit. Cells side by side would otherwise break one by one.
     *
     * @param float $height
     */
    private function space(float $height): void {
        if ($this->pdf->GetY() + $height > $this->pdf->getPageHeight() - 16) {
            $this->pdf->AddPage();
        }
    }

    /**
     * Chooses a font that has the characters of a text. No single font of Moodle covers all scripts.
     *
     * @param string $text
     * @param float $size
     * @param string $style
     */
    private function font(string $text, float $size, string $style = ''): void {
        $font = match (true) {
            (bool) preg_match('/\p{Hangul}/u', $text) => 'hysmyeongjostdmedium',
            (bool) preg_match('/[\p{Hiragana}\p{Katakana}]/u', $text) => 'kozminproregular',
            (bool) preg_match('/\p{Han}/u', $text) => 'stsongstdlight',
            (bool) preg_match('/[\p{Arabic}\p{Thai}\p{Devanagari}\p{Bengali}\p{Tamil}]/u', $text) => 'freeserif',
            default => 'freesans',
        };
        $this->pdf->SetFont($font, $style, $size);
    }

    /**
     * Writes the file.
     */
    public function save(): void {
        $this->pdf->Output($this->path, 'F');
    }
}
