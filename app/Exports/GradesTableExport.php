<?php

namespace App\Exports;

use App\DTOs\CourseSection\GradesTableColumnDTO;
use App\DTOs\CourseSection\GradesTableDTO;
use App\DTOs\CourseSection\GradesTableRowDTO;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use App\Services\Curves\Curve;

// Laravel Excel 4 only exports classes implementing Export, which WithMultipleSheets does not extend
class GradesTableExport implements Export, WithMultipleSheets
{
    protected GradesTableDTO $gradesTableDTO;
    protected int $courseSectionId;
    protected $courseSection;

    public function __construct(GradesTableDTO $gradesTableDTO, int $courseSectionId, $courseSection = null)
    {
        $this->gradesTableDTO = $gradesTableDTO;
        $this->courseSectionId = $courseSectionId;
        $this->courseSection = $courseSection;
    }

    public function sheets(): array
    {
        return [
            new GradesSheet($this->gradesTableDTO, $this->courseSection),
            new AttendanceSheetForGrades($this->courseSectionId),
        ];
    }
}

class GradesSheet implements FromArray, ShouldAutoSize, WithEvents, WithTitle
{
    /**
     * The summary next to the table describes the curve from this row down.
     */
    private const CURVE_FIRST_ROW = 5;

    protected GradesTableDTO $gradesTableDTO;
    protected $courseSection;
    protected ?Curve $curve;

    public function __construct(GradesTableDTO $gradesTableDTO, $courseSection = null)
    {
        $this->gradesTableDTO = $gradesTableDTO;
        $this->courseSection = $courseSection;
        $this->curve = Curve::fromArray($gradesTableDTO->curve);
    }

    /**
     * The label and value columns of the summary next to the table, which
     * leaves one empty column after it.
     *
     * @return array{0: int, 1: int}
     */
    protected function summaryColumnIndices(): array
    {
        $labelColumnIndex = count($this->gradesTableDTO->columns) + 2;

        return [$labelColumnIndex, $labelColumnIndex + 1];
    }

    /**
     * The summary row of the points the curve adds, under its description.
     */
    protected function curvePointsRow(): int
    {
        return self::CURVE_FIRST_ROW + count($this->curve?->describe() ?? []);
    }

    public function title(): string
    {
        return 'Grades';
    }

