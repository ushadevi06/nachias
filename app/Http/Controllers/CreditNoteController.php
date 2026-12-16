<?php

namespace App\Http\Controllers;

use App\Models\CreditNote;
use App\Models\CreditNoteItem;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\Customer;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Barryvdh\DomPDF\Facade\Pdf;

class CreditNoteController extends Controller
{
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $query = CreditNote::with(['customer', 'salesInvoice'])->withSum('items', 'quantity')->orderBy('id', 'desc');

            if (!empty($request->customer_id)) {
                $query->where('customer_id', $request->customer_id);
            }

            if (!empty($request->status)) {
                $query->where('status', $request->status);
            }

            if (!empty($request->note_date_range)) {
                $dates = explode(' to ', $request->note_date_range);
                if (count($dates) == 2) {
                    $startDate = Carbon::createFromFormat('d-m-Y', trim($dates[0]))->startOfDay();
                    $endDate = Carbon::createFromFormat('d-m-Y', trim($dates[1]))->endOfDay();
                    $query->whereBetween('note_date', [$startDate, $endDate]);
                } elseif (count($dates) == 1) {
                    $startDate = Carbon::createFromFormat('d-m-Y', trim($dates[0]))->startOfDay();
                    $query->whereDate('note_date', $startDate);
                }
            }

            $totalRecords = $query->count();



            if ($request->has('search') && !empty($request->search['value'])) {
                $search = $request->search['value'];
                $numericSearch = str_replace([',', '₹', 'Rs.', ' '], '', $search);

                $matchingInvoiceIds = \App\Models\SalesInvoice::where(function($siq) use ($search) {
                    $siq->where('inv_no', 'like', "%{$search}%");

                    if (preg_match('/^CD\/(\d+)/i', $search, $sm)) {
                        $sNum = (int)$sm[1];
                        if ($sNum > \App\Models\SalesInvoice::CDW_CD_OFFSET) {
                            $dbNum = ($sNum >= 316) ? ($sNum - \App\Models\SalesInvoice::CDW_CD_OFFSET + 1) : ($sNum - \App\Models\SalesInvoice::CDW_CD_OFFSET);
                            $siq->orWhere('inv_no', 'like', "%CDW/{$dbNum}%");
                        }
                    } elseif (is_numeric(trim($search))) {
                        $numVal = (int)trim($search);
                        if ($numVal > \App\Models\SalesInvoice::CDW_CD_OFFSET) {
                            $cdwNum = ($numVal >= 316) ? ($numVal - \App\Models\SalesInvoice::CDW_CD_OFFSET + 1) : ($numVal - \App\Models\SalesInvoice::CDW_CD_OFFSET);
                            $siq->orWhere('inv_no', 'like', "%CDW/{$cdwNum}/%");
                        }
                    } elseif (stripos($search, 'CD') !== false && stripos($search, 'CDW') === false) {
                        $siq->orWhere('inv_no', 'like', "%CDW/%");
                    }
                })->pluck('id')->toArray();

                $query->where(function ($q) use ($search, $numericSearch, $matchingInvoiceIds) {
                    $q->where('note_no', 'like', "%{$search}%")
                      ->orWhere('reference_no', 'like', "%{$search}%")
                      ->orWhereRaw("DATE_FORMAT(note_date, '%d-%m-%Y') LIKE ?", ["%{$search}%"])
                      ->orWhere('sub_total', 'like', "%{$numericSearch}%")
                      ->orWhere('discount', 'like', "%{$numericSearch}%")
                      ->orWhere('grand_total', 'like', "%{$numericSearch}%")
                      ->orWhereRaw("(sub_total - COALESCE(discount, 0)) LIKE ?", ["%{$numericSearch}%"])
                      ->orWhere('status', 'like', "%{$search}%")
                      ->orWhereHas('customer', function($q2) use ($search) {
                          $q2->where('name', 'like', "%{$search}%")
                             ->orWhere('code', 'like', "%{$search}%");
                      });

                    if (!empty($matchingInvoiceIds)) {
                        $q->orWhereIn('sales_invoice_id', $matchingInvoiceIds)
                          ->orWhere(function ($q4) use ($matchingInvoiceIds) {
                            foreach ($matchingInvoiceIds as $invId) {
                                $q4->orWhereJsonContains('sales_invoice_ids', (string)$invId)
                                   ->orWhereJsonContains('sales_invoice_ids', (int)$invId);
                            }
                        });
                    }
                });
            }

            $filteredRecords = $query->count();

            $totals = (clone $query)->reorder()->toBase()->select(DB::raw(
                'COALESCE(SUM(sub_total), 0) as total_sub_total, ' .
                'COALESCE(SUM(discount), 0) as total_discount, ' .
                'COALESCE(SUM(grand_total), 0) as total_grand_total, ' .
                'COALESCE(SUM(GREATEST(0, COALESCE(sub_total, 0) - COALESCE(discount, 0))), 0) as total_taxable'
            ))->first();

            $overallSubTotal = (float) ($totals->total_sub_total ?? 0);
            $overallDiscount = (float) ($totals->total_discount ?? 0);
            $overallGrandTotal = (float) ($totals->total_grand_total ?? 0);
            $overallTaxable = (float) ($totals->total_taxable ?? 0);

            $filteredIds = (clone $query)->reorder()->toBase()->select('id')->pluck('id');
            $overallTotalQty = $filteredIds->isNotEmpty()
                ? (float) CreditNoteItem::whereIn('credit_note_id', $filteredIds)->sum('quantity')
                : 0.0;

            if ($request->has('start') && $request->has('length') && $request->length != '-1') {
                $query->skip($request->start)->take($request->length);
            }

            $creditNotes = $query->get();
            $data = [];
            $count = $request->has('start') ? intval($request->start) + 1 : 1;

