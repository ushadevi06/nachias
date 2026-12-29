<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class BrandwiseMinStockExport implements FromArray, WithTitle, WithEvents
{
    protected $data;
    protected $brandName;
    protected $date;
    protected $title;
    protected $isDhotiBrand;

    protected array $rows = [];
    protected array $merges = [];
    protected array $totalRowIndices = [];
    protected int $totalCols = 28;
    protected int $lastRow = 3;

    protected const SIZES = ['36', '38', '40', '42', '44', '46', '48', '50'];

    public function __construct($data, $brandName, $date, $title, $isDhotiBrand = true)
    {
        $this->data = $data;
        $this->brandName = $brandName;
        $this->date = $date;
        $this->title = $title;
        $this->isDhotiBrand = (bool) $isDhotiBrand;
        $this->totalCols = $this->isDhotiBrand ? 31 : 28;

        $this->buildRows();
    }

    public function title(): string
    {
        $clean = preg_replace('/[\\\\\/\?\*\[\]:]/', '_', $this->brandName ?: 'Brandwise Min Stock');
        return mb_substr($clean, 0, 31);
    }

    public function array(): array
    {
        return $this->rows;
    }

    protected function buildRows(): void
    {
        $emptyRow = array_fill(0, $this->totalCols, null);
        $lastCol = Coordinate::stringFromColumnIndex($this->totalCols);
        $dhotiOffset = $this->isDhotiBrand ? 3 : 0;

        // Row 1: Title
        $r1 = $emptyRow;
        $r1[0] = $this->title;
        $this->rows[] = $r1;
        $this->merges[] = "A1:{$lastCol}1";

        // Row 2 & Row 3: Headers
        $r2 = $emptyRow;
        $r3 = $emptyRow;

        $r2[0] = 'S.NO';
        $r2[1] = 'PRODUCT';
        $r2[2] = 'ORDER FABRIC';
        $r2[3] = 'FABRIC STOCK';
        if ($this->isDhotiBrand) {
            $r2[4] = 'DHOTI STOCK';
            $r2[5] = 'DHOTI REORDER';
            $r2[6] = 'DHOTI PENDING';
        }

        $stockColIdx = 4 + $dhotiOffset; // 0-based
        $r2[$stockColIdx] = 'STOCK';

        $fsStartIdx = $stockColIdx + 1;
        $hsStartIdx = $fsStartIdx + 9;
        $grossIdx = $hsStartIdx + 9;

        $r2[$fsStartIdx] = 'F/S';
        $r2[$hsStartIdx] = 'H/S';
        $r2[$grossIdx] = 'GROSS TOT';
        $r2[$grossIdx + 1] = 'UNIT';
        $r2[$grossIdx + 2] = 'C.NO';
        $r2[$grossIdx + 3] = 'STAGE STATUS';
        $r2[$grossIdx + 4] = 'REMARKS';

        foreach (self::SIZES as $i => $sz) {
            $r3[$fsStartIdx + $i] = $sz;
            $r3[$hsStartIdx + $i] = $sz;
        }
        $r3[$fsStartIdx + 8] = 'T/L';
        $r3[$hsStartIdx + 8] = 'T/L';

        $this->rows[] = $r2;
        $this->rows[] = $r3;

        // Header merges
        for ($c = 1; $c <= $stockColIdx + 1; $c++) {
            $col = Coordinate::stringFromColumnIndex($c);
            $this->merges[] = "{$col}2:{$col}3";
        }
        $fsStartCol = Coordinate::stringFromColumnIndex($fsStartIdx + 1);
        $fsEndCol = Coordinate::stringFromColumnIndex($fsStartIdx + 9);
        $this->merges[] = "{$fsStartCol}2:{$fsEndCol}2";

        $hsStartCol = Coordinate::stringFromColumnIndex($hsStartIdx + 1);
        $hsEndCol = Coordinate::stringFromColumnIndex($hsStartIdx + 9);
        $this->merges[] = "{$hsStartCol}2:{$hsEndCol}2";

        for ($c = $grossIdx + 1; $c <= $this->totalCols; $c++) {
            $col = Coordinate::stringFromColumnIndex($c);
            $this->merges[] = "{$col}2:{$col}3";
        }

        // Data rows
        $currentRow = 4;
        $leftMergeCount = 4 + $dhotiOffset;

        foreach ($this->data as $index => $item) {
            $wips = !empty($item['matrix']['wips']) ? $item['matrix']['wips'] : [[
                'label' => 'WIP',
                'unit' => '-',
                'c_no' => '-',
                'remarks' => '-',
                'stage_status' => '-',
                'fs' => [],
                'hs' => [],
                'fs_tl' => 0,
                'hs_tl' => 0,
                'gross_total' => 0,
            ]];

            $min = $item['matrix']['min'] ?? [];
            $fg = $item['matrix']['fg'] ?? [];
            $total = $item['matrix']['total'] ?? [];

            $rowSpan = 2 + count($wips) + 1;
            $startRow = $currentRow;
            $endRow = $startRow + $rowSpan - 1;

            for ($c = 1; $c <= $leftMergeCount; $c++) {
                $col = Coordinate::stringFromColumnIndex($c);
                $this->merges[] = "{$col}{$startRow}:{$col}{$endRow}";
            }

            // MIN row (carries the left-side merged values)
            $minRow = $this->buildMatrixRow('MIN', $min, $stockColIdx, $fsStartIdx, $hsStartIdx, $grossIdx, false);
            $minRow[0] = $index + 1;
            $minRow[1] = $item['art_no'] ?? '';
            $minRow[2] = $item['order_fabric'] ?? '';
            $minRow[3] = $item['fabric_stock'] ?? '';
            if ($this->isDhotiBrand) {
                $minRow[4] = $item['dhoti_stock'] ?? '';
                $minRow[5] = $item['dhoti_reorder'] ?? '';
                $minRow[6] = $item['dhoti_pending'] ?? '';
            }
            $this->rows[] = $minRow;
            $currentRow++;

            // FG row
            $this->rows[] = $this->buildMatrixRow('FG', $fg, $stockColIdx, $fsStartIdx, $hsStartIdx, $grossIdx, false);
            $currentRow++;

            // WIP rows
            foreach ($wips as $wip) {
                $wipRow = $this->buildMatrixRow($wip['label'] ?? 'WIP', $wip, $stockColIdx, $fsStartIdx, $hsStartIdx, $grossIdx, false);
                $wipRow[$grossIdx + 1] = $wip['unit'] ?? '-';
                $wipRow[$grossIdx + 2] = $wip['c_no'] ?? '-';
                $wipRow[$grossIdx + 3] = $wip['stage_status'] ?? '-';
                $wipRow[$grossIdx + 4] = $wip['remarks'] ?? '-';
                $this->rows[] = $wipRow;
                $currentRow++;
            }

            // TOTAL row
            $this->rows[] = $this->buildMatrixRow('TOTAL', $total, $stockColIdx, $fsStartIdx, $hsStartIdx, $grossIdx, true);
            $this->totalRowIndices[] = $currentRow;
            $currentRow++;
        }

        $this->lastRow = max(3, $currentRow - 1);
    }

    protected function buildMatrixRow(
        string $label,
        array $bucket,
        int $stockColIdx,
        int $fsStartIdx,
        int $hsStartIdx,
        int $grossIdx,
        bool $showZero
    ): array {
        $row = array_fill(0, $this->totalCols, null);
        $row[$stockColIdx] = $label;

        $emptyVal = $showZero ? 0 : null;

        foreach (self::SIZES as $i => $sz) {
            $fsVal = $bucket['fs'][$sz] ?? 0;
            $hsVal = $bucket['hs'][$sz] ?? 0;
            $row[$fsStartIdx + $i] = !empty($fsVal) ? $fsVal : $emptyVal;
            $row[$hsStartIdx + $i] = !empty($hsVal) ? $hsVal : $emptyVal;
        }

        $row[$fsStartIdx + 8] = !empty($bucket['fs_tl']) ? $bucket['fs_tl'] : $emptyVal;
        $row[$hsStartIdx + 8] = !empty($bucket['hs_tl']) ? $bucket['hs_tl'] : $emptyVal;
        $row[$grossIdx] = !empty($bucket['gross_total']) ? $bucket['gross_total'] : $emptyVal;

        return $row;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastCol = Coordinate::stringFromColumnIndex($this->totalCols);
                $dhotiOffset = $this->isDhotiBrand ? 3 : 0;

                $stockColNum = 5 + $dhotiOffset;
                $fsStartNum = $stockColNum + 1;
                $fsTlNum = $fsStartNum + 8;
                $hsStartNum = $fsStartNum + 9;
                $hsTlNum = $hsStartNum + 8;
                $grossNum = $hsStartNum + 9;

                $stockCol = Coordinate::stringFromColumnIndex($stockColNum);
                $fsStartCol = Coordinate::stringFromColumnIndex($fsStartNum);
                $fsTlCol = Coordinate::stringFromColumnIndex($fsTlNum);
                $hsStartCol = Coordinate::stringFromColumnIndex($hsStartNum);
                $hsTlCol = Coordinate::stringFromColumnIndex($hsTlNum);
                $grossCol = Coordinate::stringFromColumnIndex($grossNum);
                $remarksCol = Coordinate::stringFromColumnIndex($grossNum + 4);

                // Merge cells
                foreach ($this->merges as $range) {
                    $sheet->mergeCells($range);
                }

                // Use column-level styles (O(1) per column instead of O(rows) per cell)
                $sheet->getStyle('A')->applyFromArray([
                    'font' => ['bold' => true],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);
                $sheet->getStyle('B')->applyFromArray([
                    'font' => ['bold' => true],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_LEFT,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);
                for ($c = 3; $c <= 4 + $dhotiOffset; $c++) {
                    $col = Coordinate::stringFromColumnIndex($c);
                    $sheet->getStyle($col)->getAlignment()
                        ->setHorizontal(Alignment::HORIZONTAL_RIGHT)
                        ->setVertical(Alignment::VERTICAL_CENTER);
                }
                $sheet->getStyle($stockCol)->applyFromArray([
                    'font' => ['bold' => true],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'F8FAFC'],
                    ],
                ]);
                for ($c = $fsStartNum; $c <= $grossNum + 3; $c++) {
                    $col = Coordinate::stringFromColumnIndex($c);
                    $sheet->getStyle($col)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                }
                $sheet->getStyle($remarksCol)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

                foreach ([$fsTlCol, $hsTlCol] as $tlCol) {
                    $sheet->getStyle($tlCol)->applyFromArray([
                        'font' => ['bold' => true],
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['rgb' => 'F1F5F9'],
                        ],
                    ]);
                }
                $sheet->getStyle($grossCol)->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'CBD5E1'],
                    ],
                ]);

                // Ensure gridlines are visible and apply borders only to header rows (avoids instantiating 300k+ empty cells)
                $sheet->setShowGridlines(true);
                $sheet->getStyle("A1:{$lastCol}3")->applyFromArray([
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['rgb' => '000000'],
                        ],
                    ],
                ]);

                // Title Row (Row 1)
                $sheet->getRowDimension(1)->setRowHeight(28);
                $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'F1F5F9'],
                    ],
                ]);

                // Header Rows (Row 2 & 3)
                $sheet->getStyle("A2:{$lastCol}3")->applyFromArray([
                    'font' => ['bold' => true],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'E2E8F0'],
                    ],
                ]);
                $sheet->getStyle("{$fsStartCol}2:{$fsTlCol}2")->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('CBD5E1');
                $sheet->getStyle("{$grossCol}2:{$grossCol}3")->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('CBD5E1');
                $sheet->getStyle("{$fsStartCol}3:{$fsTlCol}3")->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F8FAFC');
                $sheet->getStyle("{$hsStartCol}3:{$hsTlCol}3")->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F8FAFC');
                $sheet->getStyle("{$fsTlCol}3")->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('CBD5E1');
                $sheet->getStyle("{$hsTlCol}3")->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('CBD5E1');

                // TOTAL rows styling via a single Conditional Formatting rule (avoids 87k+ cell style objects)
                if ($this->lastRow >= 4) {
                    $conditional = new Conditional();
                    $conditional->setConditionType(Conditional::CONDITION_EXPRESSION);
                    $conditional->addCondition('=$' . $stockCol . '4="TOTAL"');
                    $conditional->getStyle()->getFont()->setBold(true);
                    $conditional->getStyle()->getFill()
                        ->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setRGB('E2E8F0');

                    $sheet->setConditionalStyles("{$stockCol}4:{$lastCol}{$this->lastRow}", [$conditional]);
                }

                // Explicit column widths (fast alternative to ShouldAutoSize)
                $widths = [
                    1 => 8,   // S.NO
                    2 => 18,  // PRODUCT
                    3 => 15,  // ORDER FABRIC
                    4 => 15,  // FABRIC STOCK
                ];
                if ($this->isDhotiBrand) {
                    $widths[5] = 14; // DHOTI STOCK
                    $widths[6] = 15; // DHOTI REORDER
                    $widths[7] = 15; // DHOTI PENDING
                }
                $widths[$stockColNum] = 10; // STOCK
                for ($i = 0; $i < 8; $i++) {
                    $widths[$fsStartNum + $i] = 7;
                    $widths[$hsStartNum + $i] = 7;
                }
                $widths[$fsTlNum] = 9;
                $widths[$hsTlNum] = 9;
                $widths[$grossNum] = 12;
                $widths[$grossNum + 1] = 18; // UNIT
                $widths[$grossNum + 2] = 14; // C.NO
                $widths[$grossNum + 3] = 16; // STAGE STATUS
                $widths[$grossNum + 4] = 28; // REMARKS

                foreach ($widths as $colIdx => $width) {
                    $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($colIdx))->setWidth($width);
                }
            },
        ];
    }
}
