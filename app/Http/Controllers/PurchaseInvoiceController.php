<?php

namespace App\Http\Controllers;

use App\Models\PurchaseInvoice;
use App\Models\Setting;
use App\Models\PurchaseInvoiceItem;
use App\Models\PurchaseInvoiceCharge;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Charge;
use App\Models\PurchaseInvoicePayment;
use Illuminate\Http\Request;
use App\Models\Brand;
use App\Models\Style;
use App\Models\FabricSize;
use App\Models\FabricType;
use App\Models\GrnEntry;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Barryvdh\DomPDF\Facade\Pdf;

class PurchaseInvoiceController extends Controller
{
    public function index(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view purchase-invoice')) {
            return unauthorizedRedirect();
        }
        if ($request->ajax()) {
            $query = PurchaseInvoice::with(['supplier', 'purchaseOrder', 'items'])->withCount('grnEntries')->orderBy('id', 'desc');

            if (!empty($request->supplier_id)) {
                $query->where('supplier_id', $request->supplier_id);
            }

            if (!empty($request->invoice_status)) {
                $query->where('invoice_status', $request->invoice_status);
            }

            $totalRecords = $query->count();

            if ($request->has('search') && !empty($request->input('search')['value'])) {
                $search = $request->input('search')['value'];
                $numericSearch = preg_replace('/[₹,\s]/', '', $search);
                $query->where(function ($q) use ($search, $numericSearch) {
                    $q->where('invoice_no', 'like', "%{$search}%")
                        ->orWhere('po_reference', 'like', "%{$search}%")
                        ->orWhere('destination', 'like', "%{$search}%")
                        ->orWhere('invoice_status', 'like', "%{$search}%")
                        ->orWhereDate('invoice_date', $search)
                        ->orWhereRaw("DATE_FORMAT(invoice_date, '%d-%m-%Y') LIKE ?", ["%{$search}%"])
                        ->orWhereHas('supplier', function ($q2) use ($search) {
                            $q2->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                        })
                        ->orWhereHas('purchaseOrder', function ($q2) use ($search) {
                            $q2->where('po_number', 'like', "%{$search}%");
                        });

                    if ($numericSearch !== '') {
                        $q->orWhereRaw("CAST(grand_total AS CHAR) LIKE ?", ["%{$numericSearch}%"])
                            ->orWhereRaw("FORMAT(grand_total, 2) LIKE ?", ["%{$numericSearch}%"])
                            ->orWhereRaw("CAST(sub_total AS CHAR) LIKE ?", ["%{$numericSearch}%"])
                            ->orWhereRaw("FORMAT(sub_total, 2) LIKE ?", ["%{$numericSearch}%"])
                            ->orWhereRaw("CAST(discount_amount AS CHAR) LIKE ?", ["%{$numericSearch}%"])
                            ->orWhereRaw("FORMAT(discount_amount, 2) LIKE ?", ["%{$numericSearch}%"])
                            ->orWhereRaw("CAST(discount_percent AS CHAR) LIKE ?", ["%{$numericSearch}%"])
                            ->orWhereRaw("CAST(taxable_amount AS CHAR) LIKE ?", ["%{$numericSearch}%"])
                            ->orWhereRaw("FORMAT(taxable_amount, 2) LIKE ?", ["%{$numericSearch}%"])
                            ->orWhereRaw("(SELECT COALESCE(SUM(quantity), 0) FROM purchase_invoice_items WHERE purchase_invoice_items.purchase_invoice_id = purchase_invoices.id AND purchase_invoice_items.deleted_at IS NULL) LIKE ?", ["%{$numericSearch}%"])
                            ->orWhereRaw("FORMAT((SELECT COALESCE(SUM(quantity), 0) FROM purchase_invoice_items WHERE purchase_invoice_items.purchase_invoice_id = purchase_invoices.id AND purchase_invoice_items.deleted_at IS NULL), 2) LIKE ?", ["%{$numericSearch}%"]);
                    }
                });
            }

            $filteredRecords = $query->count();

            $start = $request->input('start', 0);
            $length = $request->input('length', 10);

            if ($length != -1) {
                $query->skip($start)->take($length);
            }

            $invoices = $query->get();
            $data = [];
            $count = $start + 1;

            foreach ($invoices as $invoice) {
                $statusOptions = '';

                $allStatuses = ['Draft', 'Unpaid/Credit', 'Partially Paid', 'Paid'];
                $currentStatus = $invoice->invoice_status;

                foreach ($allStatuses as $status) {
                    $selected = ($currentStatus === $status) ? 'selected' : '';
                    $disabled = '';
                    if ($currentStatus === 'Draft') {
                        $disabled = '';
                    } elseif ($currentStatus === 'Unpaid/Credit' && $status === 'Draft') {
                        $disabled = 'disabled';
                    } elseif ($currentStatus === 'Partially Paid' && $status !== 'Paid') {
                        $disabled = 'disabled';
                    } elseif ($currentStatus === 'Paid' && $status !== 'Paid') {
                        $disabled = 'disabled';
                    }
                    $statusOptions .= "<option value=\"{$status}\" {$selected} {$disabled}>{$status}</option>";
                }

                $statusDropdown = '
                <div class="form-floating form-floating-outline">
                    <select class="form-select invoice-status-change" data-id="' . $invoice->id . '">
                        ' . $statusOptions . '
                    </select>
                </div>
                <div class="status_msg_' . $invoice->id . ' mt-1"></div>';

                $action = '<div class="button-box">';
                if (auth()->id() == 1 || auth()->user()->can('view_details purchase-invoice')) {
                    $action .= '<a href="' . url('purchase_invoices/view/' . $invoice->id) . '" class="btn btn-view"><i class="icon-base ri ri-eye-line"></i></a>';
                }
                $hasGrn = GrnEntry::where('purchase_invoice_id', $invoice->id)->whereNull('deleted_at')->exists();
                if ((auth()->id() == 1 || auth()->user()->can('edit purchase-invoice')) && $invoice->invoice_status !== 'Paid' && !$hasGrn) {
                    $action .= '<a href="' . url('purchase_invoices/add/' . $invoice->id) . '" class="btn btn-edit"><i class="icon-base ri ri-edit-box-line"></i></a>';
                }
                $action .= '</div>';
            
                $totalQty = $invoice->items ? $invoice->items->sum('quantity') : 0;
                $data[] = [
                    'DT_RowIndex' => $count++,
                    'invoice_no' => $invoice->invoice_no,
                    'po_number' => $invoice->po_number_display,
                    'invoice_date' => $invoice->invoice_date->format('d-m-Y'),
                    'supplier_name' => $invoice->supplier ? $invoice->supplier->name . ' <a href="' . url('suppliers/view_details/' . $invoice->supplier->id) . '" target="_blank"><span class="mini-title">(' . $invoice->supplier->code . ')</span></a>' : '-',
                    'destination' => $invoice->destination ?? '-',
                    'total_qty' => number_format($totalQty, 2),
                    'sub_total' => '₹' . number_format($invoice->sub_total ?? 0, 2),
                    'discount_amount' => '₹' . number_format($invoice->discount_amount ?? 0, 2),
                    'taxable_amount' => '₹' . number_format($invoice->taxable_amount ?? 0, 2),
                    'total_amount' => '₹' . number_format($invoice->grand_total, 2),
                    'status' => $statusDropdown,
                    'action' => $action,
                ];
            }

            return response()->json([
                'draw' => intval($request->input('draw')),
                'recordsTotal' => $totalRecords,
                'recordsFiltered' => $filteredRecords,
                'data' => $data
            ]);
        }

