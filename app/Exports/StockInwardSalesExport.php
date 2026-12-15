<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StockInwardSalesExport implements FromArray, WithTitle, WithStyles, WithEvents, WithStrictNullComparison
{
    protected array $warehouses;
    protected array $rows;
    protected array $totals;
    protected array $meta;
    protected array $sheetRows = [];

    protected int $totalCols = 0;
    protected int $inwardStartCol = 3;
    protected int $inwardEndCol = 3;
    protected int $salesStartCol = 4;
    protected int $salesEndCol = 4;
    protected int $closingCol = 5;
    protected int $returnCol = 6;
    protected int $netClosingCol = 7;
    protected int $lastRow = 4;

    public function __construct(array $warehouses, array $rows, array $totals, array $meta)
    {
        $this->warehouses = array_values($warehouses);
        $this->rows = $rows;
        $this->totals = $totals;
        $this->meta = $meta;

        $this->buildSheetRows();
    }

    protected function colLetter(int $index): string
    {
        return Coordinate::stringFromColumnIndex($index);
    }

    protected function blankIfZero($value)
    {
        $num = floatval($value);
        return $num == 0.0 ? '' : (round($num, 2) == round($num, 0) ? (int) round($num) : round($num, 2));
    }

    protected function zeroOrNum($value)
    {
        $num = floatval($value);
        if ($num == 0.0) {
            return 0;
        }
        return round($num, 2) == round($num, 0) ? (int) round($num) : round($num, 2);
    }

    protected function buildSheetRows(): void
    {
        $whCount = max(1, count($this->warehouses));

        $this->inwardStartCol = 3;
        $this->inwardEndCol = $this->inwardStartCol + $whCount - 1;
        $this->salesStartCol = $this->inwardEndCol + 1;
        $this->salesEndCol = $this->salesStartCol + $whCount - 1;
        $this->closingCol = $this->salesEndCol + 1;
        $this->returnCol = $this->closingCol + 1;
        $this->netClosingCol = $this->returnCol + 1;
        $this->totalCols = $this->netClosingCol;

        $whLabels = array_map(fn($wh) => $wh['label'], $this->warehouses);
        $whTitleSuffix = !empty($whLabels) ? ' (' . implode(' & ', $whLabels) . ')' : '';

        $fromDate = $this->meta['from_date'] ?? date('Y-m-d');
        $toDate = $this->meta['to_date'] ?? date('Y-m-d');
        $fromFmt = date('d.m.Y', strtotime($fromDate));
        $toFmt = date('d.m.Y', strtotime($toDate));
        $dateText = ($fromDate === $toDate)
            ? "on {$fromFmt}"
            : "({$fromFmt} to {$toFmt})";

        $title = "Stock Inward & Sales Report {$dateText}{$whTitleSuffix}";

        // Row 1: Title
        $titleRow = array_fill(0, $this->totalCols, '');
        $titleRow[0] = $title;
        $this->sheetRows[] = $titleRow;

        // Row 2: Main Headers
        $headerRow1 = ['Brand', 'Op.Stock'];
        $headerRow1[] = 'Inward';
        for ($i = 1; $i < $whCount; $i++) {
            $headerRow1[] = '';
        }
        $headerRow1[] = 'Sales';
        for ($i = 1; $i < $whCount; $i++) {
            $headerRow1[] = '';
        }
        $headerRow1[] = 'Closing';
        $headerRow1[] = 'Sales Return';
        $headerRow1[] = 'Net Closing';
        $this->sheetRows[] = $headerRow1;

        // Row 3: Warehouse Sub-headers under Inward & Sales
        $headerRow2 = ['', ''];
        foreach ($this->warehouses as $wh) {
            $headerRow2[] = $wh['label'];
        }
        if (empty($this->warehouses)) {
            $headerRow2[] = '-';
        }
        foreach ($this->warehouses as $wh) {
            $headerRow2[] = $wh['label'];
        }
        if (empty($this->warehouses)) {
            $headerRow2[] = '-';
        }
        $headerRow2[] = '';
        $headerRow2[] = '';
        $headerRow2[] = '';
        $this->sheetRows[] = $headerRow2;

        // Data Rows
        foreach ($this->rows as $row) {
            $dataRow = [
                $row['brand_name'],
                $this->blankIfZero($row['op_stock']),
            ];

            if (!empty($this->warehouses)) {
                foreach ($this->warehouses as $wh) {
                    $whId = $wh['id'];
                    $dataRow[] = $this->blankIfZero($row['inward_by_wh'][$whId] ?? 0);
                }
                foreach ($this->warehouses as $wh) {
                    $whId = $wh['id'];
                    $dataRow[] = $this->blankIfZero($row['sales_by_wh'][$whId] ?? 0);
                }
            } else {
                $dataRow[] = '';
                $dataRow[] = '';
            }

            $dataRow[] = $this->blankIfZero($row['closing']);
            $dataRow[] = $this->blankIfZero($row['sales_return']);
            $dataRow[] = $this->blankIfZero($row['net_closing']);

            $this->sheetRows[] = $dataRow;
        }

        // Total Row
        $totalRow = [
            'Total',
            $this->zeroOrNum($this->totals['op_stock'] ?? 0),
        ];
        if (!empty($this->warehouses)) {
            foreach ($this->warehouses as $wh) {
                $whId = $wh['id'];
                $totalRow[] = $this->zeroOrNum($this->totals['inward_by_wh'][$whId] ?? 0);
            }
            foreach ($this->warehouses as $wh) {
                $whId = $wh['id'];
                $totalRow[] = $this->zeroOrNum($this->totals['sales_by_wh'][$whId] ?? 0);
            }
        } else {
            $totalRow[] = 0;
            $totalRow[] = 0;
        }
        $totalRow[] = $this->zeroOrNum($this->totals['closing'] ?? 0);
        $totalRow[] = $this->zeroOrNum($this->totals['sales_return'] ?? 0);
        $totalRow[] = $this->zeroOrNum($this->totals['net_closing'] ?? 0);

        $this->sheetRows[] = $totalRow;
        $this->lastRow = count($this->sheetRows);
    }

    public function array(): array
    {
        return $this->sheetRows;
    }

    public function title(): string
    {
        return 'Stock Inward & Sales';
    }

    public function styles(Worksheet $sheet)
    {
        return [];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastCol = $this->colLetter($this->totalCols);
                $lastRow = $this->lastRow;

                // Merge Title Row
                $sheet->mergeCells("A1:{$lastCol}1");

                // Merge Inward & Sales Header Groups if > 1 warehouse
                if ($this->inwardEndCol > $this->inwardStartCol) {
                    $inStart = $this->colLetter($this->inwardStartCol);
                    $inEnd = $this->colLetter($this->inwardEndCol);
                    $sheet->mergeCells("{$inStart}2:{$inEnd}2");
                }
                if ($this->salesEndCol > $this->salesStartCol) {
                    $sStart = $this->colLetter($this->salesStartCol);
                    $sEnd = $this->colLetter($this->salesEndCol);
                    $sheet->mergeCells("{$sStart}2:{$sEnd}2");
                }

                // Title Row Style
                $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
                    'font' => [
                        'bold' => true,
                        'size' => 14,
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);
                $sheet->getRowDimension(1)->setRowHeight(28);

                // Header Rows (Row 2 & 3) Style
                $sheet->getStyle("A2:{$lastCol}3")->applyFromArray([
                    'font' => [
                        'bold' => true,
                        'size' => 11,
                    ],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'D2E3F5'],
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'wrapText' => true,
                    ],
                ]);
                $sheet->getRowDimension(2)->setRowHeight(24);
                $sheet->getRowDimension(3)->setRowHeight(28);

                // All Data & Total Rows Alignment + Font
                if ($lastRow >= 4) {
                    $sheet->getStyle("A4:{$lastCol}{$lastRow}")->applyFromArray([
                        'font' => [
                            'size' => 11,
                        ],
                        'alignment' => [
                            'horizontal' => Alignment::HORIZONTAL_CENTER,
                            'vertical' => Alignment::VERTICAL_CENTER,
                        ],
                    ]);

                    // Brand column bold
                    $sheet->getStyle("A4:A{$lastRow}")->getFont()->setBold(true);

                    // Total Row bold
                    $sheet->getStyle("A{$lastRow}:{$lastCol}{$lastRow}")->getFont()->setBold(true);

                    for ($r = 4; $r <= $lastRow; $r++) {
                        $sheet->getRowDimension($r)->setRowHeight(22);
                    }
                }

                // Borders for entire table (Row 1 to lastRow)
                $sheet->getStyle("A1:{$lastCol}{$lastRow}")->applyFromArray([
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['rgb' => '000000'],
                        ],
                    ],
                ]);

                // Column Widths
                $sheet->getColumnDimension('A')->setWidth(26);
                for ($c = 2; $c <= $this->totalCols; $c++) {
                    $col = $this->colLetter($c);
                    $sheet->getColumnDimension($col)->setWidth(18);
                }

                // Page Setup
                $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
                $sheet->getPageSetup()->setFitToWidth(1);
                $sheet->getPageSetup()->setFitToHeight(0);
            },
        ];
    }
}
