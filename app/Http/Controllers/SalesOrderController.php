<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesOrderCharge;
use App\Models\StockEntryItem;
use App\Models\Season;
use App\Models\Customer;
use App\Models\StoreType;
use App\Models\SalesAgent;
use App\Models\ShippingMethod;
use App\Models\TransportMode;
use App\Models\ServiceProvider;
use App\Models\BrandCategory;
use App\Models\Brand;
use App\Models\Item;
use App\Models\Color;
use App\Models\Uom;
use App\Models\SizeRatio;
use App\Models\Setting;
use App\Models\Zone;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Services\OrderaxeService;

class SalesOrderController extends Controller
{
    private function buildSalesOrderQuery(Request $request, $isBulkAction = false)
    {
        $query = SalesOrder::with(['customer', 'salesAgent', 'brand'])->orderBy('id', 'desc');

        if (!empty($request->customer_id)) {
            $query->where('customer_id', $request->customer_id);
        }

        if (!empty($request->brand_id)) {
            $query->where('brand_id', $request->brand_id);
        }

        $filterStatus = $isBulkAction ? $request->status_filter : $request->status;
        if (!empty($filterStatus)) {
            $query->where('status', $filterStatus);
        }

        if (!empty($request->so_date_range)) {
            $dates = explode(' to ', $request->so_date_range);
            if (count($dates) == 2) {
                $startDate = Carbon::createFromFormat('d-m-Y', trim($dates[0]))->startOfDay();
                $endDate = Carbon::createFromFormat('d-m-Y', trim($dates[1]))->endOfDay();
                $query->whereBetween('so_date', [$startDate, $endDate]);
            }
            elseif (count($dates) == 1 && trim($dates[0]) !== '') {
                $startDate = Carbon::createFromFormat('d-m-Y', trim($dates[0]))->startOfDay();
                $query->whereDate('so_date', $startDate);
            }
        }

        $searchValue = is_array($request->search) ? ($request->search['value'] ?? '') : ($request->search ?? '');
        if (!empty($searchValue)) {
            $search = $searchValue;
            $numericSearch = str_replace(['₹', ','], '', $search);

            $query->where(function($q) use ($search, $numericSearch) {
                $q->where('so_no', 'like', "%{$search}%")
                  ->orWhere('order_no', 'like', "%{$search}%")
                  ->orWhere('customer_po_ref', 'like', "%{$search}%")
                  ->orWhere('total_qty', 'like', "%{$numericSearch}%")
                  ->orWhere('total_amount', 'like', "%{$numericSearch}%")
                  ->orWhereRaw("DATE_FORMAT(so_date, '%d-%m-%Y') LIKE ?", ["%{$search}%"])
                  ->orWhereHas('customer', function($cq) use ($search) {
                      $cq->where('name', 'like', "%{$search}%")
                         ->orWhere('code', 'like', "%{$search}%");
                  })
                  ->orWhereHas('salesAgent', function($sq) use ($search) {
                      $sq->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('brand', function($bq) use ($search) {
                      $bq->where('brand_name', 'like', "%{$search}%");
                  });
            });
        }

        return $query;
    }

    public function index(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view sales-order')) {
            return unauthorizedRedirect();
        }

        if ($request->ajax()) {
            $query = $this->buildSalesOrderQuery($request);
            $totalRecords = $query->count();

            if ($request->has('order')) {
                $orderColumnIndex = $request->order[0]['column'];
                $orderDirection = $request->order[0]['dir'];
                
                $columns = [
                    0 => null,
                    1 => 'id', 
                    2 => 'so_no',
                    3 => 'so_date',
                    4 => 'customer_id',
                    5 => 'customer_po_ref',
                    6 => 'total_qty',
                    7 => 'sales_agent_id',
                    8 => 'status',
                    9 => 'total_amount',
                    10 => null, 
                ];
                
                if (isset($columns[$orderColumnIndex]) && $columns[$orderColumnIndex] !== null) {
                    if (in_array($columns[$orderColumnIndex], ['customer_id', 'sales_agent_id'])) {
                        $query->orderBy('id', 'desc'); 
                    } else {
                        $query->orderBy($columns[$orderColumnIndex], $orderDirection);
                    }
                } else {
                    $query->orderBy('id', 'desc');
                }
            } else {
                $query->orderBy('id', 'desc');
            }

            $start = $request->input('start', 0);
            $length = $request->input('length', 10);
            
            if ($length != -1) {
                $query->skip($start)->take($length);
            }

            $salesOrders = $query->get();
            $data = [];
            $count = $start + 1;

            foreach ($salesOrders as $so) {
                $statusOptions = '';
                $allStatuses = ['Draft', 'Pending', 'Approved', 'Rejected', 'Dispatched', 'Cancelled', 'Closed'];
                foreach ($allStatuses as $status) {
                    $selected = $so->status === $status ? 'selected' : '';
                    $disabled = '';

                    if ($so->status === 'Draft') {
                        if (!in_array($status, ['Draft', 'Pending', 'Approved', 'Rejected', 'Closed'])) $disabled = 'disabled';
                    } elseif ($so->status === 'Pending') {
                        if (!in_array($status, ['Pending', 'Approved', 'Rejected', 'Draft', 'Closed'])) $disabled = 'disabled';
                    } elseif ($so->status === 'Approved') {
                        if (!in_array($status, ['Approved', 'Cancelled', 'Dispatched', 'Closed'])) $disabled = 'disabled';
                    } elseif ($so->status === 'Rejected') {
                        if (!in_array($status, ['Rejected', 'Draft'])) $disabled = 'disabled';
                    } elseif ($so->status === 'Cancelled' || $so->status === 'Dispatched' || $so->status === 'Closed') {
                        if ($status !== $so->status) $disabled = 'disabled';
                    }

                    $statusOptions .= "<option value=\"{$status}\" {$selected} {$disabled}>{$status}</option>";
                }

                $statusDropdown = '
                <div class="form-floating form-floating-outline">
                    <select class="form-select so-status-change" data-id="' . $so->id . '" ' . (in_array($so->status, ['Cancelled', 'Closed']) ? 'disabled' : '') . '>
                        ' . $statusOptions . '
                    </select>
                </div>
                <div class="status_msg_' . $so->id . ' mt-1"></div>';

                $action = '<div class="button-box">';
                if (auth()->id() == 1 || auth()->user()->can('view_details sales-order')) {
                    $action .= '<a href="' . url('sales_orders/view/' . $so->id) . '" class="btn btn-view"><i class="icon-base ri ri-eye-line"></i></a>';
                    $action .= '<a href="' . url('sales_orders/picklist/' . $so->id) . '" target="_blank" class="btn btn-view" title="Picklist"><i class="icon-base ri ri-file-list-3-line"></i></a>';
                }
                if ($so->status == 'Draft' || $so->status == 'Pending') {
                    if (auth()->id() == 1 || auth()->user()->can('edit sales-order')) {
                        $action .= '<a href="' . url('sales_orders/add/' . $so->id) . '" class="btn btn-edit"><i class="icon-base ri ri-edit-box-line"></i></a>';
                    }
                }
                // if (auth()->id() == 1 || auth()->user()->can('delete sales-order')) {
                //     $action .= '<a href="' . url('sales_orders/delete/' . $so->id) . '" class="btn btn-delete delete-btn"><i class="icon-base ri ri-delete-bin-line"></i></a>';
                // }
                $action .= '</div>';

                $isSelectable = !in_array($so->status, ['Cancelled', 'Closed', 'Dispatched']);
                $checkbox = '<input type="checkbox" class="form-check-input so-row-checkbox" value="' . $so->id . '" data-so-no="' . e($so->so_no) . '" data-status="' . e($so->status) . '" ' . (!$isSelectable ? 'disabled title="Status is ' . e($so->status) . '"' : '') . '>';

                $data[] = [
                    'checkbox' => $checkbox,
                    'DT_RowIndex' => $count++,
                    'so_no' => $so->so_no . ($so->order_no ? '<br><span class="badge bg-label-info mt-1" style="font-size:10px;">' . $so->order_no . '</span>' : '') . ($so->orderaxe_id
                        ? '<br><span class="badge bg-label-warning mt-1" style="font-size:10px;"><i class="ri ri-refresh-line me-1"></i>Orderaxe</span>'
                        : ''),
                    'so_date' => $so->so_date ? $so->so_date->format('d-m-Y') : '-',
                    'customer_name' => ($so->customer ? ($so->customer->name . ' <span class="mini-title">(' . $so->customer->code . ')</span>') : '-') . ($so->brand ? '<br><span class="badge bg-label-primary mt-1" style="font-size:10px;"><i class="ri ri-price-tag-3-line me-1"></i>' . e($so->brand->brand_name) . '</span>' : ''),
                    'customer_po_ref' => $so->customer_po_ref ?? '-',
                    'total_qty' => number_format($so->total_qty, 2),
                    'sales_agent' => $so->salesAgent ? $so->salesAgent->name : '-',
                    'status' => $statusDropdown,
                    'status_text' => $so->status,
                    'total_amount' => '₹' . number_format($so->total_amount, 2),
                    'action' => $action,
                ];
            }

            return response()->json([
                'draw' => intval($request->input('draw')),
                'recordsTotal' => SalesOrder::count(),
                'recordsFiltered' => $totalRecords,
                'data' => $data
            ]);
        }

        return view('sales_order.view');
    }

    public function add($id = null)
    {
        if ($id) {
            if (auth()->id() != 1 && !auth()->user()->can('edit sales-order')) {
                return unauthorizedRedirect();
            }
        }
        else {
            if (auth()->id() != 1 && !auth()->user()->can('create sales-order')) {
                return unauthorizedRedirect();
            }
        }

        $salesOrder = null;
        $charges = collect();
        if ($id) {
            $salesOrder = SalesOrder::with(['items.stockEntryItem', 'items.item', 'charges'])->findOrFail($id);
            if ($salesOrder->status !== 'Draft' && $salesOrder->status !== 'Pending') {
                return redirect('sales_orders')->with('error', 'Only Draft or Pending Sales Orders can be edited.');
            }
            $charges = $salesOrder->charges;
        }

        if (request()->isMethod('post')) {
            $request = request();
            if ($request->filled('items_json')) {
                $decodedItems = json_decode($request->input('items_json'), true);
                if (is_array($decodedItems)) {
                    $request->merge(['items' => $decodedItems]);
                }
            }
            $rawItems = $request->input('items', []);
            $validItems = array_filter($rawItems, function ($item) {
                return !empty($item['stock_item_key']) || !empty($item['sku']) || !empty($item['item_id']) || !empty($item['stock_entry_item_id']);
            });
            
            $request->merge(['items' => array_values($validItems)]);
            $rules = [
                'so_no' => ['required', 'string', 'min:3', 'max:50', 'not_regex:/^0+$/', 'unique:sales_orders,so_no,' . ($id ?? 'NULL') . ',id,deleted_at,NULL'],
                'so_date' => 'required|date_format:d-m-Y',
                'request_date' => 'nullable|date_format:d-m-Y',
                'delivery_date' => 'nullable|date_format:d-m-Y',
                'order_type' => 'required|string|max:50',
                'season_id' => 'nullable|exists:seasons,id',
                'brand_id' => 'required|exists:brands,id',
                'customer_id' => 'required|exists:customers,id',
                'customer_po_ref' => 'nullable|string|min:3|max:50',
                'store_id' => 'required|exists:store_types,id',
                'agent_id' => 'nullable|exists:sales_agents,id',
                'zone_id' => 'nullable|exists:zones,id',
                'shipping_method_id' => 'nullable|exists:shipping_methods,id',
                'transport_mode_id' => 'nullable|exists:transport_modes,id',
                'dispatch_from_id' => 'nullable|exists:service_providers,id',
                'status' => 'required|in:Draft,Approved,Rejected,Pending,Dispatched,Cancelled',
                'items' => 'required|array|min:1',
                'items.*.color_id' => 'nullable|exists:colors,id',
                'items.*.art_no' => 'nullable|string|max:50',
                'items.*.uom_id' => 'required|string',
                'items.*.size_id' => 'required',
                'items.*.qty' => 'required|numeric|min:0.01',
                'items.*.rate' => 'nullable|numeric|min:0',
                'items.*.mrp' => 'required|numeric|min:0',
                'commission_percent' => 'nullable|numeric|min:0',
                'commission_amount' => 'nullable|numeric|min:0',
                'sales_discount_percent' => 'nullable|numeric|min:0|max:100',
                'box_discount_amount' => 'nullable|numeric|min:0',
                'cgst_percent' => 'nullable|numeric|min:0|max:100',
                'cgst_amount' => 'nullable|numeric|min:0',
                'sgst_percent' => 'nullable|numeric|min:0|max:100',
                'sgst_amount' => 'nullable|numeric|min:0',
                'igst_percent' => 'nullable|numeric|min:0|max:100',
                'igst_amount' => 'nullable|numeric|min:0',
                'round_off_type' => 'nullable|in:Add,Less',
                'round_off' => 'nullable|numeric|min:0',
                'apply_box_discount' => 'nullable|boolean',
                'attachment' => 'nullable|array',
                'attachment.*' => 'nullable|mimes:pdf,doc,docx,jpg,jpeg,png,webp|max:2048',
                'existing_attachments' => 'nullable|array',
                'billing_address' => 'nullable|string|regex:/^[^<>]*$/',
                'shipping_address' => 'nullable|string|regex:/^[^<>]*$/',
                'payment_terms' => 'nullable|string|max:255|regex:/^[^<>]*$/',
                'transporter_name' => 'nullable|string|max:50',
                'terms_conditions' => 'nullable|string|regex:/^[^<>]*$/',
            ];

            $messages = [
                '*.required' => 'This field is required.',
                'items.required' => 'Item details is required. Please add at least one stock item.',
                '*.unique' => 'This field already exists.',
                '*.exists' => 'Selected value is invalid.',
				'*.not_regex' => 'This field is an invalid format.',
                '*.date_format' => 'Please enter a valid date in DD-MM-YYYY format.',
                '*.numeric' => 'This field must be a valid number.',
                '*.regex' => 'This field is an invalid format.',
                'igst_percent.min' => 'IGST cannot be negative. Please enter 0 or a positive value.',
                'igst_percent.max' => 'IGST percentage cannot exceed 100%.',
                'cgst_percent.min' => 'CGST cannot be negative. Please enter 0 or a positive value.',
                'cgst_percent.max' => 'CGST percentage cannot exceed 100%.',
                'sgst_percent.min' => 'SGST cannot be negative. Please enter 0 or a positive value.',
                'sgst_percent.max' => 'SGST percentage cannot exceed 100%.',
                'sales_discount_percent.min' => 'Discount cannot be negative. Please enter 0 or a positive value.',
                'sales_discount_percent.max' => 'Discount percentage cannot exceed 100%.',
                'box_discount_amount.min' => 'Box discount cannot be negative. Please enter 0 or a positive value.',
                '*.min' => 'This field must be at least :min characters.',
                '*.max' => 'This field must be at most :max characters.',
                'items.*.qty.required' => 'This field is required.',
                'items.*.rate.nullable' => 'This field is optional.',
                'items.*.qty.min' => 'Please enter a valid numeric value greater than or equal to 0.01.',
                'items.*.rate.min' => 'Please enter a valid numeric value greater than or equal to 0.',
                'items.*.mrp.min' => 'Please enter a valid numeric value greater than or equal to 0.',
                'items.*.brand_cat_id.required' => 'This field is required.',
                'items.*.item_id.required' => 'This field is required.',
                'items.*.uom_id.required' => 'This field is required.',
                'items.*.size_id.required' => 'This field is required.',
                'items.*.art_no.required' => 'This field is required.',
                'items.*.mrp.required' => 'This field is required.',
                'attachment.*.mimes' => 'Upload a valid file (e.g., .pdf, .doc, .docx, .jpg, .png, .jpeg, .webp).',
                'attachment.*.max' => 'Uploaded file cannot exceed 2MB.',
            ];

            $request->validate($rules, $messages);

            if ($id && $salesOrder->status !== $request->status) {
                $oldStatus = $salesOrder->status;
                $newStatus = $request->status;
                $valid = true;
                if ($oldStatus === 'Draft') {
                    if (!in_array($newStatus, ['Pending', 'Approved', 'Rejected', 'Draft'])) $valid = false;
                } elseif ($oldStatus === 'Pending') {
                    if (!in_array($newStatus, ['Approved', 'Rejected', 'Draft', 'Pending'])) $valid = false;
                } elseif ($oldStatus === 'Approved') {
                    if (!in_array($newStatus, ['Cancelled', 'Dispatched', 'Approved'])) $valid = false;
                } elseif ($oldStatus === 'Rejected') {
                    if (!in_array($newStatus, ['Draft', 'Rejected'])) $valid = false;
                } elseif (in_array($oldStatus, ['Cancelled', 'Dispatched'])) {
                    if ($newStatus !== $oldStatus) $valid = false;
                }

                if (!$valid) {
                    return back()->with('error', 'Invalid status transition from ' . $oldStatus . ' to ' . $newStatus)->withInput();
                }
            }
			

			
            DB::beginTransaction();
            try {
                $taxableAmount = $request->taxable_amount ?? 0;
                $taxAmount = $request->tax_amount ?? 0;
                $otherCharges = $request->other_charges ?? 0;
                $roundOffAmount = $request->round_off ?? 0;
                $roundOffType = $request->round_off_type ?? 'Add';
                $finalTotal = $taxableAmount + $taxAmount + $otherCharges;
                if ($roundOffType === 'Add') {
                    $finalTotal += $roundOffAmount;
                }
                else {
                    $finalTotal -= $roundOffAmount;
                }

                $agentCommValue = 0;
                if ($request->agent_id && $request->order_type !== 'Discount Order') {
                    $agent = \App\Models\SalesAgent::find($request->agent_id);
                    if ($agent) {
                        $agentCommValue = (float) ($agent->commission_value ?? 0);
                    }
                }
                $totalQty = $request->total_qty ?? 0;
                $commAmount = $totalQty * $agentCommValue;

                $soData = [
                    'so_no' => $request->so_no,
                    'so_date' => Carbon::createFromFormat('d-m-Y', $request->so_date)->format('Y-m-d'),
                    'request_date' => $request->request_date ?Carbon::createFromFormat('d-m-Y', $request->request_date)->format('Y-m-d') : null,
                    'delivery_date' => $request->delivery_date ?Carbon::createFromFormat('d-m-Y', $request->delivery_date)->format('Y-m-d') : null,
                    'order_type' => $request->order_type,
                    'season_id' => $request->season_id,
                    'brand_id' => $request->brand_id,
                    'customer_id' => $request->customer_id,
                    'customer_po_ref' => $request->customer_po_ref,
                    'store_id' => $request->store_id,
                    'agent_id' => $request->agent_id,
                    'zone_id' => $request->zone_id,
                    'shipping_method_id' => $request->shipping_method_id,
                    'transport_mode_id' => $request->transport_mode_id,
                    'dispatch_from_id' => $request->dispatch_from_id,
                    'status' => $request->status,
                    'total_qty' => $totalQty,
                    'sub_total_qty' => $request->sub_total_qty ?? 0,
                    'commission_percent' => $agentCommValue,
                    'commission_amount' => $commAmount,
                    'sales_discount_percent' => $request->sales_discount_percent ?? 0,
                    'box_discount_amount' => $request->box_discount_amount ?? 0,
                    'discount_amount' => $request->discount_amount ?? 0,
                    'taxable_amount' => $taxableAmount,
                    'other_state' => $request->other_state === 'yes',
                    'igst_percent' => $request->igst_percent ?? 0,
                    'cgst_percent' => $request->cgst_percent ?? 0,
                    'sgst_percent' => $request->sgst_percent ?? 0,
                    'tax_amount' => $taxAmount,
                    'other_charges' => $request->other_charges ?? 0,
                    'round_off_type' => $roundOffType,
                    'round_off' => $roundOffAmount,
                    'total_amount' => $finalTotal,
                    'internal_remarks' => $request->internal_remarks,
                    'billing_address' => $request->billing_address,
                    'shipping_address' => $request->shipping_address,
                    'payment_terms' => $request->payment_terms,
                    'transporter_name' => $request->transporter_name,
                    //'freight_type' => $request->freight_type,
                    //'freight_amount' => $request->freight_amount ?? 0,
                    'terms_conditions' => $request->terms_conditions,
                    'apply_box_discount' => $request->apply_box_discount == '1',
                ];

                $isNewApproval = false;
                if ($request->status === 'Approved') {
                    $customer = Customer::find($request->customer_id);
                    if ($customer && (float)($customer->credit_limit ?? 0) > 0) {
                        $check = $customer->getCreditLimitStatus($finalTotal ?? 0);
                        if ($check['has_limit'] && $check['exceeded']) {
                            return redirect()->back()->withInput()->with('error', "Approval Blocked! Customer '{$customer->name}' has exceeded Credit Limit (₹" . number_format($check['credit_limit'], 2) . "). Current Outstanding: ₹" . number_format($check['current_outstanding'], 2) . ", Order Amount: ₹" . number_format($finalTotal ?? 0, 2) . " (Exceeded by ₹" . number_format($check['exceeded_by'], 2) . "). You can save this order as 'Pending' or 'Draft', but cannot Approve until payment is received or Credit Limit is increased in Customer Master.");
                        }
                    }

                    if (!$id || SalesOrder::find($id)->status !== 'Approved') {
                        $soData['approved_by'] = auth()->id();
                        $soData['approved_date'] = now();
                        $isNewApproval = true;
                    }
                }
                else {
                    $soData['approved_by'] = null;
                    $soData['approved_date'] = null;
                }

                if ($id) {
                    $salesOrder = SalesOrder::findOrFail($id);
                    $soData['updated_by'] = auth()->id();
                    $salesOrder->update($soData);
                    SalesOrderItem::where('sale_order_id', $id)->forceDelete();
                    SalesOrderCharge::where('sales_order_id', $id)->forceDelete();
                    $message = 'Sale Order updated successfully';
                }
                else {
                    $soData['created_by'] = auth()->id();
                    $soData['submitted_by'] = auth()->user()->name;
                    $salesOrder = SalesOrder::create($soData);
                    $message = 'Sale Order created successfully';
                }

                $attachments = $request->existing_attachments ?? [];

                if ($request->hasFile('attachment')) {
                    $uploadPath = public_path('uploads/so/' . $salesOrder->id);
                    if (!file_exists($uploadPath)) {
                        mkdir($uploadPath, 0755, true);
                    }

                    foreach ($request->file('attachment') as $file) {
                        $fileName = 'attach_' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                        $file->move($uploadPath, $fileName);
                        $attachments[] = $fileName;
                    }
                }

                if ($id) {
                    $oldAttachments = !empty($salesOrder->attachment) ? explode(',', $salesOrder->attachment) : [];
                    foreach ($oldAttachments as $oldFile) {
                        if (!in_array($oldFile, $attachments)) {
                            $filePath = public_path('uploads/so/' . $salesOrder->id . '/' . $oldFile);
                            if (file_exists($filePath)) {
                                @unlink($filePath);
                            }
                        }
                    }
                }

                $salesOrder->update(['attachment' => !empty($attachments) ? implode(',', $attachments) : null]);

                $seIdsToLoad = [];
                $skusToLoad = [];
                foreach ($request->items as $it) {
                    if (!empty($it['stock_entry_item_id'])) {
                        $seIdsToLoad[] = (int)$it['stock_entry_item_id'];
                    }
                    if (!empty($it['sku'])) {
                        $skusToLoad[] = $it['sku'];
                    }
                }
                $seById = !empty($seIdsToLoad)
                    ? \App\Models\StockEntryItem::whereIn('id', array_values(array_unique($seIdsToLoad)))->get()->keyBy('id')
                    : collect();
                $seBySku = collect();
                $seByBarcode = collect();
                if (!empty($skusToLoad)) {
                    $uniqueSkus = array_values(array_unique($skusToLoad));
                    $skuMatches = \App\Models\StockEntryItem::whereIn('sku', $uniqueSkus)
                        ->orWhereIn('barcode', $uniqueSkus)
                        ->get();
                    foreach ($skuMatches as $sm) {
                        if (!empty($sm->sku) && !$seBySku->has($sm->sku)) {
                            $seBySku->put($sm->sku, $sm);
                        }
                        if (!empty($sm->barcode) && !$seByBarcode->has($sm->barcode)) {
                            $seByBarcode->put($sm->barcode, $sm);
                        }
                    }
                }
                $stylesMap = \App\Models\Style::all()->keyBy('id');
                $now = now();
                $bulkInsertRows = [];

                foreach ($request->items as $item) {
                    $seItem = null;
                    if (!empty($item['stock_entry_item_id'])) {
                        $seItem = $seById->get((int)$item['stock_entry_item_id']);
                    }
                    if (!$seItem && !empty($item['sku'])) {
                        $seItem = $seBySku->get($item['sku']) ?? $seByBarcode->get($item['sku']);
                    }

                    $itemName = $seItem ? $seItem->finished_item_code : null;
                    if (empty($itemName)) {
                        $itemName = $item['stock_item_key'] ?? $item['sku'] ?? null;
                        if ($itemName && strpos($itemName, ' - ') !== false) {
                            $itemName = explode(' - ', $itemName)[0];
                        }
                    }

                    $styleId = $seItem ? $seItem->style_id : null;
                    $categoryName = null;
                    $categoriesPathVal = null;

                    if ($styleId) {
                        $styleModel = $stylesMap->get($styleId);
                        if ($styleModel) {
                            $baseCategory = $styleModel->style_name;
                            $sleeveSuffix = '';
                            $itemNameUpper = strtoupper((string)$itemName);
                            if (str_ends_with($itemNameUpper, 'F/S') || str_ends_with($itemNameUpper, ' FS') || str_ends_with($itemNameUpper, ' FULL')) {
                                $sleeveSuffix = ' F/s';
                            } elseif (str_ends_with($itemNameUpper, 'H/S') || str_ends_with($itemNameUpper, ' HS') || str_ends_with($itemNameUpper, ' HALF')) {
                                $sleeveSuffix = ' H/s';
                            } else {
                                $sleeveVal = null;
                                if (isset($item['sleeve'])) {
                                    $sleeveVal = is_array($item['sleeve']) ? ($item['sleeve'][0] ?? null) : $item['sleeve'];
                                }
                                if (empty($sleeveVal) && $seItem && !empty($seItem->sleeve_type)) {
                                    $sleeveVal = $seItem->sleeve_type;
                                }
                                if (!empty($sleeveVal)) {
                                    $sleeveUpper = strtoupper(trim($sleeveVal));
                                    if ($sleeveUpper === 'FULL' || $sleeveUpper === 'F/S' || $sleeveUpper === 'FS') {
                                        $sleeveSuffix = ' F/s';
                                    } elseif ($sleeveUpper === 'HALF' || $sleeveUpper === 'H/S' || $sleeveUpper === 'HS') {
                                        $sleeveSuffix = ' H/s';
                                    }
                                }
                            }

                            $categoryName = trim($baseCategory . $sleeveSuffix);
                            $categoriesPathVal = "Core > " . $categoryName;
                        }
                    }

                    $apiColor = $item['api_color'] ?? null;
                    if (empty($apiColor)) {
                        $artNo = $item['art_no'] ?? '';
                        if (!empty($artNo) && strpos($artNo, '-') !== false) {
                            $parts = explode('-', $artNo);
                            $lastPart = trim(end($parts));
                            if (is_numeric($lastPart)) {
                                $apiColor = $lastPart;
                            }
                        }
                    }
                    if (empty($apiColor)) {
                        if (!empty($itemName) && strpos($itemName, '-') !== false) {
                            $parts = explode('-', $itemName);
                            $lastPart = trim(end($parts));
                            if (is_numeric($lastPart)) {
                                $apiColor = $lastPart;
                            }
                        }
                    }
                    $sleeveArr = isset($item['sleeve']) ? (is_array($item['sleeve']) ? $item['sleeve'] : [$item['sleeve']]) : null;
                    $qtyNum = (float)$item['qty'];
                    $rateNum = (float)($item['rate'] ?? 0);
                    $mrpNum = (float)($item['mrp'] ?? 0);

                    $bulkInsertRows[] = [
                        'sale_order_id' => $salesOrder->id,
                        'brand_cat_id' => !empty($item['brand_cat_id']) ? $item['brand_cat_id'] : null,
                        'category_name' => $categoryName,
                        'categories_path_val' => $categoriesPathVal,
                        'item_id' => !empty($item['item_id']) ? $item['item_id'] : null,
                        'color_id' => !empty($item['color_id']) ? $item['color_id'] : null,
                        'api_color' => $apiColor,
                        'art_no' => $item['art_no'] ?? null,
                        'item_name' => $itemName,
                        'uom_id' => $item['uom_id'],
                        'size_id' => $item['size_id'] ?? null,
                        'qty' => round($qtyNum, 2),
                        'rate' => round($rateNum, 2),
                        'mrp' => round($mrpNum, 2),
                        'commission_percent' => $agentCommValue,
                        'commission_amount' => round($qtyNum * $agentCommValue, 2),
                        'amount' => round($qtyNum * ($item['rate'] ?? $item['mrp'] ?? 0), 2),
                        'sleeve' => $sleeveArr !== null ? json_encode($sleeveArr) : null,
                        'stock_entry_item_id' => !empty($item['stock_entry_item_id']) ? (int)$item['stock_entry_item_id'] : null,
                        'sku' => $item['sku'] ?? null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                foreach (array_chunk($bulkInsertRows, 500) as $chunk) {
                    SalesOrderItem::insert($chunk);
                }

                if ($request->has('charges') && isset($request->charges['charge_id'])) {
                    $chargeIds = $request->charges['charge_id'];
                    $chargeNames = $request->charges['name'];
                    $chargeAmounts = $request->charges['amount'];
                    $taxTypes = $request->charges['tax_type'] ?? [];

                    foreach ($chargeIds as $index => $chargeId) {
                        SalesOrderCharge::create([
                            'sales_order_id' => $salesOrder->id,
                            'charge_id' => $chargeId,
                            'charge_name' => $chargeNames[$index],
                            'charge_amount' => $chargeAmounts[$index],
                            'tax_type' => $taxTypes[$index] ?? 'Post-GST',
                        ]);
                    }
                }

                DB::commit();


                addLog($id ? 'update' : 'create', 'Sale Order', 'sales_orders', $salesOrder->id, null, $salesOrder->toArray());
                return redirect('sales_orders')->with('success', $message);

            }
            catch (\Exception $e) {
                DB::rollBack();
                return back()->withInput()->withErrors(['error' => 'Failed to save sale order: ' . $e->getMessage()]);
            }
        }

        $seasons = Season::where('status', 'Active')->orderBy('id', 'desc')->get();
        $customers = Customer::where('status', 'Active')->orderBy('id', 'desc')->get();
        $stores = StoreType::where('status', 'Active')->orderBy('id', 'desc')->get();
        $sales_agent = SalesAgent::where('status', 'Active')->orderBy('id', 'desc')->get();
        $brands = Brand::whereNull('deleted_at')->where('status', 'Active')->finishedGoods()->orderBy('brand_name', 'asc')->get();

        $stockItems = [];

        $itemAvailableStockMap = [];
        if ($id && $salesOrder) {
            $allSkus = [];
            $allFinishedCodes = [];
            foreach ($salesOrder->items as $soItem) {
                $finishedCode = $soItem->stockEntryItem ? $soItem->stockEntryItem->finished_item_code : ($soItem->item->code ?? '');
                if (!empty($soItem->sku)) {
                    $allSkus[] = $soItem->sku;
                } elseif (!empty($finishedCode)) {
                    $allFinishedCodes[] = $finishedCode;
                }
            }

            $allSkus = array_values(array_unique($allSkus));
            $allFinishedCodes = array_values(array_unique($allFinishedCodes));
            $soStoreId = (int)($salesOrder->store_id ?? 0);

            if (!empty($allSkus) || !empty($allFinishedCodes)) {
                $bulkQuery = DB::table('stock_entry_items')
                    ->where('stock_type', 'finished_goods')
                    ->whereNull('deleted_at');
                $this->applyStoreStockFilter($bulkQuery, $soStoreId, 'store_type_id');
                $bulkQuery->where(function ($q) use ($allSkus, $allFinishedCodes) {
                    if (!empty($allSkus)) {
                        $q->whereIn('sku', $allSkus)->orWhereIn('barcode', $allSkus);
                    }
                    if (!empty($allFinishedCodes)) {
                        $q->orWhereIn('finished_item_code', $allFinishedCodes);
                    }
                });
                $rows = $bulkQuery->select(
                    'sku',
                    'barcode',
                    'finished_item_code',
                    'size',
                    DB::raw('SUM(qty_in - COALESCE(qty_out, 0)) as balance')
                )->groupBy('sku', 'barcode', 'finished_item_code', 'size')->get();

                foreach ($rows as $r) {
                    $bal = (float)$r->balance;
                    $sz = (string)($r->size ?? '');
                    if (!empty($r->sku)) {
                        $itemAvailableStockMap['sku:' . $r->sku . '|' . $sz] = ($itemAvailableStockMap['sku:' . $r->sku . '|' . $sz] ?? 0) + $bal;
                        $itemAvailableStockMap['sku:' . $r->sku . '|'] = ($itemAvailableStockMap['sku:' . $r->sku . '|'] ?? 0) + $bal;
                    }
                    if (!empty($r->barcode) && $r->barcode !== $r->sku) {
                        $itemAvailableStockMap['sku:' . $r->barcode . '|' . $sz] = ($itemAvailableStockMap['sku:' . $r->barcode . '|' . $sz] ?? 0) + $bal;
                        $itemAvailableStockMap['sku:' . $r->barcode . '|'] = ($itemAvailableStockMap['sku:' . $r->barcode . '|'] ?? 0) + $bal;
                    }
                    if (!empty($r->finished_item_code)) {
                        $itemAvailableStockMap['code:' . $r->finished_item_code . '|' . $sz] = ($itemAvailableStockMap['code:' . $r->finished_item_code . '|' . $sz] ?? 0) + $bal;
                        $itemAvailableStockMap['code:' . $r->finished_item_code . '|'] = ($itemAvailableStockMap['code:' . $r->finished_item_code . '|'] ?? 0) + $bal;
                    }
                }
            }
        }

        $colors = Color::where('status', 'Active')->orderBy('id', 'desc')->get();
        $uoms = Uom::where('status', 'Active')->orderBy('id', 'desc')->get();
        $sizes = SizeRatio::where('status', 'Active')->orderBy('id', 'desc')->get();
        $dynamicSizes = [];

        $nextSoNumber = '';
        if (!$id) {
            $nextSoNumber = SalesOrder::generateSoNo();
        }

        $zones = Zone::where('status', 'Active')->get();
        $shippingMethods = ShippingMethod::where('status', 'Active')->orderBy('id','desc')->get();
        $transportModes = TransportMode::where('status', 'Active')->orderBy('id','desc')->get();
        $serviceProviders = ServiceProvider::where('status', 'Active')->orderBy('id','desc')->get();

        $soItemsJson = [];
        if ($id && $salesOrder && $salesOrder->items->count() > 50 && !old('items')) {
            foreach ($salesOrder->items as $soItem) {
                $qtyVal = (float)($soItem->qty ?? 0);
                if ($qtyVal <= 0) {
                    continue;
                }
                if ($soItem->stockEntryItem) {
                    $itemFinishedCode = $soItem->stockEntryItem->finished_item_code;
                } elseif (!empty($soItem->item_name)) {
                    $itemFinishedCode = formatStockItemName($soItem->item_name);
                } else {
                    $itemFinishedCode = $soItem->item->code ?? '';
                }
                $szKey = (string)($soItem->size_id ?? '');
                $availStock = 0;
                if (!empty($soItem->sku)) {
                    $availStock = $itemAvailableStockMap['sku:' . $soItem->sku . '|' . $szKey] ?? 0;
                } elseif (!empty($itemFinishedCode)) {
                    $availStock = $itemAvailableStockMap['code:' . $itemFinishedCode . '|' . $szKey] ?? 0;
                }
                $rateVal = (float)($soItem->rate ?? 0);
                $soItemsJson[] = [
                    'finished_code' => (string)$itemFinishedCode,
                    'stock_item_key' => (string)($soItem->sku ?: $itemFinishedCode),
                    'item_id' => $soItem->item_id,
                    'brand_cat_id' => $soItem->brand_cat_id,
                    'stock_entry_item_id' => $soItem->stock_entry_item_id,
                    'sku' => (string)($soItem->sku ?? ''),
                    'api_color' => (string)($soItem->api_color ?? ''),
                    'sleeve' => is_array($soItem->sleeve) ? implode(', ', $soItem->sleeve) : (string)($soItem->sleeve ?? ''),
                    'art_no' => (string)($soItem->art_no ?? ''),
                    'size_id' => (string)($soItem->size_id ?? ''),
                    'qty' => $qtyVal,
                    'available_stock' => (float)$availStock,
                    'mrp' => (float)($soItem->mrp ?? 0),
                    'rate' => $rateVal,
                    'amount' => number_format($qtyVal * $rateVal, 2, '.', ''),
                ];
            }
        }

        return view('sales_order.add', compact('salesOrder', 'seasons', 'customers', 'stores', 'sales_agent', 'brands', 'stockItems', 'colors', 'uoms', 'sizes', 'dynamicSizes', 'nextSoNumber', 'zones', 'shippingMethods', 'transportModes', 'serviceProviders', 'charges', 'itemAvailableStockMap', 'soItemsJson'));

    }

    public function view($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view_details sales-order')) {
            return unauthorizedRedirect();
        }
        $salesOrder = SalesOrder::with(['customer', 'salesAgent', 'store', 'season', 'brand', 'items.brandCategory', 'items.item.brand', 'items.item.style', 'items.color', 'items.size', 'items.uom', 'shippingMethod', 'transportMode', 'dispatchFrom', 'items.stockEntryItem'])->findOrFail($id);
        $allBrands = \App\Models\Brand::all();
        $brandsByCode = $allBrands->keyBy(fn($b) => trim((string)$b->code));
        $stylesByCode = \App\Models\Style::all()->keyBy(fn($s) => trim((string)$s->code));
        return view('sales_order.view_details', compact('salesOrder', 'allBrands', 'brandsByCode', 'stylesByCode'));
    }

    public function destroy($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('delete sales-order')) {
            return unauthorizedRedirect();
        }
        $salesOrder = SalesOrder::findOrFail($id);
        if ($salesOrder->attachment) {
            $filePath = public_path('uploads/so/' . $id . '/' . $salesOrder->attachment);
            if (file_exists($filePath))
                unlink($filePath);
        }
        $salesOrder->delete();
        addLog('delete', 'Sale Order', 'sales_orders', $id, $salesOrder->toArray(), null);
        return redirect('sales_orders')->with('success', 'Sale Order deleted successfully');
    }
    public function updateDelayReason(Request $request, $id)
    {
        $salesOrder = SalesOrder::findOrFail($id);
        $oldData = $salesOrder->toArray();
        $salesOrder->reason_for_delay = $request->reason_for_delay;
        $salesOrder->save();
        addLog('update', 'Sale Order Delay Reason', 'sales_orders', $id, $oldData, $salesOrder->toArray());
        return response()->json(['success' => true, 'message' => 'Delay reason updated successfully']);
    }

    public function updateStatus(Request $request, $id)
    {
        $salesOrder = SalesOrder::findOrFail($id);
        $oldStatus = $salesOrder->status;
        $newStatus = $request->status;
        $valid = true;
        if ($oldStatus === 'Draft') {
            if (!in_array($newStatus, ['Pending', 'Approved', 'Rejected', 'Draft', 'Closed'])) $valid = false;
        } elseif ($oldStatus === 'Pending') {
            if (!in_array($newStatus, ['Approved', 'Rejected', 'Draft', 'Pending', 'Closed'])) $valid = false;
        } elseif ($oldStatus === 'Approved') {
            if (!in_array($newStatus, ['Cancelled', 'Dispatched', 'Approved', 'Closed'])) $valid = false;
        } elseif ($oldStatus === 'Rejected') {
            if (!in_array($newStatus, ['Draft', 'Rejected'])) $valid = false;
        } elseif (in_array($oldStatus, ['Cancelled', 'Dispatched', 'Closed'])) {
            if ($newStatus !== $oldStatus) $valid = false;
        }

        if (!$valid) {
            return response()->json(['success' => false, 'message' => 'Invalid status transition from ' . $oldStatus . ' to ' . $newStatus], 422);
        }

        // Brand & Credit Limit Validation on Approval
        if ($newStatus === 'Approved') {
            if (empty($salesOrder->brand_id) || !$salesOrder->brand) {
                return response()->json([
                    'success' => false,
                    'message' => "Approval Blocked! Please select a Brand for Sales Order '{$salesOrder->so_no}' before approving."
                ], 422);
            }

            $customer = $salesOrder->customer;
            if ($customer && (float)($customer->credit_limit ?? 0) > 0) {
                $check = $customer->getCreditLimitStatus($salesOrder->total_amount ?? 0);
                if ($check['has_limit'] && $check['exceeded']) {
                    return response()->json([
                        'success' => false,
                        'credit_limit_exceeded' => true,
                        'message' => "Approval Blocked! Customer '{$customer->name}' has exceeded Credit Limit (₹" . number_format($check['credit_limit'], 2) . "). Current Outstanding: ₹" . number_format($check['current_outstanding'], 2) . ", Order Amount: ₹" . number_format($salesOrder->total_amount ?? 0, 2) . " (Exceeded by ₹" . number_format($check['exceeded_by'], 2) . "). Please clear pending dues or increase Credit Limit in Customer Master before approving!"
                    ], 422);
                }
            }
        }

        DB::beginTransaction();
        try {
            $salesOrder->status = $newStatus;
            
            if ($newStatus === 'Approved' && $oldStatus !== 'Approved') {
                $salesOrder->approved_by = auth()->id();
                $salesOrder->approved_date = now();
            }

            $salesOrder->save();
            DB::commit();
            $logDesc = "Sales Order {$salesOrder->so_no} status changed from {$oldStatus} to {$newStatus} by " . (auth()->user()->name ?? 'User');
            addLog('update_status', 'Sale Order Status', 'sales_orders', $id, ['old_status' => $oldStatus], $salesOrder->toArray(), $logDesc);
            return response()->json(['success' => true, 'message' => 'Status updated successfully']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function bulkUpdateStatus(Request $request)
    {
        $request->validate([
            'status' => 'required|string|in:Closed,Cancelled,Approved',
            'select_all_matching' => 'nullable|boolean',
            'so_ids' => 'required_without:select_all_matching|array',
            'so_ids.*' => 'integer|exists:sales_orders,id'
        ]);

        $status = $request->status;

        if ($request->boolean('select_all_matching')) {
            $query = $this->buildSalesOrderQuery($request, true);
            $orders = $query->get();
        } else {
            $soIds = $request->input('so_ids', []);
            $orders = SalesOrder::whereIn('id', $soIds)->get();
        }

        if ($orders->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'No sales orders found.'], 404);
        }

        $updatedCount = 0;
        $skipped = [];

        DB::beginTransaction();
        try {
            foreach ($orders as $so) {
                if ($status === 'Closed') {
                    if (in_array($so->status, ['Dispatched', 'Cancelled', 'Closed'])) {
                        $skipped[] = "{$so->so_no} ({$so->status})";
                        continue;
                    }
                } elseif ($status === 'Approved') {
                    if (empty($so->brand_id) || !$so->brand) {
                        $skipped[] = "{$so->so_no} (Brand not selected)";
                        continue;
                    }
                }

                $oldStatus = $so->status;
                $so->status = $status;
                $so->updated_by = auth()->id();
                $so->save();

                if ($updatedCount < 100) {
                    $logDesc = "Sales Order {$so->so_no} status changed from {$oldStatus} to {$status} via Bulk Action by " . (auth()->user()->name ?? 'User');
                    addLog('bulk_status_update', 'Sales Order Status', 'sales_orders', $so->id, [
                        'old_status' => $oldStatus,
                        'new_status' => $status,
                    ], $so->toArray(), $logDesc);
                }

                $updatedCount++;
            }

            if ($updatedCount >= 100) {
                $batchDesc = "Batch update: {$updatedCount} Sales Orders marked as {$status} via Bulk Action by " . (auth()->user()->name ?? 'User');
                addLog('bulk_status_update', 'Sales Order Status Batch', 'sales_orders', null, [
                    'total_records_updated' => $updatedCount,
                    'status' => $status,
                ], null, $batchDesc);
            }

            DB::commit();

            $msg = "Successfully updated {$updatedCount} Sales Order(s) to {$status}.";
            if (!empty($skipped)) {
                $msg .= " (Skipped " . count($skipped) . " already finished/cancelled orders: " . implode(', ', array_slice($skipped, 0, 3)) . (count($skipped) > 3 ? '...' : '') . ")";
            }

            return response()->json([
                'success' => true,
                'message' => $msg,
                'updated_count' => $updatedCount,
                'skipped_count' => count($skipped)
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to bulk update sales orders: ' . $e->getMessage()
            ], 500);
        }
    }

    public function downloadPdf($id)
    {
        $salesOrder = SalesOrder::with([
            'customer.state',
            'customer.city',
            'salesAgent',
            'items.brandCategory',
            'items.item',
            'items.uom',
            'items.size',
            'items.color'
        ])->findOrFail($id);

        $setting = Setting::with(['state', 'city'])->first();

        $taxSummary = [];
        foreach ($salesOrder->items as $item) {
            $hsn = $item->hsn_sac ?: 'N/A';
            if (!isset($taxSummary[$hsn])) {
                $taxSummary[$hsn] = [
                    'hsn' => $hsn,
                    'taxable_value' => 0,
                    'cgst_rate' => $salesOrder->cgst_percent,
                    'cgst_amount' => 0,
                    'sgst_rate' => $salesOrder->sgst_percent,
                    'sgst_amount' => 0,
                    'igst_rate' => $salesOrder->igst_percent,
                    'igst_amount' => 0,
                ];
            }
            $taxSummary[$hsn]['taxable_value'] += $item->amount;
        }

        foreach ($taxSummary as &$summary) {
            $summary['cgst_amount'] = ($summary['taxable_value'] * $summary['cgst_rate']) / 100;
            $summary['sgst_amount'] = ($summary['taxable_value'] * $summary['sgst_rate']) / 100;
            $summary['igst_amount'] = ($summary['taxable_value'] * $summary['igst_rate']) / 100;
        }

        $totalInWords = numberToWords($salesOrder->total_amount);
        $totalTaxInWords = numberToWords($salesOrder->tax_amount);

        $pdf = Pdf::loadView('sales_order.pdf', compact('salesOrder', 'setting', 'taxSummary', 'totalInWords', 'totalTaxInWords'));
        $pdf->setPaper('A4', 'portrait');

        $safeSoNo = str_replace(['/', '\\'], '_', $salesOrder->so_no);
        // return view('sales_order.pdf', compact('salesOrder', 'setting', 'taxSummary', 'totalInWords', 'totalTaxInWords'));
        return $pdf->stream('Sales_Order_' . $safeSoNo . '.pdf');
    }

    public function print($id)
    {
        $salesOrder = SalesOrder::with([
            'customer.state',
            'customer.city',
            'salesAgent',
            'items.brandCategory',
            'items.item',
            'items.uom',
            'items.size',
            'items.color'
        ])->findOrFail($id);

        $setting = Setting::with(['state', 'city'])->first();

        $taxSummary = [];
        foreach ($salesOrder->items as $item) {
            $hsn = $item->hsn_sac ?: 'N/A';
            if (!isset($taxSummary[$hsn])) {
                $taxSummary[$hsn] = [
                    'hsn' => $hsn,
                    'taxable_value' => 0,
                    'cgst_rate' => $salesOrder->cgst_percent,
                    'cgst_amount' => 0,
                    'sgst_rate' => $salesOrder->sgst_percent,
                    'sgst_amount' => 0,
                    'igst_rate' => $salesOrder->igst_percent,
                    'igst_amount' => 0,
                ];
            }
            $taxSummary[$hsn]['taxable_value'] += $item->amount;
        }

        foreach ($taxSummary as &$summary) {
            $summary['cgst_amount'] = ($summary['taxable_value'] * $summary['cgst_rate']) / 100;
            $summary['sgst_amount'] = ($summary['taxable_value'] * $summary['sgst_rate']) / 100;
            $summary['igst_amount'] = ($summary['taxable_value'] * $summary['igst_rate']) / 100;
        }

        $totalInWords = numberToWords($salesOrder->total_amount);
        $totalTaxInWords = numberToWords($salesOrder->tax_amount);

        $is_print = true;
        return view('sales_order.pdf', compact('salesOrder', 'setting', 'taxSummary', 'totalInWords', 'totalTaxInWords', 'is_print'));
    }

    public function picklist($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view_details sales-order')) {
            return unauthorizedRedirect();
        }
        $data = $this->buildPicklistData($id);
        $data['is_print'] = true;
        return view('sales_order.picklist', $data);
    }

    public function picklistPdf($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view_details sales-order')) {
            return unauthorizedRedirect();
        }
        $data = $this->buildPicklistData($id);
        $data['is_print'] = false;

        $pdf = Pdf::loadView('sales_order.picklist', $data);
        $pdf->setPaper('A4', 'landscape');

        $safeSoNo = str_replace(['/', '\\'], '_', $data['salesOrder']->so_no);
        return $pdf->stream('Picklist_' . $safeSoNo . '.pdf');
    }

