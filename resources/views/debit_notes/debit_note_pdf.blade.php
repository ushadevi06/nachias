<!DOCTYPE html>
<html>

<head>
  <meta charset="utf-8">
  <title>Debit Note - {{ $debitNote->debit_note_no }}</title>

  <style>
    @page {
      size: A4;
      margin: 15px 20px;
    }

    body {
      font-family: DejaVu Sans, Arial, sans-serif;
      font-size: 9px;
      color: #000;
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }

    .table {
      width: 100%;
      border-collapse: collapse;
    }

    td {
      vertical-align: top;
    }

    * {
      box-sizing: border-box;
    }

    .company-name {
      font-size: 18px;
      font-weight: bold;
    }

    .invoice-items {
      width: 100%;
      border-collapse: collapse;
      table-layout: fixed;
    }

    .invoice-items th {
      background-color: #f2f2f2;
      border-bottom: 1px solid #000;
      border-right: 1px solid #000;
      padding: 6px 4px;
      font-size: 12px;
      font-weight: bold;
      text-align: center;
    }

    .invoice-items td {
      border-right: 1px solid #000;
      padding: 4px 8px;
      font-size: 12px;
      vertical-align: top;
      height: 20px;
    }

    .invoice-items th:last-child,
    .invoice-items td:last-child {
      border-right: none;
    }

    .center {
      text-align: center;
    }

    .right {
      text-align: right;
    }

    .bold {
      font-weight: bold;
    }

    .content-table th {
      border-right: 1px solid #000;
    }

    .content-table th:last-child {
      border-right: none;
    }

    tr {
      page-break-inside: avoid;
    }

    tbody {
      page-break-inside: avoid;
    }

    .table-wrapper {
      width: 100%;
      border: 1px solid #000;
      background-color: #fff;
    }

    @media print {
      body {
        font-size: 8px;
        margin: 0;
        padding: 0;
      }

      .table-wrapper {
        width: 100% !important;
        overflow: hidden;
      }
    }
  </style>
</head>

<body>
@php
  $allItems = $debitNote->items;

  $preGstCharges = $debitNote->charges ? $debitNote->charges->where('tax_type', 'Pre-GST')->sum('charge_amount') : 0;
  $postGstCharges = $debitNote->charges ? $debitNote->charges->where('tax_type', 'Post-GST')->sum('charge_amount') : 0;

  $extraSummaryLines = 1; // 1 for Total Meters row
  if ($preGstCharges > 0) $extraSummaryLines++;
  if (($debitNote->discount_percent ?? 0) > 0) $extraSummaryLines++;
  if ($preGstCharges > 0 || ($debitNote->discount_percent ?? 0) > 0) $extraSummaryLines++;
  if ($postGstCharges > 0) $extraSummaryLines++;
  if ($debitNote->round_off != 0) $extraSummaryLines++;
  if (!empty($debitNote->remarks)) $extraSummaryLines += max(1, (int)ceil(strlen($debitNote->remarks) / 55));

  $wordsLen = strlen(numberToWords($debitNote->grand_total ?? 0));
  if ($wordsLen > 55) $extraSummaryLines += (int)ceil($wordsLen / 55) - 1;

  $supplier = $debitNote->supplier ?? $debitNote->stockEntry?->grnEntry?->supplier;
  $suppAddrParts = $supplier ? array_filter([
      $supplier->address_line_1, $supplier->address_line_2, $supplier->address_line_3,
      $supplier->city?->city_name, $supplier->state?->state_name
  ]) : [];
  $suppAddrLen = strlen(implode(' ', $suppAddrParts));
  if ($suppAddrLen > 65) {
      $extraSummaryLines += (int)ceil($suppAddrLen / 65) - 1;
  }

  $rowsOnLastPage = max(1, 14 - $extraSummaryLines);
  $rowsOnFullPage = 25;

  $pages = [];
  $remaining = collect($allItems);

  if ($remaining->count() === 0) {
      $pages[] = [
          'items' => collect(),
          'fillerRows' => $rowsOnLastPage
      ];
  } elseif ($remaining->count() <= $rowsOnLastPage) {
      $pages[] = [
          'items' => $remaining,
          'fillerRows' => max(0, $rowsOnLastPage - $remaining->count())
      ];
  } else {
      while ($remaining->count() > 0) {
          $remCount = $remaining->count();
          if ($remCount <= $rowsOnLastPage) {
              $pages[] = [
                  'items' => $remaining,
                  'fillerRows' => max(0, $rowsOnLastPage - $remCount)
              ];
              break;
          }
          if ($remCount <= $rowsOnFullPage + $rowsOnLastPage) {
              $take = min($rowsOnFullPage, $remCount - 1);
              if ($remCount - $take > $rowsOnLastPage) {
                  $take = $remCount - $rowsOnLastPage;
              }
          } else {
              $take = $rowsOnFullPage;
          }
          $pages[] = [
              'items' => $remaining->take($take),
              'fillerRows' => 0
          ];
          $remaining = $remaining->slice($take)->values();
      }
  }

  $totalPages = count($pages);
  $overallIndex = 0;