            foreach ($creditNotes as $note) {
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
                if(auth()->id() == 1 || auth()->user()->can('view_details credit-notes')) {
                    $action .= '<a href="' . url('credit_notes/view/' . $note->id) . '" class="btn btn-view" title="View Details"><i class="icon-base ri ri-eye-line"></i></a>';
                }
                if(auth()->id() == 1 || auth()->user()->can('edit credit-notes')) {
                    $action .= '<a href="' . url('credit_notes/add/' . $note->id) . '" class="btn btn-edit" title="Edit"><i class="icon-base ri ri-edit-box-line"></i></a>';
                }
                // if(auth()->id() == 1 || auth()->user()->can('delete credit-notes')) {
                //     $action .= '<a href="javascript:;" class="btn btn-delete delete-btn" title="Delete" onclick="delete_data(\'' . url('credit_notes/delete/' . $note->id) . '\')"><i class="icon-base ri ri-delete-bin-line"></i></a>';
                // }
                
                $multiSalesInvoices = !empty($note->sales_invoice_ids) && count($note->sales_invoice_ids) > 1;
                $eInvoiceBtn = '';

                if ($note->einvoice_status == 'generated') {
                    $ackDateTime = $note->ack_date ? \Carbon\Carbon::parse($note->ack_date) : null;
                    $isExpired = $ackDateTime ? $ackDateTime->diffInHours(now()) >= 24 : false;
                    if ($isExpired) {
                        $eInvoiceBtn = '<button type="button" class="btn btn-secondary einvoice-expired-btn" data-id="' . $note->id . '" title="E-Invoice Cancellation Window Expired" style="padding: 0.25rem 0.5rem; font-size: 0.875rem; border-radius: 4px; margin-left: 5px;"><i class="ri ri-close-circle-line"></i></button>';
                    } else {
                        $eInvoiceBtn = '<button type="button" class="btn btn-danger einvoice-cancel-btn" data-id="' . $note->id . '" title="Cancel E-Invoice" style="padding: 0.25rem 0.5rem; font-size: 0.875rem; border-radius: 4px; margin-left: 5px;"><i class="ri ri-close-circle-line"></i></button>';
                    }
                } else {
                    if ($multiSalesInvoices) {
                        $eInvoiceBtn = '<button type="button" class="btn btn-info text-white" disabled  title="E-Invoice generation is allowed only for Credit Notes linked to a single Sales Invoice." style="padding: 0.25rem 0.5rem; font-size: 0.875rem; border-radius: 4px; margin-left: 5px;"><i class="ri ri-receipt-line"></i></button>';
                    } else {
                        $eInvoiceBtn = '<button type="button" class="btn btn-info text-white einvoice-generate-btn" data-id="' . $note->id . '" title="Generate E-Invoice" style="padding: 0.25rem 0.5rem; font-size: 0.875rem; border-radius: 4px; margin-left: 5px;"><i class="ri ri-receipt-line"></i></button>';
                    }
                }

                $action .= $eInvoiceBtn;
                $action .= '</div>';

                $invoiceNos = '-';
                if (!empty($note->sales_invoice_ids) && is_array($note->sales_invoice_ids)) {
                    $invoiceNos = SalesInvoice::whereIn('id', $note->sales_invoice_ids)->pluck('inv_no')->implode(', ');
                } elseif ($note->salesInvoice) {
                    $invoiceNos = $note->salesInvoice->inv_no;
                }

                $totalQty = $note->items_sum_quantity ?? 0;
                $subTotal = $note->sub_total ?? 0;
                $discount = $note->discount ?? 0;
                $taxableValue = max(0, $subTotal - $discount);

                $noteNoHtml = '<strong>' . htmlspecialchars($note->note_no) . '</strong>';
                if (!empty($note->reference_no)) {
                    $noteNoHtml .= '<br><span class="badge bg-label-secondary" style="font-size:11px;">Ref: ' . htmlspecialchars($note->reference_no) . '</span>';
                }

                $data[] = [
                    'DT_RowIndex' => $count++,
                    'note_no' => $noteNoHtml,
                    'note_date' => $note->note_date ? $note->note_date->format('d-m-Y') : '-',
                    'sales_invoice_no' => $invoiceNos,
                    'customer_name' => $note->customer ? $note->customer->name : '-',
                    'total_qty' => number_format($totalQty, 2),
                    'sub_total' => '₹' . number_format($subTotal, 2),
                    'discount' => '₹' . number_format($discount, 2),
                    'taxable_value' => '₹' . number_format($taxableValue, 2),
                    'grand_total' => '₹' . number_format($note->grand_total, 2),
                    'status' => $status,
                    'action' => $action,
                ];
            }