    private function buildPicklistData($id): array
    {
        $salesOrder = SalesOrder::with([
            'customer.state',
            'customer.city',
            'brand',
            'store',
            'items.brandCategory',
            'items.item.brand',
            'items.item.style',
            'items.color',
            'items.size',
            'items.stockEntryItem',
        ])->findOrFail($id);

        $setting = Setting::with(['state', 'city'])->first();
        $allBrands = \App\Models\Brand::all();
        $brandsByCode = $allBrands->keyBy(fn($b) => trim((string) $b->code));
        $stylesByCode = \App\Models\Style::all()->keyBy(fn($s) => trim((string) $s->code));

        $artNos = [];
        $skus = [];
        foreach ($salesOrder->items as $item) {
            if (!empty($item->art_no) && $item->art_no !== '-') {
                $baseArt = trim((string) $item->art_no);
                $artNos[] = $baseArt;
                $apiColor = trim((string) ($item->api_color ?? ''));
                if ($apiColor !== '' && strpos($baseArt, '-') === false) {
                    $artNos[] = $baseArt . '-' . $apiColor;
                }
            }
            if (!empty($item->sku)) {
                $skus[] = trim((string) $item->sku);
            }
        }
        $artNos = array_values(array_unique($artNos));
        $skus = array_values(array_unique($skus));

        // Fetch live FG rack stock ordered by rack location ASC, then FIFO id ASC
        $stockPool = [];
        $stockPoolFallback = [];
        if (!empty($artNos) || !empty($skus)) {
            $stockQuery = DB::table('stock_entry_items')
                ->leftJoin('store_locations', 'stock_entry_items.store_location_id', '=', 'store_locations.id')
                ->select(
                    'stock_entry_items.id',
                    'stock_entry_items.art_no',
                    'stock_entry_items.sku',
                    'stock_entry_items.size',
                    'stock_entry_items.sleeve_type',
                    'stock_entry_items.finished_item_code',
                    'stock_entry_items.color_id',
                    'stock_entry_items.store_location_id',
                    DB::raw("COALESCE(NULLIF(TRIM(store_locations.store_location), ''), 'Unassigned') as rack_no"),
                    DB::raw('(stock_entry_items.qty_in - COALESCE(stock_entry_items.qty_out, 0)) as avail_qty')
                )
                ->where('stock_entry_items.stock_type', 'finished_goods')
                ->whereNull('stock_entry_items.deleted_at')
                ->where(function ($q) use ($artNos, $skus) {
                    if (!empty($artNos)) {
                        $q->whereIn('stock_entry_items.art_no', $artNos);
                    }
                    if (!empty($skus)) {
                        $q->orWhereIn('stock_entry_items.sku', $skus);
                    }
                });

            if (!empty($salesOrder->store_id)) {
                $this->applyStoreStockFilter($stockQuery, (int) $salesOrder->store_id, 'stock_entry_items.store_type_id');
            }

            $stockRows = $stockQuery
                ->orderByRaw("CASE WHEN store_locations.store_location IS NULL OR store_locations.store_location = '' THEN 1 ELSE 0 END")
                ->orderBy('store_locations.store_location', 'asc')
                ->orderBy('stock_entry_items.id', 'asc')
                ->get();

            $rackGrouped = [];
            $rackGroupedFallback = [];
            foreach ($stockRows as $sr) {
                $artKey = strtoupper(trim((string) $sr->art_no));
                $sizeKey = strtoupper(trim((string) $sr->size));
                $srSleeve = $this->normalizePicklistSleeve($sr->sleeve_type ?? '');
                if ($srSleeve === '') {
                    $srSleeve = $this->resolveSleeveFromCode($sr->finished_item_code ?? '');
                }

                $keyArtSleeveSize = $artKey . '|' . $srSleeve . '|' . $sizeKey;
                $keyArtSize = $artKey . '|' . $sizeKey;
                $rk = (string) $sr->rack_no;

                if (!isset($rackGrouped[$keyArtSleeveSize][$rk])) {
                    $rackGrouped[$keyArtSleeveSize][$rk] = [
                        'rack_no' => $rk,
                        'avail_qty' => 0.0,
                        'color_id' => $sr->color_id,
                        'sku' => $sr->sku,
                    ];
                }
                $rackGrouped[$keyArtSleeveSize][$rk]['avail_qty'] += (float) $sr->avail_qty;

                if (!isset($rackGroupedFallback[$keyArtSize][$rk])) {
                    $rackGroupedFallback[$keyArtSize][$rk] = [
                        'rack_no' => $rk,
                        'avail_qty' => 0.0,
                        'color_id' => $sr->color_id,
                        'sku' => $sr->sku,
                    ];
                }
                $rackGroupedFallback[$keyArtSize][$rk]['avail_qty'] += (float) $sr->avail_qty;
            }

            $sortSlots = static function (array $grouped): array {
                $pool = [];
                foreach ($grouped as $k => $slots) {
                    $slotList = array_values(array_filter($slots, fn($s) => ($s['avail_qty'] ?? 0) > 0));
                    if (empty($slotList)) {
                        continue;
                    }
                    usort($slotList, function ($a, $b) {
                        $aUn = ($a['rack_no'] === 'Unassigned') ? 1 : 0;
                        $bUn = ($b['rack_no'] === 'Unassigned') ? 1 : 0;
                        if ($aUn !== $bUn) {
                            return $aUn <=> $bUn;
                        }
                        $qtyCmp = $b['avail_qty'] <=> $a['avail_qty'];
                        if ($qtyCmp !== 0) {
                            return $qtyCmp;
                        }
                        return strnatcasecmp($a['rack_no'], $b['rack_no']);
                    });
                    $pool[$k] = $slotList;
                }
                return $pool;
            };

            $stockPool = $sortSlots($rackGrouped);
            $stockPoolFallback = $sortSlots($rackGroupedFallback);
        }

        // Fetch live Production WIP balance per art_no + size
        $wipPool = [];
        if (!empty($artNos)) {
            $wipRows = DB::table('production_receipt_items')
                ->join('production_receipts', 'production_receipt_items.production_receipt_id', '=', 'production_receipts.id')
                ->select(
                    'production_receipt_items.art_no',
                    'production_receipt_items.size',
                    DB::raw('SUM(GREATEST(COALESCE(production_receipt_items.balance_qty, 0), 0)) as wip_qty')
                )
                ->whereIn('production_receipt_items.art_no', $artNos)
                ->groupBy('production_receipt_items.art_no', 'production_receipt_items.size')
                ->get();

            foreach ($wipRows as $wr) {
                $k = strtoupper(trim((string) $wr->art_no)) . '|' . strtoupper(trim((string) $wr->size));
                $wipPool[$k] = (float) $wr->wip_qty;
            }
        }


        $jobCardArtNos = [];
        if (!empty($artNos)) {
            $jcArtRows = DB::table('job_card_fabric_details')
                ->join('job_card_entries', 'job_card_fabric_details.job_card_entry_id', '=', 'job_card_entries.id')
                ->whereNull('job_card_entries.deleted_at')
                ->where(function ($q) use ($artNos) {
                    $q->whereIn('job_card_fabric_details.art_no', $artNos)
                      ->orWhereIn('job_card_fabric_details.fg_art_no', $artNos);
                })
                ->select('job_card_fabric_details.art_no', 'job_card_fabric_details.fg_art_no')
                ->get();
            foreach ($jcArtRows as $jr) {
                if (!empty($jr->art_no)) {
                    $jobCardArtNos[strtoupper(trim((string) $jr->art_no))] = true;
                }
                if (!empty($jr->fg_art_no)) {
                    $jobCardArtNos[strtoupper(trim((string) $jr->fg_art_no))] = true;
                }
            }
        }

        // Check Raw Material stock per art_no (production not started yet -> Fabric)
        $rawMaterialArtNos = [];
        if (!empty($artNos)) {
            $rmArtRows = DB::table('stock_entry_items')
                ->where('stock_type', 'raw_material')
                ->whereNull('deleted_at')
                ->whereRaw('(qty_in - COALESCE(qty_out, 0)) > 0')
                ->whereIn('art_no', $artNos)
                ->distinct()
                ->pluck('art_no');
            foreach ($rmArtRows as $rmArt) {
                if (!empty($rmArt)) {
                    $rawMaterialArtNos[strtoupper(trim((string) $rmArt))] = true;
                }
            }
        }

        $isOrderClosed = in_array($salesOrder->status, ['Closed', 'Cancelled'], true);
        $allSizes = [];
        $brandGroups = [];
        $brandSummary = [];
        $totalOrderQty = 0;
        $totalReadyQty = 0;
        $totalWipQty = 0;
        $totalFabricQty = 0;
        $totalClosedQty = 0;
        $rackList = [];

        foreach ($salesOrder->items as $item) {
            $meta = $this->resolvePicklistItemMeta($item, $salesOrder, $allBrands, $brandsByCode, $stylesByCode);
            $brandName = $meta['brand_name'];
            $artNo = $meta['art_no'];
            $description = $meta['description'];
            $sizeLabel = $meta['size'];
            $itemSleeve = $this->normalizePicklistSleeve($meta['sleeve'] ?? '');
            $orderQty = (float) ($item->qty ?? 0);

            if ($sizeLabel !== '' && $sizeLabel !== '-') {
                $allSizes[$sizeLabel] = $sizeLabel;
            }

            if (!isset($brandSummary[$brandName])) {
                $brandSummary[$brandName] = [
                    'brand' => $brandName,
                    'order_qty' => 0,
                    'ready_qty' => 0,
                    'wip_qty' => 0,
                    'fabric_qty' => 0,
                    'closed_qty' => 0,
                ];
            }
            $brandSummary[$brandName]['order_qty'] += $orderQty;
            $totalOrderQty += $orderQty;

            $remaining = $orderQty;
            $artKey = strtoupper(trim($artNo));
            $sizeKey = strtoupper(trim($sizeLabel));
            $keyArtSize = $artKey . '|' . $sizeKey;
            $keyArtSleeveSize = $artKey . '|' . $itemSleeve . '|' . $sizeKey;
            $keyArtUntypedSize = $artKey . '||' . $sizeKey;

            unset($matchedPool);
            $matchedPool = null;
            $matchedPoolKey = null;
            if (!empty($stockPool[$keyArtSleeveSize])) {
                $matchedPool = &$stockPool;
                $matchedPoolKey = $keyArtSleeveSize;
            } elseif ($itemSleeve === '' && !empty($stockPoolFallback[$keyArtSize])) {
                $matchedPool = &$stockPoolFallback;
                $matchedPoolKey = $keyArtSize;
            } elseif ($itemSleeve !== '' && !empty($stockPool[$keyArtUntypedSize])) {
                $matchedPool = &$stockPool;
                $matchedPoolKey = $keyArtUntypedSize;
            }

            // 1. Allocate Ready Stock across multiple racks and collect all available store locations
            if (!$isOrderClosed && $remaining > 0 && $matchedPool !== null && !empty($matchedPool[$matchedPoolKey])) {
                $readyForItem = 0.0;
                $availRacksForLine = [];

                foreach ($matchedPool[$matchedPoolKey] as &$rackSlot) {
                    if ($rackSlot['avail_qty'] <= 0) {
                        continue;
                    }
                    $rkName = (string) $rackSlot['rack_no'];
                    $availRacksForLine[$rkName] = ($availRacksForLine[$rkName] ?? 0.0) + (float) $rackSlot['avail_qty'];

                    if ($remaining > 0) {
                        $take = min($remaining, $rackSlot['avail_qty']);
                        $rackSlot['avail_qty'] -= $take;
                        $remaining -= $take;
                        $readyForItem += $take;
                    }
                }
                unset($rackSlot);

                if ($readyForItem > 0) {
                    // Prefer named racks when available; keep Unassigned only if no named racks exist
                    $namedRacks = array_filter(
                        $availRacksForLine,
                        fn($qty, $rk) => $rk !== 'Unassigned',
                        ARRAY_FILTER_USE_BOTH
                    );
                    $displayRacks = !empty($namedRacks) ? $namedRacks : $availRacksForLine;

                    uksort($displayRacks, function ($a, $b) {
                        $aUn = ($a === 'Unassigned') ? 1 : 0;
                        $bUn = ($b === 'Unassigned') ? 1 : 0;
                        if ($aUn !== $bUn) {
                            return $aUn <=> $bUn;
                        }
                        return strnatcasecmp((string) $a, (string) $b);
                    });

                    $rackGroupKey = implode('|', array_keys($displayRacks));

                    $this->appendPicklistMatrixRow(
                        $brandGroups,
                        $brandName,
                        $artNo,
                        $description,
                        $rackGroupKey,
                        'Ready',
                        $sizeLabel,
                        $readyForItem,
                        $displayRacks
                    );
                    $brandSummary[$brandName]['ready_qty'] += $readyForItem;
                    $totalReadyQty += $readyForItem;
                    foreach (array_keys($displayRacks) as $rkName) {
                        $rackList[$rkName] = $rkName;
                    }
                }
            }

            // 2. Allocate remaining to Closed or WIP
            if ($remaining > 0) {
                if ($isOrderClosed) {
                    $this->appendPicklistMatrixRow(
                        $brandGroups,
                        $brandName,
                        $artNo,
                        $description,
                        '-',
                        'Closed',
                        $sizeLabel,
                        $remaining
                    );
                    $brandSummary[$brandName]['closed_qty'] += $remaining;
                    $totalClosedQty += $remaining;
                } else {
                    $upperArt = strtoupper(trim($artNo));
                    $prodWipAvail = $wipPool[$keyArtSize] ?? 0;
                    $hasWipStarted = ($prodWipAvail > 0) || isset($jobCardArtNos[$upperArt]);

                    if (!$hasWipStarted && isset($rawMaterialArtNos[$upperArt])) {
                        $this->appendPicklistMatrixRow(
                            $brandGroups,
                            $brandName,
                            $artNo,
                            $description,
                            'Raw Material',
                            'Fabric',
                            $sizeLabel,
                            $remaining
                        );
                        $brandSummary[$brandName]['fabric_qty'] += $remaining;
                        $totalFabricQty += $remaining;
                    } else {
                        if ($prodWipAvail > 0) {
                            $wipPool[$keyArtSize] = max(0, $prodWipAvail - $remaining);
                        }
                        $this->appendPicklistMatrixRow(
                            $brandGroups,
                            $brandName,
                            $artNo,
                            $description,
                            'Production',
                            'WIP',
                            $sizeLabel,
                            $remaining
                        );
                        $brandSummary[$brandName]['wip_qty'] += $remaining;
                        $totalWipQty += $remaining;
                    }
                }
            }
        }

        // Sort sizes naturally (e.g., 36, 38, 40, 42, 44)
        $sizes = array_values($allSizes);
        usort($sizes, function ($a, $b) {
            return strnatcasecmp((string) $a, (string) $b);
        });

        // Sort rows inside each brand by Rack No. ASC, then Art No. ASC
        foreach ($brandGroups as &$group) {
            usort($group['rows'], function ($a, $b) {
                $rackCmp = strnatcasecmp($a['rack_no'], $b['rack_no']);
                if ($rackCmp !== 0) {
                    return $rackCmp;
                }
                return strnatcasecmp($a['art_no'], $b['art_no']);
            });
        }
        unset($group);

        $pcsPerBox = 44;
        $boxesNeeded = $totalReadyQty > 0 ? (int) ceil($totalReadyQty / $pcsPerBox) : 0;

        $sampleRacks = array_slice(array_values(array_filter($rackList, fn($r) => $r !== 'Unassigned' && $r !== '-')), 0, 3);

        return compact(
            'salesOrder',
            'setting',
            'brandGroups',
            'brandSummary',
            'sizes',
            'totalOrderQty',
            'totalReadyQty',
            'totalWipQty',
            'totalFabricQty',
            'totalClosedQty',
            'pcsPerBox',
            'boxesNeeded',
            'sampleRacks'
        );
    }

