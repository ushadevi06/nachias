<?php

namespace App\Http\Controllers;

use App\Models\DebitNote;
use App\Models\DebitNoteItem;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Models\Supplier;
use App\Models\Setting;
use App\Models\Charge;
use App\Models\DebitNoteCharge;
use App\Models\StockEntryItem;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DebitNoteController extends Controller
{
    public function index(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view debit-notes')) {
            return unauthorizedRedirect();
        }

        if ($request->ajax()) {
            $query = DebitNote::with(['supplier', 'purchaseInvoice', 'stockEntry', 'items.stockEntryItem.stockEntry'])
                ->orderBy('id', 'desc');

            if (!empty($request->supplier_id)) {
                $query->where('supplier_id', $request->supplier_id);
            }

            if ($request->filled('date_range')) {
                $dates = explode(' to ', $request->date_range);
                try {
                    if (count($dates) == 2) {
                        $fromDate = Carbon::createFromFormat('d-m-Y', trim($dates[0]))->format('Y-m-d');
                        $toDate = Carbon::createFromFormat('d-m-Y', trim($dates[1]))->format('Y-m-d');
                        $query->whereDate('debit_note_date', '>=', $fromDate)
                              ->whereDate('debit_note_date', '<=', $toDate);
                    } elseif (count($dates) == 1) {
                        $fromDate = Carbon::createFromFormat('d-m-Y', trim($dates[0]))->format('Y-m-d');
                        $query->whereDate('debit_note_date', '=', $fromDate);
                    }
                } catch (\Exception $e) {}
            }

            $totalRecords = $query->count();

            if ($request->has('search') && !empty($request->input('search')['value'])) {
                $search = $request->input('search')['value'];
                $query->where(function ($q) use ($search) {
                    $q->where('debit_note_no', 'like', "%{$search}%")
                        ->orWhere('reference_no', 'like', "%{$search}%")
                        ->orWhereRaw("DATE_FORMAT(debit_note_date, '%d-%m-%Y') LIKE ?", ["%{$search}%"])
                        ->orWhere('sub_total', 'like', "%{$search}%")
                        ->orWhere('discount_amount', 'like', "%{$search}%")
                        ->orWhere('taxable_amount', 'like', "%{$search}%")
                        ->orWhere('grand_total', 'like', "%{$search}%")
                        ->orWhereHas('purchaseInvoice', function ($q2) use ($search) {
                            $q2->where('invoice_no', 'like', "%{$search}%");
                        })
                        ->orWhereHas('stockEntry', function ($q3) use ($search) {
                            $q3->where('stock_entry_no', 'like', "%{$search}%");
                        })
                        ->orWhereHas('supplier', function ($q4) use ($search) {
                            $q4->where('name', 'like', "%{$search}%")
                               ->orWhere('code', 'like', "%{$search}%");
                        });

                    try {
                        $parsedDate = \Carbon\Carbon::createFromFormat('d-m-Y', $search);
                        if ($parsedDate) {
                            $q->orWhere('debit_note_date', $parsedDate->format('Y-m-d'));
                        }
                    } catch (\Exception $e) {}
                });
            }

            $filteredRecords = $query->count();

            $start = $request->input('start', 0);
            $length = $request->input('length', 10);

            if ($length != -1) {
                $query->skip($start)->take($length);
            }

            $debitNotes = $query->get();
            $data = [];
            $count = $start + 1;

            foreach ($debitNotes as $note) {
                $status_options = ['Draft', 'Approved', 'Cancelled'];
                $status = '<select class="form-select status-dropdown" data-id="' . $note->id . '">';
                foreach ($status_options as $option) {
                    $selected = ($note->status == $option) ? 'selected' : '';
                    $disabled = '';
                    if ($note->status == 'Approved') {
                        if ($option == 'Draft' || $option == 'Cancelled') {
                            $disabled = 'disabled';
                        }
                    } elseif ($note->status != 'Draft' && $option == 'Draft') {
                        $disabled = 'disabled';
                    }
                    $status .= '<option value="' . $option . '" ' . $selected . ' ' . $disabled . '>' . $option . '</option>';
                }
                $status .= '</select>';
                $status .= '<div class="status_msg_' . $note->id . '"></div>';

                $action = '<div class="button-box">';
                if (auth()->id() == 1 || auth()->user()->can('view_details debit-notes')) {
                    $action .= '<a href="' . url('debit_notes/view/' . $note->id) . '" class="btn btn-view"><i class="icon-base ri ri-eye-line"></i></a>';
                }
                if ((auth()->id() == 1 || auth()->user()->can('edit debit-notes')) && $note->status == 'Draft') {
                    $action .= '<a href="' . url('debit_notes/add/' . $note->id) . '" class="btn btn-edit"><i class="icon-base ri ri-edit-box-line"></i></a>';
                }
                /* if (auth()->id() == 1 || auth()->user()->can('delete debit-note')) {
                    $action .= '<a href="javascript:;" class="btn btn-delete" onclick="delete_data(\'' . url('debit_notes/delete/' . $note->id) . '\')"><i class="icon-base ri ri-delete-bin-line"></i></a>';
                } */
                $action .= '</div>';

                $docNo = '-';
                if (($note->debit_note_type ?? '') == 'stock' || $note->stock_entry_id) {
                    $docNo = $note->resolved_stock_entry->stock_entry_no ?? ($note->stock_entry_id ? 'STK-' . $note->stock_entry_id : '-');
                } else if ($note->purchaseInvoice) {
                    $docNo = $note->purchaseInvoice->invoice_no;
                }

                $totalQty = $note->items ? $note->items->sum('quantity') : 0;

                $debitNoteDisplay = '<div class="fw-semibold">' . e($note->debit_note_no) . '</div>';
                if (!empty(trim((string) $note->reference_no))) {
                    $debitNoteDisplay .= '<div class="small text-muted">Ref: ' . e(trim((string) $note->reference_no)) . '</div>';
                }

                $data[] = [
                    'DT_RowIndex' => $count++,
                    'debit_note_no' => $debitNoteDisplay,
                    'debit_note_date' => $note->debit_note_date->format('d-m-Y'),
                    'purchase_invoice_no' => $docNo,
                    'supplier_name' => $note->supplier ? $note->supplier->name : '-',
                    'total_qty' => number_format($totalQty, 2),
                    'sub_total' => '₹' . number_format($note->sub_total ?? 0, 2),
                    'discount_amount' => '₹' . number_format($note->discount_amount ?? 0, 2),
                    'taxable_value' => '₹' . number_format($note->taxable_amount ?? 0, 2),
                    'grand_total' => '₹' . number_format($note->grand_total, 2),
                    'status' => $status,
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
        return view('debit_notes.view', compact('suppliers'));
    }

    public function add($id = null)
    {
        if ($id) {
            if (auth()->id() != 1 && !auth()->user()->can('edit debit-notes')) {
                return unauthorizedRedirect();
            }
            $debitNote = DebitNote::with(['purchaseInvoice', 'items.rawMaterial', 'items.uom', 'charges'])->findOrFail($id);
            if ($debitNote->status == 'Approved') {
                return redirect('debit_notes')->with('error', 'Approved Debit Notes cannot be edited.');
            }
            $charges = $debitNote->charges;
        } else {
            if (auth()->id() != 1 && !auth()->user()->can('create debit-notes')) {
                return unauthorizedRedirect();
            }
        }

        $debitNote = $debitNote ?? null;
        $charges = $charges ?? collect();

        if (request()->isMethod('post')) {
            $request = request();

            $rules = [
                'debit_note_no' => [($id ? 'nullable' : 'required'), 'string', 'max:50', 'not_regex:/^0+$/', 'unique:debit_notes,debit_note_no,' . ($id ?? 'NULL') . ',id,deleted_at,NULL'],
                'reference_no' => 'nullable|string|max:100',
                'debit_note_date' => 'required',
                'debit_note_type' => 'required|in:purchase_invoice,stock',
                'purchase_invoice_id' => 'required_if:debit_note_type,purchase_invoice|nullable',
                'stock_entry_id' => 'nullable',
                'supplier_id' => 'required|exists:suppliers,id',
                'reason' => 'required|string|min:5|max:255',
                'items' => 'nullable|array',
                'items.*.hsn_code' => 'required_if:items.*.selected,1|nullable|digits_between:4,8',
                'items.*.quantity' => 'required_if:items.*.selected,1|numeric|gt:0',
                'sub_total' => 'required|numeric|min:0',
                'discount_percent' => 'nullable|numeric|min:0|max:100',
                'discount_amount' => 'nullable|numeric|min:0',
                'igst_percent' => 'nullable|numeric|min:0|max:100',
                'cgst_percent' => 'nullable|numeric|min:0|max:100',
                'sgst_percent' => 'nullable|numeric|min:0|max:100',
                'round_off' => 'nullable|numeric|min:0|max:99.99',
                'round_off_type' => 'required|in:Add,Less',
                'taxable_amount' => 'required|numeric|min:0',
                'other_charges' => 'nullable|numeric|min:0',
                'charges_select' => 'nullable',
                'charge_amount' => 'nullable|numeric|min:0',
                'charges.amount.*' => 'nullable|numeric|min:0',
                'grand_total' => 'required|numeric|min:0',
                'status' => 'required|in:Draft,Approved,Cancelled',
                'reference_document' => 'nullable|mimes:pdf,jpg,jpeg,png,webp,doc,docx|max:2048',
                'remarks' => 'nullable|string|min:5|max:255|regex:/^[^<>]*$/',
            ];

            $messages = [
                '*.required' => 'This field is required.',
                '*.unique' => 'This field already exists.',
                '*.not_regex' => 'This field is an invalid format.',
                '*.regex' => 'This field is an invalid format',
                'items.*.hsn_code.required_if' => 'HSN Code is required.',
                'items.*.hsn_code.digits_between' => 'HSN Code must be between 4 and 8 digits.',
                'items.*.quantity.gt' => 'Quantity must be greater than 0.',
                'items.*.quantity.min' => 'Quantity must be greater than 0.',
                'items.*.quantity.required_if' => 'Quantity must be greater than 0.',
                'reference_document.mimes' => 'Upload a valid file (e.g., .pdf, .doc, .docx, .jpg, .png, .jpeg, .webp).',
                'reference_document.max' => 'Uploaded file cannot exceed 2MB.',
                '*.attached_file.mimes' => 'Upload a valid file (e.g., .pdf, .doc, .docx, .jpg, .png, .jpeg, .webp).',
                '*.attached_file.max' => 'Uploaded file cannot exceed 2MB.',
                'discount_percent.min' => 'Discount cannot be negative. Please enter 0 or a positive value.',
                'discount_percent.max' => 'Discount percentage cannot exceed 100%.',
                'igst_percent.numeric' => 'IGST % must be a number.',
                'igst_percent.min' => 'IGST cannot be negative. Please enter 0 or a positive value.',
                'igst_percent.max' => 'IGST percentage cannot exceed 100%.',
                'cgst_percent.numeric' => 'CGST % must be a number.',
                'cgst_percent.min' => 'CGST cannot be negative. Please enter 0 or a positive value.',
                'cgst_percent.max' => 'CGST percentage cannot exceed 100%.',
                'sgst_percent.numeric' => 'SGST % must be a number.',
                'sgst_percent.min' => 'SGST cannot be negative. Please enter 0 or a positive value.',
                'sgst_percent.max' => 'SGST percentage cannot exceed 100%.',
                'round_off.min' => 'Round off cannot be negative. Please enter 0 or a positive value.',
                'round_off.max' => 'Round off amount cannot exceed 99.99.',
                '*.min' => 'This field must be at least :min characters.',
                '*.max' => 'This field should not be more than :max characters.',
            ];

            $validated = $request->validate($rules, $messages);

            // Calculate pre-GST charges total from request
            $preGstTotal = 0;
            if ($request->has('charges') && isset($request->charges['amount'])) {
                foreach ($request->charges['amount'] as $idx => $amt) {
                    $taxType = $request->charges['tax_type'][$idx] ?? 'Post-GST';
                    if ($taxType === 'Pre-GST') {
                        $preGstTotal += floatval($amt);
                    }
                }
            }

            $discountPercent = floatval($request->discount_percent ?? 0);
            $discountAmountCalculated = ($request->sub_total + $preGstTotal) * ($discountPercent / 100);
            $taxableAmountCalculated = ($request->sub_total + $preGstTotal) - $discountAmountCalculated;

            if ($taxableAmountCalculated < 0) {
                return back()->withInput()->withErrors(['discount_percent' => 'Discount cannot exceed the subtotal amount.']);
            }

            $taxErrors = [];
            if (($request->other_state ?? 'N') === 'Y') {
                if (floatval($request->igst_percent ?? 0) <= 0) {
                    $taxErrors['igst_percent'] = 'IGST percentage must be greater than 0.';
                }
            } else {
                if (floatval($request->cgst_percent ?? 0) <= 0) {
                    $taxErrors['cgst_percent'] = 'CGST percentage must be greater than 0.';
                }
                if (floatval($request->sgst_percent ?? 0) <= 0) {
                    $taxErrors['sgst_percent'] = 'SGST percentage must be greater than 0.';
                }
            }

            if (!empty($taxErrors)) {
                return back()->withInput()->withErrors($taxErrors);
            }

            $itemErrors = [];
            if ($request->has('items') && is_array($request->items)) {
                foreach ($request->items as $index => $item) {
                    if (isset($item['selected']) && $item['selected'] == '1') {
                        $qty = floatval($item['quantity'] ?? 0);
                        if ($qty <= 0) {
                            $itemErrors["items.$index.quantity"] = "Quantity must be greater than 0.";
                        }
                    
                        if (!empty($item['purchase_invoice_item_id'])) {
                            $rejectedQty = \App\Models\GrnEntryItem::where('purchase_invoice_item_id', $item['purchase_invoice_item_id'])->sum('qty_rejected');

                            $alreadyDebitedQuery = \App\Models\DebitNoteItem::where('purchase_invoice_item_id', $item['purchase_invoice_item_id'])
                                ->whereHas('debitNote', function ($q) {
                                    $q->where('status', '!=', 'Cancelled');
                                });
                            if ($id) {
                                $alreadyDebitedQuery->where('debit_note_id', '!=', $id);
                            }
                            $alreadyDebited = $alreadyDebitedQuery->sum('quantity');

                            $availableQty = max(0, $rejectedQty - $alreadyDebited);
                            if ($availableQty > 0 && $qty > $availableQty) {
                                $itemErrors["items.$index.quantity"] = "Quantity exceeds available rejected quantity ($availableQty).";
                            }
                        } elseif (!empty($item['stock_entry_item_id'])) {
                            $dbStockItem = \App\Models\StockEntryItem::find($item['stock_entry_item_id']);
                            if ($dbStockItem) {
                                $priorShortages = \App\Services\FabricStockAdjustmentService::getPriorShortagesByStockItemIds([$dbStockItem->id]);
                                $currentStock = floatval($dbStockItem->qty_in - $dbStockItem->qty_out - ($priorShortages[$dbStockItem->id] ?? 0.0));
                                // Stock is deducted whenever DN is active (not Cancelled), so add back existing qty when editing
                                if ($id && $debitNote && $debitNote->status !== 'Cancelled') {
                                    $existingItemQty = floatval(\App\Models\DebitNoteItem::where('debit_note_id', $id)
                                        ->where('stock_entry_item_id', $item['stock_entry_item_id'])
                                        ->value('quantity') ?? 0);
                                    $currentStock += $existingItemQty;
                                }

                                $availableQty = max(0, round($currentStock, 2));
                                if ($availableQty > 0 && $qty > $availableQty) {
                                    $itemErrors["items.$index.quantity"] = "Quantity exceeds available stock quantity ($availableQty).";
                                }
                            }
                        }
                    }
                }
            }

            if (!empty($itemErrors)) {
                return back()->withInput()->withErrors($itemErrors);
            }

            DB::beginTransaction();
            try {
                $referenceDocument = $id ? $debitNote->reference_document : null;
                if ($request->hasFile('reference_document')) {
                    $file = $request->file('reference_document');
                    $filename = 'debit_note_' . time() . '.' . $file->getClientOriginalExtension();
                    $uploadPath = public_path('uploads/debit_notes');
                    if (!file_exists($uploadPath)) {
                        mkdir($uploadPath, 0755, true);
                    }
                    $file->move($uploadPath, $filename);

                    if ($id && $debitNote->reference_document && file_exists(public_path('uploads/debit_notes/' . $debitNote->reference_document))) {
                        unlink(public_path('uploads/debit_notes/' . $debitNote->reference_document));
                    }

                    $referenceDocument = $filename;
                }
        
                $debitNoteType = $request->debit_note_type ?? 'purchase_invoice';

                $stockEntryId = $debitNoteType == 'stock' ? $request->stock_entry_id : null;
                if ($debitNoteType == 'stock' && empty($stockEntryId) && $request->has('items') && is_array($request->items)) {
                    foreach ($request->items as $itm) {
                        if (!empty($itm['stock_entry_id'])) {
                            $stockEntryId = $itm['stock_entry_id'];
                            break;
                        }
                        if (!empty($itm['stock_entry_item_id'])) {
                            $stkItem = StockEntryItem::find($itm['stock_entry_item_id']);
                            if ($stkItem && $stkItem->stock_entry_id) {
                                $stockEntryId = $stkItem->stock_entry_id;
                                break;
                            }
                        }
                    }
                }

                $newStatus = $request->status ?? 'Draft';

                $debitNoteData = [
                    'debit_note_no' => $request->debit_note_no,
                    'reference_no' => $request->reference_no,
                    'debit_note_date' => Carbon::parse($request->debit_note_date)->format('Y-m-d'),
                    'debit_note_type' => $debitNoteType,
                    'purchase_invoice_id' => $debitNoteType == 'purchase_invoice' ? $request->purchase_invoice_id : null,
                    'stock_entry_id' => $stockEntryId,
                    'supplier_id' => $request->supplier_id ?: null,
                    'reason' => $request->reason,
                    'other_state' => $request->other_state ?? 'N',
                    'igst_percent' => $request->igst_percent ?? 0,
                    'cgst_percent' => $request->cgst_percent ?? 0,
                    'sgst_percent' => $request->sgst_percent ?? 0,
                    'sub_total' => $request->sub_total,
                    'discount_percent' => $request->discount_percent ?? 0,
                    'discount_amount' => $request->discount_amount ?? 0,
                    'taxable_amount' => $request->taxable_amount ?? 0,
                    'other_charges' => $request->other_charges ?? 0,
                    'tax_amount' => $request->tax_amount ?? 0,
                    'round_off_type' => $request->round_off_type ?? 'Add',
                    'round_off' => $request->round_off ?? 0,
                    'grand_total' => $request->grand_total,
                    'remarks' => $request->remarks,
                    'reference_document' => $referenceDocument,
                    'status' => $newStatus,
                ];

                if ($id) {
                    // Revert old stock deductions if the existing Debit Note was active (not Cancelled)
                    if ($debitNote->status !== 'Cancelled') {
                        $this->adjustStockOut($debitNote->items, false);
                    }

                    $debitNote->update($debitNoteData);
                    DebitNoteItem::where('debit_note_id', $id)->delete();
                    DebitNoteCharge::where('debit_note_id', $id)->delete();
                    $message = 'Debit Note updated successfully';
                    addLog('update', 'Debit Note', 'debit_notes', $id, null, $debitNoteData);
                } else {
                    $debitNoteData['created_by'] = auth()->id();
                    $debitNote = DebitNote::create($debitNoteData);
                    $message = 'Debit Note created successfully';
                    addLog('create', 'Debit Note', 'debit_notes', $debitNote->id, null, $debitNoteData);
                }

                foreach (($request->items ?? []) as $item) {
                    if (isset($item['selected']) && $item['selected'] == '1') {
                        $stkEntryItemId = $item['stock_entry_item_id'] ?? null;
                        $itemQty = floatval($item['quantity'] ?? 0);

                        DebitNoteItem::create([
                            'debit_note_id' => $debitNote->id,
                            'purchase_invoice_item_id' => $item['purchase_invoice_item_id'] ?? null,
                            'stock_entry_item_id' => $stkEntryItemId,
                            'raw_material_id' => $item['raw_material_id'],
                            'hsn_code' => !empty($item['hsn_code']) ? trim((string) $item['hsn_code']) : null,
                            'quantity' => $itemQty,
                            'uom_id' => $item['uom_id'],
                            'rate' => $item['rate'],
                            'amount' => $item['amount'],
                        ]);

                        // Deduct stock immediately when Debit Note is issued/active (any status except Cancelled)
                        if ($newStatus !== 'Cancelled' && !empty($stkEntryItemId) && $itemQty > 0) {
                            StockEntryItem::where('id', $stkEntryItemId)->increment('qty_out', $itemQty);
                        }
                    }
                }

                if ($request->has('charges') && isset($request->charges['charge_id'])) {
                    $chargeIds = $request->charges['charge_id'];
                    $chargeNames = $request->charges['name'];
                    $chargeAmounts = $request->charges['amount'];
                    $taxTypes = $request->charges['tax_type'] ?? [];

                    foreach ($chargeIds as $index => $chargeId) {
                        DebitNoteCharge::create([
                            'debit_note_id' => $debitNote->id,
                            'charge_id' => $chargeId,
                            'charge_name' => $chargeNames[$index],
                            'charge_amount' => $chargeAmounts[$index],
                            'tax_type' => $taxTypes[$index] ?? 'Post-GST',
                        ]);
                    }
                }

                DB::commit();
                return redirect('debit_notes')->with('success', $message);
            } catch (\Exception $e) {
                DB::rollBack();
                return back()->withInput()->withErrors(['error' => 'Failed to save: ' . $e->getMessage()]);
            }
        }

        $purchaseInvoices = PurchaseInvoice::with(['supplier', 'items'])
            ->whereHas('grnEntries.grnEntryItems', function ($q) {
                $q->where('qty_rejected', '>', 0);
            })
            ->orderBy('id', 'desc')->get();

        $purchaseInvoices = $purchaseInvoices->filter(function ($invoice) use ($id) {
            foreach ($invoice->items as $item) {
                $rejectedQty = \App\Models\GrnEntryItem::where('purchase_invoice_item_id', $item->id)->sum('qty_rejected');
                
                $alreadyDebitedQuery = \App\Models\DebitNoteItem::where('purchase_invoice_item_id', $item->id);
                if ($id) {
                    $alreadyDebitedQuery->where('debit_note_id', '!=', $id);
                }
                $alreadyDebited = $alreadyDebitedQuery->sum('quantity');

                if ($rejectedQty > $alreadyDebited) {
                    return true;
                }
            }
            return false;
        })->values();

        $stockEntries = \App\Models\StockEntry::with(['grnEntry.supplier', 'stockEntryItems'])
            ->where(function ($q) {
                $q->whereNull('entry_type')
                  ->orWhere('entry_type', '!=', 'Finished Goods');
            })
            ->whereHas('stockEntryItems', function ($q) {
                $q->whereNotNull('raw_material_id');
            })
            ->orderBy('id', 'desc')->get();

        $nextDebitNoteNo = '';
        if (!$id) {
            $setting = Setting::first();
            $prefix = ($setting && $setting->debit_note_prefix) ? $setting->debit_note_prefix : 'DN-';
            $lastDebitNote = DebitNote::where('debit_note_no', 'like', $prefix . '%')->orderBy('id', 'desc')->first();
            if ($lastDebitNote) {
                $lastNumber = intval(substr($lastDebitNote->debit_note_no, strlen($prefix)));
                $nextDebitNoteNo = $prefix . ($lastNumber + 1);
            } else {
                $nextDebitNoteNo = $prefix . '5';
            }
        }

        $suppliers = Supplier::where('status', 'Active')->orderBy('id', 'desc')->get();

        return view('debit_notes.add', compact('debitNote', 'purchaseInvoices', 'nextDebitNoteNo', 'stockEntries', 'charges', 'suppliers'));
    }
    
    public function getStockEntries()
    {
        $stockEntries = \App\Models\StockEntry::with(['grnEntry.supplier'])
            ->where(function ($q) {
                $q->whereNull('entry_type')
                  ->orWhere('entry_type', '!=', 'Finished Goods');
            })
            ->whereHas('stockEntryItems', function ($q) {
                $q->whereNotNull('raw_material_id');
            })
            ->orderBy('id', 'desc')->get();

        $data = $stockEntries->map(function ($entry) {
            $supplierName = $entry->grnEntry?->supplier?->name ?? '';
            $supplierCode = $entry->grnEntry?->supplier?->code ?? '';
            $supplierText = $supplierName ? " ($supplierName" . ($supplierCode ? " - $supplierCode" : "") . ")" : "";
            $entryNo = $entry->stock_entry_no ?: ('STK-' . $entry->id);
            return [
                'id' => $entry->id,
                'text' => $entryNo . $supplierText
            ];
        });

        return response()->json([
            'success' => true,
            'entries' => $data
        ]);
    }


	public function getPurchaseInvoices()
    {
        $purchaseInvoices = PurchaseInvoice::with(['supplier', 'items'])
            ->whereHas('grnEntries.grnEntryItems', function ($q) {
                $q->where('qty_rejected', '>', 0);
            })
            ->orderBy('id', 'desc')->get();

        $purchaseInvoices = $purchaseInvoices->filter(function ($invoice) {
            foreach ($invoice->items as $item) {
                $rejectedQty = \App\Models\GrnEntryItem::where('purchase_invoice_item_id', $item->id)->sum('qty_rejected');
                $alreadyDebited = \App\Models\DebitNoteItem::where('purchase_invoice_item_id', $item->id)
                    ->whereHas('debitNote', function ($q) {
                        $q->where('status', '!=', 'Cancelled');
                    })->sum('quantity');
                if ($rejectedQty > $alreadyDebited) {
                    return true;
                }
            }
            return false;
        })->values();
        $data = $purchaseInvoices->map(function ($invoice) {
            $supplierName = $invoice->supplier->name ?? '';
            $supplierCode = $invoice->supplier->code ?? '';
            $supplierText = $supplierName ? " ($supplierName" . ($supplierCode ? " - $supplierCode" : "") . ")" : "";
            return [
                'id' => $invoice->id,
                'text' => $invoice->invoice_no . $supplierText
            ];
        });

        return response()->json([
            'success' => true,
            'invoices' => $data
        ]);
    }

    public function getStockEntryDetails($id)
    {
        $stockEntry = \App\Models\StockEntry::with([
            'grnEntry.supplier',
            'grnEntry.purchaseInvoice',
            'stockEntryItems.rawMaterial.storeCategory',
            'stockEntryItems.uom'
        ])->findOrFail($id);

        $supplier = $stockEntry->grnEntry?->supplier ?? null;
        $purchaseInvoice = $stockEntry->grnEntry?->purchaseInvoice ?? null;

        $priorShortages = \App\Services\FabricStockAdjustmentService::getPriorShortagesByStockItemIds(
            $stockEntry->stockEntryItems->pluck('id')->all()
        );

        $items = collect($stockEntry->stockEntryItems)->map(function ($item) use ($priorShortages) {
            $shortage = (float) ($priorShortages[$item->id] ?? 0.0);
            $availableQty = max(0, round(floatval($item->qty_in - $item->qty_out - $shortage), 2));
            $rate = floatval($item->price ?? 0);
            $categoryName = $item->rawMaterial?->storeCategory?->store_category_name ?? '-';
            $artNo = $item->art_no ?? '-';

            return [
                'id' => $item->id,
                'stock_entry_item_id' => $item->id,
                'raw_material_id' => $item->raw_material_id,
                'raw_material_name' => $item->rawMaterial ? $item->rawMaterial->name : '-',
                'category_name' => $categoryName,
                'art_no' => $artNo,
                'hsn_code' => '',
                'supplier_design_name' => $item->finished_item_code ?? '-',
                'uom_id' => $item->uom_id,
                'uom_code' => $item->uom ? $item->uom->uom_code : '-',
                'quantity' => $availableQty,
                'max_quantity' => $availableQty,
                'rate' => $rate,
                'amount' => round($availableQty * $rate, 2),
            ];
        })->filter(function ($item) {
            return $item['max_quantity'] > 0 && !empty($item['raw_material_id']);
        })->values();

        return response()->json([
            'success' => true,
            'supplier_id' => $supplier ? $supplier->id : ($purchaseInvoice ? $purchaseInvoice->supplier_id : ''),
            'supplier_name' => $supplier ? ($supplier->name . ($supplier->code ? ' - ' . $supplier->code : '')) : ($purchaseInvoice && $purchaseInvoice->supplier ? $purchaseInvoice->supplier->name . ($purchaseInvoice->supplier->code ? ' - ' . $purchaseInvoice->supplier->code : '') : '-'),
            'items' => $items,
            'other_state' => $purchaseInvoice ? ($purchaseInvoice->other_state ? 'Y' : 'N') : 'N',
            'igst_percent' => $purchaseInvoice->igst_percent ?? 0,
            'cgst_percent' => $purchaseInvoice->cgst_percent ?? 0,
            'sgst_percent' => $purchaseInvoice->sgst_percent ?? 0,
            'discount_percent' => $purchaseInvoice->discount_percent ?? 0,
        ]);
    }

    public function searchStockItems(Request $request)
    {
        $term = trim($request->get('term', $request->get('q', '')));
        $includeOpenStock = filter_var($request->get('include_open_stock', false), FILTER_VALIDATE_BOOLEAN);

        $query = \App\Models\StockEntryItem::with([
            'rawMaterial.storeCategory',
            'rawMaterial.uom',
            'item',
            'uom',
            'stockEntry.grnEntry.supplier',
            'stockEntry.grnEntry.purchaseInvoice'
        ])
        ->where(function ($q) {
            $q->whereNotNull('raw_material_id')
              ->orWhereNotNull('item_id');
        })
        ->whereHas('stockEntry', function ($q) {
            $q->whereNull('deleted_at');
        });

        if ($request->has('supplier_id') && !empty($request->supplier_id)) {
            $supplierId = $request->supplier_id;
            $query->where(function ($sq) use ($supplierId, $includeOpenStock) {
                $sq->whereHas('stockEntry.grnEntry', function ($q) use ($supplierId) {
                    $q->where('supplier_id', $supplierId)
                      ->orWhereHas('purchaseInvoice', function ($pi) use ($supplierId) {
                          $pi->where('supplier_id', $supplierId);
                      });
                });

                if ($includeOpenStock) {
                    $sq->orWhereHas('stockEntry', function ($q) {
                        $q->whereNull('grn_entry_id');
                    });
                }
            });
        }

        if (!empty($term)) {
            $query->where(function ($q) use ($term) {
                $q->where('art_no', 'like', "%{$term}%")
                  ->orWhere('finished_item_code', 'like', "%{$term}%")
                  ->orWhere('sku', 'like', "%{$term}%")
                  ->orWhere('barcode', 'like', "%{$term}%")
                  ->orWhereHas('rawMaterial', function ($rm) use ($term) {
                    $rm->where('name', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%");
                  })
                  ->orWhereHas('item', function ($it) use ($term) {
                    $it->where('name', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%")->orWhere('design_art_no', 'like', "%{$term}%");
                  })
                  ->orWhereHas('stockEntry', function ($stk) use ($term) {
                      $stk->where('stock_entry_no', 'like', "%{$term}%");
                  });
            });
        }

        $items = $query->orderBy('id', 'desc')->limit(30)->get();
        $priorShortages = \App\Services\FabricStockAdjustmentService::getPriorShortagesByStockItemIds($items->pluck('id')->all());

        $results = [];
        foreach ($items as $item) {
            $shortage = (float) ($priorShortages[$item->id] ?? 0.0);
            $currentStock = floatval($item->qty_in - $item->qty_out - $shortage);
            $availableQty = max(0, round($currentStock, 2));

            if ($availableQty <= 0) {
                continue;
            }

            $rawMatName = $item->rawMaterial ? $item->rawMaterial->name : ($item->item ? $item->item->name : '-');
            $artNo = $item->art_no ?: ($item->item?->design_art_no ?: '-');
            $finishedGoodsName = $item->finished_item_code ?: ($item->item?->name ?: '-');
            $uomCode = $item->uom ? $item->uom->uom_code : ($item->rawMaterial?->uom?->uom_code ?? '-');
            $uomId = $item->uom_id ?: ($item->rawMaterial?->uom_id ?: ($item->item?->uom_id ?? null));
            $rate = floatval($item->price ?? 0);
            $stockEntryNo = $item->stockEntry?->stock_entry_no ?: ('STK-' . $item->stock_entry_id);
            $isOpeningStock = empty($item->stockEntry?->grn_entry_id);
            $stockDate = $item->stockEntry?->stock_date ? $item->stockEntry->stock_date->format('d-m-Y') : '';

            $supplier = $item->stockEntry?->grnEntry?->supplier ?? null;
            $purchaseInvoice = $item->stockEntry?->grnEntry?->purchaseInvoice ?? null;
            $supplierId = $supplier ? $supplier->id : ($purchaseInvoice ? $purchaseInvoice->supplier_id : '');
            $supplierName = $supplier ? ($supplier->name . ($supplier->code ? ' - ' . $supplier->code : '')) : ($purchaseInvoice && $purchaseInvoice->supplier ? $purchaseInvoice->supplier->name . ($purchaseInvoice->supplier->code ? ' - ' . $purchaseInvoice->supplier->code : '') : '');

            $label = $rawMatName;
            if ($artNo && $artNo !== '-') {
                $label .= ' (Art No: ' . $artNo . ')';
            }
            if ($finishedGoodsName && $finishedGoodsName !== '-' && $finishedGoodsName !== $rawMatName) {
                $label .= ' - ' . $finishedGoodsName;
            }
            if ($item->sku) {
                $label .= ' | SKU: ' . $item->sku;
            }
            $label .= ' | Stock: ' . number_format($availableQty, 2) . ' ' . $uomCode;

            $results[] = [
                'id' => $item->id,
                'stock_entry_item_id' => $item->id,
                'stock_entry_id' => $item->stock_entry_id,
                'stock_entry_no' => $stockEntryNo,
                'raw_material_id' => $item->raw_material_id,
                'raw_material_name' => $rawMatName,
                'art_no' => $artNo,
                'hsn_code' => '',
                'supplier_design_name' => $finishedGoodsName,
                'sku' => $item->sku,
                'uom_id' => $uomId,
                'uom_code' => $uomCode,
                'quantity' => $availableQty,
                'max_quantity' => $availableQty,
                'balance' => $availableQty,
                'rate' => $rate,
                'price' => $rate,
                'amount' => round($availableQty * $rate, 2),
                'supplier_id' => $supplierId,
                'supplier_name' => $supplierName,
                'is_opening_stock' => $isOpeningStock,
                'stock_date' => $stockDate,
                'label' => $label,
                'value' => $rawMatName . ($artNo != '-' ? ' (' . $artNo . ')' : '')
            ];
        }

        return response()->json($results);
    }

    public function view($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view_details debit-notes')) {
            return unauthorizedRedirect();
        }
        $debitNote = DebitNote::with(['supplier', 'purchaseInvoice', 'stockEntry', 'items.rawMaterial', 'items.uom', 'charges'])->findOrFail($id);
        return view('debit_notes.view_details', compact('debitNote'));
    }

    public function destroy($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('delete debit-note')) {
            return unauthorizedRedirect();
        }
        $debitNote = DebitNote::with('items')->findOrFail($id);
        if ($debitNote->status !== 'Cancelled') {
            $this->adjustStockOut($debitNote->items, false);
        }
        $debitNote->delete();
        return redirect('debit_notes')->with('success', 'Debit Note deleted successfully');
    }

    public function getInvoiceDetails($id)
    {
        $invoice = PurchaseInvoice::with(['supplier', 'items.rawMaterial.storeCategory', 'items.uom', 'items.purchaseOrderItem'])->findOrFail($id);

        $items = collect($invoice->items)->map(function ($item) {
            $rejectedQty = \App\Models\GrnEntryItem::where('purchase_invoice_item_id', $item->id)->sum('qty_rejected');
            $alreadyDebited = \App\Models\DebitNoteItem::where('purchase_invoice_item_id', $item->id)
                ->whereHas('debitNote', function ($q) {
                    $q->where('status', '!=', 'Cancelled');
                })->sum('quantity');
            $availableQty = $rejectedQty - $alreadyDebited;
            
            $grnItem = \App\Models\GrnEntryItem::where('purchase_invoice_item_id', $item->id)->first();
            $categoryName = $item->rawMaterial->storeCategory->store_category_name ?? '-';
            $artNo = $grnItem->art_no ?? '-';
            $poItem = $item->purchaseOrderItem ?? ($invoice->purchase_order_id ? \App\Models\PurchaseOrderItem::where('purchase_order_id', $invoice->purchase_order_id)->where('raw_material_id', $item->raw_material_id)->first() : null);
            $supplierDesignName = $poItem->supplier_design_name ?? '-';

            return [
                'id' => $item->id,
                'raw_material_id' => $item->raw_material_id,
                'raw_material_name' => $item->rawMaterial ? $item->rawMaterial->name : '-',
                'category_name' => $categoryName,
                'art_no' => $artNo,
                'supplier_design_name' => $supplierDesignName,
                'uom_id' => $item->uom_id,
                'uom_code' => $item->uom ? $item->uom->uom_code : '-',
                'hsn_code' => $item->hsn_code,
                'quantity' => $availableQty,
                'max_quantity' => $availableQty,
                'rate' => $item->rate,
                'amount' => round($availableQty * $item->rate, 2),
            ];
        })->filter(function ($item) {
            return $item['quantity'] > 0;
        })->values();

        return response()->json([
            'success' => true,
            'supplier_id' => $invoice->supplier_id,
            'supplier_name' => $invoice->supplier ? $invoice->supplier->name . ($invoice->supplier->code ? ' - ' . $invoice->supplier->code : '') : '-',
            'supplier_state_id' => $invoice->supplier?->state_id,
            'supplier_igst' => $invoice->supplier?->igst_percent,
            'supplier_cgst' => $invoice->supplier?->cgst_percent,
            'supplier_sgst' => $invoice->supplier?->sgst_percent,
            'invoice_date' => $invoice->invoice_date->format('Y-m-d'),
            'items' => $items,
            'other_state' => $invoice->other_state ? 'Y' : 'N',
            'igst_percent' => $invoice->igst_percent,
            'cgst_percent' => $invoice->cgst_percent,
            'sgst_percent' => $invoice->sgst_percent,
            'discount_percent' => $invoice->discount_percent ?? 0,
        ]);
    }
    public function getSupplierInvoices($supplierId)
    {
        $invoices = PurchaseInvoice::with('items')->where('supplier_id', $supplierId)
            ->whereHas('grnEntries.grnEntryItems', function ($q) {
                $q->where('qty_rejected', '>', 0);
            })
            ->orderBy('id', 'desc')->get();

        $invoices = $invoices->filter(function ($invoice) {
            foreach ($invoice->items as $item) {
                $rejectedQty = \App\Models\GrnEntryItem::where('purchase_invoice_item_id', $item->id)->sum('qty_rejected');
                $alreadyDebited = \App\Models\DebitNoteItem::where('purchase_invoice_item_id', $item->id)
                    ->whereHas('debitNote', function ($q) {
                        $q->where('status', '!=', 'Cancelled');
                    })->sum('quantity');
                if ($rejectedQty > $alreadyDebited) {
                    return true;
                }
            }
            return false;
        })->values();
        return response()->json([
            'success' => true,
            'invoices' => $invoices
        ]);
    }
    public function updateStatus(Request $request, $id)
    {
        $debitNote = DebitNote::with('items')->findOrFail($id);
        $oldData = $debitNote->toArray();
        $oldStatus = $debitNote->status;
        $newStatus = $request->status;

        // Stock is deducted on issue (any status except Cancelled); Approval does not deduct again.
        $wasDeducted = $oldStatus !== 'Cancelled';
        $shouldDeduct = $newStatus !== 'Cancelled';

        if (!$wasDeducted && $shouldDeduct) {
            $itemIds = $debitNote->items->pluck('stock_entry_item_id')->filter()->all();
            $priorShortages = \App\Services\FabricStockAdjustmentService::getPriorShortagesByStockItemIds($itemIds);
            foreach ($debitNote->items as $itm) {
                if (!empty($itm->stock_entry_item_id) && $itm->quantity > 0) {
                    $stk = StockEntryItem::find($itm->stock_entry_item_id);
                    if ($stk) {
                        $avail = max(0, round((float) $stk->qty_in - (float) $stk->qty_out - ($priorShortages[$stk->id] ?? 0.0), 2));
                        if ((float) $itm->quantity > $avail) {
                            return response()->json([
                                'success' => false,
                                'message' => "Cannot reactivate Debit Note: quantity ({$itm->quantity}) exceeds available stock ({$avail}).",
                            ], 422);
                        }
                    }
                }
            }
            $this->adjustStockOut($debitNote->items, true);
        } elseif ($wasDeducted && !$shouldDeduct) {
            $this->adjustStockOut($debitNote->items, false);
        }

        $debitNote->status = $newStatus;
        $debitNote->save();
        $newData = $debitNote->toArray();
        addLog('update_status', 'Debit Note Status', 'debit_notes', $id, $oldData, $newData);
        return response()->json([
            'success' => true,
            'status' => $debitNote->status
        ]);
    }
    public function print($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view debit-notes')) {
            return unauthorizedRedirect();
        }

        $debitNote = DebitNote::with(['supplier', 'purchaseInvoice', 'stockEntry', 'items.rawMaterial', 'items.uom', 'charges'])->findOrFail($id);
        $setting = Setting::first();

        $totalInWords = numberToWords($debitNote->grand_total);

        $is_print = true;
        return view('debit_notes.debit_note_pdf', compact('debitNote', 'setting', 'totalInWords', 'is_print'));
    }
    public function download($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view debit-notes')) {
            return unauthorizedRedirect();
        }

        $debitNote = DebitNote::with(['supplier', 'purchaseInvoice', 'stockEntry', 'items.rawMaterial', 'items.uom', 'charges'])->findOrFail($id);
        $setting = Setting::first();

        $totalInWords = numberToWords($debitNote->grand_total);

        $data = [
            'debitNote' => $debitNote,
            'setting' => $setting,
            'totalInWords' => $totalInWords
        ];

        $pdf = Pdf::loadView('debit_notes.debit_note_pdf', $data);
        $pdf->setPaper('A4', 'portrait');

        return $pdf->stream('DebitNote_' . $debitNote->debit_note_no . '.pdf');
    }

    /**
     * Adjust StockEntryItem qty_out for Debit Note items (increment on issue, decrement on revert/cancel).
     */
    private function adjustStockOut(iterable $items, bool $deduct): void
    {
        foreach ($items as $itm) {
            $qty = (float) ($itm->quantity ?? 0);
            if (!empty($itm->stock_entry_item_id) && $qty > 0) {
                $stockItem = StockEntryItem::find($itm->stock_entry_item_id);
                if (!$stockItem) {
                    continue;
                }
                if ($deduct) {
                    $stockItem->qty_out = (float) ($stockItem->qty_out ?? 0) + $qty;
                } else {
                    $revert = min((float) ($stockItem->qty_out ?? 0), $qty);
                    $stockItem->qty_out = (float) ($stockItem->qty_out ?? 0) - $revert;
                }
                $stockItem->save();
            }
        }
    }
}
