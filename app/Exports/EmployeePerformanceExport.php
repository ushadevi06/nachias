<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class EmployeePerformanceExport implements FromArray, ShouldAutoSize, WithStyles, WithEvents
{
    protected array $rows;

    public function __construct(array $rows)
    {
        $this->rows = $rows;
    }

    public function array(): array
    {
        $data = [
            ['Employee Performance Report'],
            [
                'Date',
                'Name',
                'Section (Operation Stage)',
                'Service',
                'Style',
                'Target',
                'Cost',
                'Hours Worked',
                'Working Hours Target',
                'Target Cost',
                'Issue',
                'Finished Qty',
                'Pending',
                'Per Day Salary',
                'Total Cost',
                'Incentive',
                'Remarks',
            ],
        ];

        $rowNum = 3;
        foreach ($this->rows as $r) {
            $pcs = (float) ($r['pcs'] ?? 0);
            $cost = (float) ($r['cost'] ?? 0);
            $hrs = (float) ($r['hours_worked'] ?? 0);
            $finished = (float) ($r['finished_qty'] ?? 0);

            $workingTargetFormula = $pcs > 0 ? "=H{$rowNum}*{$pcs}" : 0;
            $targetCostFormula = "=I{$rowNum}*G{$rowNum}";
            $pendingFormula = "=L{$rowNum}-I{$rowNum}";
            $totalCostFormula = "=L{$rowNum}*G{$rowNum}";
            $incentiveFormula = "=IF(M{$rowNum}>0,M{$rowNum}*G{$rowNum},0)";

            $data[] = [
                $r['date'],
                $r['name'],
                $r['section'],
                $r['service'],
                $r['style'],
                $r['target_label'],
                round($cost, 2),
                round($hrs, 2),
                $workingTargetFormula,
                $targetCostFormula,
                round((float) ($r['issue_qty'] ?? 0), 2),
                round($finished, 2),
                $pendingFormula,
                round((float) ($r['per_day_salary'] ?? 0), 2),
                $totalCostFormula,
                $incentiveFormula,
                $r['remarks'],
            ];

            $rowNum++;
        }

        return $data;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'size' => 14],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFFF00']],
            ],
            2 => [
                'font' => ['bold' => true, 'size' => 11],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F3F4F6']],
            ],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastRow = max(2, count($this->rows) + 2);

                $sheet->mergeCells('A1:Q1');
                $sheet->getRowDimension(1)->setRowHeight(26);
                $sheet->getRowDimension(2)->setRowHeight(24);
                $sheet->freezePane('A3');

                $sheet->getStyle("A1:Q{$lastRow}")->applyFromArray([
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['rgb' => 'D1D5DB'],
                        ],
                    ],
                ]);

                if ($lastRow >= 3) {
                    $sheet->getStyle("G3:G{$lastRow}")->getNumberFormat()->setFormatCode('0.00');
                    $sheet->getStyle("J3:J{$lastRow}")->getNumberFormat()->setFormatCode('0.00');
                    $sheet->getStyle("N3:P{$lastRow}")->getNumberFormat()->setFormatCode('0.00');

                    // Highlight Per Day Salary (green) & Incentive (yellow)
                    $sheet->getStyle("N3:N{$lastRow}")->getFill()
                        ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('C6EFCE');
                    $sheet->getStyle("P3:P{$lastRow}")->getFill()
                        ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFFF00');

                    // Color Pending cell per row: green if >= 0, red if < 0
                    foreach ($this->rows as $idx => $r) {
                        $rowNum = $idx + 3;
                        $pcs = (float) ($r['pcs'] ?? 0);
                        $hrs = (float) ($r['hours_worked'] ?? 0);
                        $target = $pcs > 0 ? ($hrs * $pcs) : 0;
                        $pending = (float) ($r['finished_qty'] ?? 0) - $target;

                        $color = $pending >= 0 ? 'C6EFCE' : 'FFC7CE';
                        $textColor = $pending >= 0 ? '006100' : '9C0006';

                        $sheet->getStyle("M{$rowNum}")->applyFromArray([
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $color]],
                            'font' => ['bold' => true, 'color' => ['rgb' => $textColor]],
                        ]);
                    }
                }
            },
        ];
    }
}