    private function resolvePicklistItemMeta($item, $salesOrder, $allBrands, $brandsByCode, $stylesByCode): array
    {
        $codeToParse = '';
        if ($item->stockEntryItem && !empty($item->stockEntryItem->finished_item_code)) {
            $codeToParse = $item->stockEntryItem->finished_item_code;
        } elseif (!empty($item->getAttributes()['item_name']) || !empty($item->item_name)) {
            $codeToParse = formatStockItemName($item->getAttributes()['item_name'] ?? $item->item_name);
        } else {
            $codeToParse = $item->finished_item_code ?? '';
        }

        $brandName = '';
        $styleName = '';
        $sleeve = '';

        if ($item->item) {
            $brandName = $item->item->brand ? $item->item->brand->brand_name : ($item->brandCategory ? $item->brandCategory->name : '');
            $styleName = $item->item->style ? $item->item->style->style_name : $item->item->name;
        } elseif ($item->stockEntryItem && $item->stockEntryItem->item) {
            $seItem = $item->stockEntryItem->item;
            $brandName = $seItem->brand ? $seItem->brand->brand_name : ($seItem->brandCategory ? $seItem->brandCategory->name : '');
            $styleName = $seItem->style ? $seItem->style->style_name : $seItem->name;
        }

        if (!empty($item->sleeve)) {
            $sleeveVal = is_array($item->sleeve) ? ($item->sleeve[0] ?? '') : $item->sleeve;
            $sleeveUpper = strtoupper(trim((string) $sleeveVal));
            $sleeve = match ($sleeveUpper) {
                'FULL', 'F/S', 'FS' => 'F/S',
                'HALF', 'H/S', 'HS' => 'H/S',
                default => trim((string) $sleeveVal),
            };
        }

        if (!empty($codeToParse) && $codeToParse !== '-') {
            $parts = explode('-', $codeToParse);
            if (count($parts) >= 2) {
                $dbBrand = $brandsByCode[trim($parts[0])] ?? null;
                $dbStyle = $stylesByCode[trim($parts[1])] ?? null;
                if ($dbBrand && $dbStyle) {
                    $brandName = $dbBrand->brand_name;
                    $styleName = $dbStyle->style_name;
                    if (empty($sleeve) && isset($parts[2])) {
                        $sv = strtoupper(trim($parts[2]));
                        $sleeve = in_array($sv, ['FULL', 'F/S', 'FS'], true) ? 'F/S' : (in_array($sv, ['HALF', 'H/S', 'HS'], true) ? 'H/S' : trim($parts[2]));
                    }
                }
            }
        }

        $artNoRaw = strtoupper(trim((string) ($item->art_no ?? '')));
        if (empty($brandName) && !empty($artNoRaw) && $artNoRaw !== '-') {
            $sortedBrands = $allBrands->filter(fn($b) => !empty(trim((string) $b->code)))
                ->sortByDesc(fn($b) => strlen(trim((string) $b->code)));
            foreach ($sortedBrands as $b) {
                $bCode = strtoupper(trim((string) $b->code));
                if (str_starts_with($artNoRaw, $bCode)) {
                    $rest = substr($artNoRaw, strlen($bCode));
                    if ($rest === '' || preg_match('/^[\d\-\s\/]/', $rest)) {
                        $brandName = $b->brand_name;
                        break;
                    }
                }
            }
        }

        if (empty($brandName)) {
            $brandName = $salesOrder->brand->brand_name ?? 'General';
        }

        $description = trim((string) $sleeve);

        $size = trim((string) ($item->size->name ?? $item->stockEntryItem->size ?? $item->size_id ?? '-'));
        $artNo = trim((string) ($item->art_no ?: '-'));
        $apiColor = trim((string) ($item->api_color ?? ''));
        if ($artNo !== '' && $artNo !== '-' && $apiColor !== '' && strpos($artNo, '-') === false) {
            $artNo .= '-' . $apiColor;
        }

        return [
            'brand_name' => $brandName,
            'art_no' => $artNo,
            'description' => $description ?: '-',
            'size' => $size,
            'sleeve' => $this->normalizePicklistSleeve($sleeve),
        ];
    }

