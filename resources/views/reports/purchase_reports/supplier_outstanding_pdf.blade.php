<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Supplier Outstanding Report - {{ $store_label }}</title>
    <style>
        @page { margin: 18px 16px; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 8.5px; color: #0f172a; margin: 0; padding: 0; }
        .header-table { width: 100%; border-collapse: collapse; margin-bottom: 8px; border-bottom: 2px solid #1e293b; }
        .header-table td { padding-bottom: 5px; vertical-align: bottom; }
        .company-title { font-size: 12px; font-weight: bold; }
        .sub-title { font-size: 9px; color: #334155; margin-top: 2px; }
        .report-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .report-table th {
            background-color: #f1f5f9;
            color: #0f172a;
            font-weight: bold;
            font-size: 8px;
            padding: 5px 4px;
            border-top: 1.5px solid #000;
            border-bottom: 1.5px solid #000;
            border-left: 1px solid #cbd5e1;
            border-right: 1px solid #cbd5e1;
        }
        .report-table td {
            padding: 3.5px 4px;
            border-left: 1px solid #e2e8f0;
            border-right: 1px solid #e2e8f0;
            font-size: 8px;
            vertical-align: top;
            word-wrap: break-word;
        }
        .subtotal-row td {
            border-top: 1px solid #000 !important;
            border-bottom: 1px solid #000 !important;
            background-color: #f8fafc;
            font-weight: bold;
        }
        .spacer-row td {
            height: 6px;
            border: none !important;
            padding: 2px 0 !important;
        }
        .grand-row td {
            border-top: 1.5px solid #000 !important;
            border-bottom: 1.5px solid #000 !important;
            background-color: #e2e8f0;
            font-weight: bold;
            font-size: 8.5px;
            padding: 5px 4px;
        }
        .text-start { text-align: left; }
        .text-end { text-align: right; }
        .text-center { text-align: center; }
        .fw-bold { font-weight: bold; }
    </style>
</head>
<body>
    @php
        $fmtCr = function ($val, $showZero = false) {
            $num = (float) ($val ?? 0);
            if (!$showZero && $num <= 0) return '';
            return number_format($num, 2) . ' Cr';
        };
    @endphp

    <table class="header-table">
        <tr>
            <td style="width: 65%;">
                <div class="company-title">SUPPLIER OUTSTANDING REPORT — {{ strtoupper($company_name) }}</div>
                <div class="sub-title"><strong>Store :</strong> {{ $store_label }} &nbsp;|&nbsp; <strong>Party :</strong> {{ $party_title }} &nbsp;|&nbsp; <strong>Details of:</strong> Pending Bills</div>
            </td>
            <td class="text-end" style="width: 35%; font-size: 8.5px;">
                <div><strong>Period:</strong> {{ $period }}</div>
                <div><strong>Generated:</strong> {{ date('d-m-Y h:i A') }}</div>
            </td>
        </tr>
    </table>

    <table class="report-table">
        <thead>
            <tr>
                <th class="text-start" style="width: 24%;">Party's Name</th>
                <th class="text-start" style="width: 8%;">Date</th>
                <th class="text-start" style="width: 12%;">Invoice No</th>
                <th class="text-end" style="width: 11%;">Pending Amount</th>
                <th class="text-end" style="width: 10%;">(&lt; 30 days )</th>
                <th class="text-end" style="width: 10%;">30 to 60 days</th>
                <th class="text-end" style="width: 10%;">60 to 90 days</th>
                <th class="text-end" style="width: 10%;">(&gt; 90 days )</th>
                <th class="text-end" style="width: 5%;">due by days</th>
            </tr>
        </thead>
        <tbody>
            @forelse($parties as $pIdx => $party)
                @foreach($party['bills'] as $bIdx => $bill)
                    <tr>
                        <td class="text-start fw-bold">{{ $bIdx === 0 ? $party['supplier_name'] : '' }}</td>
                        <td class="text-start">{{ $bill['date'] }}</td>
                        <td class="text-start">{{ $bill['invoice_no'] }}</td>
                        <td class="text-end fw-bold">{{ $fmtCr($bill['pending_amount']) }}</td>
                        <td class="text-end">{{ $fmtCr($bill['b_lt_30']) }}</td>
                        <td class="text-end">{{ $fmtCr($bill['b_30_60']) }}</td>
                        <td class="text-end">{{ $fmtCr($bill['b_60_90']) }}</td>
                        <td class="text-end">{{ $fmtCr($bill['b_gt_90']) }}</td>
                        <td class="text-end">{{ $bill['due_by_days'] }}</td>
                    </tr>
                @endforeach
                <tr class="subtotal-row">
                    <td colspan="3"></td>
                    <td class="text-end">{{ $fmtCr($party['subtotal']['pending_amount'], true) }}</td>
                    <td class="text-end">{{ $fmtCr($party['subtotal']['b_lt_30']) }}</td>
                    <td class="text-end">{{ $fmtCr($party['subtotal']['b_30_60']) }}</td>
                    <td class="text-end">{{ $fmtCr($party['subtotal']['b_60_90']) }}</td>
                    <td class="text-end">{{ $fmtCr($party['subtotal']['b_gt_90']) }}</td>
                    <td></td>
                </tr>
                @if($pIdx < count($parties) - 1)
                    <tr class="spacer-row"><td colspan="9"></td></tr>
                @endif
            @empty
                <tr>
                    <td colspan="9" class="text-center" style="padding: 16px;">No pending bills found.</td>
                </tr>
            @endforelse
        </tbody>
        @if(!empty($parties))
        <tfoot>
            <tr class="grand-row">
                <td colspan="3" class="text-end">Grand Total :</td>
                <td class="text-end">{{ $fmtCr($grand_total['pending_amount'], true) }}</td>
                <td class="text-end">{{ $fmtCr($grand_total['b_lt_30']) }}</td>
                <td class="text-end">{{ $fmtCr($grand_total['b_30_60']) }}</td>
                <td class="text-end">{{ $fmtCr($grand_total['b_60_90']) }}</td>
                <td class="text-end">{{ $fmtCr($grand_total['b_gt_90']) }}</td>
                <td></td>
            </tr>
        </tfoot>
        @endif
    </table>
</body>
</html>