    public function array(): array
    {
        $data = [];

        // Build header row
        $headerRow = [];
        foreach ($this->gradesTableDTO->columns as $column) {
            $headerRow[] = $column->label;
        }
        $data[] = $headerRow;

        // Build data rows
        foreach ($this->gradesTableDTO->rows as $rowIndex => $row) {
            $dataRow = [];
            $excelRowNumber = $rowIndex + 2; // +2 because Excel is 1-indexed and we have a header row

            foreach ($this->gradesTableDTO->columns as $columnIndex => $column) {
                $excelColumnLetter = Coordinate::stringFromColumnIndex($columnIndex + 1);

                if ($column->type === 'identifier') {
                    // Student ID or Student Name
                    if ($column->key === 'studentId') {
                        $dataRow[] = $row->studentId;
                    } elseif ($column->key === 'studentName') {
                        $dataRow[] = $row->studentName;
                    } else {
                        $dataRow[] = '';
                    }
                } elseif ($column->type === 'gradeableItem') {
                    // Gradeable item - raw score
                    $itemKey = $column->key;
                    $gradeValue = $row->grades[$itemKey] ?? null;
                    // Handle null as empty string
                    $dataRow[] = $gradeValue !== null ? $gradeValue : '';
                } elseif ($column->type === 'category') {
                    // Category - weighted score, with a formula that gives the gradebook's
                    $dataRow[] = $this->categoryFormula($column, $row, $excelRowNumber);
                } elseif ($column->type === 'calculated') {
                    if ($column->key === 'finalGrade') {
                        // If letter grade is W, UW, or I, show blank
                        $letterGrade = $row->letterGrade ?? '';
                        if (in_array($letterGrade, ['W', 'UW', 'I'])) {
                            $dataRow[] = '';
                        } else {
                            // Sum all category weighted scores
                            $categoryColumns = [];
                            foreach ($this->gradesTableDTO->columns as $idx => $col) {
                                if ($col->type === 'category') {
                                    $categoryColumns[] = Coordinate::stringFromColumnIndex($idx + 1) . $excelRowNumber;
                                }
                            }

                            if (!empty($categoryColumns)) {
                                $formula = "=ROUND(SUM(" . implode(',', $categoryColumns) . "),0)";
                                $dataRow[] = $formula;
                            } else {
                                $dataRow[] = $row->finalGrade ?? '';
                            }
                        }
                    } elseif ($column->key === 'letterGrade') {
                        // Use static letter grade value (includes W, UW, I)
                        $dataRow[] = $row->letterGrade ?? '';
                    } elseif ($column->key === 'curvedFinalGrade') {
                        // If curved letter grade is W, UW, or I, show blank
                        $curvedLetterGrade = $row->curvedLetterGrade ?? '';
                        if (in_array($curvedLetterGrade, ['W', 'UW', 'I'])) {
                            $dataRow[] = '';
                        } else {
                            // Calculate curved final grade with formula
                            $finalGradeColumnIndex = null;
                            foreach ($this->gradesTableDTO->columns as $idx => $col) {
                                if ($col->key === 'finalGrade') {
                                    $finalGradeColumnIndex = $idx + 1;
                                    break;
                                }
                            }

                            // The final grade plus the summary's points added,
                            // rounded and at most 100, like the gradebook
                            if ($finalGradeColumnIndex && $this->curve) {
                                $finalGradeRef = Coordinate::stringFromColumnIndex($finalGradeColumnIndex) . $excelRowNumber;
                                $pointsRef = '$' . Coordinate::stringFromColumnIndex($this->summaryColumnIndices()[1])
                                    . '$' . $this->curvePointsRow();
                                $formula = "=MIN(100,ROUND({$finalGradeRef}+{$pointsRef},0))";
                                $dataRow[] = $formula;
                            } else {
                                $dataRow[] = $row->curvedFinalGrade ?? '';
                            }
                        }
                    } elseif ($column->key === 'curvedLetterGrade') {
                        // Use static curved letter grade value (includes W, UW, I)
                        $dataRow[] = $row->curvedLetterGrade ?? '';
                    } else {
                        $dataRow[] = '';
                    }
                }
            }

            $data[] = $dataRow;
        }

        return $data;
    }

    /**
     * The formula for a student's weighted score in a category. It works the
     * score out like GradebookCalculator: the category's percentage rounded to
     * 2 decimals, times the weight, divided by 100 and rounded to 2 decimals.
     *
     * AVERAGE: points earned ÷ points possible over the items the student has
     * a grade row for, where an empty cell counts as 0. PICK_HIGHEST: the best
     * item's percentage. An empty cell counts as 0 there too, which is never
     * above a grade, so every item is in it. Either way a category scores 0
     * until one of its items is graded.
     *
     * The gradebook always scores 0 for a category with no items, with no points
     * possible, or with an algorithm it doesn't know, so these get "=0". A plain
     * 0 would leave the cell empty: FromArray skips values loosely equal to null.
     */
    protected function categoryFormula(GradesTableColumnDTO $column, GradesTableRowDTO $row, int $excelRow): string
    {
        $items = [];
        foreach ($this->gradesTableDTO->columns as $index => $itemColumn) {
            if ($itemColumn->type === 'gradeableItem' && $itemColumn->categoryId === $column->categoryId) {
                $items[] = [
                    'id' => $itemColumn->gradeableItemId,
                    'column' => $index + 1,
                    'maxPoints' => (float) $itemColumn->maxPoints,
                ];
            }
        }

        $percentage = null;

        if ($column->algorithm === 'AVERAGE') {
            if ($row->gradeRowItemIds !== null) {
                $items = array_values(array_filter(
                    $items,
                    fn ($item) => in_array($item['id'], $row->gradeRowItemIds, true)
                ));
            }

            $maxPoints = array_sum(array_column($items, 'maxPoints'));
            if ($maxPoints > 0) {
                $cells = self::cellRefs(array_column($items, 'column'), $excelRow);
                $percentage = "SUM({$cells})/" . self::number($maxPoints) . '*100';
            }
        } elseif ($column->algorithm === 'PICK_HIGHEST') {
            // An item with no max points scores 0, so leaving it out changes nothing
            $parts = [];
            foreach ($items as $item) {
                if ($item['maxPoints'] > 0) {
                    $cell = Coordinate::stringFromColumnIndex($item['column']) . $excelRow;
                    $parts[] = "{$cell}/" . self::number($item['maxPoints']);
                }
            }
            if (!empty($parts)) {
                $percentage = 'MAX(' . implode(',', $parts) . ')*100';
            }
        }

        if ($percentage === null) {
            return '=0';
        }

        $weight = self::number((float) $column->weightPercent);

        return "=ROUND(ROUND({$percentage},2)*{$weight}/100,2)";
    }

