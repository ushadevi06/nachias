<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Payment Voucher</title>
    <style>
        @page { size: A4; margin: 20px; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; color: #333; line-height: 1.5; margin: 0; padding: 0; }
        .container { width: 100%; border: 1px solid #000; padding: 0; box-sizing: border-box; }
        .header { border-bottom: 2px solid #000; padding: 15px; background: #f8f9fa; }
        .company-name { font-size: 18px; font-weight: bold; margin-bottom: 5px; color: #000; }
        .voucher-title { font-size: 16px; font-weight: bold; text-align: center; background: #333; color: #fff; padding: 5px; margin: 10px 0; }
        .section-title { font-weight: bold; text-decoration: underline; margin-bottom: 10px; font-size: 12px; }
        .details-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; table-layout: fixed; }
        .details-table td { padding: 8px; vertical-align: top; border: 1px solid #eee; word-wrap: break-word; }
        .details-table td:nth-child(1),
        .details-table td:nth-child(3) { font-weight: bold; color: #666; width: 15%; }
        .details-table td:nth-child(2),
        .details-table td:nth-child(4) { color: #000; width: 35%; }
        .amount-section { background: #f8f9fa; padding: 15px; border-top: 1px solid #000; border-bottom: 1px solid #000; margin: 20px 0; }
        .amount-row { font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .words { font-style: italic; color: #444; }
        .signature-table { width: 100%; border-collapse: collapse; margin-top: 40px; }
        .signature-box { text-align: center; vertical-align: bottom; padding-top: 20px; }
        .sig-line { border-top: 1px solid #000; width: 160px; margin: 0 auto 5px auto; }
        .footer { text-align: center; font-size: 9px; color: #888; margin-top: 20px; border-top: 1px dashed #ccc; padding-top: 10px; }

        /* Browser print: constrain to A4 width */
        @media screen {
            body { display: flex; justify-content: center; padding: 20px; background: #e0e0e0; }
            .container { max-width: 780px; background: #fff; }
        }
        @media print {
            body { background: #fff; padding: 0; display: block; }
            .container { max-width: 100%; border: 1px solid #000; }
            .voucher-title { background: #333 !important; color: #fff !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .header { background: #f8f9fa !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .amount-section { background: #f8f9fa !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <table width="100%">
                <tr>
                    <td width="20%">
                        <img src="{{ isset($is_print) && $is_print ? asset('assets/images/jc_logo.png') : public_path('assets/images/jc_logo.png') }}" style="width: 100px;">
                    </td>
                    <td width="80%" align="right">
                        <div class="company-name">{{ $setting->company_name }}</div>
                        <div>{{ $setting->address }}</div>
                        <div>{{ $setting->city->city_name ?? $setting->city }} - {{ $setting->zip_code }}</div>
                        <div>GSTIN: <strong>{{ $setting->gst_no }}</strong> | MOB: {{ $setting->toll_free_no }}</div>
                    </td>
                </tr>
            </table>
        </div>

        <div class="voucher-title">PAYMENT VOUCHER</div>

        <div style="padding: 20px;">
            <table class="details-table">
                <tr>
                    <td class="label">Voucher No:</td>
                    <td class="value"><strong>{{ $payment->payment_no }}</strong></td>
                    <td class="label">Date:</td>
                    <td class="value">{{ date('d-m-Y', strtotime($payment->payment_date)) }}</td>
                </tr>
                <tr>
                    <td class="label">Payment Type:</td>
                    <td class="value">{{ $payment->payment_type }}</td>
                    <td class="label">Payment Mode:</td>
                    <td class="value"><strong>{{ $payment->payment_mode }}</strong></td>
                </tr>
                <tr>
                    <td class="label">Status:</td>
                    <td class="value" colspan="3"><strong>{{ $payment->status ?: 'Pending' }}</strong></td>
                </tr>
                <tr>
                    <td class="label">Reference Type:</td>
                    <td class="value">{{ $payment->reference_type }}</td>
                    <td class="label">Reference No:</td>
                    <td class="value text-primary" style="word-break: break-word;"><strong>{{ $payment->reference_no ?: 'N/A' }}</strong></td>
                </tr>
                @if($payment->bank_name)
                <tr>
                    <td class="label">Bank Name:</td>
                    <td class="value" colspan="3">{{ $payment->bank_name }}</td>
                </tr>
                @endif
                @if($payment->transaction_no || $payment->cheque_no)
                <tr>
                    <td class="label">{{ $payment->cheque_no ? 'Cheque No' : 'Transaction No' }}:</td>
                    <td class="value">{{ $payment->cheque_no ?: $payment->transaction_no }}</td>
                    <td class="label">{{ $payment->cheque_date ? 'Cheque Date :' : '' }}</td>
                    <td class="value">{{ $payment->cheque_date ? date('d-m-Y', strtotime($payment->cheque_date)) : '' }}</td>
                </tr>
                @endif
            </table>

            <div class="amount-section">
                @php
                    $pdfTotalSettled = (float) $payment->amount + (float) ($payment->discount ?? 0) + (float) ($payment->other_deduction ?? 0) + (float) ($payment->credit_note_amount ?? 0);
                    $pdfHasAdj = (($payment->discount ?? 0) > 0 || ($payment->other_deduction ?? 0) > 0 || ($payment->credit_note_amount ?? 0) > 0);
                @endphp
                <div class="amount-row">
                    Amount Paid: ₹{{ number_format($payment->amount, 2) }}
                    @if($pdfHasAdj)
                        &nbsp;|&nbsp; Total Settled: ₹{{ number_format($pdfTotalSettled, 2) }}
                    @endif
                </div>
                @if(($payment->discount ?? 0) > 0 || ($payment->other_deduction ?? 0) > 0 || ($payment->credit_note_amount ?? 0) > 0)
                    <div style="font-size: 11px; margin-bottom: 6px;">
                        @if(($payment->discount ?? 0) > 0)
                            <strong>Discount:</strong> ₹{{ number_format($payment->discount, 2) }}
                        @endif
                        @if(($payment->discount ?? 0) > 0 && ($payment->other_deduction ?? 0) > 0)
                            &nbsp;|&nbsp;
                        @endif
                        @if(($payment->other_deduction ?? 0) > 0)
                            <strong>Other Deduction:</strong> ₹{{ number_format($payment->other_deduction, 2) }}
                        @endif
                        @if(($payment->credit_note_amount ?? 0) > 0)
                            @if(($payment->discount ?? 0) > 0 || ($payment->other_deduction ?? 0) > 0)
                                &nbsp;|&nbsp;
                            @endif
                            <strong>Credit Note Adjusted:</strong> ₹{{ number_format($payment->credit_note_amount, 2) }}
                            @if($payment->creditNotes && $payment->creditNotes->isNotEmpty())
                                ({{ $payment->creditNotes->pluck('credit_note_no')->implode(', ') }})
                            @endif
                        @endif
                    </div>
                @endif
                <div class="words text-uppercase"><strong>Amount in words:</strong> {{ $totalInWords }} Only</div>
            </div>

            @if(!empty($referenceBalances) && count($referenceBalances) > 0)
            <div style="margin-top: 15px;">
                <div class="section-title">Reference Balance Pending:</div>
                <table class="details-table" style="margin-bottom: 10px;">
                    <thead>
                        <tr style="background: #f8f9fa;">
                            <th style="width: 8%; padding: 6px; border: 1px solid #ccc; text-align: center;">#</th>
                            <th style="width: 32%; padding: 6px; border: 1px solid #ccc; text-align: left;">Reference No</th>
                            <th style="width: 20%; padding: 6px; border: 1px solid #ccc; text-align: right;">Total Amount</th>
                            <th style="width: 20%; padding: 6px; border: 1px solid #ccc; text-align: right;">Paid Till Date</th>
                            <th style="width: 20%; padding: 6px; border: 1px solid #ccc; text-align: right;">Balance Pending</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($referenceBalances as $idx => $rb)
                        <tr>
                            <td style="padding: 6px; border: 1px solid #ddd; text-align: center; font-weight: normal; color: #000; width: auto;">{{ $idx + 1 }}</td>
                            <td style="padding: 6px; border: 1px solid #ddd; text-align: left; font-weight: bold; color: #000; width: auto;">{{ $rb['reference_no'] }}</td>
                            <td style="padding: 6px; border: 1px solid #ddd; text-align: right; font-weight: normal; color: #000; width: auto;">₹{{ number_format($rb['total'], 2) }}</td>
                            <td style="padding: 6px; border: 1px solid #ddd; text-align: right; font-weight: normal; color: #000; width: auto;">₹{{ number_format($rb['paid'], 2) }}</td>
                            <td style="padding: 6px; border: 1px solid #ddd; text-align: right; font-weight: bold; color: {{ $rb['pending'] > 0 ? '#dc3545' : '#198754' }}; width: auto;">₹{{ number_format($rb['pending'], 2) }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                    @if(count($referenceBalances) > 1)
                    <tfoot>
                        <tr style="background: #f8f9fa; font-weight: bold;">
                            <td colspan="2" style="padding: 6px; border: 1px solid #ccc; text-align: right; color: #000; width: auto;">Total</td>
                            <td style="padding: 6px; border: 1px solid #ccc; text-align: right; color: #000; width: auto;">₹{{ number_format(collect($referenceBalances)->sum('total'), 2) }}</td>
                            <td style="padding: 6px; border: 1px solid #ccc; text-align: right; color: #000; width: auto;">₹{{ number_format(collect($referenceBalances)->sum('paid'), 2) }}</td>
                            <td style="padding: 6px; border: 1px solid #ccc; text-align: right; color: #dc3545; width: auto;">₹{{ number_format(collect($referenceBalances)->sum('pending'), 2) }}</td>
                        </tr>
                    </tfoot>
                    @endif
                </table>
            </div>
            @endif

            @if($payment->remarks)
            <div style="margin-top: 20px;">
                <div class="section-title">Remarks / Particulars:</div>
                <div style="padding: 10px; border: 1px dashed #ccc; background: #fff;">
                    {{ $payment->remarks }}
                </div>
            </div>
            @endif

            <table class="signature-table">
                <tr>
                    <td class="signature-box" style="width: 32%;">
                        <div class="sig-line"></div>
                        <div>Receiver's Signature</div>
                    </td>
                    <td class="signature-box" style="width: 28%;"></td>
                    <td class="signature-box" style="width: 40%;">
                        <div style="font-weight: bold; margin-bottom: 40px; white-space: nowrap;">For {{ $setting->company_name }}</div>
                        <div class="sig-line"></div>
                        <div>Authorised Signature</div>
                    </td>
                </tr>
            </table>
        </div>
    </div>
    @if(isset($is_print) && $is_print)
        <script>
            window.onload = function() {
                window.print();
            }
        </script>
    @endif
</body>
</html>