    private function normalizePicklistSleeve(?string $slv): string
    {
        $u = strtoupper(trim((string) $slv));
        if ($u === '') {
            return '';
        }
        if (in_array($u, ['FULL', 'F/S', 'FS', 'FULL SLEEVE', 'F/S SLEEVE'], true)) {
            return 'F/S';
        }
        if (in_array($u, ['HALF', 'H/S', 'HS', 'HALF SLEEVE', 'H/S SLEEVE'], true)) {
            return 'H/S';
        }
        return $u;
    }

    private function resolveSleeveFromCode(?string $code): string
    {
        if (empty($code) || $code === '-') {
            return '';
        }
        $parts = explode('-', $code);
        if (count($parts) >= 3) {
            return $this->normalizePicklistSleeve($parts[2]);
        }
        return '';
    }

    private function appendPicklistMatrixRow(
        array &$brandGroups,
        string $brandName,
        string $artNo,
        string $description,
        string $rackNo,
        string $status,
        string $sizeLabel,
        float $qty,
        array $rackAvail = []
    ): void {
        if (!isset($brandGroups[$brandName])) {
            $brandGroups[$brandName] = [
                'brand_name' => $brandName,
                'total_qty' => 0,
                'ready_qty' => 0,
                'wip_qty' => 0,
                'fabric_qty' => 0,
                'closed_qty' => 0,
                'rows' => [],
            ];
        }

        $rowKey = md5($artNo . '|' . $description . '|' . $rackNo . '|' . $status);
        if (!isset($brandGroups[$brandName]['rows'][$rowKey])) {
            $brandGroups[$brandName]['rows'][$rowKey] = [
                'art_no' => $artNo,
                'description' => $description,
                'rack_no' => $rackNo,
                'rack_avail_by_size' => [],
                'status' => $status,
                'sizes' => [],
                'qty' => 0,
            ];
        }

        $brandGroups[$brandName]['rows'][$rowKey]['sizes'][$sizeLabel] =
            ($brandGroups[$brandName]['rows'][$rowKey]['sizes'][$sizeLabel] ?? 0) + $qty;
        $brandGroups[$brandName]['rows'][$rowKey]['qty'] += $qty;

        if (!empty($rackAvail)) {
            if (!isset($brandGroups[$brandName]['rows'][$rowKey]['rack_avail_by_size'][$sizeLabel])) {
                $brandGroups[$brandName]['rows'][$rowKey]['rack_avail_by_size'][$sizeLabel] = $rackAvail;
            }
            $combinedRacks = [];
            foreach ($brandGroups[$brandName]['rows'][$rowKey]['rack_avail_by_size'] as $sizeRacks) {
                foreach ($sizeRacks as $rk => $avail) {
                    $combinedRacks[$rk] = ($combinedRacks[$rk] ?? 0.0) + (float) $avail;
                }
            }
            $formatted = [];
            foreach ($combinedRacks as $rk => $avail) {
                $formatted[] = $rk === 'Unassigned' ? 'Unassigned' : ($rk . ' (' . rtrim(rtrim(number_format($avail, 2, '.', ''), '0'), '.') . ')');
            }
            $brandGroups[$brandName]['rows'][$rowKey]['rack_no'] = implode(', ', $formatted);
        }

        $brandGroups[$brandName]['total_qty'] += $qty;
        if ($status === 'Ready') {
            $brandGroups[$brandName]['ready_qty'] += $qty;
        } elseif ($status === 'WIP') {
            $brandGroups[$brandName]['wip_qty'] += $qty;
        } elseif ($status === 'Fabric') {
            $brandGroups[$brandName]['fabric_qty'] += $qty;
        } else {
            $brandGroups[$brandName]['closed_qty'] += $qty;
        }
    }