    /**
     * References to cells in one row, with consecutive columns as one range:
     * columns 3, 4, 5 and 7 on row 2 give "C2:E2,G2".
     *
     * @param int[] $columns Column indexes, counted from 1, in ascending order.
     */
    protected static function cellRefs(array $columns, int $row): string
    {
        $ranges = [];
        foreach ($columns as $column) {
            $last = array_key_last($ranges);
            if ($last !== null && $ranges[$last][1] === $column - 1) {
                $ranges[$last][1] = $column;
            } else {
                $ranges[] = [$column, $column];
            }
        }

        return implode(',', array_map(function (array $range) use ($row) {
            $from = Coordinate::stringFromColumnIndex($range[0]) . $row;
            $to = Coordinate::stringFromColumnIndex($range[1]) . $row;

            return $range[0] === $range[1] ? $from : "{$from}:{$to}";
        }, $ranges));
    }

    /**
     * A number for a formula, in plain decimals without trailing zeros.
     */
    protected static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 10, '.', ''), '0'), '.');
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                // Get highest column and row
                $highestColumn = $sheet->getHighestColumn();
                $highestRow = $sheet->getHighestRow();

                // Find column indices for finalGrade and curvedFinalGrade
                $finalGradeColumnIndex = null;
                $curvedFinalGradeColumnIndex = null;
                $letterGradeColumnIndex = null;
                $curvedLetterGradeColumnIndex = null;
                $categoryColumnIndices = [];

                // Find identifier columns (studentId, studentName)
                $identifierColumnIndices = [];
                foreach ($this->gradesTableDTO->columns as $idx => $col) {
                    if ($col->type === 'identifier') {
                        $identifierColumnIndices[] = $idx + 1;
                    }
                    if ($col->key === 'finalGrade') {
                        $finalGradeColumnIndex = $idx + 1;
                    } elseif ($col->key === 'curvedFinalGrade') {
                        $curvedFinalGradeColumnIndex = $idx + 1;
                    } elseif ($col->key === 'letterGrade') {
                        $letterGradeColumnIndex = $idx + 1;
                    } elseif ($col->key === 'curvedLetterGrade') {
                        $curvedLetterGradeColumnIndex = $idx + 1;
                    } elseif ($col->type === 'category') {
                        $categoryColumnIndices[] = $idx + 1;
                    }
                }

                // Calculate dynamic column positions for averages
                // Skip one column after the table, then place labels and values
                [$labelColumnIndex, $valueColumnIndex] = $this->summaryColumnIndices();
                $labelColumn = Coordinate::stringFromColumnIndex($labelColumnIndex);
                $valueColumn = Coordinate::stringFromColumnIndex($valueColumnIndex);

                // Add average labels and formulas to the right of the table
                // Label column, row 1: "Average"
                $sheet->setCellValue("{$labelColumn}1", 'Average');
                $sheet->getStyle("{$labelColumn}1")->getFont()->setBold(true);

                // Label column, row 2: "Final Grade"
                $sheet->setCellValue("{$labelColumn}2", 'Final Grade');
                $sheet->getStyle("{$labelColumn}2")->getFont()->setBold(true);

                // Value column, row 2: the class average, like the gradebook's: the
                // final grades above 0 (W, UW and I are blank), or 0 if there are none
                if ($finalGradeColumnIndex) {
                    $finalGradeColLetter = Coordinate::stringFromColumnIndex($finalGradeColumnIndex);
                    $finalGrades = "{$finalGradeColLetter}2:{$finalGradeColLetter}{$highestRow}";
                    $sheet->setCellValue("{$valueColumn}2", "=IF(COUNTIF({$finalGrades},\">0\")=0,0,ROUND(AVERAGEIF({$finalGrades},\">0\"),2))");
                }

                // Row 3, only with a curve: the average of the curved grades of
                // the students the class average counts (a final grade above 0),
                // or 0 if there are none. SUMIF over COUNTIF rather than
                // AVERAGEIFS, which PhpSpreadsheet saves as _xlfn.AVERAGEIFS and
                // LibreOffice then can't read
                if ($curvedFinalGradeColumnIndex && $finalGradeColumnIndex) {
                    $sheet->setCellValue("{$labelColumn}3", 'Curved Final Grade');
                    $sheet->getStyle("{$labelColumn}3")->getFont()->setBold(true);

                    $curvedRange = Coordinate::stringFromColumnIndex($curvedFinalGradeColumnIndex) . '2:'
                        . Coordinate::stringFromColumnIndex($curvedFinalGradeColumnIndex) . $highestRow;
                    $finalRange = Coordinate::stringFromColumnIndex($finalGradeColumnIndex) . '2:'
                        . Coordinate::stringFromColumnIndex($finalGradeColumnIndex) . $highestRow;
                    $sheet->setCellValue("{$valueColumn}3", "=IF(COUNTIF({$finalRange},\">0\")=0,0,ROUND(SUMIF({$finalRange},\">0\",{$curvedRange})/COUNTIF({$finalRange},\">0\"),2))");
                }

                // From row 5, only with a curve: the curve, then the points it
                // adds at the class average in row 2, which each curved grade adds
                if ($this->curve) {
                    $summaryRow = self::CURVE_FIRST_ROW;
                    foreach ($this->curve->describe() as [$label, $value]) {
                        $sheet->setCellValue("{$labelColumn}{$summaryRow}", $label);
                        $sheet->getStyle("{$labelColumn}{$summaryRow}")->getFont()->setBold(true);
                        $sheet->setCellValue("{$valueColumn}{$summaryRow}", $value);
                        $summaryRow++;
                    }

                    $sheet->setCellValue("{$labelColumn}{$summaryRow}", 'Points added');
                    $sheet->getStyle("{$labelColumn}{$summaryRow}")->getFont()->setBold(true);
                    $sheet->setCellValue("{$valueColumn}{$summaryRow}", $this->curve->pointsCell('$' . $valueColumn . '$2'));
                }

                // Auto-fit all columns including the new average columns
                for ($col = 1; $col <= $valueColumnIndex; $col++) {
                    $colLetter = Coordinate::stringFromColumnIndex($col);
                    $sheet->getColumnDimension($colLetter)->setAutoSize(true);
                }

                // Apply number format with 2 decimal points to all data cells
                $dataRange = 'A2:' . $highestColumn . $highestRow;
                $sheet->getStyle($dataRange)->getNumberFormat()->setFormatCode('0.00');

                // Remove decimal format from identifier columns (studentId should not have decimals)
                foreach ($identifierColumnIndices as $colIndex) {
                    $colLetter = Coordinate::stringFromColumnIndex($colIndex);
                    $sheet->getStyle("{$colLetter}2:{$colLetter}{$highestRow}")->getNumberFormat()->setFormatCode('@'); // Text format
                }

                // Make category columns bold
                foreach ($categoryColumnIndices as $colIndex) {
                    $colLetter = Coordinate::stringFromColumnIndex($colIndex);
                    $sheet->getStyle("{$colLetter}2:{$colLetter}{$highestRow}")->getFont()->setBold(true);
                }

                // Make finalGrade column bold
                if ($finalGradeColumnIndex) {
                    $colLetter = Coordinate::stringFromColumnIndex($finalGradeColumnIndex);
                    $sheet->getStyle("{$colLetter}2:{$colLetter}{$highestRow}")->getFont()->setBold(true);
                }

                // Make letterGrade column bold
                if ($letterGradeColumnIndex) {
                    $colLetter = Coordinate::stringFromColumnIndex($letterGradeColumnIndex);
                    $sheet->getStyle("{$colLetter}2:{$colLetter}{$highestRow}")->getFont()->setBold(true);
                }

                // Make curvedFinalGrade column bold
                if ($curvedFinalGradeColumnIndex) {
                    $colLetter = Coordinate::stringFromColumnIndex($curvedFinalGradeColumnIndex);
                    $sheet->getStyle("{$colLetter}2:{$colLetter}{$highestRow}")->getFont()->setBold(true);
                }

                // Make curvedLetterGrade column bold
                if ($curvedLetterGradeColumnIndex) {
                    $colLetter = Coordinate::stringFromColumnIndex($curvedLetterGradeColumnIndex);
                    $sheet->getStyle("{$colLetter}2:{$colLetter}{$highestRow}")->getFont()->setBold(true);
                }

                // Apply red color to specific letter grades (W, UW, I, F)
                $redGrades = ['W', 'UW', 'I', 'F'];
                
                // Fetch passing grades for this course/semester if courseSection is available
                $passingGrades = [];
                if ($this->courseSection) {
                    $passingGradesData = \App\Models\CoursePassingGrade::where('course_id', $this->courseSection->course_id)
                        ->where('semester_id', $this->courseSection->semester_id)
                        ->get()
                        ->keyBy('major_id');
                    $passingGrades = $passingGradesData->toArray();
                }

                // Color letterGrade column
                if ($letterGradeColumnIndex) {
                    $colLetter = Coordinate::stringFromColumnIndex($letterGradeColumnIndex);
                    for ($row = 2; $row <= $highestRow; $row++) {
                        $rowIndex = $row - 2; // Convert to 0-based index
                        $cellValue = $sheet->getCell("{$colLetter}{$row}")->getValue();
                        $shouldColorRed = in_array($cellValue, $redGrades);
                        
                        // Check passing grade if not already marked red
                        if (!$shouldColorRed && isset($this->gradesTableDTO->rows[$rowIndex])) {
                            $rowData = $this->gradesTableDTO->rows[$rowIndex];
                            $finalGrade = $rowData->finalGrade;
                            
                            // Get enrollment to find major_id
                            if ($this->courseSection && $finalGrade !== null) {
                                $enrollment = \App\Models\CourseEnrollment::find($rowData->enrollmentId);
                                if ($enrollment && $enrollment->major_id && isset($passingGrades[$enrollment->major_id])) {
                                    $passingGradeValue = $passingGrades[$enrollment->major_id]['grade_value'];
                                    if ($finalGrade < $passingGradeValue) {
                                        $shouldColorRed = true;
                                    }
                                }
                            }
                        }
                        
                        if ($shouldColorRed) {
                            $sheet->getStyle("{$colLetter}{$row}")->getFont()->getColor()->setRGB('FF0000');
                        }
                    }
                }

                // Color curvedLetterGrade column
                if ($curvedLetterGradeColumnIndex) {
                    $colLetter = Coordinate::stringFromColumnIndex($curvedLetterGradeColumnIndex);
                    for ($row = 2; $row <= $highestRow; $row++) {
                        $rowIndex = $row - 2; // Convert to 0-based index
                        $cellValue = $sheet->getCell("{$colLetter}{$row}")->getValue();
                        $shouldColorRed = in_array($cellValue, $redGrades);
                        
                        // Check passing grade if not already marked red
                        if (!$shouldColorRed && isset($this->gradesTableDTO->rows[$rowIndex])) {
                            $rowData = $this->gradesTableDTO->rows[$rowIndex];
                            $curvedFinalGrade = $rowData->curvedFinalGrade;
                            
                            // Get enrollment to find major_id
                            if ($this->courseSection && $curvedFinalGrade !== null) {
                                $enrollment = \App\Models\CourseEnrollment::find($rowData->enrollmentId);
                                if ($enrollment && $enrollment->major_id && isset($passingGrades[$enrollment->major_id])) {
                                    $passingGradeValue = $passingGrades[$enrollment->major_id]['grade_value'];
                                    if ($curvedFinalGrade < $passingGradeValue) {
                                        $shouldColorRed = true;
                                    }
                                }
                            }
                        }
                        
                        if ($shouldColorRed) {
                            $sheet->getStyle("{$colLetter}{$row}")->getFont()->getColor()->setRGB('FF0000');
                        }
                    }
                }

                // Style header row
                $headerRange = 'A1:' . $highestColumn . '1';
                $sheet->getStyle($headerRange)->applyFromArray([
                    'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => '4472C4'],
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);

                // Apply borders to entire table
                $tableRange = 'A1:' . $highestColumn . $highestRow;
                $sheet->getStyle($tableRange)->applyFromArray([
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['rgb' => '000000'],
                        ],
                    ],
                ]);

                // Center align all cells
                $sheet->getStyle($tableRange)->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                    ->setVertical(Alignment::VERTICAL_CENTER);
            },
        ];
    }
}