            return response()->json([
                'draw' => intval($request->draw),
                'recordsTotal' => $totalRecords,
                'recordsFiltered' => $filteredRecords,
                'data' => $data,
                'overallTotalQty' => round($overallTotalQty, 2),
                'overallSubTotal' => round($overallSubTotal, 2),
                'overallDiscount' => round($overallDiscount, 2),
                'overallTaxable' => round($overallTaxable, 2),
                'overallGrandTotal' => round($overallGrandTotal, 2),
            ]);
        }

        $customers = Customer::whereHas('salesInvoices', function($q) {
            $q->whereNull('einvoice_status')->orWhere('einvoice_status', '!=', 'cancelled');
        })->orderBy('id', 'desc')->get();
        return view('credit_notes.view', compact('customers'));
    }

    public function add(Request $request, $id = null)
    {
        if ($id) {
            if (auth()->id() != 1 && !auth()->user()->can('edit credit-notes')) {
                return unauthorizedRedirect();
            }
        } else {
            if (auth()->id() != 1 && !auth()->user()->can('create credit-notes')) {
                return unauthorizedRedirect();
            }
        }
        
        $creditNote = null;
        if ($id) {
            $creditNote = CreditNote::with([
                'items.item',
                'items.uom',
                'items.brandCategory',
                'items.color',
                'items.stockEntryItem.brand',
                'items.stockEntryItem.style',
                'items.stockEntryItem.item',
                'items.stockEntryItem.color',
                'items.stockEntryItem.uom',
                'items.salesInvoiceItem.salesInvoice',
                'items.salesInvoiceItem.stockEntryItem',
                'items.salesInvoiceItem.item',
                'items.salesInvoiceItem.color',
                'items.salesInvoiceItem.uom',
                'charges',
            ])->findOrFail($id);
        }
        if ($request->isMethod('POST')) {
            if ($creditNote && ($creditNote->status === 'Approved' || $creditNote->einvoice_status === 'generated')) {
                $request->validate([
                    'show_fields' => 'nullable|array',
                ]);
                $creditNote->show_fields = $request->show_fields ?? [];
                $creditNote->save();
                return redirect('credit_notes')->with('success', 'Credit Note PDF settings updated successfully.');
            }

            $request->validate([
                'note_no' => 'required|string|max:50|unique:credit_notes,note_no,' . ($id ?? 'NULL') . ',id,deleted_at,NULL',
                'note_date' => 'required|date_format:d-m-Y',
                'reference_no' => 'nullable|string|max:100',
                'sales_invoice_ids' => 'nullable|array',
                'sales_invoice_ids.*' => 'exists:sales_invoices,id',
                'customer_id' => 'required|exists:customers,id',
                'reason' => 'required|string',
                'reason_detail' => 'nullable|string|max:1000',
                'zone_id' => 'nullable|exists:zones,id',
                'agent_id' => 'nullable|exists:sales_agents,id',
                'items' => 'required|array|min:1',
                'sub_total' => 'required|numeric',
                'discount_percent' => 'nullable|numeric|min:0|max:100',
                'discount' => 'nullable|numeric|min:0',
                'box_discount_amount' => 'nullable|numeric|min:0',
                'tax_amount' => 'required|numeric',
                'other_charges' => 'nullable|numeric|min:0',
                'round_off' => 'nullable|numeric|min:0|max:99.99',
                'round_off_type' => 'nullable|string|in:Add,Less',
                'grand_total' => 'required|numeric',
                'reference_document' => 'nullable|mimes:pdf,jpg,jpeg,png,webp,doc,docx|max:2048',
                'remarks' => 'nullable|string|min:5|max:255|regex:/^[^<>]*$/',
                'show_fields' => 'nullable|array',
            ], [
                '*.required' => 'This field is required.',
                '*.exists' => 'Selected value is invalid.',
                '*.unique' => 'This field already exists.',
                '*.date' => 'Please enter a valid date.',
                '*.numeric' => 'This field must be a number.',
                'round_off.min' => 'Round off cannot be negative. Please enter 0 or a positive value.',
                'round_off.max' => 'Round off amount cannot exceed 99.99.',
                '*.min' => 'This field must be at least :min characters.',
                '*.max' => 'This field should not be more than :max characters.',
            ]);

            $hasSelected = false;
            foreach ($request->items as $item) {
                if (($item['quantity'] ?? 0) > 0) {
                    $hasSelected = true;
                    
                    if (!empty($item['sales_invoice_item_id'])) {
                        $alreadyReturned = DB::table('credit_note_items')
                            ->join('credit_notes', 'credit_notes.id', '=', 'credit_note_items.credit_note_id')
                            ->where('credit_note_items.sales_invoice_item_id', $item['sales_invoice_item_id'])
                            ->whereNull('credit_notes.deleted_at')
                            ->whereNull('credit_note_items.deleted_at')
                            ->whereIn('credit_notes.status', ['Draft', 'Approved'])
                            ->when($id, function ($q) use ($id) {
                                return $q->where('credit_notes.id', '!=', $id);
                            })
                            ->sum('credit_note_items.quantity');
                            
                        $invoiceItem = SalesInvoiceItem::find($item['sales_invoice_item_id']);
                        if ($invoiceItem) {
                            $balanceQty = max(0, $invoiceItem->quantity - $alreadyReturned);
                            if ($item['quantity'] > $balanceQty) {
                                return back()->withInput()->withErrors(['error' => 'Return quantity for item ' . ($invoiceItem->item ? $invoiceItem->item->name : '') . ' cannot exceed the remaining balance quantity of ' . $balanceQty]);
                            }
                        }
                    }
                }
            }

            if (!$hasSelected) {
                return back()->withInput()->withErrors(['error' => 'At least one item must have a quantity greater than zero.']);
            }

            DB::beginTransaction();
            try {
                $referenceDoc = $id ? $creditNote->reference_doc : null;
                if ($request->hasFile('reference_document')) {
                    $file = $request->file('reference_document');
                    $filename = 'credit_note_' . time() . '.' . $file->getClientOriginalExtension();
                    $uploadPath = public_path('uploads/credit_notes');
                    if (!file_exists($uploadPath)) {
                        mkdir($uploadPath, 0755, true);
                    }
                    $file->move($uploadPath, $filename);
                    if ($id && $creditNote->reference_doc && file_exists(public_path('uploads/credit_notes/' . $creditNote->reference_doc))) {
                        unlink(public_path('uploads/credit_notes/' . $creditNote->reference_doc));
                    }

                    $referenceDoc = $filename;
                }
                $noteDate = null;
                if ($request->note_date) {
                    try {
                        $noteDate = \Carbon\Carbon::createFromFormat('d-m-Y', $request->note_date)->format('Y-m-d');
                    } catch (\Exception $e) {
                        $noteDate = \Carbon\Carbon::parse($request->note_date)->format('Y-m-d');
                    }
                }

                $creditNoteData = [
                    'note_no' => $request->note_no,
                    'note_date' => $noteDate ?? \Carbon\Carbon::now()->format('Y-m-d'),
                    'reference_no' => $request->reference_no,
                    'sales_invoice_ids' => $request->sales_invoice_ids ?? [],
                    'customer_id' => $request->customer_id,
                    'reason' => $request->reason,
                    'fault' => $request->fault,
                    'reason_detail' => $request->reason_detail,
                    'zone_id' => $request->zone_id,
                    'agent_id' => $request->agent_id,
                    'other_state' => $request->is_other_state == 'yes',
                    'igst_percent' => $request->igst_percent ?? 0,
                    'igst' => $request->igst_amt ?? 0,
                    'cgst_percent' => $request->cgst_percent ?? 0,
                    'cgst' => $request->cgst_amt ?? 0,
                    'sgst_percent' => $request->sgst_percent ?? 0,
                    'sgst' => $request->sgst_amt ?? 0,
                    'sub_total' => $request->sub_total,
                    'discount_percent' => $request->discount_percent ?? 0,
                    'discount' => $request->discount ?? 0,
                    'box_discount_amount' => $request->box_discount_amount ?? 0,
                    'tax_amount' => $request->tax_amount ?? 0,
                    'other_charges' => $request->other_charges ?? 0,
                    'round_off' => $request->round_off ?? 0,
                    'round_off_type' => $request->round_off_type ?? 'Add',
                    'grand_total' => $request->grand_total,
                    'remarks' => $request->remarks,
                    'reference_doc' => $referenceDoc,
                    'status' => $request->status ?? 'Draft',
                    'show_fields' => $request->show_fields ?? [],
                ];
                if ($id) {
                    $oldData = $creditNote->toArray();
                    $creditNote->update($creditNoteData);
                    CreditNoteItem::where('credit_note_id', $id)->delete();
                    \App\Models\CreditNoteCharge::where('credit_note_id', $id)->delete();
                    addLog('update', 'Credit Note', 'credit_notes', $id, $oldData, $creditNote->fresh()->toArray());
                    $msg = 'Credit Note updated successfully';
                }
                else {
                    $creditNoteData['created_by'] = auth()->id();
                    $creditNote = CreditNote::create($creditNoteData);
                    addLog('create', 'Credit Note', 'credit_notes', $creditNote->id, null, $creditNote->toArray());
                    $msg = 'Credit Note added successfully';
                }
                foreach ($request->items as $item) {
                    if (($item['quantity'] ?? 0) > 0) {
                        $uomId = $item['uom_id'] ?? null;
                        if (!empty($uomId) && !is_numeric($uomId)) {
                            $uomId = \App\Models\Uom::where('uom_code', $uomId)->orWhere('uom_name', $uomId)->value('id');
                        }
                        if (empty($uomId)) {
                            $uomId = \App\Models\Uom::where('uom_code', 'PCS')->orWhere('uom_name', 'PCS')->value('id') ?? 1;
                        }

                        CreditNoteItem::create([
                            'credit_note_id' => $creditNote->id,
                            'sales_invoice_item_id' => !empty($item['sales_invoice_item_id']) ? $item['sales_invoice_item_id'] : null,
                            'stock_entry_item_id' => !empty($item['stock_entry_item_id']) ? $item['stock_entry_item_id'] : null,
                            'item_id' => $item['item_id'] ?? null,
                            'brand_category_id' => $item['brand_category_id'] ?? null,
                            'size' => $item['size'] ?? null,
                            'art_no' => $item['art_no'] ?? null,
                            'color_id' => $item['color_id'] ?? null,
                            'sku' => $item['sku'] ?? null,
                            'sleeve_type' => $item['sleeve_type'] ?? null,
                            'quantity' => $item['quantity'],
                            'mrp' => $item['mrp'] ?? 0,
                            'uom_id' => $uomId,
                            'rate' => $item['rate'] ?? 0,
                            'amount' => $item['amount'] ?? 0,
                            'add_to_inventory' => isset($item['add_to_inventory']) ? 1 : 0,
                        ]);
                    }
                }

                if ($request->has('charges') && isset($request->charges['charge_id'])) {
                    $chargeIds = $request->charges['charge_id'];
                    $chargeNames = $request->charges['name'];
                    $chargeAmounts = $request->charges['amount'];
                    $taxTypes = $request->charges['tax_type'] ?? [];

                    foreach ($chargeIds as $idx => $chargeId) {
                        \App\Models\CreditNoteCharge::create([
                            'credit_note_id' => $creditNote->id,
                            'charge_id' => $chargeId,
                            'charge_name' => $chargeNames[$idx] ?? '',
                            'charge_amount' => $chargeAmounts[$idx] ?? 0,
                            'tax_type' => $taxTypes[$idx] ?? null,
                        ]);
                    }
                }

                $this->handleStockReversal($creditNote, $id ? $oldData['status'] : null, $creditNote->status);

                DB::commit();
                return redirect(url('credit_notes'))->with('success', $msg);
            }
            catch (\Exception $e) {
                DB::rollBack();
                return back()->withInput()->withErrors(['error' => 'Failed to save: ' . $e->getMessage()]);
            }
        }

        $customers = Customer::whereHas('salesInvoices', function($q) {
            $q->whereNull('einvoice_status')->orWhere('einvoice_status', '!=', 'cancelled');
        })->get();
        $zones = \App\Models\Zone::active()->get();
        $sales_agent = \App\Models\SalesAgent::active()->get();
        $charges = \App\Models\Charge::where('status', 'Active')->orderBy('charge_name')->get();
        
        $salesInvoices = [];
        $creditNoteCharges = collect();
        if ($creditNote) {
            $salesInvoices = SalesInvoice::where('customer_id', $creditNote->customer_id)
                ->where(function($q) {
                    $q->whereNull('einvoice_status')->orWhere('einvoice_status', '!=', 'cancelled');
                })
                ->where(function($q) {
                    $q->whereNull('invoice_status')->orWhere('invoice_status', '!=', 'Cancelled');
                })
                ->latest()->get();
            $creditNoteCharges = $creditNote->charges;
        } elseif (old('customer_id') && old('sales_invoice_ids')) {
            $salesInvoices = SalesInvoice::where('customer_id', old('customer_id'))
                ->where(function($q) {
                    $q->whereNull('einvoice_status')->orWhere('einvoice_status', '!=', 'cancelled');
                })
                ->where(function($q) {
                    $q->whereNull('invoice_status')->orWhere('invoice_status', '!=', 'Cancelled');
                })
                ->latest()->get();
        }

        $nextNoteNo = '';
        if (!$id) {
            $currentMonth = date('n');
            $currentYear = date('Y');
            if ($currentMonth >= 4) {
                $fyYear = $currentYear;
            } else {
                $fyYear = $currentYear - 1;
            }
            $fySuffix = substr($fyYear, -2);
            $prefix = 'RCN' . $fySuffix . '-';

            $lastNote = CreditNote::withTrashed()->where('note_no', 'like', $prefix . '%')->orderBy('id', 'desc')->first();

            if ($lastNote && preg_match('/' . $prefix . '(\d+)/', $lastNote->note_no, $matches)) {
                $number = intval($matches[1]) + 1;
                $nextNoteNo = $prefix . str_pad($number, 3, '0', STR_PAD_LEFT);
            }
            else {
                $nextNoteNo = $prefix . '001';
            }
        }

        return view('credit_notes.add', compact('creditNote', 'customers', 'salesInvoices', 'nextNoteNo', 'zones', 'sales_agent', 'charges', 'creditNoteCharges'));
    }

    public function getInvoiceDetails(Request $request, $ids)
    {
        $invoiceIds = explode(',', $ids);
        $currentCreditNoteId = $request->query('credit_note_id');

        $invoices = SalesInvoice::with(['customer', 'items.item', 'items.uom', 'items.color', 'items.sizeRatio', 'items.stockEntryItem'])->whereIn('id', $invoiceIds)->get();

        if ($invoices->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'No invoices found.']);
        }

        $firstInvoice = $invoices->first();
        $items = [];

        $salesInvoiceItemIds = $invoices->flatMap->items->pluck('id')->toArray();
        $stockEntryItemIds = $invoices->flatMap->items->pluck('stock_entry_item_id')->filter()->unique()->toArray();

        $returnedQuantities = DB::table('credit_note_items')
            ->join('credit_notes', 'credit_notes.id', '=', 'credit_note_items.credit_note_id')
            ->whereIn('credit_note_items.sales_invoice_item_id', $salesInvoiceItemIds)
            ->whereNull('credit_notes.deleted_at')
            ->whereNull('credit_note_items.deleted_at')
            ->whereIn('credit_notes.status', ['Draft', 'Approved'])
            ->when($currentCreditNoteId, function ($q) use ($currentCreditNoteId) {
                return $q->where('credit_notes.id', '!=', $currentCreditNoteId);
            })
            ->groupBy('credit_note_items.sales_invoice_item_id')
            ->select('credit_note_items.sales_invoice_item_id', DB::raw('SUM(credit_note_items.quantity) as total_returned'))
            ->pluck('total_returned', 'sales_invoice_item_id')
            ->toArray();

        $soItemsUom = [];
        if (!empty($stockEntryItemIds)) {
            $soItemsUom = \App\Models\SalesOrderItem::whereIn('stock_entry_item_id', $stockEntryItemIds)->whereNotNull('uom_id')->pluck('uom_id', 'stock_entry_item_id')->toArray();
        }

        foreach ($invoices as $invoice) {
            foreach ($invoice->items as $item) {
                $alreadyReturned = $returnedQuantities[$item->id] ?? 0;
                $balanceQty = max(0, $item->quantity - $alreadyReturned);
                
                $uomCode = 'PCS';
                $uomId = 1;
                if ($item->stock_entry_item_id && isset($soItemsUom[$item->stock_entry_item_id])) {
                    $uomVal = $soItemsUom[$item->stock_entry_item_id];
                    if (is_numeric($uomVal)) {
                        $uomId = (int)$uomVal;
                        $uomModel = \App\Models\Uom::find($uomId);
                        $uomCode = $uomModel ? ($uomModel->uom_code ?: $uomModel->uom_name) : 'PCS';
                    } else {
                        $uomCode = (string)$uomVal;
                        $uomId = \App\Models\Uom::where('uom_code', $uomCode)->orWhere('uom_name', $uomCode)->value('id') ?? 1;
                    }
                } elseif ($item->uom_id) {
                    if (is_numeric($item->uom_id)) {
                        $uomId = (int)$item->uom_id;
                        $uomModel = \App\Models\Uom::find($uomId);
                        $uomCode = $uomModel ? ($uomModel->uom_code ?: $uomModel->uom_name) : 'PCS';
                    } else {
                        $uomCode = (string)$item->uom_id;
                        $uomId = \App\Models\Uom::where('uom_code', $uomCode)->orWhere('uom_name', $uomCode)->value('id') ?? 1;
                    }
                } elseif ($item->stockEntryItem && $item->stockEntryItem->uom_id) {
                    $uomId = (int)$item->stockEntryItem->uom_id;
                    $uomModel = \App\Models\Uom::find($uomId);
                    $uomCode = $uomModel ? ($uomModel->uom_code ?: $uomModel->uom_name) : 'PCS';
                }

                $artNo = $item->art_no ?: ($item->stockEntryItem ? $item->stockEntryItem->art_no : '');
                if (empty($artNo) && !empty($item->sku)) {
                    $artNo = \App\Models\StockEntryItem::where('sku', $item->sku)->value('art_no') ?: '';
                }
                if (empty($artNo) && !empty($item->stock_entry_item_id)) {
                    $artNo = \App\Models\StockEntryItem::withTrashed()->where('id', $item->stock_entry_item_id)->value('art_no') ?: '';
                }
                $colorName = $item->api_color ?: null;
                if (empty($colorName) && !empty($artNo) && strpos($artNo, '-') !== false) {
                    $parts = explode('-', (string)$artNo);
                    $lastPart = trim(end($parts));
                    if ($lastPart !== '') {
                        $colorName = $lastPart;
                    }
                }
                if (empty($colorName)) {
                    $colorName = 'A';
                }

                $items[] = [
                    'id' => $item->id,
                    'invoice_id' => $invoice->id,
                    'invoice_no' => $invoice->inv_no,
                    'stock_entry_item_id' => $item->stock_entry_item_id,
                    'item_id' => $item->item_id,
                    'item_name' => ($item->stockEntryItem && $item->stockEntryItem->finished_item_code) ? $item->stockEntryItem->finished_item_code : ($item->item ? $item->item->name : '-'),
                    'item_code' => $item->item ? $item->item->code : '-',
                    'sku' => $item->sku ?: ($item->stockEntryItem ? $item->stockEntryItem->sku : ''),
                    'product_barcode' => $item->sku ?: ($item->stockEntryItem ? $item->stockEntryItem->sku : ($item->product_barcode ?: '-')),
                    'brand_category_id' => $item->brand_id,
                    'brand_category_name' => $item->brandCategory ? $item->brandCategory->name : '-',
                    'color_id' => $item->color_id,
                    'color_name' => $colorName,
                    'art_no' => $artNo ?: '-',
                    'size' => $item->size,
                    'size_name' => $item->sizeRatio ? $item->sizeRatio->size : $item->size,
                    'uom_id'              => $uomId,  
                    'uom_code'            => $uomCode,  
                    'sleeve_type' => $item->sleeve_type,
                    'invoice_qty' => $item->quantity,
                    'returned_qty' => $alreadyReturned,
                    'balance_qty' => $balanceQty,
                    'mrp' => $item->mrp,
                    'rate' => $item->rate,
                    'amount' => $item->amount,
                ];
            }
        }

        return response()->json([
            'success' => true,
            'customer_id' => $firstInvoice->customer_id,
            'customer_name' => $firstInvoice->customer ? $firstInvoice->customer->name : '-',
            'agent_id' => $firstInvoice->agent_id,
            'items' => $items,
            'other_state' => $firstInvoice->other_state ? 'yes' : 'no',
            'igst_percent' => $firstInvoice->igst_percent,
            'cgst_percent' => $firstInvoice->cgst_percent,
            'sgst_percent' => $firstInvoice->sgst_percent,
            'discount_percent' => $firstInvoice->sales_discount > 0 ? $firstInvoice->sales_discount : $firstInvoice->discount_percent,
            'box_discount_amount' => $firstInvoice->box_discount_amount ?? 0,
        ]);
    }

    public function getCustomerInvoices($customerId)
    {
        $invoices = SalesInvoice::where('customer_id', $customerId)
            ->where(function($q) {
                $q->whereNull('einvoice_status')->orWhere('einvoice_status', '!=', 'cancelled');
            })
            ->where(function($q) {
                $q->whereNull('invoice_status')->orWhere('invoice_status', '!=', 'Cancelled');
            })
            ->orderBy('id', 'desc')
            ->get(['id', 'inv_no', 'inv_date']);

        return response()->json([
            'success' => true,
            'invoices' => $invoices
        ]);
    }

    public function updateStatus(Request $request, $id)
    {
        $note = CreditNote::with('items')->findOrFail($id);
        $oldData = $note->toArray();
        $oldStatus = $note->status;
        $note->status = $request->status;
        $note->save();
        
        $this->handleStockReversal($note, $oldStatus, $note->status);
        
        addLog('update_status', 'Credit Note Status', 'credit_notes', $id, $oldData, $note->fresh()->toArray());

        return response()->json([
            'success' => true,
            'status' => $note->status
        ]);
    }

    public function view($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view_details credit-notes')) {
            return unauthorizedRedirect();
        }

        $creditNote = CreditNote::with([
            'customer.state',
            'customer.city',
            'customer.zone',
            'salesAgent',
            'zone',
            'charges',
            'items.salesInvoiceItem.item',
            'items.salesInvoiceItem.stockEntryItem',
            'items.salesInvoiceItem.brandCategory',
            'items.salesInvoiceItem.color',
            'items.salesInvoiceItem.uom',
            'items.salesInvoiceItem.sizeRatio',
            'items.stockEntryItem.brand',
            'items.stockEntryItem.style',
            'items.stockEntryItem.item',
            'items.stockEntryItem.color',
            'items.stockEntryItem.uom',
            'items.color',
            'items.uom',
            'items.item',
            'items.brandCategory',
        ])->findOrFail($id);

        $salesInvoices = [];
        if (!empty($creditNote->sales_invoice_ids) && is_array($creditNote->sales_invoice_ids)) {
            $salesInvoices = SalesInvoice::whereIn('id', $creditNote->sales_invoice_ids)->get();
        } elseif ($creditNote->sales_invoice_id) {
            $salesInvoices = SalesInvoice::where('id', $creditNote->sales_invoice_id)->get();
        }

        return view('credit_notes.view_details', compact('creditNote', 'salesInvoices'));
    }

    public function destroy($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('delete credit-notes')) {
            return unauthorizedRedirect();
        }
        $note = CreditNote::findOrFail($id);
        $oldData = $note->toArray();
        
        CreditNoteItem::where('credit_note_id', $id)->delete();
        \App\Models\CreditNoteCharge::where('credit_note_id', $id)->delete();
        
        $note->delete();
        addLog('delete', 'Credit Note', 'credit_notes', $id, $oldData, null);
        return redirect(url('credit_notes'))->with('success', 'Credit Note deleted successfully');
    }

    public function print($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view credit-notes')) {
            return unauthorizedRedirect();
        }

        $creditNote = CreditNote::with([
            'customer.state',
            'customer.city',
            'customer.zone',
            'salesAgent',
            'zone',
            'charges',
            'items.salesInvoiceItem.item',
            'items.salesInvoiceItem.color',
            'items.salesInvoiceItem.uom',
            'items.salesInvoiceItem.sizeRatio',
            'items.salesInvoiceItem.stockEntryItem',
            'items.salesInvoiceItem.brandCategory',
            'items.stockEntryItem.brand',
            'items.stockEntryItem.style',
            'items.stockEntryItem.item',
            'items.stockEntryItem.color',
            'items.stockEntryItem.uom',
            'items.color',
            'items.uom',
            'items.item',
            'items.brandCategory',
        ])->findOrFail($id);
        
        $salesInvoices = [];
        if (!empty($creditNote->sales_invoice_ids) && is_array($creditNote->sales_invoice_ids)) {
            $salesInvoices = SalesInvoice::whereIn('id', $creditNote->sales_invoice_ids)->get();
        } elseif ($creditNote->sales_invoice_id) {
            $salesInvoices = SalesInvoice::where('id', $creditNote->sales_invoice_id)->get();
        }

        $setting = Setting::with(['state', 'city'])->first();
        $totalInWords = numberToWords($creditNote->grand_total);
        $is_print = true;

        return view('credit_notes.credit_note_pdf', compact('creditNote', 'setting', 'totalInWords', 'is_print', 'salesInvoices'));
    }

    public function download($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view credit-notes')) {
            return unauthorizedRedirect();
        }

        $creditNote = CreditNote::with([
            'customer.state',
            'customer.city',
            'customer.zone',
            'salesAgent',
            'zone',
            'charges',
            'items.salesInvoiceItem.item',
            'items.salesInvoiceItem.color',
            'items.salesInvoiceItem.uom',
            'items.salesInvoiceItem.sizeRatio',
            'items.salesInvoiceItem.stockEntryItem',
            'items.salesInvoiceItem.brandCategory',
            'items.stockEntryItem.brand',
            'items.stockEntryItem.style',
            'items.stockEntryItem.item',
            'items.stockEntryItem.color',
            'items.stockEntryItem.uom',
            'items.color',
            'items.uom',
            'items.item',
            'items.brandCategory',
        ])->findOrFail($id);
        
        $salesInvoices = [];
        if (!empty($creditNote->sales_invoice_ids) && is_array($creditNote->sales_invoice_ids)) {
            $salesInvoices = SalesInvoice::whereIn('id', $creditNote->sales_invoice_ids)->get();
        } elseif ($creditNote->sales_invoice_id) {
            $salesInvoices = SalesInvoice::where('id', $creditNote->sales_invoice_id)->get();
        }

        $setting = Setting::with(['state', 'city'])->first();
        $totalInWords = numberToWords($creditNote->grand_total);

        $data = [
            'creditNote' => $creditNote,
            'setting' => $setting,
            'totalInWords' => $totalInWords,
            'salesInvoices' => $salesInvoices
        ];
        $pdf = Pdf::loadView('credit_notes.credit_note_pdf', $data);
        $pdf->setPaper('A4', 'portrait');

        return $pdf->stream('CreditNote_' . $creditNote->note_no . '.pdf');
    }

    public function generateEInvoice(Request $request, $id, \App\Services\EInvoiceService $eInvoiceService)
    {
        $creditNote = CreditNote::findOrFail($id);

        if (!empty($creditNote->sales_invoice_ids) && count($creditNote->sales_invoice_ids) > 1) {
            return response()->json([
                'success' => false,
                'message' => 'E-Invoice generation is allowed only for Credit Notes linked to a single Sales Invoice. Multiple Sales Invoices are not supported.'
            ], 400);
        }

        if ($creditNote->einvoice_status === 'generated') {
            return response()->json([
                'success' => false,
                'message' => 'E-Invoice is already generated for this Credit Note.'
            ], 400);
        }

        $result = $eInvoiceService->generateCreditNoteEInvoice($creditNote);

        if ($result['success']) {
            if (function_exists('addLog')) {
                $creditNote->refresh();
                addLog('generate_einvoice', 'Credit Note E-Invoice Generated', 'credit_notes', $creditNote->id, null, $creditNote->toArray());
            }
            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'data' => $result['data'] ?? [],
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => $result['message']
        ], 400);
    }

    public function cancelEInvoice(Request $request, $id, \App\Services\EInvoiceService $eInvoiceService)
    {
        $creditNote = CreditNote::findOrFail($id);

        if (empty($creditNote->irn)) {
            return response()->json([
                'success' => false,
                'message' => 'No active E-Invoice found for this credit note.'
            ]);
        }

        if ($creditNote->ack_date) {
            $ackDateTime = \Carbon\Carbon::parse($creditNote->ack_date);
            if ($ackDateTime->diffInHours(now()) >= 24) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cancellation time window expired. According to GST guidelines, an E-Invoice cannot be cancelled after 24 hours of generation. Please adjust it in your GSTR-1 return.'
                ]);
            }
        }

        $oldData = $creditNote->toArray();
        
        $cancelReason = $request->input('cancel_reason', '2');
        $cancelRemarks = $request->input('cancel_remarks', 'Data Entry Mistake');

        $result = $eInvoiceService->cancelCreditNoteEInvoice($creditNote, $cancelReason, $cancelRemarks);

        if ($result['success']) {
            if (function_exists('addLog')) {
                $creditNote->refresh();
                addLog('cancel_einvoice', 'Credit Note E-Invoice Cancelled', 'credit_notes', $creditNote->id, $oldData, $creditNote->toArray());
            }
            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'data' => $result['data'] ?? [],
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => $result['message']
        ], 400);
    }

    private function handleStockReversal($creditNote, $oldStatus, $newStatus)
    {
        if ($oldStatus === $newStatus) {
            return;
        }

        $isDamage = (strtoupper(trim((string)$creditNote->reason)) === 'DAMAGE');

        if ($newStatus === 'Approved' && !$creditNote->is_stock_updated) {
            foreach ($creditNote->items as $item) {
                if ($item->add_to_inventory) {
                    if ($item->sales_invoice_item_id) {
                        $salesInvoiceItem = \App\Models\SalesInvoiceItem::find($item->sales_invoice_item_id);
                        if ($salesInvoiceItem && $salesInvoiceItem->stock_entry_item_id) {
                            if ($isDamage) {
                                $origStockItem = \App\Models\StockEntryItem::find($salesInvoiceItem->stock_entry_item_id);
                                if ($origStockItem) {
                                    \App\Models\StockEntryItem::create([
                                        'stock_entry_id' => $origStockItem->stock_entry_id,
                                        'stock_type' => 'finished_goods',
                                        'item_id' => $origStockItem->item_id,
                                        'art_no' => $origStockItem->art_no,
                                        'finished_item_code' => $origStockItem->finished_item_code,
                                        'size' => $origStockItem->size,
                                        'color_id' => $origStockItem->color_id,
                                        'style_id' => $origStockItem->style_id,
                                        'brand_id' => $origStockItem->brand_id,
                                        'sleeve_type' => $origStockItem->sleeve_type,
                                        'store_location_id' => $origStockItem->store_location_id,
                                        'store_type_id' => 6, 
                                        'warehouse_id' => $origStockItem->warehouse_id,
                                        'uom_id' => $origStockItem->uom_id,
                                        'qty_in' => $item->quantity,
                                        'qty_out' => 0,
                                        'price' => $item->rate ?? $origStockItem->price,
                                        'sku' => $origStockItem->sku,
                                    ]);
                                }
                            } else {
                                $remainingToRevert = (float)$item->quantity;
                                $origStockItem = \App\Models\StockEntryItem::find($salesInvoiceItem->stock_entry_item_id);

                                $allocations = !empty($salesInvoiceItem->stock_allocations) && is_array($salesInvoiceItem->stock_allocations) ? $salesInvoiceItem->stock_allocations : [];
                                if (!empty($allocations)) {
                                    $reversedAlloc = array_reverse($allocations);
                                    foreach ($reversedAlloc as $al) {
                                        if ($remainingToRevert <= 0) break;
                                        $alId = $al['stock_entry_item_id'] ?? null;
                                        $alQty = (float)($al['qty'] ?? 0);
                                        if ($alId && $alQty > 0) {
                                            $stItem = \App\Models\StockEntryItem::find($alId);
                                            if ($stItem && $stItem->qty_out > 0) {
                                                $rev = min((float)$stItem->qty_out, min($alQty, $remainingToRevert));
                                                $stItem->decrement('qty_out', $rev);
                                                $remainingToRevert -= $rev;
                                            }
                                        }
                                    }
                                }

                                if ($remainingToRevert > 0 && $origStockItem) {
                                    $stockQuery = \App\Models\StockEntryItem::where('stock_type', 'finished_goods')->whereNull('deleted_at')->where('warehouse_id', $origStockItem->warehouse_id)->where('store_type_id', $origStockItem->store_type_id)->where('art_no', $origStockItem->art_no)->where('size', $origStockItem->size);

                                    if (!empty($origStockItem->sku)) {
                                        $stockQuery->where('sku', $origStockItem->sku);
                                    }

                                    $stockQuery->orderByRaw('CASE WHEN id = ' . (int)$origStockItem->id . ' THEN 0 ELSE 1 END');
                                    $deductedRows = $stockQuery->where('qty_out', '>', 0)->orderBy('id', 'desc')->get();

                                    foreach ($deductedRows as $stItem) {
                                        if ($remainingToRevert <= 0) break;
                                        $out = (float)$stItem->qty_out;
                                        $rev = min($out, $remainingToRevert);
                                        $stItem->decrement('qty_out', $rev);
                                        $remainingToRevert -= $rev;
                                    }
                                }

                                if ($remainingToRevert > 0 && $origStockItem) {
                                    \App\Models\StockEntryItem::create([
                                        'stock_entry_id' => $origStockItem->stock_entry_id,
                                        'stock_type' => 'finished_goods',
                                        'item_id' => $origStockItem->item_id,
                                        'art_no' => $origStockItem->art_no,
                                        'finished_item_code' => $origStockItem->finished_item_code,
                                        'size' => $origStockItem->size,
                                        'color_id' => $origStockItem->color_id,
                                        'style_id' => $origStockItem->style_id,
                                        'brand_id' => $origStockItem->brand_id,
                                        'sleeve_type' => $origStockItem->sleeve_type,
                                        'store_location_id' => $origStockItem->store_location_id,
                                        'store_type_id' => $origStockItem->store_type_id,
                                        'warehouse_id' => $origStockItem->warehouse_id,
                                        'uom_id' => $origStockItem->uom_id,
                                        'qty_in' => $remainingToRevert,
                                        'qty_out' => 0,
                                        'price' => $item->rate ?? $origStockItem->price,
                                        'sku' => $origStockItem->sku,
                                    ]);
                                }
                            }
                        }
                    } elseif ($item->stock_entry_item_id) {
                        $origStockItem = \App\Models\StockEntryItem::find($item->stock_entry_item_id);
                        if ($origStockItem) {
                            $availToDeduct = max(0, (float)$origStockItem->qty_in - (float)$origStockItem->qty_out);
                            $deductQty = min($availToDeduct, (float)$item->quantity);
                            if ($deductQty > 0) {
                                $origStockItem->increment('qty_out', $deductQty);
                            }
                            $targetStoreTypeId = $isDamage ? 6 : 3;

                            \App\Models\StockEntryItem::create([
                                'stock_entry_id' => $origStockItem->stock_entry_id,
                                'stock_type' => 'finished_goods',
                                'item_id' => $origStockItem->item_id,
                                'art_no' => $origStockItem->art_no,
                                'finished_item_code' => $origStockItem->finished_item_code,
                                'size' => $origStockItem->size,
                                'color_id' => $origStockItem->color_id,
                                'style_id' => $origStockItem->style_id,
                                'brand_id' => $origStockItem->brand_id,
                                'sleeve_type' => $origStockItem->sleeve_type,
                                'store_location_id' => $origStockItem->store_location_id,
                                'store_type_id' => $targetStoreTypeId,
                                'warehouse_id' => $origStockItem->warehouse_id,
                                'uom_id' => $origStockItem->uom_id,
                                'qty_in' => $item->quantity,
                                'qty_out' => 0,
                                'price' => $item->rate ?? $origStockItem->price,
                                'sku' => $origStockItem->sku,
                            ]);
                        }
                    }
                }
            }
            $creditNote->is_stock_updated = 1;
            $creditNote->save();
        } elseif ($oldStatus === 'Approved' && $newStatus !== 'Approved' && $creditNote->is_stock_updated) {
            foreach ($creditNote->items as $item) {
                if ($item->add_to_inventory) {
                    if ($item->sales_invoice_item_id) {
                        $salesInvoiceItem = \App\Models\SalesInvoiceItem::find($item->sales_invoice_item_id);
                        if ($salesInvoiceItem && $salesInvoiceItem->stock_entry_item_id) {
                            if (!$isDamage) {
                                \App\Models\StockEntryItem::where('id', $salesInvoiceItem->stock_entry_item_id)->increment('qty_out', $item->quantity);
                            }
                        }
                    } elseif ($item->stock_entry_item_id) {
                        $origStockItem = \App\Models\StockEntryItem::find($item->stock_entry_item_id);
                        if ($origStockItem && $origStockItem->qty_out > 0) {
                            $revertQty = min((float)$origStockItem->qty_out, (float)$item->quantity);
                            $origStockItem->decrement('qty_out', $revertQty);
                            $targetStoreTypeId = $isDamage ? 6 : 3;

                            \App\Models\StockEntryItem::where('stock_entry_id', $origStockItem->stock_entry_id)->where('store_type_id', $targetStoreTypeId)->where('art_no', $origStockItem->art_no)->where('size', $origStockItem->size)->where('qty_in', $item->quantity)->where('qty_out', 0)->latest('id')->first()?->delete();
                        }
                    }
                }
            }
            $creditNote->is_stock_updated = 0;
            $creditNote->save();
        }
    }

    public function searchDirectItems(Request $request)
    {
        $term = trim($request->term ?? '');
        if (empty($term)) {
            return response()->json([]);
        }

        $items = \App\Models\StockEntryItem::with(['color', 'uom', 'brand', 'item', 'storeType', 'stockEntry'])
            ->where('stock_type', 'finished_goods')
            ->where(function($q) use ($term) {
                $q->where('sku', 'like', "%{$term}%")
                  ->orWhere('art_no', 'like', "%{$term}%")
                  ->orWhere('finished_item_code', 'like', "%{$term}%");
            })
            ->latest('id')
            ->limit(20)
            ->get();

        $results = [];
        foreach ($items as $item) {
            $netQty = max(0, (float)($item->qty_in - $item->qty_out));

            $artNo = $item->art_no ?? '';
            $colorName = 'A';
            if (!empty($artNo) && strpos($artNo, '-') !== false) {
                $parts = explode('-', (string)$artNo);
                $lastPart = trim(end($parts));
                if ($lastPart !== '') {
                    $colorName = $lastPart;
                }
            }

            $itemPrice = \App\Http\Controllers\SalesInvoiceController::getActiveItemPrice($item->finished_item_code, $item->art_no, $item->size);

            $mrp = $itemPrice ? (float)$itemPrice->selling_price : (float)($item->price ?? 0);
            $rate = $itemPrice ? (float)$itemPrice->unit_price : (float)($item->price ?? 0);

            $results[] = [
                'id' => null,
                'stock_entry_item_id' => $item->id,
                'invoice_id' => null,
                'invoice_no' => 'Return Store',
                'item_id' => $item->item_id,
                'item_name' => $item->finished_item_code ?: ($item->item ? $item->item->name : $item->art_no),
                'item_code' => $item->finished_item_code ?: $item->art_no,
                'product_barcode' => $item->sku ?? '-',
                'brand_category_id' => $item->brand_id,
                'brand_category_name' => $item->brand ? $item->brand->brand_name : '-',
                'color_id' => $item->color_id,
                'color_name' => $colorName,
                'art_no' => $item->art_no ?? '-',
                'uom_id' => $item->uom_id ?: (\App\Models\Uom::where('uom_code', 'PCS')->orWhere('uom_name', 'PCS')->value('id') ?? 1),
                'uom_code' => $item->uom ? ($item->uom->uom_code ?: $item->uom->uom_name ?: 'PCS') : 'PCS',
                'size' => $item->size,
                'size_name' => $item->size,
                'sleeve_type' => $item->sleeve_type,
                'invoice_qty' => '-',
                'returned_qty' => '-',
                'balance_qty' => '-',
                'mrp' => $mrp,
                'rate' => $rate,
            ];
        }

        return response()->json($results);
    }
}