@endphp

@foreach($pages as $pageIndex => $pageData)
  @php
    $chunk = $pageData['items'];
    $fillerRows = $pageData['fillerRows'];
    $isLastPage = ($pageIndex === $totalPages - 1);
  @endphp
  <div class="page-wrapper" style="{{ !$isLastPage ? 'page-break-after: always;' : '' }}">
    <!-- HEADER SECTION -->
    <table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #000; border-collapse:collapse;">
      <tr>
        <td width="25%" style="padding: 10px; vertical-align: middle;">
          @php
            $logoPath = public_path('assets/images/jc_logo.png');
            $logoBase64 = '';
            if (file_exists($logoPath)) {
              $logoData = file_get_contents($logoPath);
              $logoBase64 = 'data:image/png;base64,' . base64_encode($logoData);
            }
          @endphp
          @if($logoBase64)
            <img src="{{ $logoBase64 }}" style="width: 140px;">
          @else
            <img
              src="{{ isset($is_print) && $is_print ? url('assets/images/jc_logo.png') : public_path('assets/images/jc_logo.png') }}"
              style="width: 140px;">
          @endif
        </td>
        <td width="50%" align="center" style="vertical-align: middle;">
          <div style="font-size: 20px; font-weight: bold;">DEBIT NOTE</div>
        </td>
        <td width="25%" align="right" style="vertical-align: middle;">
        </td>
      </tr>
      <tr style="border-top: 1px solid #000; border-bottom:4px double #000;">
        <td colspan="3" style="padding: 0;">
          @php
            $supplier = $debitNote->supplier ?? $debitNote->stockEntry?->grnEntry?->supplier;
          @endphp
          <table width="100%" cellpadding="6" cellspacing="0" style="border-bottom:4px double #000; line-height:1.4;">
            <tr>
              <td>
                @if($supplier)
                  <strong style="font-size:16px;">{{ $supplier->name }}</strong><br>
                  <strong>Sales Off / Postal Add:</strong> {{ $supplier->address_line_1 ?? '' }}
                  {{ $supplier->address_line_2 ? ', ' . $supplier->address_line_2 : '' }}
                  {{ $supplier->address_line_3 ? ', ' . $supplier->address_line_3 : '' }}
                  {{ $supplier->city ? ', ' . $supplier->city->city_name : '' }}
                  {{ $supplier->state ? ', ' . $supplier->state->state_name : '' }}
                  {{ $supplier->zip_code ? ' - ' . $supplier->zip_code : '' }}.<br>
                  <strong>GST No: {{ $supplier->gst_no ?? '-' }}</strong> &nbsp;
                  State: <strong>{{ $supplier->state->state_name ?? '-' }}
                    ({{ $supplier->state->state_code ?? '' }})</strong> &nbsp;
                  Tel: <strong>{{ $supplier->mobile_no ?? '-' }}</strong><br>
                  Email: <strong>{{ $supplier->email ?? '-' }}</strong> | Website:
                  <strong>{{ $supplier->website_url ?? '-' }}</strong>
                @else
                  <strong style="font-size:16px;">Supplier: N/A</strong>
                @endif
              </td>
            </tr>
          </table>
          <table width="100%" cellpadding="6" cellspacing="0" style="border-collapse:collapse; line-height:1.4;">
            <tr>
              <td width="50%" style="border-right: 1px solid #000; font-size: 11px;">
                Debit Note No: <strong>{{ $debitNote->debit_note_no }}</strong><br>
                Reference No: <strong>{{ $debitNote->reference_no ?? '-' }}</strong><br>
                @if(($debitNote->debit_note_type ?? '') == 'stock' || $debitNote->stock_entry_id)
                  Reference Stock Entry: <strong>{{ $debitNote->stockEntry->stock_entry_no ?? ('STK-' . $debitNote->stock_entry_id) }}</strong><br>
                @else
                  Reference Invoice: <strong>{{ $debitNote->purchaseInvoice->invoice_no ?? '-' }}</strong><br>
                @endif
                Reason: <strong>{{ $debitNote->reason ?? '-' }}</strong>
              </td>
              <td width="50%" style="padding:6px; line-height:1.4; font-size: 11px;">
                Date: <strong>{{ $debitNote->debit_note_date ? $debitNote->debit_note_date->format('d/m/Y') : '-' }}</strong><br>
                Destination: <strong>{{ $supplier?->city?->city_name ?? '-' }}</strong><br>
                Place of Supply: <strong>{{ $supplier?->state?->state_name ?? '-' }}</strong>
              </td>
            </tr>
          </table>
        </td>
      </tr>
    </table>

    <!-- INVOICE TO SECTION -->
    <table width="100%" cellpadding="0" cellspacing="0"
      style="border:1px solid #000; border-collapse:collapse; border-top:none;">
      <tr>
        <td width="100%" style="vertical-align:top;">
          <table width="100%" cellpadding="6" cellspacing="0">
            <tr style="background-color:#cccccc;">
              <td style="text-align:center; font-weight:bold; border-bottom:1px solid #000;">
                BILL TO (PURCHASER)
              </td>
            </tr>
            <tr>
              <td style="line-height:1.5;">
                <strong style="font-size:12px;">{{ $setting->company_name }}</strong><br>
                <span style="font-size:10px;">{{ $setting->address }}</span><br>
                <span style="font-size:10px;">{{ $setting->city->city_name ?? $setting->city }} -
                  {{ $setting->zip_code }}</span><br>
                <span style="font-size:10px;">GSTIN: <strong>{{ $setting->gst_no }}</strong> &nbsp;&nbsp; State:
                  <strong>{{ $setting->state->state_name ?? $setting->state }}</strong></span><br>
                <span style="font-size:10px;">MOB: {{ $setting->toll_free_no }}</span>
              </td>
            </tr>
          </table>
        </td>
      </tr>
    </table>

    <!-- ITEMS TABLE SECTION -->
    <div class="table-wrapper" style="border-top:none;">
      <table width="100%" cellpadding="0" cellspacing="0" class="content-table"
        style="border-collapse:collapse; table-layout:fixed; width:100%;">
        <colgroup>
          <col style="width:4%;">
          <col style="width:23%;">
          <col style="width:10%;">
          <col style="width:9%;">
          <col style="width:11%;">
          <col style="width:12%;">
          <col style="width:6%;">
          <col style="width:11%;">
          <col style="width:14%;">
        </colgroup>
        <tbody>
          <tr style="background-color:#f2f2f2;">
            <th
              style="border-bottom:1px solid #000; border-right:1px solid #000; font-size:9.5px; padding:6px 3px; text-align:center; vertical-align:middle;">
              S.No</th>
            <th
              style="border-bottom:1px solid #000; border-right:1px solid #000; font-size:9.5px; padding:6px 3px; text-align:center; vertical-align:middle;">
              ITEM DESCRIPTION</th>
            <th
              style="border-bottom:1px solid #000; border-right:1px solid #000; font-size:9.5px; padding:6px 3px; text-align:center; vertical-align:middle;">
              ART NO</th>
            <th
              style="border-bottom:1px solid #000; border-right:1px solid #000; font-size:9.5px; padding:6px 3px; text-align:center; vertical-align:middle;">
              HSN CODE</th>
            <th
              style="border-bottom:1px solid #000; border-right:1px solid #000; font-size:9.5px; padding:6px 3px; text-align:center; vertical-align:middle;">
              SUPPLIER DESIGN NAME</th>
            <th
              style="border-bottom:1px solid #000; border-right:1px solid #000; font-size:9.5px; padding:6px 3px; text-align:center; vertical-align:middle;">
              QUANTITY</th>
            <th
              style="border-bottom:1px solid #000; border-right:1px solid #000; font-size:9.5px; padding:6px 3px; text-align:center; vertical-align:middle;">
              UOM</th>
            <th
              style="border-bottom:1px solid #000; border-right:1px solid #000; font-size:9.5px; padding:6px 3px; text-align:center; vertical-align:middle;">
              RATE (₹)</th>
            <th style="border-bottom:1px solid #000; font-size:9.5px; padding:6px 3px; text-align:center; vertical-align:middle;">AMOUNT (₹)
            </th>
          </tr>

          @foreach($chunk as $item)
            @php
              $overallIndex++;
              $supplierDesignName = '-';
              $artNo = '-';
              $hsnCode = $item->hsn_code ?? '';

              if ($item->purchase_invoice_item_id) {
                $dbInvItem = \App\Models\PurchaseInvoiceItem::with(['purchaseOrderItem', 'purchaseInvoice'])->find($item->purchase_invoice_item_id);
                $poItem = $dbInvItem->purchaseOrderItem ?? ($dbInvItem?->purchaseInvoice?->purchase_order_id ? \App\Models\PurchaseOrderItem::where('purchase_order_id', $dbInvItem->purchaseInvoice->purchase_order_id)->where('raw_material_id', $dbInvItem->raw_material_id)->first() : null);
                $supplierDesignName = $poItem->supplier_design_name ?? '-';
                $grnItem = \App\Models\GrnEntryItem::where('purchase_invoice_item_id', $item->purchase_invoice_item_id)->first();
                $artNo = $grnItem->art_no ?? '-';
                if ($hsnCode === '') {
                  $hsnCode = $dbInvItem->hsn_code ?? '';
                }
              } elseif ($item->stock_entry_item_id) {
                $dbStockItem = \App\Models\StockEntryItem::with('grnEntryItem')->find($item->stock_entry_item_id);
                $artNo = $dbStockItem->art_no ?? $dbStockItem?->grnEntryItem?->art_no ?? '-';
                $supplierDesignName = $dbStockItem->finished_item_code ?? '-';
              }
            @endphp
            <tr>
              <td style="padding:4px 3px; text-align:center; font-size:10px; border-right:1px solid #000; word-wrap:break-word;">{{ $overallIndex }}</td>
              <td style="padding:4px 4px; font-size:10px; border-right:1px solid #000; word-wrap:break-word;">{{ $item->rawMaterial->name ?? '' }}</td>
              <td style="padding:4px 4px; font-size:10px; border-right:1px solid #000; word-wrap:break-word;">{{ $artNo }}</td>
              <td style="padding:4px 3px; text-align:center; font-size:10px; border-right:1px solid #000; word-wrap:break-word;">{{ $hsnCode ?: '-' }}</td>
              <td style="padding:4px 4px; font-size:10px; border-right:1px solid #000; word-wrap:break-word;">{{ $supplierDesignName }}</td>
              <td style="padding:4px 4px; text-align:right; font-size:10px; border-right:1px solid #000; white-space:nowrap;">
                {{ number_format($item->quantity, 2) }}
              </td>
              <td style="padding:4px 3px; text-align:center; font-size:10px; border-right:1px solid #000;">
                {{ $item->uom->uom_code ?? '-' }}
              </td>
              <td style="padding:4px 4px; text-align:right; font-size:10px; border-right:1px solid #000; white-space:nowrap;">
                {{ number_format($item->rate, 2) }}
              </td>
              <td style="padding:4px 4px; text-align:right; font-size:10px; white-space:nowrap;">{{ number_format($item->amount, 2) }}</td>
            </tr>
          @endforeach

          @for($i = 0; $i < $fillerRows; $i++)
            <tr>
              <td style="height:18px; border-right:1px solid #000;">&nbsp;</td>
              <td style="border-right:1px solid #000;">&nbsp;</td>
              <td style="border-right:1px solid #000;">&nbsp;</td>
              <td style="border-right:1px solid #000;">&nbsp;</td>
              <td style="border-right:1px solid #000;">&nbsp;</td>
              <td style="border-right:1px solid #000;">&nbsp;</td>
              <td style="border-right:1px solid #000;">&nbsp;</td>
              <td style="border-right:1px solid #000;">&nbsp;</td>
              <td>&nbsp;</td>
            </tr>
          @endfor

          @if($isLastPage)
            @php
              $totalMeters = $allItems->sum('quantity');
              $preGstCharges = $debitNote->charges ? $debitNote->charges->where('tax_type', 'Pre-GST')->sum('charge_amount') : 0;
              $postGstCharges = $debitNote->charges ? $debitNote->charges->where('tax_type', 'Post-GST')->sum('charge_amount') : 0;
              $discountAmt = $debitNote->discount_amount ?? (($debitNote->sub_total + $preGstCharges) * ($debitNote->discount_percent ?? 0) / 100);
              $taxableAmt = $debitNote->taxable_amount ?? (($debitNote->sub_total + $preGstCharges) - $discountAmt);
            @endphp
            <tr style="border-top:1px solid #000; font-weight:bold;">
              <td colspan="5" style="border-right:1px solid #000; padding:5px; text-align:right; font-size:10px;">Total</td>
              <td style="border-right:1px solid #000; padding:5px 4px; text-align:right; font-size:10px; white-space:nowrap;">
                {{ number_format($totalMeters, 2) }}
              </td>
              <td style="border-right:1px solid #000; padding:5px;">&nbsp;</td>
              <td style="border-right:1px solid #000; padding:5px;">&nbsp;</td>
              <td style="padding:5px;">&nbsp;</td>
            </tr>

            <tr style="border-top:1px solid #000; font-weight:bold;">
              <td colspan="7" style="border-right:1px solid #000; padding:5px; text-align:right; font-size:10px;">Sub Total</td>
              <td colspan="2" style="text-align:right; padding:5px; border-top:1px solid #000; font-size:10px;">
                {{ number_format($debitNote->sub_total, 2) }}
              </td>
            </tr>

            @if($debitNote->charges && $debitNote->charges->count() > 0)
              @foreach($debitNote->charges->where('tax_type', 'Pre-GST') as $ch)
                @if($ch->charge_amount > 0)
                  <tr>
                    <td colspan="7" style="border-right:1px solid #000; padding:4px 5px; text-align:right; font-size:10px;">{{ $ch->charge_name }}</td>
                    <td colspan="2" style="text-align:right; padding:4px 5px; font-size:10px;">{{ number_format($ch->charge_amount, 2) }}</td>
                  </tr>
                @endif
              @endforeach
            @elseif($preGstCharges > 0)
              <tr>
                <td colspan="7" style="border-right:1px solid #000; padding:4px 5px; text-align:right; font-size:10px;">Pre-GST Charges</td>
                <td colspan="2" style="text-align:right; padding:4px 5px; font-size:10px;">{{ number_format($preGstCharges, 2) }}</td>
              </tr>
            @endif

            @if(($debitNote->discount_percent ?? 0) > 0)
              <tr>
                <td colspan="7" style="border-right:1px solid #000; padding:5px; text-align:right; font-size:10px;">Discount ({{ number_format($debitNote->discount_percent, 2) }}%)</td>
                <td colspan="2" style="text-align:right; padding:5px; font-size:10px;">-{{ number_format($discountAmt, 2) }}</td>
              </tr>
            @endif

            @if($preGstCharges > 0 || ($debitNote->discount_percent ?? 0) > 0)
              <tr style="font-weight:bold;">
                <td colspan="7" style="border-right:1px solid #000; padding:5px; text-align:right; font-size:10px;">Taxable Total</td>
                <td colspan="2" style="text-align:right; padding:5px; font-size:10px;">{{ number_format($taxableAmt, 2) }}</td>
              </tr>
            @endif

            @if($debitNote->other_state == 'Y')
              <tr>
                <td colspan="7" style="border-right:1px solid #000; padding:4px 5px; text-align:right; font-size:10px;">IGST
                  ({{ $debitNote->igst_percent }}%)</td>
                <td colspan="2" style="text-align:right; padding:4px 5px; font-size:10px;">
                  {{ number_format($taxableAmt * ($debitNote->igst_percent / 100), 2) }}
                </td>
              </tr>
            @else
              <tr>
                <td colspan="7" style="border-right:1px solid #000; padding:4px 5px; text-align:right; font-size:10px;">CGST
                  ({{ $debitNote->cgst_percent }}%)</td>
                <td colspan="2" style="text-align:right; padding:4px 5px; font-size:10px;">
                  {{ number_format($taxableAmt * ($debitNote->cgst_percent / 100), 2) }}
                </td>
              </tr>
              <tr>
                <td colspan="7" style="border-right:1px solid #000; padding:4px 5px; text-align:right; font-size:10px;">SGST
                  ({{ $debitNote->sgst_percent }}%)</td>
                <td colspan="2" style="text-align:right; padding:4px 5px; font-size:10px;">
                  {{ number_format($taxableAmt * ($debitNote->sgst_percent / 100), 2) }}
                </td>
              </tr>
            @endif

            @if($debitNote->charges && $debitNote->charges->count() > 0)
              @foreach($debitNote->charges->where('tax_type', 'Post-GST') as $ch)
                @if($ch->charge_amount > 0)
                  <tr>
                    <td colspan="7" style="border-right:1px solid #000; padding:4px 5px; text-align:right; font-size:10px;">{{ $ch->charge_name }}</td>
                    <td colspan="2" style="text-align:right; padding:4px 5px; font-size:10px;">{{ number_format($ch->charge_amount, 2) }}</td>
                  </tr>
                @endif
              @endforeach
            @elseif($postGstCharges > 0)
              <tr>
                <td colspan="7" style="border-right:1px solid #000; padding:4px 5px; text-align:right; font-size:10px;">Post-GST Charges</td>
                <td colspan="2" style="text-align:right; padding:4px 5px; font-size:10px;">{{ number_format($postGstCharges, 2) }}</td>
              </tr>
            @endif

            @if($debitNote->round_off != 0)
              <tr>
                <td colspan="7" style="border-right:1px solid #000; padding:4px 5px; text-align:right; font-size:10px;">Round Off
                  ({{ $debitNote->round_off_type }})</td>
                <td colspan="2" style="text-align:right; padding:4px 5px; font-size:10px;">
                  {{ $debitNote->round_off_type == 'Less' ? '-' : '' }}{{ number_format($debitNote->round_off, 2) }}
                </td>
              </tr>
            @endif

            <tr style="background-color:#f2f2f2; font-weight:bold; border-top:1px solid #000; border-bottom:1px solid #000;">
              <td colspan="7" style="border-right:1px solid #000; padding:6px 5px; text-align:right; font-size:11px;">Grand Total (₹)</td>
              <td colspan="2" style="text-align:right; padding:6px 5px; font-size:11px;">
                {{ number_format($debitNote->grand_total, 2) }}
              </td>
            </tr>

            <tr>
              <td colspan="9" style="padding:6px 5px; font-size:10px; border-bottom:1px solid #000;">
                <strong>Amount in Words:</strong> {{ strtoupper($totalInWords) }}
              </td>
            </tr>

            @if($debitNote->remarks)
              <tr>
                <td colspan="9" style="padding:6px 5px; font-size:10px; border-bottom:1px solid #000;">
                  <strong>Remarks:</strong> {{ $debitNote->remarks }}
                </td>
              </tr>
            @endif

            <!-- SIGNATURE SECTION -->
            <tr>
              <td colspan="5" style="border-right:1px solid #000; padding:30px 10px 8px; vertical-align:bottom;">
                <div style="border-top:1px solid #000; width:150px; text-align:center; font-weight:bold; font-size:10px; padding-top:3px;">
                  Receiver's Signature</div>
              </td>
              <td colspan="4" style="padding:8px 10px; text-align:center; vertical-align:top;">
                <div style="font-weight:bold; font-size:10px;">For {{ $setting->company_name }}</div>
                <br><br><br>
                <div style="font-weight:bold; font-size:10px;">Authorised Signature</div>
              </td>
            </tr>
          @else
            <tr style="border-top:1px solid #000;">
              <td colspan="9" style="padding:10px; text-align:right; font-weight:bold; font-size:11px;">
                Continue to Page No. {{ $pageIndex + 2 }}
              </td>
            </tr>
          @endif
        </tbody>
      </table>
    </div>
  </div>
@endforeach

  <div style="margin-top:20px; font-size:8px; text-align:center; color:#666;">
    This is a computer generated document.
  </div>

  @if(isset($is_print) && $is_print)
    <script>
      window.onload = function () {
        window.print();
      }
    </script>
  @endif
</body>

</html>