    public function getFinishedItemDetails($code, $color_id)
    {
        $stockItem = DB::table('stock_entry_items')->where('finished_item_code', $code)->where('color_id', $color_id)->where('stock_type', 'finished_goods')->whereNull('deleted_at')->select('item_id', 'art_no', 'size', 'price', 'uom_id', DB::raw('SUM(qty_in - qty_out) as balance'))->groupBy('item_id', 'art_no', 'size', 'price', 'uom_id')->first();

        if ($stockItem) {
            $item = Item::find($stockItem->item_id);
            $color = Color::find($color_id);
            return response()->json([
                'success' => true,
                'data' => [
                    'art_no' => $stockItem->art_no,
                    'size' => $stockItem->size,
                    'mrp' => $stockItem->price,
                    'uom_id' => $stockItem->uom_id,
                    'balance' => max(0, (float)$stockItem->balance),
                    'color_name' => $color ? $color->color_name : 'No Color',
                    'sleeve' => str_contains($code, 'F/S') || str_contains($code, 'Full') ? 'Full' : (str_contains($code, 'H/S') || str_contains($code, 'Half') ? 'Half' : 'Full')
                ]
            ]);
        }

        return response()->json(['success' => false, 'message' => 'Item not found in stock']);
    }

    private function applyBrandPrefixFilter($query, $brandId, bool $includeMerged = false)
    {
        if (empty($brandId)) {
            return;
        }
        $brandIds = $includeMerged
            ? \App\Http\Controllers\SalesInvoiceController::getCompatibleBrandIds($brandId)
            : [(int) $brandId];
        $brands = Brand::whereIn('id', $brandIds)->get();
        if ($brands->isEmpty()) {
            return;
        }
        $query->where(function ($outer) use ($brands, $includeMerged) {
            foreach ($brands as $brand) {
                if (empty($brand->code)) {
                    continue;
                }
                $bCode = strtoupper(trim($brand->code));
                $outer->orWhere(function ($q) use ($bCode, $includeMerged) {
                    if ($bCode === 'CB') {
                        $q->where(function ($sub) {
                            $sub->where('stock_entry_items.finished_item_code', 'LIKE', 'CB-%')
                                ->orWhere('stock_entry_items.finished_item_code', 'LIKE', 'CB -%');
                        });
                        if (!$includeMerged) {
                            $q->where('stock_entry_items.finished_item_code', 'NOT LIKE', 'CBC-%');
                        }
                    } elseif ($bCode === 'CF') {
                        $q->where(function ($sub) {
                            $sub->where('stock_entry_items.finished_item_code', 'LIKE', 'CF-%')
                                ->orWhere('stock_entry_items.finished_item_code', 'LIKE', 'CF -%');
                        });
                        if (!$includeMerged) {
                            $q->where('stock_entry_items.finished_item_code', 'NOT LIKE', 'CFC-%');
                        }
                    } elseif ($bCode === 'CBC') {
                        $q->where(function ($sub) {
                            $sub->where('stock_entry_items.finished_item_code', 'LIKE', 'CBC-%')
                                ->orWhere('stock_entry_items.finished_item_code', 'LIKE', 'CBC -%');
                        });
                    } elseif ($bCode === 'CFC') {
                        $q->where(function ($sub) {
                            $sub->where('stock_entry_items.finished_item_code', 'LIKE', 'CFC-%')
                                ->orWhere('stock_entry_items.finished_item_code', 'LIKE', 'CFC -%');
                        });
                    } elseif ($bCode === 'CC') {
                        $q->where(function ($sub) {
                            $sub->where('stock_entry_items.finished_item_code', 'LIKE', 'CC-%')
                                ->orWhere('stock_entry_items.finished_item_code', 'LIKE', 'CC -%');
                        })->where('stock_entry_items.finished_item_code', 'NOT LIKE', 'CFC-%');
                        if (!$includeMerged) {
                            $q->where('stock_entry_items.finished_item_code', 'NOT LIKE', 'CDC-%');
                        }
                    } elseif ($bCode === 'CDW' || $bCode === 'CD') {
                        $q->where(function ($sub) {
                            $sub->where('stock_entry_items.finished_item_code', 'LIKE', 'CDW-%')
                                ->orWhere('stock_entry_items.finished_item_code', 'LIKE', 'CD-%');
                        });
                    } else {
                        $q->where(function ($sub) use ($bCode) {
                            $sub->where('stock_entry_items.finished_item_code', 'LIKE', "{$bCode}-%")
                                ->orWhere('stock_entry_items.finished_item_code', 'LIKE', "{$bCode} -%");
                        });
                    }
                });
            }
        });
    }