        $suppliers = Supplier::where('status', 'Active')->orderBy('id','desc')->get();
        return view('purchase_invoice.view', compact('suppliers'));
    }


    public function add($id = null)
    {
        if ($id) {
            if (auth()->id() != 1 && !auth()->user()->can('edit purchase-invoice')) {
                return unauthorizedRedirect();
            }
            
            $hasGrn = GrnEntry::where('purchase_invoice_id', $id)->exists();
            if ($hasGrn) {
                return redirect('purchase_invoices')->with('error', 'Cannot edit this Purchase Invoice because a GRN has already been created for it.');
            }
            $invoice = PurchaseInvoice::with([
                'items.rawMaterial.storeCategory', 
                'items.uom', 
                'items.brand', 
                'items.style', 
                'items.fabricWidth', 
                'items.purchaseOrderItem.storeCategory', 
                'items.purchaseOrderItem.brand', 
                'items.purchaseOrderItem.style', 
                'items.purchaseOrderItem.fabricWidth', 
                'charges', 
                'purchaseCommissionAgent'
            ])->findOrFail($id);
            $charges = $invoice->charges;
        } else {
            if (auth()->id() != 1 && !auth()->user()->can('create purchase-invoice')) {
                return unauthorizedRedirect();
            }
        }
        $invoice = $invoice ?? null;
        $charges = $charges ?? collect();

        if (request()->isMethod('post')) {
            $request = request();
            $oldInvoice = $id ? PurchaseInvoice::findOrFail($id) : null;

            $rules = [
                'invoice_no' => [($id ? 'nullable' : 'required'), 'string', 'min:3', 'max:50', 'not_regex:/^0+$/', 'unique:purchase_invoices,invoice_no,' . ($id ?? 'NULL') . ',id,deleted_at,NULL'],
                'invoice_date' => 'required|date_format:d-m-Y',
                'purchase_order_id' => 'required|array|min:1',
                'purchase_order_id.*' => 'exists:purchase_orders,id',
                'supplier_id' => 'required|exists:suppliers,id',
                'po_reference' => 'nullable|string|min:3|max:50',
                'transport' => 'nullable|string|max:100',
                'destination' => 'nullable|string|max:100',
                'lr_no' => ['nullable', 'string', 'max:100', 'not_regex:/^0+$/'],
                'lr_date' => 'nullable|date_format:d-m-Y',
                'eway_billno' => ['nullable', 'string', 'max:100', 'not_regex:/^0+$/'],
                'indent_no' => ['nullable', 'string', 'max:100', 'not_regex:/^0+$/'],
                'indent_date' => 'nullable|date_format:d-m-Y',
                'invoice_status' => 'required|in:Draft,Unpaid/Credit,Paid,Partially Paid',
                'items' => 'required|array|min:1',
                'other_state' => ($id ? 'nullable' : 'required') . '|in:Y,N',
                'igst_percent' => 'nullable|numeric|min:0|max:100',
                'cgst_percent' => 'nullable|numeric|min:0|max:100',
                'sgst_percent' => 'nullable|numeric|min:0|max:100',
                'other_charges' => 'nullable|numeric|min:0',
                'round_off' => 'nullable|numeric|min:0|max:99.99',
                'round_off_type' => 'required|in:Add,Less',
                'grand_total' => 'required|numeric',
                'received_amount' => 'nullable|numeric|min:0',
                'charges_select' => 'nullable',
                'charge_amount' => 'nullable|numeric|min:0',
                'charges.amount.*' => 'nullable|numeric|min:0',
                'transaction_id' => 'nullable|max:100',
                'auth_sign' => 'nullable|mimes:jpeg,jpg,png,webp,pdf,doc,docx|max:2048',
                'attachments' => 'nullable|mimes:jpeg,jpg,png,webp,pdf,doc,docx|max:2048',
                'discount_percent' => 'nullable|numeric|min:0|max:100',
                'commission' => 'nullable|numeric|min:0|max:100',
            ];

            // Only validate items that are actually selected/checked
            $hasSelected = false;
            if ($request->has('items') && is_array($request->items)) {
                foreach ($request->items as $index => $item) {
                    if (isset($item['selected']) && ($item['selected'] == 1 || $item['selected'] == '1' || $item['selected'] === true)) {
                        $hasSelected = true;
                        $rules["items.{$index}.raw_material_id"] = 'required|exists:raw_materials,id';
                        $rules["items.{$index}.quantity"] = 'required|numeric|min:0.01';
                        $rules["items.{$index}.rate"] = 'required|numeric|min:0';
                        $rules["items.{$index}.cgst_percent"] = 'nullable|numeric|min:0|max:100';
                        $rules["items.{$index}.cgst_amount"] = 'nullable|numeric|min:0';
                        $rules["items.{$index}.sgst_percent"] = 'nullable|numeric|min:0|max:100';
                        $rules["items.{$index}.sgst_amount"] = 'nullable|numeric|min:0';
                        $rules["items.{$index}.igst_percent"] = 'nullable|numeric|min:0|max:100';
                        $rules["items.{$index}.igst_amount"] = 'nullable|numeric|min:0';
                        $rules["items.{$index}.hsn_code"] = ['required', 'digits_between:4,8'];
                    }
                }
            }

            if (!$hasSelected) {
                return back()->withInput()->withErrors([
                    'items' => 'Please select at least one item from the Item Details section.'
                ]);
            }

            $messages = [
                '*.required' => 'This field is required.',
                '*.exists' => 'Selected value is invalid.',
                '*.unique' => 'This field already exists.',
                'regex' => 'This field is an invalid format',
                'not_regex' => 'This field is an invalid format',
                '*.date' => 'Please enter a valid date.',
                'items.required' => 'Please add at least one item.',
                'items.*.quantity' => 'Quantity is required.',
                'items.*.hsn_code.required' => 'This field is required.',
                'items.*.hsn_code.digits_between' => 'HSN Code must be between 4 and 8 digits.',
                'other_state.required' => 'Please select if it is an other state transaction.',
                'igst_percent.numeric' => 'IGST % must be a number.',
                'igst_percent.min' => 'IGST cannot be negative. Please enter 0 or a positive value.',
                'igst_percent.max' => 'IGST percentage cannot exceed 100%.',
                'cgst_percent.numeric' => 'CGST % must be a number.',
                'cgst_percent.min' => 'CGST cannot be negative. Please enter 0 or a positive value.',
                'cgst_percent.max' => 'CGST percentage cannot exceed 100%.',
                'sgst_percent.numeric' => 'SGST % must be a number.',
                'sgst_percent.min' => 'SGST cannot be negative. Please enter 0 or a positive value.',
                'sgst_percent.max' => 'SGST percentage cannot exceed 100%.',
                'other_charges.numeric' => 'Other Charges must be a number.',
                'grand_total.required' => 'Grand Total is required.',
                'grand_total.min' => 'Grand Total cannot be negative.',
                'received_amount.numeric' => 'Received Amount must be a number.',
                'charges_select.required' => 'Please select a charge.',
                'charge_amount.numeric' => 'Charge amount must be a number.',
                'charges.amount.*.numeric' => 'Charge amount must be a number.',
                'round_off.min' => 'Round off cannot be negative. Please enter 0 or a positive value.',
                'round_off.max' => 'Round off amount cannot exceed 99.99.',
                'min' => 'This field must be at least :min characters.',
                'max' => 'This field should not be more than :max characters.',
                'auth_sign.mimes' => 'Upload a valid file (e.g., .jpg, .png, .jpeg, .webp, .pdf, .doc, .docx).',
                'auth_sign.max' => 'Uploaded file cannot exceed 2MB.',
                'attachments.mimes' => 'Upload a valid file (e.g., .jpg, .png, .jpeg, .webp, .pdf, .doc, .docx).',
                'attachments.max' => 'Uploaded file cannot exceed 2MB.',
                'discount_percent.min' => 'Discount cannot be negative. Please enter 0 or a positive value.',
                'discount_percent.max' => 'Discount percentage cannot exceed 100%.',
                'commission.min' => 'Commission cannot be negative. Please enter 0 or a positive value.',
                'commission.max' => 'Commission percentage cannot exceed 100%.',
            ];

            $validated = $request->validate($rules, $messages);
            $purchaseOrders = PurchaseOrder::with('items')->whereIn('id', $request->purchase_order_id)->get();

            $errors = [];
            $hasSelectedItems = false;

            foreach ($request->items as $index => $item) {
                if (!isset($item['selected'])) {
                    continue;
                }
                $hasSelectedItems = true;
                if (empty($item['quantity']) || $item['quantity'] <= 0) {
                    $errors["items.$index.quantity"] = 'This field is required.';
                    continue;
                }
               $poItem = \App\Models\PurchaseOrderItem::whereIn('purchase_order_id', $request->purchase_order_id)->where('id', $item['purchase_order_item_id'])->first();

                if ($poItem) {
                    $alreadyInvoiced = PurchaseInvoiceItem::where('purchase_order_item_id', $poItem->id)->sum('quantity');

                    if ($id) {
                        $currentInvoiceItem = PurchaseInvoiceItem::where('purchase_invoice_id', $id)->where('purchase_order_item_id', $poItem->id)->first();
                        if ($currentInvoiceItem) {
                            $alreadyInvoiced -= $currentInvoiceItem->quantity;
                        }
                    }

                    $maxAllowed = ($poItem->quantity * 1.5) - $alreadyInvoiced;

                    if ($item['quantity'] > $maxAllowed) {
                        $maxAllowedFormatted = number_format($maxAllowed, 2);
                        $errors["items.$index.quantity"] = "Received quantity cannot exceed max allowed ({$maxAllowedFormatted}) because of previously invoiced items.";
                    }
                }
            }

            if (!$hasSelectedItems && $request->has('purchase_order_id')) {
                return back()->withInput()->withErrors([
                    'items' => 'Please select at least one item from the Item Details section.'
                ]);
            }

            $subTotal = 0;
            if ($request->has('items')) {
                foreach ($request->items as $item) {
                    if (isset($item['selected']) && $item['selected'] == '1') {
                        $subTotal += floatval($item['quantity'] ?? 0) * floatval($item['rate'] ?? 0);
                    }
                }
            }

            $discountPercent = floatval($request->discount_percent ?? 0);
            if ($discountPercent < 0) {
                $errors['discount_percent'] = 'Discount percentage cannot be negative.';
            }
            $discountAmount = ($subTotal * $discountPercent) / 100;

            $preGstCharges = 0;
            $postGstCharges = 0;
            $brokerageAmount = 0;
            if ($request->has('charges') && isset($request->charges['charge_id'])) {
                $chargeAmounts = $request->charges['amount'] ?? [];
                $chargeNames = $request->charges['name'] ?? [];
                $taxTypes = $request->charges['tax_type'] ?? [];

                foreach ($chargeAmounts as $idx => $amount) {
                    $cName = strtoupper(trim($chargeNames[$idx] ?? ''));
                    $amt = floatval($amount);
                    if ($cName === 'BROKERAGE') {
                        $brokerageAmount += $amt;
                    } else {
                        $type = $taxTypes[$idx] ?? 'Post-GST';
                        if ($type === 'Pre-GST') {
                            $preGstCharges += $amt;
                        } else {
                            $postGstCharges += $amt;
                        }
                    }
                }
            }

            $commissionPercent = floatval($request->commission ?? 0);
            if ($commissionPercent < 0) {
                $errors['commission'] = 'Commission percentage cannot be negative.';
            }
            $baseCommissionAmount = 0;
            if ($commissionPercent > 0) {
                $baseCommissionAmount = ($subTotal * $commissionPercent) / 100;
            } else {
                $baseCommissionAmount = floatval($request->commission_amount ?? 0) - $brokerageAmount;
                if ($baseCommissionAmount < 0) {
                    $baseCommissionAmount = 0;
                }
            }
            $totalCommission = $baseCommissionAmount + $brokerageAmount;

            $itemTotal = $subTotal - $discountAmount - $totalCommission;
            $taxableAmount = $itemTotal + $preGstCharges;

            if ($taxableAmount < 0) {
                if ($discountPercent > 0) {
                    $errors['discount_percent'] = 'Discount cannot exceed the subtotal.';
                }
                $errors['taxable_amount'] = 'Taxable Total cannot be negative. Please check the discount, commission, and Pre-GST charges.';
            }

            $taxAmount = 0;
            $igstAmount = 0;
            $cgstAmount = 0;
            $sgstAmount = 0;

            $displayTaxableAmount = $taxableAmount >= 0 ? $taxableAmount : 0;
            $otherStateVal = $request->has('other_state') ? $request->other_state : ($oldInvoice && $oldInvoice->other_state ? 'Y' : 'N');

            if ($otherStateVal === 'Y') {
                $igstPercent = floatval($request->igst_percent ?? 0);
                $igstAmount = ($displayTaxableAmount * $igstPercent) / 100;
                if ($igstAmount < 0) $igstAmount = 0;
                $taxAmount = round($igstAmount, 2);
            } else {
                $cgstPercent = floatval($request->cgst_percent ?? 0);
                $sgstPercent = floatval($request->sgst_percent ?? 0);
                $cgstAmount = ($displayTaxableAmount * $cgstPercent) / 100;
                $sgstAmount = ($displayTaxableAmount * $sgstPercent) / 100;
                if ($cgstAmount < 0) $cgstAmount = 0;
                if ($sgstAmount < 0) $sgstAmount = 0;
                $taxAmount = round($cgstAmount + $sgstAmount, 2);
            }

            $totalBeforeRoundOff = round($taxableAmount + $taxAmount + $postGstCharges, 2);
            $roundOffAmount = round(floatval($request->round_off ?? 0), 2);
            $roundOffType = $request->round_off_type ?? 'Add';
            $finalTotal = 0;

            if ($roundOffType === 'Add') {
                $finalTotal = round($totalBeforeRoundOff + $roundOffAmount, 2);
            } else {
                $finalTotal = round($totalBeforeRoundOff - $roundOffAmount, 2);
            }

            if ($finalTotal < 0) {
                $errors['grand_total'] = 'Grand Total cannot be negative. Please check the round off and other charges.';
            }

            if (!empty($errors)) {
                return back()->withInput()->withErrors($errors);
            }

            DB::beginTransaction();
            try {
                $poIdsArr = is_array($request->purchase_order_id) ? array_filter($request->purchase_order_id) : ($request->purchase_order_id ? [$request->purchase_order_id] : []);
                $firstPoId = count($poIdsArr) > 0 ? $poIdsArr[0] : null;
                $poRef = $request->po_reference;
                if (!empty($poIdsArr)) {
                    $poNums = \App\Models\PurchaseOrder::whereIn('id', $poIdsArr)->pluck('po_number')->toArray();
                    if (!empty($poNums)) {
                        $poRef = implode(', ', $poNums);
                    }
                }

                $invoiceData = [
                    'invoice_no' => $request->invoice_no,
                    'invoice_date' => Carbon::createFromFormat('d-m-Y', $request->invoice_date)->format('Y-m-d'),
                    'purchase_order_id' => $firstPoId,
                    'purchase_order_no' => $request->purchase_order_no,
                    'supplier_id' => $request->supplier_id,
                    'po_reference' => $poRef,
                    'transport' => $request->transport,
                    'destination' => $request->destination,
                    'lr_no' => $request->lr_no,
                    'eway_billno' => $request->eway_billno,
                    'lr_date' => $request->lr_date ? Carbon::createFromFormat('d-m-Y', $request->lr_date)->format('Y-m-d') : null,
                    'indent_no' => $request->indent_no,
                    'indent_date' => $request->indent_date ? Carbon::createFromFormat('d-m-Y', $request->indent_date)->format('Y-m-d') : null,
                    'sub_total' => $request->sub_total ?? 0,
                    'discount_percent' => $request->discount_percent ?? 0,
                    'discount_amount' => $request->discount_amount ?? 0,
                    'taxable_amount' => $request->taxable_amount ?? 0,
                    'other_state' => $request->has('other_state') ? ($request->other_state === 'Y') : ($oldInvoice ? $oldInvoice->other_state : false),
                    'igst_percent' => $request->igst_percent ?? 0,
                    'igst_amount' => $request->igst_amount ?? 0,
                    'cgst_percent' => $request->cgst_percent ?? 0,
                    'cgst_amount' => $request->cgst_amount ?? 0,
                    'sgst_percent' => $request->sgst_percent ?? 0,
                    'sgst_amount' => $request->sgst_amount ?? 0,
                    'tax_amount' => $request->tax_amount ?? 0,
                    'other_charges' => $request->other_charges ?? 0,
                    'round_off' => $request->round_off ?? 0,
                    'round_off_type' => $request->round_off_type ?? 'Add',
                    'grand_total' => $request->grand_total ?? 0,
                    'received_amount' => $request->received_amount ?? 0,
                    'due_amount' => $request->due_amount ?? 0,
                    'invoice_status' => $request->invoice_status,
                    'payment_mode' => $request->payment_mode,
                    'due_date' => $request->due_date ? Carbon::createFromFormat('d-m-Y', $request->due_date)->format('Y-m-d') : null,
                    'notes' => $request->notes,
                    'transaction_id' => $request->transaction_id,
                    'purchase_commission_agent_id' => $request->purchase_commission_agent_id,
                    'commission' => $request->commission ?? 0,
                    'commission_amount' => $request->commission_amount ?? 0,
                ];

                $uploadPath = public_path('uploads/purchase_invoices');

                if (!file_exists($uploadPath)) {
                    mkdir($uploadPath, 0755, true);
                }

                if ($request->hasFile('auth_sign')) {
                    if ($id && !empty($invoice->auth_signature)) {
                        $oldFilePath = public_path('uploads/purchase_invoices/' . $invoice->auth_signature);
                        if (file_exists($oldFilePath)) {
                            @unlink($oldFilePath);
                        }
                    }

                    $file = $request->file('auth_sign');
                    $fileName = time() . '_auth_' . $file->getClientOriginalName();
                    $file->move($uploadPath, $fileName);
                    $invoiceData['auth_signature'] = $fileName;
                }

                if ($request->hasFile('attachments')) {
                    if ($id && !empty($invoice->attachments)) {
                        $oldFilePath = public_path('uploads/purchase_invoices/' . $invoice->attachments);
                        if (file_exists($oldFilePath)) {
                            @unlink($oldFilePath);
                        }
                    }
                    $file = $request->file('attachments');
                    $fileName = time() . '_attach_' . $file->getClientOriginalName();
                    $file->move($uploadPath, $fileName);
                    $invoiceData['attachments'] = $fileName;
                }


                if ($id) {
                    $oldData = $oldInvoice->toArray();
                    $oldReceived = $oldInvoice->received_amount ?? 0;

                    $invoiceData['updated_by'] = auth()->id();
                    $oldInvoice->update($invoiceData);
                    $invoice = $oldInvoice;
                    PurchaseInvoiceCharge::where('purchase_invoice_id', $id)->forceDelete();

                    $newData = $invoice->fresh()->toArray();
                    addLog('update', 'Purchase Invoice', 'purchase_invoices', $id, $oldData, $newData);
                    $message = 'Purchase Invoice updated successfully';

                    $newPayment = $request->received_amount ?? 0;
                    if ($newPayment > 0) {
                        PurchaseInvoicePayment::create([
                            'purchase_invoice_id' => $invoice->id,
                            'amount' => $newPayment,
                            'payment_date' => now(),
                            'payment_mode' => $request->payment_mode ?? 'Cash',
                            'transaction_id' => $request->transaction_id,
                            'notes' => 'Additional payment from invoice edit',
                            'created_by' => auth()->id(),
                        ]);
                    }

                    $totalReceived = PurchaseInvoicePayment::where('purchase_invoice_id', $invoice->id)->sum('amount');
                    $invoice->update([
                        'received_amount' => $totalReceived,
                        'due_amount' => ($request->grand_total ?? $invoice->grand_total) - $totalReceived
                    ]);
                } else {
                    $invoiceData['created_by'] = auth()->id();
                    $invoice = PurchaseInvoice::create($invoiceData);

                    if ($request->received_amount > 0) {
                        PurchaseInvoicePayment::create([
                            'purchase_invoice_id' => $invoice->id,
                            'amount' => $request->received_amount,
                            'payment_date' => now(),
                            'payment_mode' => $request->payment_mode ?? 'Cash',
                            'transaction_id' => $request->transaction_id,
                            'notes' => 'Initial payment from invoice creation',
                            'created_by' => auth()->id(),
                        ]);
                    }

                    $newData = $invoice->toArray();
                    addLog('create', 'Purchase Invoice', 'purchase_invoices', $invoice->id, null, $newData);
                    $message = 'Purchase Invoice created successfully';
                }


                if ($request->has('items')) {
                    if ($id) {
                        $selectedPoItemIds = [];
                        foreach ($request->items as $item) {
                            if (isset($item['selected']) && $item['selected'] == '1') {
                                if (isset($item['purchase_order_item_id'])) {
                                    $selectedPoItemIds[] = $item['purchase_order_item_id'];
                                }
                            }
                        }
                        PurchaseInvoiceItem::where('purchase_invoice_id', $id)->whereNotIn('purchase_order_item_id', $selectedPoItemIds)->delete();
                    }
                    foreach ($request->items as $item) {
                        if (isset($item['selected']) && $item['selected'] == '1') {
                            if (isset($item['fabric_type_id']) && !empty($item['fabric_type_id']) && !empty($item['purchase_order_item_id'])) {
                                \App\Models\PurchaseOrderItem::where('id', $item['purchase_order_item_id'])->update([
                                    'fabric_type_id' => $item['fabric_type_id']
                                ]);
                            }

                            $existingItem = $id
                                ? PurchaseInvoiceItem::where('purchase_invoice_id', $id)
                                    ->where('purchase_order_item_id', $item['purchase_order_item_id'] ?? null)
                                    ->first()
                                : null;

                            if ($existingItem) {
                                $oldRate = floatval($existingItem->rate);
                                $newRate = floatval($item['rate']);

                                $existingItem->update([
                                    'brand_id' => $item['brand_id'] ?? $existingItem->brand_id,
                                    'style_id' => $item['style_id'] ?? $existingItem->style_id,
                                    'fabric_width_id' => $item['fabric_width_id'] ?? $existingItem->fabric_width_id,
                                    'hsn_code' => $item['hsn_code'] ?? $existingItem->hsn_code,
                                    'rate' => $newRate,
                                    'quantity' => $item['quantity'],
                                    'amount' => $item['quantity'] * $newRate,
                                    'qty_received' => $item['quantity'],
                                    'qty_invoiced' => $item['quantity'],
                                    'cgst_percent' => $item['cgst_percent'] ?? 0,
                                    'cgst_amount' => $item['cgst_amount'] ?? 0,
                                    'sgst_percent' => $item['sgst_percent'] ?? 0,
                                    'sgst_amount' => $item['sgst_amount'] ?? 0,
                                    'igst_percent' => $item['igst_percent'] ?? 0,
                                    'igst_amount' => $item['igst_amount'] ?? 0,
                                ]);

                                if ($oldRate !== $newRate) {
                                    $grnItems = \DB::table('grn_entry_items')->where('purchase_invoice_item_id', $existingItem->id)->get();
                                    foreach ($grnItems as $grnItem) {
                                        \DB::table('grn_entry_items')->where('id', $grnItem->id)->update([
                                            'rate' => $newRate,
                                            'amount' => $grnItem->qty_received * $newRate
                                        ]);

                                        \DB::table('stock_entry_items')->where('grn_entry_item_id', $grnItem->id)->update([
                                            'price' => $newRate
                                        ]);
                                    }
                                }
                            } else {
                                PurchaseInvoiceItem::create([
                                    'purchase_invoice_id' => $invoice->id,
                                    'purchase_order_item_id' => $item['purchase_order_item_id'] ?? null,
                                    'brand_id' => $item['brand_id'] ?? null,
                                    'style_id' => $item['style_id'] ?? null,
                                    'fabric_width_id' => $item['fabric_width_id'] ?? null,
                                    'raw_material_id' => $item['raw_material_id'],
                                    'hsn_code' => $item['hsn_code'],
                                    'quantity' => $item['quantity'],
                                    'uom_id' => $item['uom_id'],
                                    'rate' => $item['rate'],
                                    'amount' => $item['quantity'] * $item['rate'],
                                    'qty_ordered' => $item['qty_ordered'] ?? 0,
                                    'qty_received' => $item['quantity'],
                                    'qty_invoiced' => $item['quantity'],
                                    'cgst_percent' => $item['cgst_percent'] ?? 0,
                                    'cgst_amount' => $item['cgst_amount'] ?? 0,
                                    'sgst_percent' => $item['sgst_percent'] ?? 0,
                                    'sgst_amount' => $item['sgst_amount'] ?? 0,
                                    'igst_percent' => $item['igst_percent'] ?? 0,
                                    'igst_amount' => $item['igst_amount'] ?? 0,
                                ]);
                            }
                        }
                    }
                }

                if ($request->has('charges') && isset($request->charges['charge_id'])) {
                    $chargeIds = $request->charges['charge_id'];
                    $chargeNames = $request->charges['name'];
                    $chargeAmounts = $request->charges['amount'];
                    $taxTypes = $request->charges['tax_type'] ?? [];

                    foreach ($chargeIds as $index => $chargeId) {
                        PurchaseInvoiceCharge::create([
                            'purchase_invoice_id' => $invoice->id,
                            'charge_id' => $chargeId,
                            'charge_name' => $chargeNames[$index],
                            'charge_amount' => $chargeAmounts[$index],
                            'tax_type' => $taxTypes[$index] ?? 'Post-GST',
                        ]);
                    }
                }

                $this->recalculateInvoiceTotals($invoice);

                DB::commit();
                return redirect('purchase_invoices')->with('success', $message);
            } catch (\Exception $e) {
                DB::rollBack();
                return back()->withInput()->withErrors(['error' => 'Failed to save invoice: ' . $e->getMessage()]);
            }
        }
        $supplierId = $invoice ? $invoice->supplier_id : old('supplier_id');

        $selectedPoIds = collect();
        if ($invoice) {
            if ($invoice->purchase_order_id) {
                $selectedPoIds->push($invoice->purchase_order_id);
            }
            if ($invoice->relationLoaded('items') || $invoice->items()->exists()) {
                foreach ($invoice->items as $item) {
                    if ($item->purchaseOrderItem && $item->purchaseOrderItem->purchase_order_id) {
                        $selectedPoIds->push($item->purchaseOrderItem->purchase_order_id);
                    }
                }
            }
            if (!empty($invoice->po_reference)) {
                $poNums = array_map('trim', explode(',', $invoice->po_reference));
                $poIdsFromRef = PurchaseOrder::whereIn('po_number', $poNums)->pluck('id')->toArray();
                $selectedPoIds = $selectedPoIds->merge($poIdsFromRef);
            }
        }
        if (old('purchase_order_id')) {
            $selectedPoIds = $selectedPoIds->merge((array)old('purchase_order_id'));
        }
        $selectedPoIdsArr = $selectedPoIds->filter()->unique()->values()->toArray();

        $purchaseOrders = collect();
        if ($supplierId) {
            $purchaseOrders = PurchaseOrder::with('supplier')
                ->where('supplier_id', $supplierId)
                ->where(function ($query) use ($selectedPoIdsArr) {
                    $query->where(function ($sub) {
                        $sub->where('purchase_orders.status', 'Approved')
                            ->where('purchase_orders.is_self_closed', 0)
                            ->whereHas('items', function ($itemQ) {
                                $itemQ->whereRaw('
                                    purchase_order_items.quantity > (
                                        SELECT COALESCE(SUM(COALESCE(pii.quantity, pii.qty_invoiced, 0)), 0)
                                        FROM purchase_invoice_items pii
                                        WHERE pii.purchase_order_item_id = purchase_order_items.id
                                          AND pii.deleted_at IS NULL
                                    )
                                ');
                            });
                    });

                    if (!empty($selectedPoIdsArr)) {
                        $query->orWhereIn('purchase_orders.id', $selectedPoIdsArr);
                    }
                })
                ->orderBy('purchase_orders.id', 'desc')
                ->get();
        }
        $brands = Brand::active()->orderBy('id', 'desc')->get();
        $styles = Style::active()->orderBy('style_name', 'asc')->get();
        $fabricSizes = FabricSize::active()->orderBy('id', 'desc')->get();
        $fabricTypes = FabricType::active()->orderBy('id', 'desc')->get();
        $suppliers = Supplier::where('status', 'Active')
            ->where(function ($query) use ($invoice) {
                $query->whereHas('purchaseOrders', function ($q) {
                    $q->where('purchase_orders.status', 'Approved')
                        ->where('purchase_orders.is_self_closed', 0)
                        ->whereHas('items', function ($itemQ) {
                            $itemQ->whereRaw('
                                purchase_order_items.quantity > (
                                    SELECT COALESCE(SUM(COALESCE(pii.quantity, pii.qty_invoiced, 0)), 0)
                                    FROM purchase_invoice_items pii
                                    WHERE pii.purchase_order_item_id = purchase_order_items.id
                                      AND pii.deleted_at IS NULL
                                )
                            ');
                        });
                });

                if ($invoice && $invoice->supplier_id) {
                    $query->orWhere('suppliers.id', $invoice->supplier_id);
                }

                if (old('supplier_id')) {
                    $query->orWhere('suppliers.id', old('supplier_id'));
                }
            })
            ->orderBy('id', 'desc')
            ->get();
        $paid_so_far = $invoice ? $invoice->payments()->sum('amount') : 0;
        $nextInvoiceNumber = '';

        return view('purchase_invoice.add', compact('invoice', 'purchaseOrders', 'suppliers', 'charges', 'paid_so_far', 'nextInvoiceNumber', 'brands', 'styles', 'fabricSizes', 'fabricTypes'));
    }

    public function view($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view_details purchase-invoice')) {
            return unauthorizedRedirect();
        }
        $invoice = PurchaseInvoice::with([
            'supplier',
            'purchaseOrder',
            'items.rawMaterial',
            'items.uom',
            'items.brand',
            'items.style',
            'items.fabricWidth',
            'items.purchaseOrderItem.brand',
            'items.purchaseOrderItem.style',
            'items.purchaseOrderItem.fabricWidth',
            'items.purchaseOrderItem.storeCategory',
            'items.purchaseOrderItem.purchaseOrder',
            'charges',
            'purchaseCommissionAgent'
        ])->findOrFail($id);
        return view('purchase_invoice.view_details', compact('invoice'));
    }

    public function destroy($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('delete purchase-invoice')) {
            return unauthorizedRedirect();
        }
        $invoice = PurchaseInvoice::findOrFail($id);

        if ($invoice->auth_signature) {
            $filePath = public_path('uploads/purchase_invoices/' . $invoice->auth_signature);
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }

        if ($invoice->attachments) {
            $filePath = public_path('uploads/purchase_invoices/' . $invoice->attachments);
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }

        $invoice->delete();
        return redirect('purchase_invoices')->with('success', 'Purchase Invoice deleted successfully');
    }

    public function updateStatus(Request $request, $id)
    {
        $invoice = PurchaseInvoice::findOrFail($id);
        $oldData = $invoice->toArray();
        $invoice->invoice_status = $request->status;
        $invoice->save();
        $newData = $invoice->toArray();
        addLog('update_status', 'Purchase Invoice Status', 'purchase_invoices', $id, $oldData, $newData);
        return response()->json(['success' => true, 'message' => 'Status updated successfully']);
    }

    public function getPurchaseOrderDetails($id)
    {
        $purchaseOrder = PurchaseOrder::with([
            'supplier',
            'items.rawMaterial',
            'items.uom',
            'items.storeCategory',
            'items.brand',
            'items.style',
            'items.fabricWidth',
            'items.fabricType'
        ])->findOrFail($id);

        $items = $purchaseOrder->items->map(function ($item) {
            $alreadyInvoicedQty = PurchaseInvoiceItem::where(
                'purchase_order_item_id',
                $item->id
            )->sum('quantity');

            $balanceQty = round($item->quantity - $alreadyInvoicedQty, 3);

            if ($balanceQty <= 0) {
                return null;
            }

            $isFabric = (intval($item->store_category_id) === 1);
            $poCgst = floatval($purchaseOrder->cgst_percent ?? 0);
            $poSgst = floatval($purchaseOrder->sgst_percent ?? 0);
            $poIgst = floatval($purchaseOrder->igst_percent ?? 0);
            if ($poIgst <= 0 && ($poCgst + $poSgst) > 0) {
                $poIgst = $poCgst + $poSgst;
            }
            if ($poCgst <= 0 && $poSgst <= 0 && $poIgst > 0) {
                $poCgst = round($poIgst / 2, 2);
                $poSgst = round($poIgst / 2, 2);
            }

            $itemCgst = floatval($item->cgst_percent ?? 0);
            $itemSgst = floatval($item->sgst_percent ?? 0);
            $itemIgst = floatval($item->igst_percent ?? 0);
            if ($itemIgst <= 0 && ($itemCgst + $itemSgst) > 0) {
                $itemIgst = $itemCgst + $itemSgst;
            }
            if ($itemCgst <= 0 && $itemSgst <= 0 && $itemIgst > 0) {
                $itemCgst = round($itemIgst / 2, 2);
                $itemSgst = round($itemIgst / 2, 2);
            }

            return [
                'id' => $item->id,
                'store_category_id' => $item->store_category_id,
                'store_category_name' => $item->storeCategory->category_name ?? '-',
                'is_fabric' => $isFabric ? 1 : 0,
                'raw_material_id' => $item->raw_material_id,
                'raw_material_name' => $item->rawMaterial->name,
                'art_no' => $item->supplier_design_name,
                'hsn_code' => $item->rawMaterial->hsn_code ?? '',
                'brand_id' => $item->brand_id,
                'brand_name' => $item->brand->brand_name ?? '-',
                'style_id' => $item->style_id,
                'style_name' => $item->style->style_name ?? '-',
                'fabric_width_id' => $item->fabric_width_id,
                'fabric_width' => $item->fabricWidth->width ?? '-',
                'fabric_type_id' => $item->fabric_type_id,
                'fabric_type_name' => $item->fabricType->fabric_type ?? '-',
                'quantity' => $balanceQty,
                'qty_ordered' => $item->quantity,
                'qty_invoiced' => $alreadyInvoicedQty,
                'balance_qty' => $balanceQty,
                'uom_id' => $item->uom_id,
                'uom_code' => $item->uom->uom_code,
                'rate' => $item->rate,
                'amount' => $item->amount,
                'cgst_percent' => $isFabric ? $poCgst : $itemCgst,
                'cgst_amount' => $item->cgst_amount ?? 0,
                'sgst_percent' => $isFabric ? $poSgst : $itemSgst,
                'sgst_amount' => $item->sgst_amount ?? 0,
                'igst_percent' => $isFabric ? $poIgst : $itemIgst,
                'igst_amount' => $item->igst_amount ?? 0,
                'po_cgst_percent' => $poCgst,
                'po_sgst_percent' => $poSgst,
                'po_igst_percent' => $poIgst,
                'item_cgst_percent' => $itemCgst,
                'item_sgst_percent' => $itemSgst,
                'item_igst_percent' => $itemIgst,
            ];
        })->filter()->values();

        return response()->json([
            'success' => true,
            'po_number' => $purchaseOrder->po_number,
            'supplier_id' => $purchaseOrder->supplier_id,
            'supplier_state_id' => $purchaseOrder->supplier->state_id ?? null,
            'supplier_name' => $purchaseOrder->supplier->name . ($purchaseOrder->supplier->code ? ' - ' . $purchaseOrder->supplier->code : ''),
            'discount_percent' => $purchaseOrder->discount_percent,
            'commission' => $purchaseOrder->commission ?? 0,
            'purchase_commission_agent_id' => $purchaseOrder->purchase_commission_agent_id,
            'purchase_commission_agent_name' => $purchaseOrder->purchaseCommissionAgent->name ?? '',
            'agent_commission_percentage' => $purchaseOrder->supplier->commission_percentage ?? 0,
            'round_off' => $purchaseOrder->round_off,
            'round_off_type' => $purchaseOrder->round_off_type,
            'igst_percent' => $purchaseOrder->igst_percent,
            'cgst_percent' => $purchaseOrder->cgst_percent,
            'sgst_percent' => $purchaseOrder->sgst_percent,
            'all_brands' => Brand::orderBy('brand_name')->get()->map(function($b) {
                return ['id' => $b->id, 'name' => $b->brand_name];
            }),
            'all_styles' => Style::active()->orderBy('style_name')->get()->map(function($s) {
                return ['id' => $s->id, 'name' => $s->style_name];
            }),
            'all_fabric_widths' => FabricSize::orderBy('width')->get()->map(function($f) {
                return ['id' => $f->id, 'name' => $f->width];
            }),
            'all_fabric_types' => FabricType::orderBy('fabric_type')->get()->map(function($f) {
                return ['id' => $f->id, 'name' => $f->fabric_type];
            }),
            'items' => $items,
        ]);
    }
    public function getPurchaseOrdersBySupplier($supplier_id)
    {
        $purchaseOrders = PurchaseOrder::where('status', 'Approved')
            ->where('supplier_id', $supplier_id)
            ->where('is_self_closed', 0)
            ->whereHas('items', function ($itemQ) {
                $itemQ->whereRaw('
                    purchase_order_items.quantity > (
                        SELECT COALESCE(SUM(COALESCE(pii.quantity, pii.qty_invoiced, 0)), 0)
                        FROM purchase_invoice_items pii
                        WHERE pii.purchase_order_item_id = purchase_order_items.id
                          AND pii.deleted_at IS NULL
                    )
                ');
            })
            ->orderBy('id', 'desc')
            ->get(['id', 'po_number']);

        return response()->json([
            'success' => true,
            'purchase_orders' => $purchaseOrders
        ]);
    }
 public function getPurchaseOrderDetailsMulti(Request $request)
    {
        $poIds = $request->po_ids ?? [];
        $invoiceId = $request->invoice_id;
        if (empty($poIds)) {
            return response()->json(['success' => false, 'message' => 'No Purchase Orders provided.']);
        }

        $purchaseOrders = PurchaseOrder::with([
            'supplier',
            'items.rawMaterial',
            'items.uom',
            'items.storeCategory',
            'items.brand',
            'items.style',
            'items.fabricWidth',
            'items.fabricType',
            'purchaseCommissionAgent'
        ])->whereIn('id', $poIds)->get();

        if ($purchaseOrders->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Purchase Orders not found.']);
        }

        $firstPo = $purchaseOrders->first();
        $allItems = collect();
        $poNumbers = [];

        foreach ($purchaseOrders as $purchaseOrder) {
            $poNumbers[] = $purchaseOrder->po_number;
            $items = $purchaseOrder->items->map(function ($item) use ($purchaseOrder, $invoiceId) {
                $alreadyInvoicedQty = PurchaseInvoiceItem::where('purchase_order_item_id', $item->id)
                    ->when($invoiceId, function ($query) use ($invoiceId) {
                        return $query->where('purchase_invoice_id', '!=', $invoiceId);
                    })
                    ->sum('quantity');
                $balanceQty = round($item->quantity - $alreadyInvoicedQty, 3);
                if ($balanceQty <= 0) return null;

                $existingInvItem = $invoiceId ? PurchaseInvoiceItem::where('purchase_invoice_id', $invoiceId)->where('purchase_order_item_id', $item->id)->first() : null;

                $hsnCode = $existingInvItem->hsn_code 
                    ?? PurchaseInvoiceItem::where('purchase_order_item_id', $item->id)->whereNotNull('hsn_code')->where('hsn_code', '!=', '')->latest()->value('hsn_code')
                    ?? $item->hsn_code 
                    ?? $item->rawMaterial->hsn_code 
                    ?? '';

                $isFabric = (intval($item->store_category_id) === 1);
                $poCgst = floatval($purchaseOrder->cgst_percent ?? 0);
                $poSgst = floatval($purchaseOrder->sgst_percent ?? 0);
                $poIgst = floatval($purchaseOrder->igst_percent ?? 0);
                if ($poIgst <= 0 && ($poCgst + $poSgst) > 0) {
                    $poIgst = $poCgst + $poSgst;
                }
                if ($poCgst <= 0 && $poSgst <= 0 && $poIgst > 0) {
                    $poCgst = round($poIgst / 2, 2);
                    $poSgst = round($poIgst / 2, 2);
                }

                $itemCgst = floatval($item->cgst_percent ?? 0);
                $itemSgst = floatval($item->sgst_percent ?? 0);
                $itemIgst = floatval($item->igst_percent ?? 0);
                if ($itemIgst <= 0 && ($itemCgst + $itemSgst) > 0) {
                    $itemIgst = $itemCgst + $itemSgst;
                }
                if ($itemCgst <= 0 && $itemSgst <= 0 && $itemIgst > 0) {
                    $itemCgst = round($itemIgst / 2, 2);
                    $itemSgst = round($itemIgst / 2, 2);
                }

                $calcCgst = $isFabric ? $poCgst : $itemCgst;
                $calcSgst = $isFabric ? $poSgst : $itemSgst;
                $calcIgst = $isFabric ? $poIgst : $itemIgst;

                return [
                    'id' => $item->id,
                    'store_category_id' => $item->store_category_id,
                    'store_category_name' => $item->storeCategory->category_name ?? '-',
                    'is_fabric' => $isFabric ? 1 : 0,
                    'raw_material_id' => $item->raw_material_id,
                    'raw_material_name' => $item->rawMaterial->name,
                    'art_no' => $item->supplier_design_name,
                    'hsn_code' => $hsnCode,
                    'brand_id' => $existingInvItem->brand_id ?? $item->brand_id,
                    'brand_name' => $item->brand->brand_name ?? '-',
                    'style_id' => $existingInvItem->style_id ?? $item->style_id,
                    'style_name' => ($existingInvItem && $existingInvItem->style) ? $existingInvItem->style->style_name : ($item->style->style_name ?? '-'),
                    'fabric_width_id' => $existingInvItem->fabric_width_id ?? $item->fabric_width_id,
                    'fabric_width' => $item->fabricWidth->width ?? '-',
                    'fabric_type_id' => $existingInvItem->fabric_type_id ?? $item->fabric_type_id,
                    'fabric_type_name' => $item->fabricType->fabric_type ?? '-',
                    'quantity' => ($existingInvItem && $existingInvItem->quantity > 0) ? $existingInvItem->quantity : $balanceQty,
                    'qty_ordered' => $item->quantity,
                    'qty_invoiced' => $alreadyInvoicedQty,
                    'balance_qty' => $balanceQty,
                    'uom_id' => $item->uom_id,
                    'uom_code' => $item->uom->uom_code,
                    'rate' => $existingInvItem->rate ?? $item->rate,
                    'amount' => $item->amount,
                    'cgst_percent' => ($existingInvItem && $existingInvItem->cgst_percent > 0) ? $existingInvItem->cgst_percent : $calcCgst,
                    'cgst_amount' => $existingInvItem->cgst_amount ?? $item->cgst_amount ?? 0,
                    'sgst_percent' => ($existingInvItem && $existingInvItem->sgst_percent > 0) ? $existingInvItem->sgst_percent : $calcSgst,
                    'sgst_amount' => $existingInvItem->sgst_amount ?? $item->sgst_amount ?? 0,
                    'igst_percent' => ($existingInvItem && $existingInvItem->igst_percent > 0) ? $existingInvItem->igst_percent : $calcIgst,
                    'igst_amount' => $existingInvItem->igst_amount ?? $item->igst_amount ?? 0,
                    'po_number' => $purchaseOrder->po_number,
                    'po_cgst_percent' => $poCgst,
                    'po_sgst_percent' => $poSgst,
                    'po_igst_percent' => $poIgst,
                    'item_cgst_percent' => $itemCgst,
                    'item_sgst_percent' => $itemSgst,
                    'item_igst_percent' => $itemIgst,
                ];
            })->filter();

            $allItems = $allItems->concat($items);
        }

        return response()->json([
            'success' => true,
            'po_numbers' => implode(', ', $poNumbers),
            'supplier_id' => $firstPo->supplier_id,
            'supplier_state_id' => $firstPo->supplier->state_id ?? null,
            'supplier_name' => $firstPo->supplier->name . ($firstPo->supplier->code ? ' - ' . $firstPo->supplier->code : ''),
            'discount_percent' => $firstPo->discount_percent,
            'commission' => $firstPo->commission ?? 0,
            'purchase_commission_agent_id' => $firstPo->purchase_commission_agent_id,
            'purchase_commission_agent_name' => $firstPo->purchaseCommissionAgent->name ?? '',
            'agent_commission_percentage' => $firstPo->supplier->commission_percentage ?? 0,
            'round_off' => $firstPo->round_off,
            'round_off_type' => $firstPo->round_off_type,
            'igst_percent' => $firstPo->igst_percent,
            'cgst_percent' => $firstPo->cgst_percent,
            'sgst_percent' => $firstPo->sgst_percent,
            'all_brands' => Brand::orderBy('brand_name')->get()->map(function($b) { return ['id' => $b->id, 'name' => $b->brand_name]; }),
            'all_styles' => Style::active()->orderBy('style_name')->get()->map(function($s) { return ['id' => $s->id, 'name' => $s->style_name]; }),
            'all_fabric_widths' => FabricSize::orderBy('width')->get()->map(function($f) { return ['id' => $f->id, 'name' => $f->width]; }),
            'all_fabric_types' => FabricType::orderBy('fabric_type')->get()->map(function($f) { return ['id' => $f->id, 'name' => $f->fabric_type]; }),
            'items' => $allItems->values(),
        ]);
    }

    public function downloadPdf($id)
    {
        $invoice = PurchaseInvoice::with([
            'supplier.state',
            'supplier.city',
            'items.rawMaterial',
            'items.uom',
            'charges'
        ])->findOrFail($id);
        $setting = Setting::with(['city', 'state'])->first();
        $totalInWords = numberToWords($invoice->grand_total);
        $pdf = Pdf::loadView('purchase_invoice.purchase_invoice_pdf', compact('invoice', 'setting', 'totalInWords'));
        $pdf->setPaper('A4', 'portrait');
        $safeInvoiceNo = str_replace(['/', '\\'], '_', $invoice->invoice_no);
        return $pdf->stream('Purchase_Invoice_' . $safeInvoiceNo . '.pdf');
    }

    public function print($id)
    {
        $invoice = PurchaseInvoice::with([
            'supplier.state',
            'supplier.city',
            'items.rawMaterial',
            'items.uom',
            'charges'
        ])->findOrFail($id);
        $setting = Setting::with(['city', 'state'])->first();
        $totalInWords = numberToWords($invoice->grand_total);
        $is_print = true;
        return view('purchase_invoice.purchase_invoice_pdf', compact('invoice', 'setting', 'totalInWords', 'is_print'));
    }
    public function deleteCharge($id)
    {
        try {
            $charge = PurchaseInvoiceCharge::findOrFail($id);
            $charge->delete();

            return response()->json([
                'success' => true,
                'message' => 'Charge deleted successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete charge: ' . $e->getMessage()
            ], 500);

        }
    }

    public function getPaymentHistory($id)
    {
        $payments = PurchaseInvoicePayment::where('purchase_invoice_id', $id)->orderBy('payment_date', 'desc')->get();
        return response()->json([
            'success' => true,
            'payments' => $payments
        ]);
    }

    /**
     * Recalculate and persist invoice totals from active items and charges
     * so header totals always match the saved line items.
     */
    private function recalculateInvoiceTotals(PurchaseInvoice $invoice): void
    {
        $activeItems = PurchaseInvoiceItem::where('purchase_invoice_id', $invoice->id)->get();
        $activeCharges = PurchaseInvoiceCharge::where('purchase_invoice_id', $invoice->id)->get();

        $subTotal = round((float) $activeItems->sum('amount'), 2);
        $discountPercent = (float) ($invoice->discount_percent ?? 0);
        $discountAmount = round(($subTotal * $discountPercent) / 100, 2);

        $preGstCharges = 0.0;
        $postGstCharges = 0.0;
        $brokerageAmount = 0.0;

        foreach ($activeCharges as $charge) {
            $chargeName = strtoupper(trim((string) $charge->charge_name));
            $chargeAmount = (float) ($charge->charge_amount ?? 0);
            if ($chargeName === 'BROKERAGE') {
                $brokerageAmount += $chargeAmount;
            } elseif ($charge->tax_type === 'Pre-GST') {
                $preGstCharges += $chargeAmount;
            } else {
                $postGstCharges += $chargeAmount;
            }
        }

        $commissionPercent = (float) ($invoice->commission ?? 0);
        $baseCommissionAmount = ($subTotal * $commissionPercent) / 100;
        $totalCommission = round($baseCommissionAmount + $brokerageAmount, 2);

        $itemTotal = $subTotal - $discountAmount - $totalCommission;
        $taxableAmount = max(0.0, round($itemTotal + $preGstCharges, 2));
        $factor = $subTotal > 0 ? ($taxableAmount / $subTotal) : 1.0;

        $isOtherState = (string) $invoice->other_state === '1';
        $totalCgst = 0.0;
        $totalSgst = 0.0;
        $totalIgst = 0.0;

        foreach ($activeItems as $activeItem) {
            $rowTaxable = (float) $activeItem->amount * $factor;
            if ($isOtherState) {
                $igstAmt = round(($rowTaxable * (float) $activeItem->igst_percent) / 100, 2);
                $activeItem->update([
                    'igst_amount' => $igstAmt,
                    'cgst_amount' => 0,
                    'sgst_amount' => 0,
                ]);
                $totalIgst += $igstAmt;
            } else {
                $cgstAmt = round(($rowTaxable * (float) $activeItem->cgst_percent) / 100, 2);
                $sgstAmt = round(($rowTaxable * (float) $activeItem->sgst_percent) / 100, 2);
                $activeItem->update([
                    'cgst_amount' => $cgstAmt,
                    'sgst_amount' => $sgstAmt,
                    'igst_amount' => 0,
                ]);
                $totalCgst += $cgstAmt;
                $totalSgst += $sgstAmt;
            }
        }

        $totalCgst = round($totalCgst, 2);
        $totalSgst = round($totalSgst, 2);
        $totalIgst = round($totalIgst, 2);
        $taxAmount = $isOtherState ? $totalIgst : round($totalCgst + $totalSgst, 2);

        $postGstCharges = round($postGstCharges, 2);
        $totalBeforeRoundOff = round($taxableAmount + $taxAmount + $postGstCharges, 2);
        $roundOff = round((float) ($invoice->round_off ?? 0), 2);
        $grandTotal = ($invoice->round_off_type === 'Add')
            ? round($totalBeforeRoundOff + $roundOff, 2)
            : round($totalBeforeRoundOff - $roundOff, 2);
        $grandTotal = max(0.0, $grandTotal);

        $totalReceived = (float) PurchaseInvoicePayment::where('purchase_invoice_id', $invoice->id)->sum('amount');
        $dueAmount = round($grandTotal - $totalReceived, 2);

        $invoice->update([
            'sub_total' => $subTotal,
            'discount_amount' => $discountAmount,
            'commission_amount' => $totalCommission,
            'taxable_amount' => $taxableAmount,
            'cgst_amount' => $totalCgst,
            'sgst_amount' => $totalSgst,
            'igst_amount' => $totalIgst,
            'tax_amount' => $taxAmount,
            'other_charges' => $postGstCharges,
            'grand_total' => $grandTotal,
            'received_amount' => $totalReceived,
            'due_amount' => $dueAmount,
        ]);
    }
}
