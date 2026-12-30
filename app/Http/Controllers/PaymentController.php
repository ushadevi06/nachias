<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Payment;
use App\Models\PaymentReference;
use App\Models\PaymentCreditNote;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\DebitNote;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Models\Setting;

class PaymentController extends Controller
{
    public function index(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view manage-payments')) {
            return unauthorizedRedirect();
        }

        if ($request->ajax()) {
            $query = Payment::latest();

            if ($request->payment_type) {
                $query->where('payment_type', $request->payment_type);
            }

            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            if ($request->filled('from_date')) {
                $fromDate = date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date)));
                $query->whereDate('payment_date', '>=', $fromDate);
            }

            if ($request->filled('to_date')) {
                $toDate = date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date)));
                $query->whereDate('payment_date', '<=', $toDate);
            }

            $totalRecords = $query->count();

            if ($request->has('search') && !empty($request->input('search')['value'])) {
                $search = $request->input('search')['value'];
                $query->where(function ($q) use ($search) {
                    $q->where('payment_no', 'like', "%{$search}%")
                        ->orWhere('payment_type', 'like', "%{$search}%")
                        ->orWhere('reference_type', 'like', "%{$search}%")
                        ->orWhere('reference_no', 'like', "%{$search}%")
                        ->orWhere('payment_mode', 'like', "%{$search}%")
                        ->orWhere('status', 'like', "%{$search}%");
                });
            }

            $filteredRecords = $query->count();

            $start = $request->input('start', 0);
            $length = $request->input('length', 10);

            if ($length != -1) {
                $query->skip($start)->take($length);
            }

            $payments = $query->get();
            $data = [];
            $i = $start + 1;

            foreach ($payments as $row) {
                $payment_no = '';
                if(auth()->id() == 1 || auth()->user()->can('view_details manage-payments')){
                    $payment_no = '<a href="' . url('payments/view/' . $row->id) . '">' . $row->payment_no . '</a>';
                } else {
                    $payment_no = $row->payment_no;
                }
                $rowStatus = $row->status ?: 'Pending';
                $statusOptions = ['Draft', 'Pending', 'Approved', 'Cancelled'];
                $statusHtml = '<select class="form-select status-dropdown" data-id="' . $row->id . '">';
                foreach ($statusOptions as $opt) {
                    $sel = ($rowStatus === $opt) ? 'selected' : '';
                    $dis = '';
                    if ($rowStatus === 'Approved' && $opt !== 'Approved') {
                        $dis = 'disabled';
                    } elseif ($rowStatus === 'Cancelled' && $opt !== 'Cancelled') {
                        $dis = 'disabled';
                    } elseif ($rowStatus === 'Pending' && $opt === 'Draft') {
                        $dis = 'disabled';
                    }
                    $statusHtml .= '<option value="' . $opt . '" ' . $sel . ' ' . $dis . '>' . $opt . '</option>';
                }
                $statusHtml .= '</select><div class="status_msg_' . $row->id . '"></div>';

                $action = '<div class="button-box">';
                if (auth()->id() == 1 || auth()->user()->can('view_details manage-payments')) {
                    $action .= '<a href="' . url('payments/view/' . $row->id) . '" class="btn btn-view" title="View"><i class="icon-base ri ri-eye-line"></i></a> ';
                }
                if (in_array($rowStatus, ['Draft', 'Pending']) && (auth()->id() == 1 || auth()->user()->can('edit manage-payments'))) {
                    $action .= '<a href="' . url('payments/add/' . $row->id) . '" class="btn btn-edit" title="Edit"><i class="icon-base ri ri-edit-box-line"></i></a> ';
                }
                if ($rowStatus !== 'Approved' && (auth()->id() == 1 || auth()->user()->can('delete manage-payments'))) {
                    $action .= '<button type="button" class="btn btn-delete" onclick="delete_data(\'' . url('payments/delete/' . $row->id) . '\')" title="Delete"><i class="icon-base ri ri-delete-bin-line"></i></button>';
                }
                $action .= '</div>';

                $reference = $this->formatDataTableReference($row);

                $amtDisplay = '₹' . number_format($row->amount, 2);
                if ((float) $row->amount <= 0 && (float) ($row->credit_note_amount ?? 0) > 0) {
                    $amtDisplay = '₹' . number_format($row->credit_note_amount, 2) . ' <small class="text-primary d-block">(Credit Note)</small>';
                }

                $data[] = [
                    'DT_RowIndex' => $i++,
                    'payment_no' => $payment_no,
                    'payment_type' => $row->payment_type,
                    'reference' => $reference,
                    'payment_mode' => $row->payment_mode,
                    'amount' => $amtDisplay,
                    'payment_date' => date('d-m-Y', strtotime($row->payment_date)),
                    'status' => $statusHtml,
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

        return view('payments.view');
    }

    public function add(Request $request, $id = null)
    {
        if ($id) {
            if (auth()->id() != 1 && !auth()->user()->can('edit manage-payments')) {
                return unauthorizedRedirect();
            }
            $payment = Payment::with(['references', 'creditNotes'])->findOrFail($id);
            if (!in_array($payment->status, ['Draft', 'Pending'])) {
                return redirect('payments')->with('danger', 'Only Draft or Pending payments can be edited.');
            }
        } else {
            if (auth()->id() != 1 && !auth()->user()->can('create manage-payments')) {
                return unauthorizedRedirect();
            }
            $payment = null;
        }

        if ($request->isMethod('post')) {
            $rules = [
                'payment_type' => 'required',
                'customer_id' => 'required_if:payment_type,Customer Collection|nullable|exists:customers,id',
                'supplier_id' => 'required_if:payment_type,Supplier Payment|nullable|exists:suppliers,id',
                'reference_document' => 'required',
                'reference_no' => 'required_unless:reference_document,on-account',
                'remarks' => 'required_if:reference_document,on-account|nullable|string',
                'amount_paid' => 'nullable|numeric|min:0',
                'discount' => 'nullable|numeric|min:0',
                'other_deduction' => 'nullable|numeric|min:0',
                'payment_date' => 'required',
                'status' => 'required|in:Draft,Pending,Approved,Cancelled',
                'payment_mode' => 'required',
                'bank_name' => 'required_if:payment_mode,Bank (Cheque),Online (UPI),NEFT/RTGS|nullable|max:25',
                'cheque_no' => ['required_if:payment_mode,Bank (Cheque)', 'nullable', 'regex:/^\d{6}$/'],
                'cheque_date' => 'required_if:payment_mode,Bank (Cheque)',
                'transaction_no' => ['required_if:payment_mode,Online (UPI),NEFT/RTGS', 'nullable', 'regex:/^[A-Za-z0-9\/-]{6,50}$/'],
            ];

            $messages = [
                '*.required' => 'This field is required.',
                'reference_no.required_unless' => 'Please select a Reference No.',
                'remarks.required_if' => 'Remarks is required for On Account payments.',
                'customer_id.required_if' => 'Please select a Customer.',
                'supplier_id.required_if' => 'Please select a Supplier.',
                'amount_paid.numeric' => 'Amount paid must be a number.',
                'amount_paid.min' => 'Amount paid cannot be negative.',
                'discount.numeric' => 'Discount must be a number.',
                'other_deduction.numeric' => 'Other deduction must be a number.',
                'bank_name.required_if' => 'This field is required.',
                'cheque_no.required_if' => 'This field is required.',
                'cheque_no.regex' => 'The cheque number must be exactly 6 digits.',
                'cheque_date.required_if' => 'This field is required.',
                'transaction_no.required_if' => 'This field is required.',
                'transaction_no.regex' => 'This field is an invalid format.',
            ];

            $validator = Validator::make($request->all(), $rules, $messages);

            if ($validator->fails()) {
                return redirect()->back()->withErrors($validator)->withInput();
            }

            $amountPaidTotal = round((float) ($request->amount_paid ?? 0), 2);
            $discountTotal = round((float) ($request->discount ?? 0), 2);
            $otherDeductionTotal = round((float) ($request->other_deduction ?? 0), 2);

            $creditNoteItems = [];
            $creditNoteTotal = 0.0;
            if ($request->payment_type === 'Customer Collection' && $request->reference_document === 'so-invoice' && is_array($request->credit_notes)) {
                $excludePayId = $id ? (int) $id : null;
                foreach ($request->credit_notes as $cnRow) {
                    if (empty($cnRow['selected']) || empty($cnRow['credit_note_id'])) {
                        continue;
                    }
                    $cnId = (int) $cnRow['credit_note_id'];
                    $cnAmt = round((float) ($cnRow['amount'] ?? 0), 2);
                    if ($cnAmt <= 0) {
                        continue;
                    }
                    $cn = CreditNote::where('id', $cnId)
                        ->where('customer_id', $request->customer_id)
                        ->where('status', 'Approved')
                        ->whereNull('deleted_at')
                        ->first();
                    if (!$cn) {
                        return redirect()->back()->with('danger', 'Selected Credit Note is invalid or not approved for this customer.')->withInput();
                    }
                    $cnUsed = $this->getCreditNoteUsedAmount($cn->id, $excludePayId);
                    $cnAvail = max(0, round((float) $cn->grand_total - $cnUsed, 2));
                    if ($cnAmt > round($cnAvail + 0.01, 2)) {
                        return redirect()->back()->with('danger', "Credit Note {$cn->note_no} deduction (₹" . number_format($cnAmt, 2) . ") exceeds available balance (₹" . number_format($cnAvail, 2) . ").")->withInput();
                    }
                    $creditNoteItems[] = [
                        'credit_note_id' => $cn->id,
                        'credit_note_no' => $cn->note_no,
                        'amount' => $cnAmt,
                    ];
                    $creditNoteTotal = round($creditNoteTotal + $cnAmt, 2);
                }
            }

            $settlementTotal = round($amountPaidTotal + $discountTotal + $otherDeductionTotal + $creditNoteTotal, 2);

            if ($settlementTotal <= 0) {
                return redirect()->back()->with('danger', 'Please enter Amount Paid, Discount, Other Deduction, or Credit Note Deduction greater than 0.')->withInput();
            }

            $isOnAccount = ($request->reference_document === 'on-account');
            $refInput = $request->reference_no;
            $refIds = is_array($refInput) ? array_values(array_filter($refInput)) : array_values(array_filter([$refInput]));
            if (!$isOnAccount && empty($refIds)) {
                return redirect()->back()->with('danger', 'Please select at least one Reference No.')->withInput();
            }

            $mappedRefType = $this->mapDocType($request->reference_document);
            $targetEntries = [];
            $totalOutstanding = 0.0;

            if ($isOnAccount) {
                $targetEntries[] = ['id' => null, 'no' => null, 'outstanding' => $settlementTotal];
                $totalOutstanding = $settlementTotal;
            } else {
            foreach ($refIds as $refId) {
                if (!is_numeric($refId)) {
                    $targetEntries[] = ['id' => null, 'no' => $refId, 'outstanding' => $settlementTotal];
                    $totalOutstanding += $settlementTotal;
                    continue;
                }

                $entryOutstanding = 0.0;
                $entryNo = null;
                $excludePaymentId = $id ? (int) $id : null;
                if ($request->reference_document == 'po-invoice') {
                    $inv = PurchaseInvoice::with('purchaseOrder')->find($refId);
                    if ($inv) {
                        $paidRow = $this->getSettledAmountForReference($request->payment_type, 'Purchase Invoice', (int) $inv->id, $excludePaymentId);
                        $limit = (float) $inv->grand_total;
                        if ($request->payment_type == 'Agent Commission') {
                            $commPercent = $inv->purchaseOrder->commission ?? 0;
                            $limit = ($inv->sub_total * $commPercent) / 100;
                        }
                        $entryOutstanding = max(0, round($limit - $paidRow, 2));
                        $entryNo = $inv->invoice_no;
                    }
                } elseif ($request->reference_document == 'so-invoice') {
                    $inv = SalesInvoice::find($refId);
                    if ($inv) {
                        $paidRow = $this->getSettledAmountForReference($request->payment_type, 'Sales Invoice', (int) $inv->id, $excludePaymentId);
                        $entryOutstanding = max(0, round((float) ($inv->grand_total ?? 0) - $paidRow, 2));
                        $entryNo = $inv->inv_no;
                    }
                } elseif ($request->reference_document == 'debit-note') {
                    $note = DebitNote::find($refId);
                    if ($note) {
                        $paidRow = $this->getSettledAmountForReference(null, 'Debit Note', (int) $note->id, $excludePaymentId);
                        $entryOutstanding = max(0, round((float) $note->grand_total - $paidRow, 2));
                        $entryNo = $note->debit_note_no;
                    }
                } elseif ($request->reference_document == 'credit-note') {
                    $note = CreditNote::find($refId);
                    if ($note) {
                        $paidRow = $this->getSettledAmountForReference($request->payment_type, 'Credit Note', (int) $note->id, $excludePaymentId);
                        $entryOutstanding = max(0, round((float) $note->grand_total - $paidRow, 2));
                        $entryNo = $note->note_no;
                    }
                }

                $targetEntries[] = ['id' => (int) $refId, 'no' => $entryNo, 'outstanding' => $entryOutstanding];
                $totalOutstanding = round($totalOutstanding + $entryOutstanding, 2);
            }
            }

            if ($settlementTotal > round($totalOutstanding + 0.01, 2)) {
                return redirect()->back()->with('danger', 'Total Settlement (₹' . number_format($settlementTotal, 2) . ') exceeds Outstanding Balance (₹' . number_format($totalOutstanding, 2) . ')')->withInput();
            }

            try {
                DB::beginTransaction();

                $attachmentPath = null;
                if ($request->hasFile('attachment')) {
                    $file = $request->file('attachment');
                    $filename = time() . '_' . $file->getClientOriginalName();
                    $uploadPath = public_path('uploads/payments/');
                    if (!file_exists($uploadPath)) {
                        mkdir($uploadPath, 0755, true);
                    }
                    $file->move($uploadPath, $filename);
                    $attachmentPath = 'uploads/payments/' . $filename;
                }

                $remAmt = $amountPaidTotal;
                $remDisc = $discountTotal;
                $remDed = $otherDeductionTotal;
                $remCn = $creditNoteTotal;
                $allocations = [];

                foreach ($targetEntries as $entry) {
                    $cap = (count($targetEntries) === 1) ? $settlementTotal : $entry['outstanding'];
                    if ($cap <= 0 && count($targetEntries) > 1) {
                        continue;
                    }

                    $takeAmt = min($remAmt, $cap);
                    $remAmt = round($remAmt - $takeAmt, 2);
                    $capLeft = round($cap - $takeAmt, 2);

                    $takeDisc = min($remDisc, $capLeft);
                    $remDisc = round($remDisc - $takeDisc, 2);
                    $capLeft = round($capLeft - $takeDisc, 2);

                    $takeDed = min($remDed, $capLeft);
                    $remDed = round($remDed - $takeDed, 2);
                    $capLeft = round($capLeft - $takeDed, 2);

                    $takeCn = min($remCn, $capLeft);
                    $remCn = round($remCn - $takeCn, 2);

                    $settledForThis = round($takeAmt + $takeDisc + $takeDed + $takeCn, 2);
                    if ($settledForThis <= 0) {
                        continue;
                    }

                    $allocations[] = [
                        'id' => $entry['id'],
                        'no' => $entry['no'],
                        'amount' => $takeAmt,
                        'discount' => $takeDisc,
                        'other_deduction' => $takeDed,
                        'credit_note_amount' => $takeCn,
                        'settled' => $settledForThis,
                    ];
                }

                $allRefNos = array_values(array_filter(array_column($allocations, 'no')));
                if (empty($allRefNos)) {
                    $allRefNos = array_values(array_filter(array_column($targetEntries, 'no')));
                }

                $newStatus = $request->status;
                $shouldSettle = in_array($newStatus, ['Pending', 'Approved']);

                if ($payment) {
                    $oldData = $payment->toArray();
                    if (in_array($payment->status, ['Pending', 'Approved'])) {
                        $this->revertPaymentSettlements($payment);
                    }
                    $payment->references()->delete();
                    $payment->creditNotes()->delete();
                    $paymentNo = $payment->payment_no;
                    $payment->updated_by = auth()->id();
                } else {
                    $paymentNo = 'PAY-' . date('Ymd') . '-' . strtoupper(uniqid());
                    $payment = new Payment();
                    $payment->payment_no = $paymentNo;
                    $payment->created_by = auth()->id();
                }

                $payment->payment_type = $request->payment_type;
                $payment->customer_id = $request->payment_type === 'Customer Collection' ? $request->customer_id : null;
                $payment->supplier_id = $request->payment_type === 'Supplier Payment' ? $request->supplier_id : null;
                $payment->reference_type = $mappedRefType;
                $payment->reference_id = (count($allocations) === 1) ? $allocations[0]['id'] : null;
                $payment->reference_no = !empty($allRefNos) ? implode(', ', $allRefNos) : null;
                $payment->payment_mode = $request->payment_mode;
                $payment->amount = $amountPaidTotal;
                $payment->discount = $discountTotal;
                $payment->other_deduction = $otherDeductionTotal;
                $payment->credit_note_amount = $creditNoteTotal;
                $payment->payment_date = date('Y-m-d', strtotime($request->payment_date));
                $payment->status = $newStatus;
                $payment->transaction_no = $request->transaction_no;
                $payment->bank_name = $request->bank_name;
                $payment->cheque_no = $request->cheque_no;
                $payment->cheque_date = $request->cheque_date ? date('Y-m-d', strtotime($request->cheque_date)) : null;
                $payment->remarks = $request->remarks;
                if ($attachmentPath !== null) {
                    $payment->attachment = $attachmentPath;
                }
                $payment->save();

                foreach ($allocations as $alloc) {
                    PaymentReference::create([
                        'payment_id' => $payment->id,
                        'reference_type' => $mappedRefType,
                        'reference_id' => $alloc['id'],
                        'reference_no' => $alloc['no'],
                        'amount' => $alloc['amount'],
                        'discount' => $alloc['discount'],
                        'other_deduction' => $alloc['other_deduction'],
                        'credit_note_amount' => $alloc['credit_note_amount'],
                    ]);

                    if ($shouldSettle) {
                        $this->applyInvoiceSettlement(
                            $mappedRefType,
                            $request->payment_type,
                            $alloc['id'],
                            $alloc['settled']
                        );
                    }
                }

                foreach ($creditNoteItems as $cnItem) {
                    PaymentCreditNote::create([
                        'payment_id' => $payment->id,
                        'credit_note_id' => $cnItem['credit_note_id'],
                        'credit_note_no' => $cnItem['credit_note_no'],
                        'amount' => $cnItem['amount'],
                    ]);
                }

                if ($id) {
                    addLog('update', 'Payment', 'payments', $payment->id, $oldData, $payment->toArray());
                    $successMsg = 'Payment updated successfully. Voucher No: ' . $paymentNo;
                } else {
                    addLog('create', 'Payment', 'payments', $payment->id, null, $payment->toArray());
                    $successMsg = 'Payment recorded successfully. Voucher No: ' . $paymentNo;
                }

                DB::commit();
                return redirect('payments')->with('success', $successMsg);
            }
            catch (\Exception $e) {
                DB::rollBack();
                return redirect()->back()->with('danger', 'Error: ' . $e->getMessage())->withInput();
            }

        }
        $customers = Customer::whereNull('deleted_at')->where('status', 'Active')->orderBy('name')->get(['id', 'name', 'code']);
        $suppliers = Supplier::whereNull('deleted_at')->where('status', 'Active')->orderBy('name')->get(['id', 'name', 'code']);
        return view('payments/add', compact('customers', 'suppliers', 'payment'));
    }

    public function view($id = null)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view_details manage-payments')) {
            return unauthorizedRedirect();
        }
        $payment = $id ? Payment::with(['references', 'creditNotes', 'customer', 'supplier'])->findOrFail($id) : null;
        $referenceBalances = $payment ? $this->getPaymentReferenceBalances($payment) : [];
        return view('payments/view_details', compact('payment', 'referenceBalances'));
    }

    public function getReferences(Request $request)
    {
        $paymentType = $request->payment_type;
        $docType = $request->doc_type;
        $customerId = $request->customer_id;
        $supplierId = $request->supplier_id;
        $includeIds = array_values(array_filter(array_map('intval', (array) ($request->include_ids ?? []))));
        $references = [];

        if ($paymentType == 'Supplier Payment') {
            if ($docType == 'po-invoice') {
                $q = PurchaseInvoice::whereNull('deleted_at')
                    ->where(function ($sub) use ($includeIds) {
                        $sub->whereIn('invoice_status', ['Unpaid/Credit', 'Partially Paid']);
                        if (!empty($includeIds)) {
                            $sub->orWhereIn('id', $includeIds);
                        }
                    });
                if ($supplierId) {
                    $q->where('supplier_id', $supplierId);
                }
                $references = $q->orderBy('id', 'desc')->get(['id', 'invoice_no', 'invoice_date'])->map(function ($row) {
                    $dateStr = $row->invoice_date ? date('d-m-Y', strtotime($row->invoice_date)) : '-';
                    return [
                        'id' => $row->id,
                        'text' => $row->invoice_no . ' (' . $dateStr . ')',
                    ];
                });
            }
            elseif ($docType == 'debit-note') {
                $q = DebitNote::where('status', 'Approved')->whereNull('deleted_at');
                if ($supplierId) {
                    $q->where('supplier_id', $supplierId);
                }
                $references = $q->orderBy('id', 'desc')->get(['id', 'debit_note_no', 'debit_note_date'])->map(function ($row) {
                    $dateStr = $row->debit_note_date ? date('d-m-Y', strtotime($row->debit_note_date)) : '-';
                    return [
                        'id' => $row->id,
                        'text' => $row->debit_note_no . ' (' . $dateStr . ')',
                    ];
                });
            }
        }
        elseif ($paymentType == 'Customer Collection') {
            if ($docType == 'so-invoice') {
                $q = SalesInvoice::whereNull('deleted_at')
                    ->where(function ($sub) use ($includeIds) {
                        $sub->whereIn('invoice_status', ['Unpaid/Credit', 'Partially Paid']);
                        if (!empty($includeIds)) {
                            $sub->orWhereIn('id', $includeIds);
                        }
                    });
                if ($customerId) {
                    $q->where('customer_id', $customerId);
                }
                $references = $q->orderBy('id', 'desc')->get(['id', 'inv_no', 'inv_date'])->map(function ($row) {
                    $dateStr = $row->inv_date ? date('d-m-Y', strtotime($row->inv_date)) : '-';
                    return [
                        'id' => $row->id,
                        'text' => $row->inv_no . ' (' . $dateStr . ')',
                    ];
                });
            }
            elseif ($docType == 'credit-note') {
                $q = CreditNote::where('status', 'Approved')->whereNull('deleted_at');
                if ($customerId) {
                    $q->where('customer_id', $customerId);
                }
                $references = $q->orderBy('id', 'desc')->get(['id', 'note_no', 'note_date'])->map(function ($row) {
                    $dateStr = $row->note_date ? date('d-m-Y', strtotime($row->note_date)) : '-';
                    return [
                        'id' => $row->id,
                        'text' => $row->note_no . ' (' . $dateStr . ')',
                    ];
                });
            }
        }
        elseif ($paymentType == 'Agent Commission') {
            if ($docType == 'po-invoice') {
                $references = PurchaseInvoice::join('purchase_orders', 'purchase_invoices.purchase_order_id', '=', 'purchase_orders.id')
                    ->whereNotNull('purchase_orders.purchase_commission_agent_id')
                    ->where('purchase_orders.commission', '>', 0)
                    ->whereNull('purchase_invoices.deleted_at')
                    ->whereNull('purchase_orders.deleted_at')
                    ->whereRaw('(purchase_invoices.sub_total * purchase_orders.commission / 100) > (
                        SELECT COALESCE(SUM(p.amount), 0) 
                        FROM payments p 
                        WHERE p.payment_type = "Agent Commission" 
                        AND p.reference_type = "Purchase Invoice" 
                        AND p.reference_id = purchase_invoices.id 
                        AND p.deleted_at IS NULL
                    )')->select('purchase_invoices.id', 'purchase_invoices.invoice_no as text')->orderBy('purchase_invoices.id', 'desc')->get();
            }
            elseif ($docType == 'so-invoice') {
                $references = SalesInvoice::join('sales_orders', 'sales_invoices.so_id', '=', 'sales_orders.id')
                    ->whereNotNull('sales_orders.agent_id')
                    ->where('sales_orders.commission_percent', '>', 0)
                    ->whereNull('sales_invoices.deleted_at')
                    ->whereNull('sales_orders.deleted_at')
                    ->whereRaw('(sales_invoices.sub_total * sales_orders.commission_percent / 100) > (
                        SELECT COALESCE(SUM(p.amount), 0) 
                        FROM payments p 
                        WHERE p.payment_type = "Agent Commission" 
                        AND p.reference_type = "Sales Invoice" 
                        AND p.reference_id = sales_invoices.id 
                        AND p.deleted_at IS NULL
                    )')->select('sales_invoices.id', 'sales_invoices.inv_no as text')->orderBy('sales_invoices.id', 'desc')->get();
            }
        }

        return response()->json($references);
    }

    public function getReferenceDetails(Request $request)
    {
        $docType = $request->doc_type;
        $paymentType = $request->payment_type;
        $excludePaymentId = $request->filled('exclude_payment_id') ? (int) $request->exclude_payment_id : null;
        $ids = $request->ids ?? ($request->id ? [$request->id] : []);
        if (!is_array($ids)) {
            $ids = [$ids];
        }
        $ids = array_values(array_filter($ids));
        $details = ['total' => 0, 'paid' => 0, 'outstanding' => 0];

        foreach ($ids as $id) {
            if ($docType == 'po-invoice') {
                $invoice = PurchaseInvoice::with('purchaseOrder.purchaseCommissionAgent')->find($id);
                if ($invoice) {
                    if ($paymentType == 'Agent Commission') {
                        $commPercent = $invoice->purchaseOrder->commission ?? 0;
                        $rowTotal = ($invoice->sub_total * $commPercent) / 100;
                        $rowPaid = Payment::where('payment_type', 'Agent Commission')->where('reference_type', 'Purchase Invoice')->where('reference_id', $id)->whereNull('deleted_at')->sum('amount');
                        $details['total'] += $rowTotal;
                        $details['paid'] += $rowPaid;
                        $details['outstanding'] += ($rowTotal - $rowPaid);
                        $details['agent_name'] = $invoice->purchaseOrder->purchaseCommissionAgent->name ?? 'N/A';
                        $details['commission_percent'] = $commPercent;
                        $details['commission_amount'] = $details['total'];
                    }
                    else {
                        $rowPaid = $this->getSettledAmountForReference('Supplier Payment', 'Purchase Invoice', (int) $id, $excludePaymentId);
                        $details['total'] += (float) $invoice->grand_total;
                        $details['paid'] += $rowPaid;
                        $details['outstanding'] += ((float) $invoice->grand_total - $rowPaid);
                    }
                }
            }
            elseif ($docType == 'so-invoice') {
                $invoice = SalesInvoice::with('salesOrder.salesAgent')->find($id);
                if ($invoice) {
                    if ($paymentType == 'Agent Commission') {
                        $commPercent = $invoice->salesOrder->commission_percent ?? 0;
                        $rowTotal = ($invoice->sub_total * $commPercent) / 100;
                        $rowPaid = Payment::where('payment_type', 'Agent Commission')->where('reference_type', 'Sales Invoice')->where('reference_id', $id)->whereNull('deleted_at')->sum('amount');
                        $details['total'] += $rowTotal;
                        $details['paid'] += $rowPaid;
                        $details['outstanding'] += ($rowTotal - $rowPaid);
                        $details['agent_name'] = $invoice->salesOrder->salesAgent->name ?? 'N/A';
                        $details['commission_percent'] = $commPercent;
                        $details['commission_amount'] = $details['total'];
                    }
                    else {
                        $rowPaid = $this->getSettledAmountForReference('Customer Collection', 'Sales Invoice', (int) $id, $excludePaymentId);
                        $details['total'] += (float) $invoice->grand_total;
                        $details['paid'] += $rowPaid;
                        $details['outstanding'] += ((float) $invoice->grand_total - $rowPaid);
                    }
                }
            }
            elseif ($docType == 'debit-note') {
                $note = DebitNote::find($id);
                if ($note) {
                    $rowPaid = $this->getSettledAmountForReference(null, 'Debit Note', (int) $id, $excludePaymentId);
                    $details['total'] += (float) $note->grand_total;
                    $details['paid'] += $rowPaid;
                    $details['outstanding'] += ((float) $note->grand_total - $rowPaid);
                }
            }
            elseif ($docType == 'credit-note') {
                $note = CreditNote::find($id);
                if ($note) {
                    $rowPaid = $this->getSettledAmountForReference('Customer Collection', 'Credit Note', (int) $id, $excludePaymentId);
                    $details['total'] += (float) $note->grand_total;
                    $details['paid'] += $rowPaid;
                    $details['outstanding'] += ((float) $note->grand_total - $rowPaid);
                }
            }
        }

        return response()->json($details);
    }

    public function destroy($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('delete manage-payments')) {
            return unauthorizedRedirect();
        }

        try {
            DB::beginTransaction();
            $payment = Payment::with(['references', 'creditNotes'])->findOrFail($id);

            if ($payment->status === 'Approved') {
                DB::rollBack();
                return redirect('payments')->with('danger', 'Approved payments cannot be deleted.');
            }

            if (in_array($payment->status, ['Pending', 'Approved'])) {
                $this->revertPaymentSettlements($payment);
            }

            $oldData = $payment->toArray();
            $payment->delete();
            addLog('delete', 'Payment', 'payments', $id, $oldData, null);

            DB::commit();
            return redirect('payments')->with('success', 'Payment deleted successfully and balances reverted.');

        }
        catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('danger', 'Error: ' . $e->getMessage());
        }
    }

    public function updateStatus(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:payments,id',
            'status' => 'required|in:Draft,Pending,Approved,Cancelled',
        ]);

        try {
            DB::beginTransaction();
            $payment = Payment::with('references')->findOrFail($request->id);
            $oldStatus = $payment->status ?: 'Pending';
            $newStatus = $request->status;

            if (in_array($oldStatus, ['Approved', 'Cancelled'])) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => $oldStatus . ' payment status cannot be changed.',
                ], 422);
            }

            if ($oldStatus === 'Pending' && $newStatus === 'Draft') {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Pending payment cannot be moved back to Draft.',
                ], 422);
            }

            $wasSettled = in_array($oldStatus, ['Pending', 'Approved']);
            $willSettle = in_array($newStatus, ['Pending', 'Approved']);

            if ($wasSettled && !$willSettle) {
                $this->revertPaymentSettlements($payment);
            } elseif (!$wasSettled && $willSettle) {
                $this->applyPaymentSettlements($payment);
            }

            $oldData = $payment->toArray();
            $payment->status = $newStatus;
            $payment->updated_by = auth()->id();
            $payment->save();

            addLog('update_status', 'Payment Status', 'payments', $payment->id, $oldData, $payment->toArray());
            DB::commit();

            return response()->json([
                'success' => true,
                'status' => $newStatus,
                'message' => 'Status updated to ' . $newStatus,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function print($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view_details manage-payments')) {
            return unauthorizedRedirect();
        }
        $payment = Payment::with(['references', 'creditNotes', 'customer', 'supplier'])->findOrFail($id);
        $setting = Setting::first();
        $wordsBase = (float) $payment->amount > 0
            ? (float) $payment->amount
            : ((float) $payment->amount + (float) ($payment->discount ?? 0) + (float) ($payment->other_deduction ?? 0) + (float) ($payment->credit_note_amount ?? 0));
        $totalInWords = numberToWords($wordsBase);
        $referenceBalances = $this->getPaymentReferenceBalances($payment);
        $is_print = true;

        return view('payments.payment_pdf', compact('payment', 'setting', 'totalInWords', 'referenceBalances', 'is_print'));
    }

    public function download($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view_details manage-payments')) {
            return unauthorizedRedirect();
        }
        $payment = Payment::with(['references', 'creditNotes', 'customer', 'supplier'])->findOrFail($id);
        $setting = Setting::first();
        $wordsBase = (float) $payment->amount > 0
            ? (float) $payment->amount
            : ((float) $payment->amount + (float) ($payment->discount ?? 0) + (float) ($payment->other_deduction ?? 0) + (float) ($payment->credit_note_amount ?? 0));
        $totalInWords = numberToWords($wordsBase);
        $referenceBalances = $this->getPaymentReferenceBalances($payment);

        $pdf = Pdf::loadView('payments.payment_pdf', compact('payment', 'setting', 'totalInWords', 'referenceBalances'));
        return $pdf->stream('payment_' . $payment->payment_no . '.pdf');
    }

    private function getPaymentReferenceBalances(Payment $payment): array
    {
        $refs = $payment->references && $payment->references->isNotEmpty()
            ? $payment->references->map(fn ($r) => [
                'type' => $r->reference_type ?: $payment->reference_type,
                'id' => $r->reference_id,
                'no' => $r->reference_no,
            ])->all()
            : ($payment->reference_id ? [[
                'type' => $payment->reference_type,
                'id' => $payment->reference_id,
                'no' => $payment->reference_no,
            ]] : []);

        $rows = [];
        foreach ($refs as $ref) {
            $refId = $ref['id'] ? (int) $ref['id'] : null;
            $refType = (string) ($ref['type'] ?? '');
            $refNo = $ref['no'] ?: '-';
            if (!$refId || $refType === 'On Account') {
                continue;
            }

            $total = 0.0;
            $paid = 0.0;

            if ($refType === 'Purchase Invoice') {
                $inv = PurchaseInvoice::with('purchaseOrder')->find($refId);
                if ($inv) {
                    $total = (float) $inv->grand_total;
                    if ($payment->payment_type === 'Agent Commission') {
                        $commPercent = $inv->purchaseOrder->commission ?? 0;
                        $total = ($inv->sub_total * $commPercent) / 100;
                    }
                    $paid = $this->getSettledAmountForReference($payment->payment_type, 'Purchase Invoice', $refId);
                    $refNo = $inv->invoice_no ?: $refNo;
                }
            } elseif ($refType === 'Sales Invoice') {
                $inv = SalesInvoice::with('salesOrder')->find($refId);
                if ($inv) {
                    $total = (float) ($inv->grand_total ?? 0);
                    if ($payment->payment_type === 'Agent Commission') {
                        $commPercent = $inv->salesOrder->commission_percent ?? 0;
                        $total = ($inv->sub_total * $commPercent) / 100;
                    }
                    $paid = $this->getSettledAmountForReference($payment->payment_type, 'Sales Invoice', $refId);
                    $refNo = $inv->inv_no ?: $refNo;
                }
            } elseif ($refType === 'Debit Note') {
                $note = DebitNote::find($refId);
                if ($note) {
                    $total = (float) $note->grand_total;
                    $paid = $this->getSettledAmountForReference(null, 'Debit Note', $refId);
                    $refNo = $note->debit_note_no ?: $refNo;
                }
            } elseif ($refType === 'Credit Note') {
                $note = CreditNote::find($refId);
                if ($note) {
                    $total = (float) $note->grand_total;
                    $paid = $this->getSettledAmountForReference($payment->payment_type, 'Credit Note', $refId);
                    $refNo = $note->note_no ?: $refNo;
                }
            }

            $rows[] = [
                'reference_no' => $refNo,
                'total' => round($total, 2),
                'paid' => round($paid, 2),
                'pending' => max(0, round($total - $paid, 2)),
            ];
        }

        return $rows;
    }

    private function formatDataTableReference(Payment $payment): string
    {
        $raw = trim((string) ($payment->reference_no ?? ''));
        if ($raw === '') {
            return e((string) ($payment->reference_type ?? '-'));
        }

        $parts = array_values(array_filter(array_map('trim', explode(',', $raw)), fn ($v) => $v !== ''));
        if (count($parts) <= 2) {
            return e(implode(', ', $parts));
        }

        $firstTwo = e(implode(', ', array_slice($parts, 0, 2)));
        $remaining = e(', ' . implode(', ', array_slice($parts, 2)));
        $moreCount = count($parts) - 2;

        return '<span class="ref-summary">' . $firstTwo . '</span>'
            . '<span class="extra-refs d-none">' . $remaining . '</span>'
            . ' <a href="javascript:void(0);" class="text-primary fw-semibold small text-nowrap d-inline-block toggle-refs-btn" data-more="' . $moreCount . '">See more (+' . $moreCount . ')</a>';
    }

    private function getSettledAmountForReference(?string $paymentType, string $referenceType, int $referenceId, ?int $excludePaymentId = null): float
    {
        $childQuery = DB::table('payment_references as pr')
            ->join('payments as p', 'pr.payment_id', '=', 'p.id')
            ->where('pr.reference_type', $referenceType)
            ->where('pr.reference_id', $referenceId)
            ->whereNotIn('p.status', ['Draft', 'Cancelled'])
            ->whereNull('p.deleted_at');

        if ($excludePaymentId !== null) {
            $childQuery->where('p.id', '!=', $excludePaymentId);
        }
        if ($paymentType !== null) {
            $childQuery->where('p.payment_type', $paymentType);
        }

        $childSum = (float) $childQuery
            ->selectRaw('COALESCE(SUM(pr.amount + COALESCE(pr.discount, 0) + COALESCE(pr.other_deduction, 0) + COALESCE(pr.credit_note_amount, 0)), 0) as settled')
            ->value('settled');

        $legacyQuery = Payment::where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->whereNotIn('status', ['Draft', 'Cancelled'])
            ->whereNull('deleted_at')
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('payment_references as pr')
                    ->whereColumn('pr.payment_id', 'payments.id');
            });

        if ($excludePaymentId !== null) {
            $legacyQuery->where('id', '!=', $excludePaymentId);
        }
        if ($paymentType !== null) {
            $legacyQuery->where('payment_type', $paymentType);
        }

        $legacySum = (float) $legacyQuery
            ->selectRaw('COALESCE(SUM(amount + COALESCE(discount, 0) + COALESCE(other_deduction, 0) + COALESCE(credit_note_amount, 0)), 0) as settled')
            ->value('settled');

        return $childSum + $legacySum;
    }

    private function applyPaymentSettlements(Payment $payment): void
    {
        if ($payment->references && $payment->references->isNotEmpty()) {
            foreach ($payment->references as $ref) {
                $refSettled = (float) $ref->amount + (float) ($ref->discount ?? 0) + (float) ($ref->other_deduction ?? 0) + (float) ($ref->credit_note_amount ?? 0);
                $this->applyInvoiceSettlement(
                    (string) $ref->reference_type,
                    (string) $payment->payment_type,
                    $ref->reference_id ? (int) $ref->reference_id : null,
                    $refSettled
                );
            }
        } elseif ($payment->reference_id) {
            $totalSettled = (float) $payment->amount + (float) ($payment->discount ?? 0) + (float) ($payment->other_deduction ?? 0) + (float) ($payment->credit_note_amount ?? 0);
            $this->applyInvoiceSettlement(
                (string) $payment->reference_type,
                (string) $payment->payment_type,
                (int) $payment->reference_id,
                $totalSettled
            );
        }
    }

    private function revertPaymentSettlements(Payment $payment): void
    {
        if ($payment->references && $payment->references->isNotEmpty()) {
            foreach ($payment->references as $ref) {
                $refSettled = (float) $ref->amount + (float) ($ref->discount ?? 0) + (float) ($ref->other_deduction ?? 0) + (float) ($ref->credit_note_amount ?? 0);
                $this->applyInvoiceSettlement(
                    (string) $ref->reference_type,
                    (string) $payment->payment_type,
                    $ref->reference_id ? (int) $ref->reference_id : null,
                    -$refSettled
                );
            }
        } elseif ($payment->reference_id) {
            $totalSettled = (float) $payment->amount + (float) ($payment->discount ?? 0) + (float) ($payment->other_deduction ?? 0) + (float) ($payment->credit_note_amount ?? 0);
            $this->applyInvoiceSettlement(
                (string) $payment->reference_type,
                (string) $payment->payment_type,
                (int) $payment->reference_id,
                -$totalSettled
            );
        }
    }

    public function getCustomerCreditNotes(Request $request)
    {
        $customerId = $request->customer_id;
        if (!$customerId) {
            return response()->json([]);
        }
        $excludePaymentId = $request->filled('exclude_payment_id') ? (int) $request->exclude_payment_id : null;

        $creditNotes = CreditNote::where('customer_id', $customerId)
            ->where('status', 'Approved')
            ->whereNull('deleted_at')
            ->orderBy('id', 'desc')
            ->get();

        $result = [];
        foreach ($creditNotes as $cn) {
            $used = $this->getCreditNoteUsedAmount($cn->id, $excludePaymentId);
            $available = max(0, round((float) $cn->grand_total - $used, 2));
            if ($available <= 0.01) {
                continue;
            }

            $invNos = [];
            if (!empty($cn->reference_no)) {
                $invNos[] = $cn->reference_no;
            }
            $invIds = [];
            if (!empty($cn->sales_invoice_id)) {
                $invIds[] = (int) $cn->sales_invoice_id;
            }
            if (!empty($cn->sales_invoice_ids)) {
                $decoded = is_array($cn->sales_invoice_ids) ? $cn->sales_invoice_ids : json_decode((string) $cn->sales_invoice_ids, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $did) {
                        $invIds[] = (int) $did;
                    }
                }
            }
            $invIds = array_values(array_unique(array_filter($invIds)));
            if (!empty($invIds)) {
                $fetchedNos = SalesInvoice::whereIn('id', $invIds)->pluck('inv_no')->toArray();
                $invNos = array_values(array_unique(array_merge($invNos, $fetchedNos)));
            }

            $result[] = [
                'id' => $cn->id,
                'note_no' => $cn->note_no,
                'note_date' => $cn->note_date ? date('d-m-Y', strtotime($cn->note_date)) : '-',
                'invoice_no' => !empty($invNos) ? implode(', ', $invNos) : '-',
                'grand_total' => round((float) $cn->grand_total, 2),
                'used_amount' => round($used, 2),
                'available' => $available,
            ];
        }

        return response()->json($result);
    }

    private function getCreditNoteUsedAmount(int $creditNoteId, ?int $excludePaymentId = null): float
    {
        $adjustedQuery = DB::table('payment_credit_notes as pcn')
            ->join('payments as p', 'pcn.payment_id', '=', 'p.id')
            ->where('pcn.credit_note_id', $creditNoteId)
            ->whereNotIn('p.status', ['Draft', 'Cancelled'])
            ->whereNull('p.deleted_at');

        if ($excludePaymentId !== null) {
            $adjustedQuery->where('p.id', '!=', $excludePaymentId);
        }

        $adjusted = (float) $adjustedQuery->sum('pcn.amount');
        $direct = $this->getSettledAmountForReference('Customer Collection', 'Credit Note', $creditNoteId, $excludePaymentId);

        return round($adjusted + $direct, 2);
    }

    private function applyInvoiceSettlement(string $referenceType, string $paymentType, ?int $referenceId, float $delta): void
    {
        if (!$referenceId || abs($delta) < 0.0001) {
            return;
        }

        $invoice = null;
        if ($referenceType === 'Purchase Invoice' && $paymentType === 'Supplier Payment') {
            $invoice = PurchaseInvoice::find($referenceId);
        } elseif ($referenceType === 'Sales Invoice' && $paymentType === 'Customer Collection') {
            $invoice = SalesInvoice::find($referenceId);
        }

        if (!$invoice) {
            return;
        }

        $invoice->received_amount = max(0, (float) $invoice->received_amount + $delta);
        $invoice->due_amount = (float) $invoice->grand_total - (float) $invoice->received_amount;

        if ($invoice->received_amount <= 0) {
            $invoice->invoice_status = 'Unpaid/Credit';
        } elseif ($invoice->due_amount <= 0) {
            $invoice->invoice_status = 'Paid';
        } else {
            $invoice->invoice_status = 'Partially Paid';
        }
        $invoice->save();
    }

    private function mapDocType($type)
    {
        $map = [
            'po-invoice' => 'Purchase Invoice',
            'so-invoice' => 'Sales Invoice',
            'debit-note' => 'Debit Note',
            'credit-note' => 'Credit Note',
            'on-account' => 'On Account',
        ];
        return $map[$type] ?? $type;
    }
}