    public function getFinishedItemStock(Request $request)
    {
        $code = $request->code;
        $itemCode = $request->item_code;
        $soId = $request->so_id;
        $sleeveType = $request->sleeve_type;
        $size = $request->size;
		$artNo = $request->art_no;
		$brandId = $request->brand_id;
        $rawStoreIds = $request->input('store_ids', $request->store_id);
        if (is_array($rawStoreIds)) {
            $storeIds = array_values(array_unique(array_filter(array_map('intval', $rawStoreIds))));
        } elseif (is_string($rawStoreIds) && str_contains($rawStoreIds, ',')) {
            $storeIds = array_values(array_unique(array_filter(array_map('intval', explode(',', $rawStoreIds)))));
        } elseif (!empty($rawStoreIds)) {
            $storeIds = [(int)$rawStoreIds];
        } else {
            $storeIds = [];
        }
        $storeId = count($storeIds) === 1 ? $storeIds[0] : (!empty($storeIds) ? $storeIds : 0);
		
        $candidateCodes = array_filter([$code]);
        if (\Illuminate\Support\Facades\Schema::hasTable('barcode_aliases')) {
            $alias = DB::table('barcode_aliases')->where('old_barcode', $code)->first();
            if ($alias && !empty($alias->new_barcode)) {
                $candidateCodes[] = $alias->new_barcode;
            }
            $aliasRev = DB::table('barcode_aliases')->where('new_barcode', $code)->first();
            if ($aliasRev && !empty($aliasRev->old_barcode)) {
                $candidateCodes[] = $aliasRev->old_barcode;
            }
        }

        $applySleeveFilter = static function ($q, ?string $slv, string $col = 'sleeve_type'): void {
            $u = strtoupper(trim((string) $slv));
            if ($u === '') {
                return;
            }
            if (in_array($u, ['F/S', 'FULL', 'FULL SLEEVE'], true)) {
                $q->whereRaw("UPPER(TRIM({$col})) IN ('F/S', 'FULL', 'FULL SLEEVE')");
            } elseif (in_array($u, ['H/S', 'HALF', 'HALF SLEEVE'], true)) {
                $q->whereRaw("UPPER(TRIM({$col})) IN ('H/S', 'HALF', 'HALF SLEEVE')");
            } else {
                $q->where($col, $slv);
            }
        };

        $exactMatchQuery = DB::table('stock_entry_items')
            ->where(function($q) use ($candidateCodes) {
                $q->whereIn('sku', $candidateCodes)
                  ->orWhereIn('barcode', $candidateCodes);
            })
            ->where('stock_type', 'finished_goods')
            ->whereNull('deleted_at');
        $this->applyStoreStockFilter($exactMatchQuery, $storeId, 'store_type_id');
        $includeMerged = $request->boolean('include_merged');
        $compatibleBrandIds = $brandId
            ? ($includeMerged ? \App\Http\Controllers\SalesInvoiceController::getCompatibleBrandIds($brandId) : [(int) $brandId])
            : [];
        if ($brandId) {
            $exactMatchQuery->where(function($q) use ($compatibleBrandIds) {
                $q->whereIn('stock_entry_items.brand_id', $compatibleBrandIds)
                  ->orWhereExists(function($sq) use ($compatibleBrandIds) {
                      $sq->select(DB::raw(1))->from('items')->whereColumn('items.id', 'stock_entry_items.item_id')->whereIn('items.brand_id', $compatibleBrandIds);
                  });
            });
            $this->applyBrandPrefixFilter($exactMatchQuery, $brandId, $includeMerged);
        }
        if ($itemCode) {
            $exactMatchQuery->where('finished_item_code', $itemCode);
        }
        if ($sleeveType) {
            $applySleeveFilter($exactMatchQuery, $sleeveType, 'sleeve_type');
        }
        if ($size) {
            $exactMatchQuery->where('size', $size);
        }
		if ($artNo) {
            $exactMatchQuery->where('art_no', $artNo);
        }
        $exactMatch = $exactMatchQuery->first();
        if (!$exactMatch && $artNo && $size) {
            $fallbackQuery = DB::table('stock_entry_items')
                ->where('art_no', $artNo)
                ->where('size', $size)
                ->when($sleeveType, function($q) use ($sleeveType, $applySleeveFilter) {
                    $applySleeveFilter($q, $sleeveType, 'sleeve_type');
                })
                ->when($itemCode, function($q) use ($itemCode) {
                    $q->where('finished_item_code', $itemCode);
                })
                ->where('stock_type', 'finished_goods')
                ->whereNull('deleted_at');
            $this->applyStoreStockFilter($fallbackQuery, $storeId, 'store_type_id');
            $exactMatch = $fallbackQuery->first();
        }

        $query = DB::table('stock_entry_items')
            ->select('stock_entry_items.*', 'items.name as item_name', 'brands.brand_name', 'brand_categories.id as brand_cat_id')
            ->leftJoin('items', 'stock_entry_items.item_id', '=', 'items.id')
            ->leftJoin('brands', function($j) {
                $j->on('items.brand_id', '=', 'brands.id')
                  ->orOn('stock_entry_items.brand_id', '=', 'brands.id');
            })
            ->leftJoin('brand_categories', 'items.brand_category_id', '=', 'brand_categories.id')
            ->where('stock_entry_items.stock_type', 'finished_goods')
            ->whereNull('stock_entry_items.deleted_at')
            ->whereNotNull('stock_entry_items.sku')
            ->where('stock_entry_items.sku', '!=', '');
        $this->applyStoreStockFilter($query, $storeId);

        if ($brandId) {
            $query->where(function($q) use ($compatibleBrandIds) {
                $q->whereIn('stock_entry_items.brand_id', $compatibleBrandIds)
                  ->orWhereIn('items.brand_id', $compatibleBrandIds);
            });
            $this->applyBrandPrefixFilter($query, $brandId, $includeMerged);
        }

        if ($exactMatch) {
            $targetArt = $artNo ?: ($exactMatch->art_no ?? null);
            $targetSize = $size ?: ($exactMatch->size ?? null);
            $targetSleeve = $sleeveType ?: ($exactMatch->sleeve_type ?? null);

            $query->where(function($q) use ($candidateCodes, $exactMatch, $targetArt, $targetSize, $targetSleeve, $applySleeveFilter) {
                $q->whereIn('stock_entry_items.sku', $candidateCodes)
                  ->orWhereIn('stock_entry_items.barcode', $candidateCodes)
                  ->orWhere('stock_entry_items.id', $exactMatch->id);
                if (!empty($targetArt) && !empty($targetSize)) {
                    $q->orWhere(function($sub) use ($targetArt, $targetSize, $targetSleeve, $applySleeveFilter) {
                        $sub->where('stock_entry_items.art_no', $targetArt)
                            ->where('stock_entry_items.size', $targetSize);
                        if (!empty($targetSleeve)) {
                            $applySleeveFilter($sub, $targetSleeve, 'stock_entry_items.sleeve_type');
                        }
                    });
                }
            });
            if ($itemCode) {
                $query->where('finished_item_code', $itemCode);
            }
            if ($sleeveType) {
                $applySleeveFilter($query, $sleeveType, 'stock_entry_items.sleeve_type');
            }
			if ($size) {
                $query->where('size', $size);
            }
            if ($artNo) {
                $query->where('art_no', $artNo);
            }
        } else {
            $query->where(function($q) use ($code, $itemCode) {
                if ($itemCode) {
                    $q->where('finished_item_code', $itemCode);
                } else {
                    $q->where('finished_item_code', $code)
                      ->orWhere(DB::raw("REPLACE(finished_item_code, ' ', '')"), str_replace(' ', '', $code));
                }
            });
            if ($sleeveType) {
                $applySleeveFilter($query, $sleeveType, 'stock_entry_items.sleeve_type');
            }
            if ($size) {
                $query->where('size', $size);
            }
            if ($artNo) {
                $query->where('art_no', $artNo);
            }
        }

        $items = $query->select(
            'stock_entry_items.finished_item_code',
            'stock_entry_items.color_id',
            'stock_entry_items.item_id',
            'stock_entry_items.art_no',
            'stock_entry_items.size',
            DB::raw('MAX(stock_entry_items.price) as price'),
            'stock_entry_items.uom_id',
            'stock_entry_items.sleeve_type',
            'stock_entry_items.sku',
            DB::raw('MAX(stock_entry_items.store_type_id) as store_type_id'),
            DB::raw('MAX(stock_entry_items.id) as stock_entry_item_id'),
            DB::raw('SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) as balance')
        )->groupBy('stock_entry_items.finished_item_code', 'stock_entry_items.color_id', 'stock_entry_items.item_id', 'stock_entry_items.art_no', 'stock_entry_items.size', 'stock_entry_items.uom_id', 'stock_entry_items.sleeve_type', 'stock_entry_items.sku')->get();

        if ($items->isNotEmpty()) {
            $first = $items->first();
            if ($size) {
                $target = $exactMatch ? ($items->firstWhere(function($val) use ($code, $candidateCodes, $size) {
                    return (in_array($val->sku, $candidateCodes) || $val->sku === $code) && $val->size === $size;
                }) ?: $first) : ($items->firstWhere('size', $size) ?: $first);
            } else {
                $target = $exactMatch ? ($items->firstWhere(function($val) use ($code, $candidateCodes) {
                    return in_array($val->sku, $candidateCodes) || $val->sku === $code;
                }) ?: $first) : $first;
            }
            
            $item = Item::find($target->item_id);
            if (!$item && !empty($target->finished_item_code)) {
                $item = Item::where('code', $target->finished_item_code)->first();
            }
            $brandName = '';
            if ($item && $item->brand) {
                $brandName = $item->brand->brand_name;
            } elseif (!empty($target->brand_id)) {
                $b = DB::table('brands')->where('id', $target->brand_id)->first();
                if ($b) $brandName = $b->brand_name;
            }
            $itemName = $item ? $item->name : ($brandName ? $brandName . ' ' . ($target->art_no ?? '') : ($target->art_no ?? ''));

            $sizeStock = [];
            foreach ($items as $si) {
                if ($si->finished_item_code === $target->finished_item_code) {
                    $sizeStock[$si->size] = ($sizeStock[$si->size] ?? 0) + (float)$si->balance;
                }
            }
            $itemPrice = \App\Http\Controllers\SalesInvoiceController::getActiveItemPrice($target->finished_item_code, $target->art_no, $target->size);
            $priceFromMaster = $itemPrice ? true : false;
            $finalMrp = $itemPrice ? (float)$itemPrice->selling_price : 0;
            $finalPrice = $itemPrice ? (float)$itemPrice->unit_price : 0;

            $sizePrices = [];
            foreach (['36', '38', '40', '42', '44', '46', '48', '50'] as $sz) {
                $priceRec = \App\Http\Controllers\SalesInvoiceController::getActiveItemPrice($target->finished_item_code, $target->art_no, $sz);

                $sizePrices[$sz] = [
                    'mrp' => $priceRec ? (float)$priceRec->selling_price : 0,
                    'price' => $priceRec ? (float)$priceRec->unit_price : 0,
                    'is_price_from_master' => $priceRec ? true : false,
                ];
            }

            $api_color = 'A';
            if ($target->art_no) {
                $parts = explode('-', (string)$target->art_no);
                if (count($parts) > 1) {
                    $api_color = end($parts);
                }
            }

            $brandIdForResolution = $target->brand_id ?? ($item ? $item->brand_id : $brandId);
            $masterBarcode = \App\Http\Controllers\FgStockTakingController::resolveMasterBarcode(
                $target->art_no,
                (string)$target->size,
                $target->sleeve_type,
                $brandIdForResolution ? (int)$brandIdForResolution : null
            );
            $resolvedSku = !empty($masterBarcode) ? $masterBarcode : $target->sku;

            $storeStock = [];
            $bestStoreId = (int)($target->store_type_id ?? (is_array($storeId) ? ($storeId[0] ?? 3) : ($storeId ?: 3)));
            if (!empty($storeIds)) {
                $storeBreakdownQuery = DB::table('stock_entry_items')
                    ->select(DB::raw('COALESCE(store_type_id, 3) as resolved_store_id'), DB::raw('SUM(qty_in - COALESCE(qty_out, 0)) as bal'))
                    ->where('stock_type', 'finished_goods')
                    ->whereNull('deleted_at')
                    ->where(function ($q) use ($candidateCodes, $target) {
                        $q->whereIn('sku', $candidateCodes)->orWhereIn('barcode', $candidateCodes);
                        if (!empty($target->art_no) && !empty($target->size)) {
                            $q->orWhere(function ($sub) use ($target) {
                                $sub->where('art_no', $target->art_no)->where('size', $target->size);
                            });
                        }
                    });
                if (!empty($target->size)) {
                    $storeBreakdownQuery->where('size', $target->size);
                }
                if (!empty($target->art_no)) {
                    $storeBreakdownQuery->where('art_no', $target->art_no);
                }
                if (!empty($target->sleeve_type)) {
                    $applySleeveFilter($storeBreakdownQuery, $target->sleeve_type, 'sleeve_type');
                }
                $this->applyStoreStockFilter($storeBreakdownQuery, $storeId, 'store_type_id');
                $breakdownRows = $storeBreakdownQuery->groupBy('resolved_store_id')->get();
                foreach ($storeIds as $sid) {
                    $storeStock[(string)$sid] = 0;
                }
                foreach ($breakdownRows as $br) {
                    $sidKey = (string)((int)$br->resolved_store_id);
                    $storeStock[$sidKey] = max(0, round((float)$br->bal, 2));
                }
                foreach ($storeIds as $sid) {
                    if (($storeStock[(string)$sid] ?? 0) > 0) {
                        $bestStoreId = (int)$sid;
                        break;
                    }
                }
            }
            $effectiveBalance = !empty($storeStock) && isset($storeStock[(string)$bestStoreId])
                ? $storeStock[(string)$bestStoreId]
                : max(0, (float)($sizeStock[$target->size] ?? $target->balance));

            return response()->json([
                'success' => true,
                'finished_item_code' => $target->finished_item_code,
                'item_id' => $target->item_id,
                'item_name' => $itemName,
                'brand_name' => $brandName,
                'brand_cat_id' => $item ? $item->brand_category_id : null,
                'stock_entry_item_id' => $target->stock_entry_item_id ?? $target->id,
                'store_id' => $bestStoreId,
                'store_stock' => $storeStock,
                'color_id' => $target->color_id,
                'api_color' => $api_color,
                'size' => $target->size,
                'art_no' => $target->art_no,
                'price' => $finalPrice,
                'mrp' => $finalMrp,
                'is_price_from_master' => $priceFromMaster,
                'price_converted_from_mrp' => !$priceFromMaster,
                'size_prices' => $sizePrices,
                'uom_id' => $target->uom_id,
                'sleeve_type' => $target->sleeve_type,
                'sku' => $resolvedSku,
                'balance' => $effectiveBalance,
                'size_stock' => collect($sizeStock)->map(function ($stock) { return max(0, $stock); })->toArray()
            ]);
        }

        if (!empty($brandId)) {
            $otherBrandItem = DB::table('stock_entry_items')
                ->leftJoin('items', 'stock_entry_items.item_id', '=', 'items.id')
                ->leftJoin('brands', function($j) {
                    $j->on('items.brand_id', '=', 'brands.id')
                      ->orOn('stock_entry_items.brand_id', '=', 'brands.id');
                })
                ->where('stock_entry_items.stock_type', 'finished_goods')
                ->whereNull('stock_entry_items.deleted_at')
                ->where(function($q) use ($code) {
                    $q->where('stock_entry_items.sku', $code)
                      ->orWhere('stock_entry_items.barcode', $code)
                      ->orWhere('stock_entry_items.finished_item_code', $code);
                })
                ->whereNotNull('brands.brand_name')
                ->select('brands.brand_name', 'stock_entry_items.finished_item_code')
                ->first();

            if ($otherBrandItem) {
                $detectedBrandName = $otherBrandItem->brand_name;
                if (!empty($otherBrandItem->finished_item_code)) {
                    $prefix = strtoupper(trim(explode('-', $otherBrandItem->finished_item_code)[0]));
                    $prefixBrand = Brand::where('code', $prefix)->first();
                    if ($prefixBrand) {
                        $detectedBrandName = $prefixBrand->brand_name;
                    }
                }
                $selBrand = Brand::find($brandId);
                $selBrandName = $selBrand ? $selBrand->brand_name : 'Selected Brand';
                if ($detectedBrandName !== $selBrandName) {
                    return response()->json([
                        'success' => false,
                        'message' => "Item belongs to '{$detectedBrandName}', but current order brand is '{$selBrandName}'. Only items from '{$selBrandName}' can be added!"
                    ]);
                }
            }
        }

        return response()->json(['success' => false, 'message' => 'Item not found or out of stock.']);
    }

