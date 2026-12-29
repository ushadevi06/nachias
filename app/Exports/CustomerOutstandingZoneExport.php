<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class CustomerOutstandingZoneExport implements FromArray, WithEvents, WithColumnWidths
{
    protected $zoneName;
    protected $period;
    protected $parties;
    protected $grandTotal;

    protected $subtotalRows = [];
    protected $grandTotalRow = 5;

    public function __construct(string $zoneName, string $period, array $parties, array $grandTotal)
    {
        $this->zoneName = $zoneName;
        $this->period = $period;
        $this->parties = $parties;
        $this->grandTotal = $grandTotal;
    }

    protected function fmtDr($val, bool $showZero = false): string
    {
        $num = (float) ($val ?? 0);
        if (!$showZero && $num <= 0) {
            return '';
        }
        return number_format($num, 2) . ' Dr';
    }

    public function array(): array
    {
        $rows = [];

        // Row 1: Report Title
        $rows[] = ['CUSTOMER OUTSTANDING REPORT', '', '', '', '', '', '', '', ''];
        // Row 2 & Row 3: Group & Details
        $rows[] = ['Group : ' . $this->zoneName, '', '', '', $this->period, '', '', '', ''];
        $rows[] = ['Details of: Pending Bills', '', '', '', '', '', '', '', ''];
        $rows[] = ['', '', '', '', '', '', '', '', ''];

        // Row 5: Column headers
        $rows[] = [
            "Party's Name",
            'Date',
            'Invoice No',
            'Pending Amount',
            '(< 30 days )',
            '30 to 60 days',
            '60 to 90 days',
            '(> 90 days )',
            'due by days',
        ];

        $currentRow = 6;
        $partyCount = count($this->parties);

        foreach ($this->parties as $pIdx => $party) {
            $bills = $party['bills'] ?? [];
            foreach ($bills as $bIdx => $b) {
                $rows[] = [
                    $bIdx === 0 ? ($party['customer_name'] ?? '') : '',
                    $b['date'] ?? '-',
                    $b['invoice_no'] ?? '-',
                    $this->fmtDr($b['pending_amount'] ?? 0),
                    $this->fmtDr($b['b_lt_30'] ?? 0),
                    $this->fmtDr($b['b_30_60'] ?? 0),
                    $this->fmtDr($b['b_60_90'] ?? 0),
                    $this->fmtDr($b['b_gt_90'] ?? 0),
                    $b['due_by_days'] ?? 0,
                ];
                $currentRow++;
            }

            $sub = $party['subtotal'] ?? [];
            $rows[] = [
                '',
                '',
                '',
                $this->fmtDr($sub['pending_amount'] ?? 0, true),
                $this->fmtDr($sub['b_lt_30'] ?? 0),
                $this->fmtDr($sub['b_30_60'] ?? 0),
                $this->fmtDr($sub['b_60_90'] ?? 0),
                $this->fmtDr($sub['b_gt_90'] ?? 0),
                '',
            ];
            $this->subtotalRows[] = $currentRow;
            $currentRow++;

            if ($pIdx < $partyCount - 1) {
                $rows[] = ['', '', '', '', '', '', '', '', ''];
                $currentRow++;
            }
        }

        $rows[] = [
            'Grand Total :',
            '',
            '',
            $this->fmtDr($this->grandTotal['pending_amount'] ?? 0, true),
            $this->fmtDr($this->grandTotal['b_lt_30'] ?? 0),
            $this->fmtDr($this->grandTotal['b_30_60'] ?? 0),
            $this->fmtDr($this->grandTotal['b_60_90'] ?? 0),
            $this->fmtDr($this->grandTotal['b_gt_90'] ?? 0),
            '',
        ];
        $this->grandTotalRow = $currentRow;

        return $rows;
    }

    public function columnWidths(): array
    {
        return [
            'A' => 38,
            'B' => 13,
            'C' => 18,
            'D' => 18,
            'E' => 17,
            'F' => 17,
            'G' => 17,
            'H' => 17,
            'I' => 13,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                $sheet->mergeCells('A1:I1');
                $sheet->getRowDimension(1)->setRowHeight(24);
                $sheet->getStyle('A1:I1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 13],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
                ]);

                $sheet->mergeCells('A2:D2');
                $sheet->mergeCells('E2:I2');
                $sheet->mergeCells('A3:D3');

                $sheet->getStyle('A2:I3')->getFont()->setBold(true)->setSize(11);
                $sheet->getStyle('E2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

                // Table header row 5
                $sheet->getStyle('A5:I5')->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
                    'borders' => [
                        'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']],
                        'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']],
                    ],
                ]);
                $sheet->getStyle('D5:I5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

                if ($this->grandTotalRow > 5) {
                    $sheet->getStyle("D6:I{$this->grandTotalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    $sheet->getStyle("A6:A{$this->grandTotalRow}")->getFont()->setBold(true);
                    $sheet->getStyle("D6:D{$this->grandTotalRow}")->getFont()->setBold(true);
                }

                foreach ($this->subtotalRows as $sRow) {
                    $sheet->getStyle("D{$sRow}:H{$sRow}")->applyFromArray([
                        'font' => ['bold' => true],
                        'borders' => [
                            'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']],
                            'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']],
                        ],
                    ]);
                }

                $gRow = $this->grandTotalRow;
                $sheet->mergeCells("A{$gRow}:C{$gRow}");
                $sheet->getStyle("A{$gRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("A{$gRow}:I{$gRow}")->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
                    'borders' => [
                        'top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '000000']],
                        'bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '000000']],
                    ],
                ]);
            },
        ];
    }
}