class AttendanceSheetForGrades implements FromArray, ShouldAutoSize, WithEvents, WithTitle
{
    protected int $courseSectionId;
    protected array $monthColumns = [];

    public function __construct(int $courseSectionId)
    {
        $this->courseSectionId = $courseSectionId;
    }

    public function title(): string
    {
        return 'Attendance';
    }

    public function array(): array
    {
        // Reuse the existing AttendanceExport logic
        $attendanceExport = new AttendanceExport($this->courseSectionId);
        $attendanceData = $attendanceExport->array();

        // Store month columns from the attendance export
        $this->monthColumns = $attendanceExport->getMonthColumns();

        return $attendanceData;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                // Get highest column and row
                $highestColumn = $sheet->getHighestColumn();
                $highestRow = $sheet->getHighestRow();

                // Define header range for rows 1 and 2
                $headerRange = 'A1:' . $highestColumn . '2';
                $sheet->getStyle($headerRange)->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'BFBFBF'],
                    ],
                ]);

                // Merge cells for each month header in row 1
                foreach ($this->monthColumns as $month => $columns) {
                    if (count($columns) > 0) {
                        $startIndex = min($columns);
                        $endIndex = max($columns);
                        $startColumn = Coordinate::stringFromColumnIndex($startIndex);
                        $endColumn = Coordinate::stringFromColumnIndex($endIndex);
                        $range = $startColumn . '1:' . $endColumn . '1';
                        $sheet->mergeCells($range);
                        $sheet->getStyle($range)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    }
                }

                // Apply alignment for day header row (row 2)
                $dayHeaderRange = 'A2:' . $highestColumn . '2';
                $sheet->getStyle($dayHeaderRange)->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                    ->setVertical(Alignment::VERTICAL_CENTER)
                    ->setShrinkToFit(true);

                // Apply border styling to entire table
                $tableRange = 'A1:' . $highestColumn . $highestRow;
                $sheet->getStyle($tableRange)->applyFromArray([
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['rgb' => '000000'],
                        ],
                    ],
                ]);
            },
        ];
    }
}