    private function applyStoreStockFilter($query, int|array $storeId, string $column = 'stock_entry_items.store_type_id'): void
    {
        $ids = is_array($storeId)
            ? array_values(array_unique(array_filter(array_map('intval', $storeId))))
            : ($storeId > 0 ? [$storeId] : []);

        $query->where(function ($sq) use ($ids, $column) {
            if (!empty($ids)) {
                $sq->whereIn($column, $ids);
                if (in_array(3, $ids, true)) {
                    $sq->orWhereNull($column);
                }
            } else {
                $sq->whereNull($column)->orWhereNotIn($column, [6, 12, 14]);
            }
        });
    }

    public function searchStockItems(Request $request)
    {
        $term = $request->term;
        $brandId = $request->brand_id;
        $rawStoreIds = $request->input('store_ids', $request->store_id);
        if (is_array($rawStoreIds)) {
            $storeId = array_values(array_unique(array_filter(array_map('intval', $rawStoreIds))));
        } elseif (is_string($rawStoreIds) && str_contains($rawStoreIds, ',')) {
            $storeId = array_values(array_unique(array_filter(array_map('intval', explode(',', $rawStoreIds)))));
        } else {
            $storeId = (int)($rawStoreIds ?? 0);
        }

        $searchTerms = [$term];
        $aliasArtSizes = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('barcode_aliases')) {
            $aliases = DB::table('barcode_aliases')
                ->where('old_barcode', $term)
                ->orWhere('new_barcode', $term)
                ->get();
            foreach ($aliases as $alias) {
                if (!empty($alias->new_barcode)) {
                    $searchTerms[] = $alias->new_barcode;
                }
                if (!empty($alias->old_barcode)) {
                    $searchTerms[] = $alias->old_barcode;
                }
                if (!empty($alias->art_no) && !empty($alias->size)) {
                    $aliasArtSizes[] = [
                        'art_no' => $alias->art_no,
                        'size' => $alias->size,
                        'sleeve_type' => $alias->sleeve_type ?? '',
                    ];
                }
            }
            $searchTerms = array_values(array_unique(array_filter($searchTerms)));
        }

        $query = DB::table('stock_entry_items')
            ->leftJoin('items', 'stock_entry_items.item_id', '=', 'items.id')
            ->leftJoin('brands', function($j) {
                $j->on('items.brand_id', '=', 'brands.id')
                  ->orOn('stock_entry_items.brand_id', '=', 'brands.id');
            })
            ->where('stock_entry_items.stock_type', 'finished_goods')
            ->whereNull('stock_entry_items.deleted_at')
            ->whereNotNull('stock_entry_items.sku')
            ->where('stock_entry_items.sku', '!=', '');

        $this->applyStoreStockFilter($query, $storeId);

        $includeMerged = $request->boolean('include_merged');
        if (!empty($brandId)) {
            $compatibleBrandIds = $includeMerged
                ? \App\Http\Controllers\SalesInvoiceController::getCompatibleBrandIds($brandId)
                : [(int) $brandId];
            $query->where(function($q) use ($compatibleBrandIds) {
                $q->whereIn('stock_entry_items.brand_id', $compatibleBrandIds)
                  ->orWhereIn('items.brand_id', $compatibleBrandIds);
            });
            $this->applyBrandPrefixFilter($query, $brandId, $includeMerged);
        }

        $results = $query->where(function ($query) use ($term, $searchTerms, $aliasArtSizes) {
                $query->where('stock_entry_items.finished_item_code', 'LIKE', "%{$term}%")
                      ->orWhere('stock_entry_items.art_no', 'LIKE', "%{$term}%");
                foreach ($searchTerms as $st) {
                    $query->orWhere('stock_entry_items.sku', 'LIKE', "%{$st}%")
                          ->orWhere('stock_entry_items.barcode', 'LIKE', "%{$st}%");
                }
                foreach ($aliasArtSizes as $as) {
                    $query->orWhere(function ($sub) use ($as) {
                        $sub->where('stock_entry_items.art_no', $as['art_no'])
                            ->where('stock_entry_items.size', $as['size']);
                        if (!empty($as['sleeve_type'])) {
                            $slvUpper = strtoupper(trim((string) $as['sleeve_type']));
                            if (in_array($slvUpper, ['FULL', 'F/S', 'FS', 'FULL SLEEVE'], true)) {
                                $sub->whereIn('stock_entry_items.sleeve_type', ['FULL', 'Full', 'F/S', 'Fs', 'Full Sleeve', 'F/S Sleeve', 'FS']);
                            } elseif (in_array($slvUpper, ['HALF', 'H/S', 'HS', 'HALF SLEEVE'], true)) {
                                $sub->whereIn('stock_entry_items.sleeve_type', ['HALF', 'Half', 'H/S', 'Hs', 'Half Sleeve', 'H/S Sleeve', 'HS']);
                            } else {
                                $sub->where('stock_entry_items.sleeve_type', $as['sleeve_type']);
                            }
                        }
                    });
                }
            })
            ->select(
                'stock_entry_items.finished_item_code',
                'stock_entry_items.sku',
                'items.name as item_name',
                'brands.brand_name',
                DB::raw('MAX(stock_entry_items.brand_id) as brand_id'),
                'stock_entry_items.art_no',
                'stock_entry_items.size',
                DB::raw('MAX(stock_entry_items.price) as fallback_price'),
                'stock_entry_items.sleeve_type',
                DB::raw('SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) as balance')
            )->groupBy('stock_entry_items.finished_item_code', 'stock_entry_items.sku', 'items.name', 'brands.brand_name', 'stock_entry_items.art_no', 'stock_entry_items.size', 'stock_entry_items.sleeve_type')
            ->orderByRaw('SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) > 0 DESC')
            ->orderByRaw(
                '(CASE WHEN stock_entry_items.finished_item_code LIKE ? OR stock_entry_items.art_no LIKE ? THEN 0 ELSE 1 END) ASC',
                ["%{$term}%", "%{$term}%"]
            )
            ->orderBy('stock_entry_items.art_no', 'asc')
            ->orderBy('stock_entry_items.sleeve_type', 'asc')
            ->orderBy('stock_entry_items.size', 'asc')
            ->limit(60)
            ->get();

        $normalizeSleeve = static function ($slv): string {
            $u = strtoupper(trim((string) $slv));
            if ($u === 'F/S' || $u === 'FULL' || $u === 'FULL SLEEVE') {
                return 'Full';
            }
            if ($u === 'H/S' || $u === 'HALF' || $u === 'HALF SLEEVE') {
                return 'Half';
            }
            return trim((string) $slv);
        };

        $mergedResults = [];
        foreach ($results as $item) {
            $brandIdForResolution = $item->brand_id ?? $brandId;
            $normSleeve = $normalizeSleeve($item->sleeve_type);
            $masterBarcode = \App\Http\Controllers\FgStockTakingController::resolveMasterBarcode(
                $item->art_no,
                (string)$item->size,
                $normSleeve ?: $item->sleeve_type,
                $brandIdForResolution ? (int)$brandIdForResolution : null
            );
            $finalSku = !empty($masterBarcode) ? $masterBarcode : $item->sku;
            $groupKey = $finalSku . '_' . ($item->art_no ?? '') . '_' . ($item->size ?? '') . '_' . $normSleeve;

            if (!isset($mergedResults[$groupKey])) {
                $item->sleeve_type = $normSleeve ?: $item->sleeve_type;
                $mergedResults[$groupKey] = [
                    'item' => $item,
                    'finalSku' => $finalSku,
                    'normSleeve' => $normSleeve,
                    'balance' => (float)$item->balance
                ];
            } else {
                $mergedResults[$groupKey]['balance'] += (float)$item->balance;
            }
        }

        // Recalculate true balance across all batches in a single bulk query
        $artNosMap = [];
        $sizesMap = [];
        $finishedCodesMap = [];
        foreach ($mergedResults as $entry) {
            $it = $entry['item'];
            if (!empty($it->art_no) && !empty($it->size)) {
                $artNosMap[$it->art_no] = true;
                $sizesMap[(string)$it->size] = true;
            }
            if (!empty($it->finished_item_code) && !empty($it->art_no)) {
                $finishedCodesMap[$it->finished_item_code] = true;
            }
        }

        if (!empty($artNosMap) && !empty($sizesMap)) {
            $trueBalQuery = DB::table('stock_entry_items as sei')
                ->leftJoin('stock_entries as se', 'se.id', '=', 'sei.stock_entry_id')
                ->where('sei.stock_type', 'finished_goods')
                ->whereNull('sei.deleted_at')
                ->where(function ($q) {
                    $q->whereNull('sei.stock_entry_id')->orWhereNull('se.deleted_at');
                })
                ->whereIn('sei.art_no', array_keys($artNosMap))
                ->whereIn('sei.size', array_keys($sizesMap));
            $this->applyStoreStockFilter($trueBalQuery, $storeId, 'sei.store_type_id');
            $balRows = $trueBalQuery->select(
                    'sei.art_no',
                    'sei.size',
                    'sei.sleeve_type',
                    DB::raw('SUM(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)) as net_qty')
                )
                ->groupBy('sei.art_no', 'sei.size', 'sei.sleeve_type')
                ->get();

            $balMap = [];
            foreach ($balRows as $br) {
                $bKey = $br->art_no . '|' . (string)$br->size . '|' . $normalizeSleeve($br->sleeve_type);
                $balMap[$bKey] = ($balMap[$bKey] ?? 0.0) + (float)$br->net_qty;
            }

            foreach ($mergedResults as &$entry) {
                $it = $entry['item'];
                if (!empty($it->art_no) && !empty($it->size)) {
                    $bKey = $it->art_no . '|' . (string)$it->size . '|' . $entry['normSleeve'];
                    $entry['balance'] = $balMap[$bKey] ?? 0.0;
                }
            }
            unset($entry);
        }

        uasort($mergedResults, static function ($a, $b) {
            $aIn = ($a['balance'] ?? 0) > 0 ? 1 : 0;
            $bIn = ($b['balance'] ?? 0) > 0 ? 1 : 0;
            if ($aIn !== $bIn) {
                return $bIn <=> $aIn;
            }
            return strcmp((string)($a['item']->art_no ?? ''), (string)($b['item']->art_no ?? ''))
                ?: strcmp((string)($a['normSleeve'] ?? ''), (string)($b['normSleeve'] ?? ''))
                ?: strcmp((string)($a['item']->size ?? ''), (string)($b['item']->size ?? ''));
        });

        // Bulk-load active item_prices for all matched items
        $priceExactMap = [];
        $priceFallbackMap = [];
        if (!empty($finishedCodesMap) && !empty($artNosMap)) {
            $priceRows = DB::table('item_prices')
                ->whereIn('finished_item_code', array_keys($finishedCodesMap))
                ->whereIn('art_no', array_keys($artNosMap))
                ->where('status', 'Active')
                ->whereNull('deleted_at')
                ->whereDate('effective_from', '<=', now())
                ->orderBy('effective_from', 'desc')
                ->orderBy('id', 'desc')
                ->get(['finished_item_code', 'art_no', 'size', 'unit_price', 'selling_price']);

            foreach ($priceRows as $pr) {
                if ($pr->size !== null && $pr->size !== '') {
                    $pk = $pr->finished_item_code . '|' . $pr->art_no . '|' . (string)$pr->size;
                    if (!isset($priceExactMap[$pk])) {
                        $priceExactMap[$pk] = $pr;
                    }
                } else {
                    $fk = $pr->finished_item_code . '|' . $pr->art_no;
                    if (!isset($priceFallbackMap[$fk])) {
                        $priceFallbackMap[$fk] = $pr;
                    }
                }
            }
        }

        $formattedResults = [];
        foreach ($mergedResults as $entry) {
            $item = $entry['item'];
            $finalSku = $entry['finalSku'];
            $netBalance = $entry['balance'];

            $codePart = $item->finished_item_code ?: $finalSku;
            $namePart = $item->item_name ?: ($item->brand_name ? $item->brand_name . ' ' . ($item->art_no ?? '') : ($item->art_no ?? ''));
            $label = $namePart ? ($codePart . ' - ' . $namePart) : $codePart;
            if ($item->sleeve_type) {
                $label .= ' (' . $item->sleeve_type . ')';
            }
            if ($finalSku) {
                $label .= ' | SKU: ' . $finalSku;
            }
            if ($item->size) {
                $label .= ' | Size: ' . $item->size;
            }
            if ($netBalance <= 0) {
                $label .= ' [OUT OF STOCK]';
            }

            $pk = ($item->finished_item_code ?? '') . '|' . ($item->art_no ?? '') . '|' . (string)($item->size ?? '');
            $fk = ($item->finished_item_code ?? '') . '|' . ($item->art_no ?? '');
            $itemPrice = $priceExactMap[$pk] ?? $priceFallbackMap[$fk] ?? null;

            $finalPrice = $itemPrice ? $itemPrice->unit_price : 0;
            $finalMrp = $itemPrice ? $itemPrice->selling_price : 0;

            $formattedResults[] = [
                'id' => $item->finished_item_code ?: $finalSku,
                'label' => $label,
                'value' => $finalSku ?: $item->finished_item_code,
                'sku' => $finalSku,
                'item_name' => $namePart,
                'brand_name' => $item->brand_name,
                'art_no' => $item->art_no,
                'size' => $item->size,
                'price' => $finalPrice,
                'mrp' => $finalMrp,
                'balance' => max(0, $netBalance),
                'sleeve_type' => $item->sleeve_type,
            ];
        }

        return response()->json($formattedResults);
    }

    public function syncFromOrderaxe(Request $request, OrderaxeService $orderaxeService)
    {
        set_time_limit(0);
        ini_set('memory_limit', '-1');
        if (auth()->id() != 1 && !auth()->user()->can('create sales-order')) {
            return unauthorizedRedirect();
        }

        $limit = $request->query('limit', 1000);
        $result = $orderaxeService->syncOrders($limit);
        $missingCustomers = $result['missing_customers'] ?? [];
        $missingMsg = !empty($missingCustomers) ? 'Customer not found: ' . implode(', ', $missingCustomers) : null;

        if (($result['created'] ?? 0) > 0) {
            $msg = "OrderAxe Synced Successfully: {$result['created']} new orders synced.";
            $redirect = redirect('sales_orders')->with('success', $msg);
            return $missingMsg ? $redirect->with('warning', $missingMsg) : $redirect;
        }

        if ($missingMsg) {
            return redirect('sales_orders')->with('error', $missingMsg);
        }

        return redirect('sales_orders')->with('info', "No new orders found to sync.");
    }

    public function deleteCharge($id)
    {
        try {
            $charge = SalesOrderCharge::findOrFail($id);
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
    public function syncOrderaxe(Request $request)
    {
        set_time_limit(0);
        ini_set('memory_limit', '-1');
        if (auth()->id() != 1 && !auth()->user()->can('create sales-order')) {
            return unauthorizedRedirect();
        }

        try {
            $service = new \App\Services\OrderaxeService();
            $limit = $request->query('limit', 1000);
            $rewindDays = $request->query('rewind') ?? $request->query('rewind_days') ?? ($request->has('reset') ? 7 : null);
            $result = $service->syncOrders((int)$limit, $rewindDays);
            $missingCustomers = $result['missing_customers'] ?? [];
            $missingMsg = !empty($missingCustomers) ? 'Customer not found: ' . implode(', ', $missingCustomers) : null;

            if (($result['created'] ?? 0) > 0) {
                $msg = "OrderAxe Synced Successfully: {$result['created']} new orders synced.";
                $redirect = redirect('sales_orders')->with('success', $msg);
                return $missingMsg ? $redirect->with('warning', $missingMsg) : $redirect;
            } elseif ($missingMsg) {
                return redirect('sales_orders')->with('error', $missingMsg);
            } else {
                return redirect('sales_orders')->with('info', 'No new orders found to sync from Orderaxe.');
            }
        } catch (\Exception $e) {
            return redirect('sales_orders')->with('error', 'Sync failed: ' . $e->getMessage());
        }
    }

    public function updateRequestDatesByMonth(Request $request)
    {
        set_time_limit(0);
        ini_set('memory_limit', '-1');

        $monthParam = strtolower(trim((string)$request->query('month', 'july')));
        $dryRun = filter_var($request->query('dry_run', false), FILTER_VALIDATE_BOOLEAN);

        $monthMap = [
            'july' => '2026-07',
            'jul' => '2026-07',
            '7' => '2026-07',
            '07' => '2026-07',
            'august' => '2026-08',
            'aug' => '2026-08',
            '8' => '2026-08',
            '08' => '2026-08',
            'september' => '2026-09',
            'sep' => '2026-09',
            '9' => '2026-09',
            '09' => '2026-09',
        ];

        $targetMonth = $monthMap[$monthParam] ?? (preg_match('/^\d{4}-\d{2}$/', $monthParam) ? $monthParam : '2026-07');

        $jsonPath = base_path('orderaxe_all_responses.json');
        if (!file_exists($jsonPath)) {
            return response()->json([
                'success' => false,
                'message' => 'orderaxe_all_responses.json not found in root directory.'
            ], 404);
        }

        $jsonContent = file_get_contents($jsonPath);
        $orders = json_decode($jsonContent, true);

        if (!is_array($orders)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid JSON structure in orderaxe_all_responses.json.'
            ], 400);
        }

        $totalInFile = count($orders);
        $monthMatched = 0;
        $dbFound = 0;
        $updated = 0;
        $alreadyCorrect = 0;
        $samples = [];

        foreach ($orders as $ord) {
            $orderNo = $ord['order_no'] ?? null;
            $orderAxeId = $ord['_id'] ?? null;

            if (!$orderNo && !$orderAxeId) {
                continue;
            }

            $orderDateMs = $ord['order_date'] ?? $ord['created_at'] ?? $ord['submitted_on'] ?? 0;
            if ($orderDateMs <= 0) {
                continue;
            }

            $cDt = new \DateTime('@' . (int)($orderDateMs / 1000));
            $cDt->setTimezone(new \DateTimeZone('Asia/Kolkata'));
            $orderDate = $cDt->format('Y-m-d');
            $orderMonth = $cDt->format('Y-m');

            if ($orderMonth !== $targetMonth) {
                continue;
            }

            $monthMatched++;

            $existingSo = null;
            if ($orderNo) {
                $existingSo = SalesOrder::where('order_no', $orderNo)->first();
            }
            if (!$existingSo && $orderAxeId) {
                $existingSo = SalesOrder::where('orderaxe_id', $orderAxeId)->first();
            }

            if ($existingSo) {
                $dbFound++;
                $oldRequestDate = $existingSo->request_date ? Carbon::parse($existingSo->request_date)->format('Y-m-d') : null;

                if ($oldRequestDate !== $orderDate) {
                    if (!$dryRun) {
                        $existingSo->update(['request_date' => $orderDate]);
                    }
                    $updated++;
                    if (count($samples) < 20) {
                        $samples[] = [
                            'so_no' => $existingSo->so_no,
                            'order_no' => $existingSo->order_no,
                            'old_request_date' => $oldRequestDate,
                            'new_request_date' => $orderDate,
                            'status' => $dryRun ? 'will_update' : 'updated'
                        ];
                    }
                } else {
                    $alreadyCorrect++;
                }
            }
        }

        return response()->json([
            'success' => true,
            'target_month' => $targetMonth,
            'dry_run' => $dryRun,
            'total_in_file' => $totalInFile,
            'month_orders_in_file' => $monthMatched,
            'matched_in_database' => $dbFound,
            'updated_count' => $updated,
            'already_matching_count' => $alreadyCorrect,
            'sample_changes' => $samples,
            'message' => $dryRun 
                ? "DRY RUN for $targetMonth: $updated records will be updated out of $dbFound matched." 
                : "SUCCESS for $targetMonth: $updated records updated to match Orderaxe order_date."
        ], 200, [], JSON_PRETTY_PRINT);
    }
}
