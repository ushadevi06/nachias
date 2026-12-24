<?php

namespace App\Http\Controllers;

use App\Models\StockEntry;
use App\Models\StockEntryItem;
use App\Models\StockEntryAdjustment;
use App\Models\GrnEntry;
use App\Models\GrnEntryItem;
use App\Models\StoreCategory;
use App\Models\RawMaterial;
use App\Models\StoreLocation;
use App\Models\Uom;
use App\Models\Warehouse;
use App\Models\StoreType;
use App\Models\Brand;
use App\Models\Style;
use App\Models\ItemPrice;
use App\Models\BarcodeMaster;
use App\Models\Log;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log as LaravelLog;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\FinishedGoodsStockExport;
use App\Exports\BarcodeExport;
use App\Exports\RawMaterialStockExport;
use App\Imports\RawMaterialStockImport;
use App\Imports\FinishedGoodsStockImport;
use App\Imports\ScrapStockImport;


class StockEntryController extends Controller
{
    public function index(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view stock-entry-raw-materials') && !auth()->user()->can('view stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        if ($request->ajax()) {
            $entryType = $request->entry_type;
            if (empty($entryType) || $entryType === 'undefined') {
                if (auth()->id() == 1 || auth()->user()->can('view stock-entry-raw-materials')) {
                    $entryType = 'Raw Material';
                } else if (auth()->user()->can('view stock-entry-finished-goods')) {
                    $entryType = 'Finished Goods';
                }
            }

            if ($entryType === 'Finished Goods') {
                if (auth()->id() != 1 && !auth()->user()->can('view stock-entry-finished-goods')) {
                    return response()->json(['error' => 'Unauthorized'], 403);
                }
                $query = StockEntry::with([
                    'productionReceipt.jobCard.fabricType',
                    'productionReceipt.warehouse',
                    'productionReceipt.storeType',
                    'warehouse',
                    'storeType',
                    'stockEntryItems' => function ($q) {
                        $q->where('qty_in', '>', 0);
                    },
                    'stockEntryItems.warehouse',
                    'stockEntryItems.storeType',
                ])->whereIn('entry_type', ['Finished Goods', 'finished_goods', 'Stock Conversion'])
                  ->whereHas('stockEntryItems', function ($q) {
                      $q->where('qty_in', '>', 0)
                        ->where('stock_type', 'finished_goods');
                  });

                $this->applyStockDateFilters($query, $request);

                if ($request->art_no) {
                    $query->whereHas('stockEntryItems', function ($q) use ($request) {
                        $q->where('art_no', $request->art_no);
                    });
                }

                if ($request->grn_no) {
                    $query->whereHas('productionReceipt.jobCard', function ($q) use ($request) {
                        $q->where('job_card_no', 'like', '%' . $request->grn_no . '%');
                    });
                }

                if ($request->filled('warehouse_id')) {
                    $whId = $request->warehouse_id;
                    $query->where(function ($q) use ($whId) {
                        $q->where('warehouse_id', $whId)
                            ->orWhereHas('stockEntryItems', function ($qi) use ($whId) {
                                $qi->where('warehouse_id', $whId);
                            })
                            ->orWhereHas('productionReceipt', function ($qp) use ($whId) {
                                $qp->where('warehouse_id', $whId);
                            });
                    });
                }

                if ($request->filled('store_type_id')) {
                    $stId = $request->store_type_id;
                    $query->where(function ($q) use ($stId) {
                        $q->where('store_type_id', $stId)
                            ->orWhereHas('stockEntryItems', function ($qi) use ($stId) {
                                $qi->where('store_type_id', $stId);
                            })
                            ->orWhereHas('productionReceipt', function ($qp) use ($stId) {
                                $qp->where('store_type_id', $stId);
                            });
                    });
                }

                $totalRecords = $query->count();

                if ($request->has('search') && !empty($request->input('search')['value'])) {
                    $search = $request->input('search')['value'];
                    $query->where(function ($q) use ($search) {
                        $q->where('stock_entry_no', 'like', "%{$search}%")
                            ->orWhere('reference_document', 'like', "%{$search}%")
                            ->orWhereHas('warehouse', function ($qw) use ($search) {
                                $qw->where('warehouse_name', 'like', "%{$search}%");
                            })
                            ->orWhereHas('storeType', function ($qst) use ($search) {
                                $qst->where('store_type_name', 'like', "%{$search}%");
                            })
                            ->orWhereHas('productionReceipt.warehouse', function ($qw3) use ($search) {
                                $qw3->where('warehouse_name', 'like', "%{$search}%");
                            })
                            ->orWhereHas('productionReceipt.storeType', function ($qst3) use ($search) {
                                $qst3->where('store_type_name', 'like', "%{$search}%");
                            })
                            ->orWhereHas('productionReceipt.jobCard', function ($q3) use ($search) {
                                $q3->where('job_card_no', 'like', "%{$search}%");
                            })
                            ->orWhereHas('stockEntryItems', function ($qi) use ($search) {
                                $qi->where('art_no', 'like', "%{$search}%")
                                    ->orWhere('finished_item_code', 'like', "%{$search}%")
                                    ->orWhere('sku', 'like', "%{$search}%")
                                    ->orWhere('barcode', 'like', "%{$search}%");
                            });
                    });
                }

                $filteredRecords = $query->count();

                $start = $request->input('start', 0);
                $length = $request->input('length', 10);
                if ($length != -1) {
                    $query->skip($start)->take($length);
                }

                $entries = $query->orderBy('id', 'desc')->get();
                $data = [];
                $count = $start + 1;

                foreach ($entries as $entry) {
                    $firstItem = $entry->stockEntryItems->first();
                    $warehouseModel = $entry->warehouse ?? ($firstItem?->warehouse ?? ($entry->productionReceipt ? $entry->productionReceipt->warehouse : null));
                    $warehouseName = $warehouseModel ? $warehouseModel->warehouse_name : '-';

                    $storeTypeModel = $entry->storeType ?? ($firstItem?->storeType ?? ($entry->productionReceipt ? $entry->productionReceipt->storeType : null));
                    $storeTypeName = $storeTypeModel ? $storeTypeModel->store_type_name : '-';

                    $action = '<div class="button-box">';
                    if (auth()->id() == 1 || auth()->user()->can('view_details stock-entry-finished-goods')) {
                        $action .= '<a href="' . url('stock_entries/view/' . $entry->id . '/entry_type=finished_goods') . '" class="btn btn-view" title="View Details"><i class="icon-base ri ri-eye-line"></i></a>';
                    }
                    $action .= '</div>';

                    $jobCardNo = '-';
                    if ($entry->productionReceipt && $entry->productionReceipt->jobCard) {
                        $jobCardNo = $entry->productionReceipt->jobCard->job_card_no;
                    } elseif (!empty($entry->reference_document)) {
                        $jobCardNo = $entry->reference_document;
                    }

                    $itemCount = $entry->stockEntryItems->count();
                    $totalIn = $entry->stockEntryItems->sum('qty_in');

                    $data[] = [
                        'DT_RowIndex' => $count++,
                        'stock_entry_no' => $entry->stock_entry_no,
                        'stock_date' => $entry->stock_date ? $entry->stock_date->format('d-m-Y') : '-',
                        'warehouse' => $warehouseName,
                        'store_type' => $storeTypeName,
                        'store_category' => $storeTypeName,
                        'material_category' => '<span class="badge bg-label-info">Finished Goods</span>',
                        'art_no' => '-',
                        'material' => '<span class="badge bg-label-primary">' . $itemCount . ' Items</span>',
                        'grn_no' => '-',
                        'po_invoice_no' => '-',
                        'job_card_no' => $jobCardNo,
                        'item_name' => '<span class="badge bg-label-info">' . $itemCount . ' Items</span>',
                        'supplier_name' => '-',
                        'fabric_type' => '-',
                        'sleeve_type' => '-',
                        'size' => '-',
                        'sku' => '-',
                        'total_qty' => '<span class="text-success fw-bold">+' . number_format((float)$totalIn, 2) . '</span>',
                        'action' => $action,
                    ];
                }
            } else {
                if (auth()->id() != 1 && !auth()->user()->can('view stock-entry-raw-materials')) {
                    return response()->json(['error' => 'Unauthorized'], 403);
                }
                $query = StockEntry::with([
                    'grnEntry.purchaseInvoice.purchaseOrder.supplier',
                    'warehouse',
                    'storeType',
                    'stockEntryItems.rawMaterial',
                    'stockEntryItems.storeCategory',
                    'stockEntryItems.storeType',
                    'stockEntryItems.grnEntryItem.purchaseInvoiceItem.purchaseOrderItem',
                    'stockEntryItems.item',
                    'stockEntryItems.fabricType',
                    'stockEntryItems.warehouse',
                ]);

                $this->applyStockDateFilters($query, $request);

                if ($request->material_category) {
                    $query->whereHas('stockEntryItems', function ($q) use ($request) {
                        $q->where('store_category_id', $request->material_category);
                    });
                }

                if ($request->entry_type) {
                    $query->where('entry_type', $request->entry_type);
                }

                if ($request->material) {
                    $query->whereHas('stockEntryItems', function ($q) use ($request) {
                        $q->where('raw_material_id', $request->material);
                    });
                }

                if ($request->art_no) {
                    $query->whereHas('stockEntryItems', function ($q) use ($request) {
                        $q->where('art_no', $request->art_no);
                    });
                }

                if ($request->grn_no) {
                    $query->where(function ($q) use ($request) {
                        $q->whereHas('grnEntry', function ($gq) use ($request) {
                            $gq->where('grn_number', 'LIKE', '%' . $request->grn_no . '%');
                        })
                        ->orWhere('reference_document', 'LIKE', '%' . $request->grn_no . '%')
                        ->orWhereHas('productionReceipt.jobCard', function ($jq) use ($request) {
                            $jq->where('job_card_no', 'LIKE', '%' . $request->grn_no . '%');
                        });
                    });
                }
                $totalRecords = $query->count();

                if ($request->has('search') && !empty($request->input('search')['value'])) {
                    $search = $request->input('search')['value'];
                    $query->where(function ($q) use ($search) {
                        $q->where('stock_entry_no', 'like', "%{$search}%")
                            ->orWhere('reference_document', 'like', "%{$search}%")
                            ->orWhereHas('grnEntry', function ($q2) use ($search) {
                                $q2->where('grn_number', 'like', "%{$search}%")
                                    ->orWhereHas('purchaseInvoice', function ($qpi) use ($search) {
                                        $qpi->where('invoice_no', 'like', "%{$search}%")
                                            ->orWhereHas('purchaseOrder', function ($qpo) use ($search) {
                                                $qpo->where('po_number', 'like', "%{$search}%")
                                                    ->orWhereHas('supplier', function ($qs) use ($search) {
                                                        $qs->where('name', 'like', "%{$search}%");
                                                    });
                                            });
                                    });
                            })
                            ->orWhereHas('productionReceipt.jobCard', function ($qpr) use ($search) {
                                $qpr->where('job_card_no', 'like', "%{$search}%");
                            })
                            ->orWhereHas('stockEntryItems', function ($q3) use ($search) {
                                $q3->where('art_no', 'like', "%{$search}%")
                                    ->orWhere('finished_item_code', 'like', "%{$search}%")
                                    ->orWhereHas('rawMaterial', function ($q4) use ($search) {
                                        $q4->where('name', 'like', "%{$search}%");
                                    })
                                    ->orWhereHas('grnEntryItem.purchaseInvoiceItem.purchaseOrderItem', function ($qpoItem) use ($search) {
                                        $qpoItem->where('supplier_design_name', 'like', "%{$search}%");
                                    });
                            });
                    });
                }

                $filteredRecords = $query->count();

                $start = $request->input('start', 0);
                $length = $request->input('length', 10);

                if ($length != -1) {
                    $query->skip($start)->take($length);
                }

                $stockEntries = $query->with('productionReceipt.jobCard.fabricType', 'productionReceipt.jobCard.purchaseOrder')->orderBy('id', 'desc')->get();
                $data = [];
                $count = $start + 1;

                foreach ($stockEntries as $entry) {
                    $totalQtyIn = $entry->stockEntryItems->sum('qty_in');
                    $totalQtyOut = $entry->stockEntryItems->sum('qty_out');

                    $firstItem = $entry->stockEntryItems->first();
                    if ($request->art_no) {
                        $matchedItem = $entry->stockEntryItems->first(function ($item) use ($request) {
                            return $item->art_no === $request->art_no;
                        });
                        if ($matchedItem) {
                            $firstItem = $matchedItem;
                        }
                    }

                    $categoryDisplay = '-';
                    if ($firstItem && $firstItem->storeCategory) {
                        $catName = $firstItem->storeCategory->category_name;
                        $catCode = $firstItem->storeCategory->code ? " ({$firstItem->storeCategory->code})" : "";
                        $categoryDisplay = $catName . $catCode;
                    }

                    $storeTypeDisplay = $firstItem && $firstItem->storeType  ? $firstItem->storeType->store_type_name : ($entry->storeType ? $entry->storeType->store_type_name : '-');

                    $artNo = $firstItem ? ($firstItem->art_no ?: '-') : '-';

                    $materialDisplay = $firstItem && $firstItem->rawMaterial
                        ? $firstItem->rawMaterial->name . ' <span class="mini-title">(' . $firstItem->rawMaterial->code . ')</span>'
                        : ($firstItem && $firstItem->finished_item_code ? $firstItem->finished_item_code : '-');

                    $grnNo = $entry->grnEntry ? $entry->grnEntry->grn_number : '-';
                    $poInvoiceNo = '-';
                    if ($entry->grnEntry && $entry->grnEntry->purchaseInvoice) {
                        $poInvoiceNo = ($entry->grnEntry->purchaseInvoice->invoice_no ?? '-')
                            . (isset($entry->grnEntry->purchaseInvoice->purchaseOrder)
                                ? ' <br><small class="text-primary fw-bold">PO: ' . $entry->grnEntry->purchaseInvoice->purchaseOrder->po_number . '</small>'
                                : '');
                    }

                    $supplierName = $entry->grnEntry?->purchaseInvoice?->purchaseOrder?->supplier?->name ?? '-';

                    $jobCardNo = ($entry->productionReceipt && $entry->productionReceipt->jobCard) ? $entry->productionReceipt->jobCard->job_card_no : ($entry->reference_document ?: '-');

                    $action = '<div class="button-box">';
                    if (auth()->id() == 1 || auth()->user()->can('stock_adjustment stock-entry-raw-materials')) {
                        $action .= '<button type="button" class="btn btn-adjust" data-entry-id="' . $entry->id . '" data-item-id="' . ($firstItem->id ?? 0) . '" data-art-no="' . $artNo . '" data-grn-no="' . $grnNo . '" data-material="' . ($firstItem && $firstItem->rawMaterial ? $firstItem->rawMaterial->name : ($firstItem && $firstItem->finished_item_code ? $firstItem->finished_item_code : '-')) . '" data-current-qty="' . $totalQtyIn . '" title="Quick Adjust Stock"><i class="ri ri-pulse-line"></i></button>';
                    }
                    if (auth()->id() == 1 || auth()->user()->can('stock_adjustment_logs stock-entry-raw-materials')) {
                        $action .= '<a href="' . url('stock_entries/adjustment-logs/' . $entry->id) . '" class="btn btn-item" title="View Adjustment Logs"><i class="icon-base ri ri-history-line"></i></a>';
                    }
                    if (auth()->id() == 1 || auth()->user()->can('view_details stock-entry-raw-materials')) {
                        $action .= '<a href="' . url('stock_entries/view/' . $entry->id . '/entry_type=raw_materials') . '" class="btn btn-view"><i class="icon-base ri ri-eye-line"></i></a>';
                    }
                    $action .= '</div>';

                    $rawWarehouse = $entry->warehouse ? $entry->warehouse->warehouse_name : ($firstItem && $firstItem->warehouse ? $firstItem->warehouse->warehouse_name : '-');

                    $data[] = [
                        'DT_RowIndex' => $count++,
                        'stock_entry_no' => $entry->stock_entry_no,
                        'stock_date' => $entry->stock_date ? $entry->stock_date->format('d-m-Y') : '-',
                        'warehouse' => $rawWarehouse,
                        'store_type' => $storeTypeDisplay,
                        'store_category' => $categoryDisplay,
                        'material_category' => $categoryDisplay,
                        'art_no' => $artNo,
                        'material' => $materialDisplay,
                        'grn_no' => $grnNo,
                        'po_invoice_no' => $poInvoiceNo,
                        'job_card_no' => $jobCardNo,
                        'supplier_name' => $supplierName,
                        'item_name' => $firstItem && $firstItem->rawMaterial ? $firstItem->rawMaterial->name : ($firstItem ? $firstItem->finished_item_code : '-'),
                        'fabric_type' => '-',
                        'sleeve_type' => '-',
                        'size' => '-',
                        'sku' => '-',
                        'total_qty' => $totalQtyIn > 0 ? '+' . number_format($totalQtyIn, 2) : '-' . number_format($totalQtyOut, 2),
                        'action' => $action,
                    ];
                }
            }
            return response()->json([
                'draw' => intval($request->input('draw')),
                'recordsTotal' => $totalRecords,
                'recordsFiltered' => $filteredRecords,
                'data' => $data
            ]);
        }

        $warehouses = Warehouse::where('status', 'Active')->orderBy('id','desc')->get();
        $storeTypes = StoreType::where('status', 'Active')->orderBy('id','desc')->get();
        $storeCategories = StoreCategory::where('status', 'Active')->orderBy('category_name')->get();

        return view('stock_entry.view', compact('warehouses', 'storeTypes', 'storeCategories'));
    }

    public function add(Request $request, $id = null)
    {
        if ($id) {
            if (auth()->id() != 1 && !auth()->user()->can('edit stock-entry-raw-materials')) {
                return unauthorizedRedirect();
            }
        } else {
            if (auth()->id() != 1 && !auth()->user()->can('create stock-entry-raw-materials')) {
                return unauthorizedRedirect();
            }
        }
        $stockEntry = $id ? StockEntry::with(['stockEntryItems.rawMaterial', 'stockEntryItems.storeCategory', 'stockEntryItems.storeLocation', 'grnEntry'])->findOrFail($id) : null;
        $grnEntries = GrnEntry::where('status', 'Received')
            ->where(function ($query) use ($id, $stockEntry) {
                $query->whereHas('grnEntryItems', function ($q) use ($id) {
                    $q->whereRaw('qty_accepted > (
                        select COALESCE(sum(qty_in), 0) 
                        from stock_entry_items 
                        where grn_entry_item_id = grn_entry_items.id 
                        ' . ($id ? "AND stock_entry_id != $id" : "") . '
                    )');
                });

                if ($id && $stockEntry) {
                    $query->orWhere('id', $stockEntry->grn_entry_id);
                }
            })->orderBy('grn_number', 'desc')->get();

        $storeCategories = StoreCategory::where('status', 'Active')->orderBy('category_name')->get();
        $rawMaterials = RawMaterial::where('status', 'Active')->orderBy('name')->get();
        $storeLocations = StoreLocation::where('status', 'Active')->orderBy('store_location')->get();
        $uoms = Uom::where('status', 'Active')->orderBy('uom_name')->get();
        $warehouses = Warehouse::where('status', 'Active')->orderBy('id', 'desc')->get();

        if ($request->isMethod('post')) {
            $rules = [
                'stock_date' => 'required|date_format:d-m-Y',
                'grn_entry_id' => 'required|exists:grn_entries,id',
            ];
            $messages = [
                '*.required' => 'This field is required.',
                '*.date_format' => 'Please enter a valid date in DD-MM-YYYY format.',
                '*.numeric' => 'This field must be a valid number.',
                'reference_document.mimes' => 'Upload a valid file (e.g., .pdf, .doc, .docx, .jpg, .png, .jpeg, .webp).',
                'reference_document.max' => 'Uploaded file cannot exceed 2MB.',
                'items.*.store_location_id.required' => 'This field is required.',
                'items.*.qty_in.required' => 'This field is required.',
                'items.*.qty_in.min' => 'Quantity must be greater than 0.',
                'items.*.price.required' => 'This field is required.',
                'items.*.price.min' => 'Price must be greater than 0.',
            ];

            $rules['reference_document'] = 'nullable|mimes:pdf,doc,docx,jpg,jpeg,png,webp|max:2048';

            $hasSelectedItem = false;
            if ($request->has('items') && is_array($request->items)) {
                foreach ($request->items as $index => $item) {
                    if (isset($item['selected'])) {
                        $hasSelectedItem = true;
                        $rules["items.$index.qty_in"] = 'required|numeric|min:0.01';
                        $rules["items.$index.price"] = 'required|numeric|min:0.01';
                        $rules["items.$index.store_location_id"] = 'required|exists:store_locations,id';
                    }
                }
            }

            $request->validate($rules, $messages);

            if (!$hasSelectedItem) {
                return back()->withInput()->withErrors(['items' => 'Please select at least one item to stock.']);
            }

            if ($request->has('items') && is_array($request->items)) {
                foreach ($request->items as $index => $item) {
                    if (isset($item['selected'])) {
                        $grnItem = GrnEntryItem::findOrFail($item['grn_entry_item_id']);
                        $totalStocked = StockEntryItem::where('grn_entry_item_id', $item['grn_entry_item_id'])
                            ->when($id, function ($q) use ($id) {
                                $q->where('stock_entry_id', '!=', $id);
                            })->sum('qty_in');
                        $availableBalance = $grnItem->qty_accepted - $totalStocked;

                        if ($item['qty_in'] > $availableBalance) {
                            return back()->withInput()->withErrors(["items.$index.qty_in" => "Quantity exceeds the available GRN balance of $availableBalance."]);
                        }
                    }
                }
            }

            DB::beginTransaction();
            try {
                $headerData = [
                    'stock_date' => Carbon::createFromFormat('d-m-Y', $request->stock_date)->format('Y-m-d'),
                    'grn_entry_id' => $request->grn_entry_id,
                    'warehouse_id' => $request->warehouse_id ?? null,
                    'entry_type' => 'Raw Material',
                    'from_store_location_id' => null,
                    'to_store_location_id' => null,
                    'remarks' => $request->remarks,
                    'status' => $request->status ?? 'Draft',
                    'price' => $request->price ?? 0,
                ];

                if ($request->hasFile('reference_document')) {
                    if ($id && !empty($stockEntry->reference_document)) {
                        $oldPath = public_path('uploads/stock_entries/' . $stockEntry->reference_document);
                        if (file_exists($oldPath)) {
                            @unlink($oldPath);
                        }
                    }

                    $file = $request->file('reference_document');
                    $filename = 'stock_ref_' . time() . '.' . $file->getClientOriginalExtension();
                    $uploadPath = public_path('uploads/stock_entries');
                    if (!file_exists($uploadPath)) {
                        mkdir($uploadPath, 0755, true);
                    }
                    $file->move($uploadPath, $filename);
                    $headerData['reference_document'] = $filename;
                }

                if ($id) {
                    $headerData['updated_by'] = auth()->id();
                    $oldValues = $stockEntry->toArray();
                    $stockEntry->update($headerData);
                    $stockEntry->stockEntryItems()->forceDelete();
                    addLog('update', 'Stock Entry', 'stock_entries', $stockEntry->id, $oldValues, $headerData);
                } else {
                    $lastEntry = StockEntry::where('stock_entry_no', 'REGEXP', '^SE[0-9]+$')
                        ->orderByRaw('CAST(SUBSTRING(stock_entry_no, 3) AS UNSIGNED) DESC')
                        ->first();
                    $nextNumber = $lastEntry ? (int) substr($lastEntry->stock_entry_no, 2) + 1 : 1;
                    $headerData['stock_entry_no'] = 'SE' . str_pad($nextNumber, 5, '0', STR_PAD_LEFT);
                    $headerData['created_by'] = auth()->id();
                    $stockEntry = StockEntry::create($headerData);
                    addLog('create', 'Stock Entry', 'stock_entries', $stockEntry->id, null, $headerData);
                }

                if ($request->has('items') && is_array($request->items)) {
                    foreach ($request->items as $item) {
                        if (isset($item['selected']) && $item['selected'] == 1) {
                            $grnEntryItem = GrnEntryItem::with(['purchaseInvoiceItem.purchaseOrderItem'])->find($item['grn_entry_item_id']);
                            $purchaseInvoiceItem = $grnEntryItem?->purchaseInvoiceItem;
                            $purchaseOrderItem = $purchaseInvoiceItem?->purchaseOrderItem;

                            StockEntryItem::create([
                                'stock_entry_id' => $stockEntry->id,
                                'stock_type' => 'raw_material',
                                'grn_entry_item_id' => $item['grn_entry_item_id'] ?? null,
                                'art_no' => $grnEntryItem->art_no ?? null,
                                'raw_material_id' => $item['raw_material_id'] ?? null,
                                'store_category_id' => $item['store_category_id'] ?? null,
                                'store_location_id' => $item['store_location_id'],
                                'warehouse_id' => $request->warehouse_id ?? $item['warehouse_id'] ?? null,
                                'uom_id' => $item['uom_id'] ?? null,
                                'qty_in' => $item['qty_in'] ?? 0,
                                'qty_out' => 0,
                                'price' => $item['price'] ?? 0,
                                'fabric_type_id' => $item['fabric_type_id'] ?? null,
                                'brand_id' => $purchaseInvoiceItem?->brand_id ?? $purchaseOrderItem?->brand_id ?? null,
                                'style_id' => $purchaseInvoiceItem?->style_id ?? $purchaseOrderItem?->style_id ?? null,
                                'fabric_width_id' => $purchaseInvoiceItem?->fabric_width_id ?? $purchaseOrderItem?->fabric_width_id ?? null,
                                'color_id' => $purchaseOrderItem?->color_id ?? null,
                            ]);
                        }
                    }
                }
                DB::commit();
                return redirect('stock_entries')->with('success', 'Stock Entry saved successfully');
            } catch (\Exception $e) {
                DB::rollBack();
                return back()->withInput()->withErrors(['error' => $e->getMessage()]);
            }
        }

        $lastEntry = StockEntry::where('stock_entry_no', 'REGEXP', '^SE[0-9]+$')
            ->orderByRaw('CAST(SUBSTRING(stock_entry_no, 3) AS UNSIGNED) DESC')
            ->first();
        $nextNumber = $lastEntry ? (int) substr($lastEntry->stock_entry_no, 2) + 1 : 1;
        $nextStockNo = $id ? $stockEntry->stock_entry_no : 'SE' . str_pad($nextNumber, 5, '0', STR_PAD_LEFT);

        $savedItems = [];
        if ($stockEntry && $stockEntry->grn_entry_id) {
            $savedItems = $stockEntry->stockEntryItems->map(function ($item) {
                return [
                    'store_category_id' => $item->store_category_id,
                    'store_category_name' => $item->storeCategory->category_name . ' (' . $item->storeCategory->code . ')',
                    'grn_entry_item_id' => $item->grn_entry_item_id,
                    'raw_material_id' => $item->raw_material_id,
                    'raw_material_name' => $item->rawMaterial->name . ' (' . $item->rawMaterial->code . ')',
                    'uom_id' => $item->uom_id,
                    'uom_name' => $item->uom->uom_code ?? '',
                    'qty_in' => $item->qty_in,
                    'qty_out' => $item->qty_out,
                    'store_location_id' => $item->store_location_id,
                    'store_location_name' => $item->storeLocation->store_location ?? '',
                ];
            })->values()->all();
        }

        return view('stock_entry.add', compact('stockEntry', 'grnEntries', 'storeCategories', 'rawMaterials', 'storeLocations', 'uoms', 'warehouses', 'nextStockNo', 'savedItems'));
    }

    public function view($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view_details stock-entry-raw-materials') && !auth()->user()->can('view_details stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }
        $stockEntry = StockEntry::with([
            'grnEntry',
            'storeType',
            'warehouse',
            'fromStoreLocation',
            'toStoreLocation',
            'stockEntryItems.rawMaterial.storeCategory',
            'stockEntryItems.storeCategory',
            'stockEntryItems.storeType',
            'stockEntryItems.warehouse',
            'stockEntryItems.storeLocation',
            'stockEntryItems.uom',
            'stockEntryItems.grnEntryItem.purchaseInvoiceItem.style',
            'stockEntryItems.grnEntryItem.purchaseInvoiceItem.purchaseOrderItem.style',
            'stockEntryItems.fabricType',
            'stockEntryItems.item',
            'stockEntryItems.style',
            'stockEntryItems.color',
            'stockEntryItems.brand',
            'productionReceipt.storeType',
            'productionReceipt.warehouse',
            'productionReceipt.jobCard.fabricType',
            'createdBy',
            'updatedBy'
        ])->findOrFail($id);

        return view('stock_entry.view_details', compact('stockEntry'));
    }

    public function getGrnEntryItems($grn_entry_id)
    {
        $stockEntryId = request('stock_entry_id');
        $grnEntry = GrnEntry::with([
            'grnEntryItems.purchaseInvoiceItem.rawMaterial.storeCategory',
            'grnEntryItems.storeLocation',
            'grnEntryItems.purchaseInvoiceItem.uom',
            'grnEntryItems.stockEntryItems',
            'grnEntryItems.purchaseInvoiceItem.brand'
        ])->findOrFail($grn_entry_id);

        $items = $grnEntry->grnEntryItems
            ->filter(function ($item) use ($stockEntryId) {
                $stockQty = $item->stockEntryItems->sum('qty_in');
                return $stockQty < $item->qty_accepted || ($stockEntryId && $item->stockEntryItems->contains('stock_entry_id', $stockEntryId));
            })->values()
            ->map(function ($item) use ($stockEntryId) {
                $piItem = $item->purchaseInvoiceItem ?? null;
                $rawMaterial = $piItem ? $piItem->rawMaterial : null;

                $rawMaterialId = $rawMaterial ? $rawMaterial->id : ($item->raw_material_id ?? null);
                $rawMaterialName = $rawMaterial
                    ? ($rawMaterial->name . ' (' . $rawMaterial->code . ')')
                    : ($item->raw_material_name ?? 'Unknown Material');

                $storeCategoryId = $rawMaterial ? $rawMaterial->store_category_id : null;
                $storeCategoryName = ($rawMaterial && $rawMaterial->storeCategory)
                    ? ($rawMaterial->storeCategory->category_name . ' (' . $rawMaterial->storeCategory->code . ')')
                    : '-';

                $uomId = $piItem ? $piItem->uom_id : ($item->uom_id ?? null);
                $uomName = ($piItem && $piItem->uom) ? $piItem->uom->uom_code : '-';

                $rate = $piItem ? $piItem->rate : ($item->rate ?? 0);

                $brand = $piItem && $piItem->brand ? $piItem->brand : null;
                $brandName = $brand ? $brand->brand_name . ' (' . $brand->code . ')' : '-';
                $artNo = $item->art_no ?? '-';

                return [
                    'id' => $item->id,
                    'grn_entry_item_id' => $item->id,
                    'stock_type' => 'raw_material',
                    'raw_material_id' => $rawMaterialId,
                    'raw_material_name' => $rawMaterialName,
                    'store_category_id' => $storeCategoryId,
                    'store_category_name' => $storeCategoryName,
                    'store_location_id' => $item->store_location_id,
                    'store_location_name' => $item->storeLocation->store_location ?? '-',
                    'uom_id' => $uomId,
                    'uom_name' => $uomName,
                    'qty_accepted' => $item->qty_accepted - $item->stockEntryItems->where('stock_entry_id', '!=', $stockEntryId)->sum('qty_in'),
                    'rate' => $rate,
                    'fabric_type_id' => $item->fabric_type_id,
                    'art_no' => $artNo,
                    'brand_name' => $brandName,
                ];
            });

        return response()->json([
            'success' => true,
            'grn_number' => $grnEntry->grn_number,
            'items' => $items
        ]);
    }

    public function getEntryItems($id)
    {
        $stockEntry = StockEntry::with(['stockEntryItems.rawMaterial.storeCategory', 'stockEntryItems.storeCategory'])->findOrFail($id);

        $items = $stockEntry->stockEntryItems->map(function ($item) {
            $category = $item->storeCategory ? ($item->storeCategory->category_name . ' (' . $item->storeCategory->code . ')') : '-';
            $material = $item->rawMaterial ? ($item->rawMaterial->name . ' (' . $item->rawMaterial->code . ')') : ($item->finished_item_code ?: '-');

            return [
                'id' => $item->id,
                'category' => $category,
                'material' => $material,
                'art_no' => $item->art_no ?: '-',
                'current_qty' => $item->qty_in - $item->qty_out,
            ];
        });

        return response()->json(['success' => true, 'items' => $items]);
    }

    public function quickAdjustment(Request $request)
    {
        $request->validate([
            'adjustments' => 'required|array',
            'adjustments.*.item_id' => 'required|exists:stock_entry_items,id',
            'adjustments.*.qty_to_add' => 'required|numeric',
            'adjustments.*.reason' => 'required',
            'adjustments.*.approved_by' => 'required'
        ]);

        DB::beginTransaction();
        try {
            foreach ($request->adjustments as $adj) {
                $item = StockEntryItem::findOrFail($adj['item_id']);

                $previousAvailable = $item->qty_in - $item->qty_out;
                $newAvailable = $previousAvailable + $adj['qty_to_add'];

                $item->qty_in = $item->qty_in + $adj['qty_to_add'];
                $item->save();

                $count = StockEntryAdjustment::count();
                $adjNo = 'ADJ-SE-' . date('Ymd') . '-' . str_pad($count + 1, 4, '0', STR_PAD_LEFT);

                StockEntryAdjustment::create([
                    'adjustment_no' => $adjNo,
                    'stock_entry_item_id' => $item->id,
                    'raw_material_id' => $item->raw_material_id,
                    'qty' => $adj['qty_to_add'],
                    'previous_stock' => $previousAvailable,
                    'new_stock' => $newAvailable,
                    'approved_by' => $adj['approved_by'],
                    'reason' => $adj['reason'],
                    'status' => 'Posted',
                    'created_by' => auth()->id()
                ]);
            }

            DB::commit();
            return response()->json(['success' => true, 'message' => 'Stock adjusted successfully']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function adjustFabricClosingPage()
    {
        if (auth()->id() != 1 && !auth()->user()->can('create stock-entry-raw-materials')) {
            return unauthorizedRedirect();
        }

        $storeCategories = DB::table('store_categories')
            ->whereIn('id', [1, 2, 7])
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['id', 'category_name']);

        $brandsByCategory = [];
        foreach ([1, 2, 7] as $catId) {
            $mappedBrandIds = DB::table('brand_store_categories')
                ->where('store_category_id', $catId)
                ->pluck('brand_id')
                ->all();

            $stockBrandIds = DB::table('stock_entry_items')
                ->where('stock_type', 'raw_material')
                ->where(function ($q) use ($catId) {
                    $q->where('store_category_id', $catId);
                    if ($catId === 1) {
                        $q->orWhereNull('store_category_id');
                    }
                })
                ->whereNotNull('brand_id')
                ->whereNull('deleted_at')
                ->distinct()
                ->pluck('brand_id')
                ->all();

            $allBrandIds = array_values(array_unique(array_merge($mappedBrandIds, $stockBrandIds)));
            $brandsByCategory[$catId] = empty($allBrandIds)
                ? collect()
                : DB::table('brands')
                    ->whereIn('id', $allBrandIds)
                    ->whereNull('deleted_at')
                    ->orderBy('brand_name')
                    ->get(['id', 'brand_name']);
        }

        $brands = $brandsByCategory[1] ?? collect();
        $styles = DB::table('styles')->whereNull('deleted_at')->orderBy('style_name')->get(['id', 'style_name']);
        $widths = DB::table('fabric_sizes')->whereNull('deleted_at')->orderBy('width')->get(['id', 'width']);
        $artNos = DB::table('stock_entry_items')
            ->where('stock_type', 'raw_material')
            ->where(function ($q) {
                $q->where('store_category_id', 1)->orWhereNull('store_category_id');
            })
            ->whereNull('deleted_at')
            ->whereNotNull('art_no')
            ->where('art_no', '!=', '')
            ->distinct()
            ->orderBy('art_no')
            ->pluck('art_no');

        return view('stock_entry.adjust_fabric_closing', compact('storeCategories', 'brandsByCategory', 'brands', 'styles', 'widths', 'artNos'));
    }

    public function getFabricClosingSummary(Request $request, \App\Services\FabricStockAdjustmentService $service)
    {
        $request->validate([
            'art_no' => 'required|string',
        ]);

        $summary = $service->getClosingSummary($request->only([
            'brand_id',
            'brand',
            'style_id',
            'style_name',
            'fabric_width_id',
            'width',
            'art_no',
        ]));

        return response()->json(['success' => true, 'data' => $summary]);
    }

    public function adjustFabricClosing(Request $request, \App\Services\FabricStockAdjustmentService $service)
    {
        $validated = $request->validate([
            'art_no' => 'required|string',
            'target_closing' => 'required|numeric|min:0',
            'reason' => 'required|string|max:255',
            'approved_by' => 'required|string|max:120',
            'brand_id' => 'nullable',
            'brand' => 'nullable|string',
            'style_id' => 'nullable',
            'style_name' => 'nullable|string',
            'fabric_width_id' => 'nullable',
            'width' => 'nullable|string',
        ]);

        try {
            $result = $service->adjustClosing($validated);
            $firstAdjId = StockEntryAdjustment::where('adjustment_no', $result['adjustment_no'])->value('id') ?? 0;
            addLog(
                'create',
                'Stock Adjustment',
                'stock_entry_adjustments',
                $firstAdjId,
                ['previous_closing' => $result['previous_closing']],
                [
                    'adjustment_no' => $result['adjustment_no'],
                    'art_no' => $validated['art_no'],
                    'width' => $validated['width'] ?? '-',
                    'target_closing' => $result['target_closing'],
                    'difference' => $result['difference'],
                    'reason' => $validated['reason'],
                    'approved_by' => $validated['approved_by'],
                    'affected_lots' => $result['affected_lots'],
                ],
                "Adjusted closing stock for {$validated['art_no']} ({$result['adjustment_no']}) from {$result['previous_closing']} to {$result['target_closing']}"
            );

            return response()->json([
                'success' => true,
                'message' => "Closing stock adjusted ({$result['adjustment_no']}). New closing: {$result['target_closing']}",
                'data' => $result,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Validation failed.',
            ], 422);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function getFabricBulkClosingSummary(Request $request, \App\Services\FabricStockAdjustmentService $service)
    {
        $storeCategoryId = (int) ($request->input('store_category_id') ?: 1);

        $rules = [
            'store_category_id' => 'nullable|integer|in:1,2,7',
            'brand_id' => 'required',
            'style_id' => $storeCategoryId === 1 ? 'required' : 'nullable',
            'fabric_width_id' => 'nullable',
            'art_no' => 'nullable|string',
        ];
        $request->validate($rules, [
            'brand_id.required' => 'Please select a Brand.',
            'style_id.required' => 'Please select a Style.',
        ]);

        $filters = [
            'store_category_id' => $storeCategoryId,
            'brand_id' => $request->input('brand_id'),
            'style_id' => $storeCategoryId === 1 ? $request->input('style_id') : null,
            'fabric_width_id' => $storeCategoryId === 1 ? $request->input('fabric_width_id') : null,
            'art_no' => $request->input('art_no'),
        ];
        $cacheKey = 'fabric_bulk_closing_' . (auth()->id() ?? 'guest') . '_' . md5(json_encode($filters));

        if ($request->boolean('fresh')) {
            Cache::forget($cacheKey);
        }

        $rows = Cache::remember($cacheKey, now()->addMinutes(5), function () use ($service, $filters) {
            return $service->getBulkClosingSummary($filters);
        });

        if (!$request->has('draw')) {
            return response()->json(['success' => true, 'data' => $rows]);
        }

        $totalAll = count($rows);
        $positiveRows = array_values(array_filter($rows, function ($row) {
            return (float) ($row['current_closing'] ?? 0) > 0;
        }));
        $positiveCount = count($positiveRows);

        $showZeroParam = $request->input('show_zero', 'auto');
        if ($showZeroParam === 'auto') {
            $autoShowZero = $positiveCount === 0 && $totalAll > 0;
            $baseRows = $autoShowZero ? $rows : $positiveRows;
        } else {
            $autoShowZero = filter_var($showZeroParam, FILTER_VALIDATE_BOOLEAN);
            $baseRows = $autoShowZero ? $rows : $positiveRows;
        }

        $recordsTotal = count($baseRows);

        $searchValue = trim((string) $request->input('search.value', ''));
        if ($searchValue !== '') {
            $needle = mb_strtolower($searchValue);
            $filteredRows = array_values(array_filter($baseRows, function ($row) use ($needle) {
                $artNo = mb_strtolower((string) ($row['art_no'] ?? ''));
                $width = mb_strtolower((string) ($row['width'] ?? ''));
                $materialName = mb_strtolower((string) ($row['material_name'] ?? ''));
                $materialCode = mb_strtolower((string) ($row['material_code'] ?? ''));
                return str_contains($artNo, $needle)
                    || str_contains($width, $needle)
                    || str_contains($materialName, $needle)
                    || str_contains($materialCode, $needle);
            }));
        } else {
            $filteredRows = $baseRows;
        }

        $recordsFiltered = count($filteredRows);

        $orderColIdx = $request->input('order.0.column');
        $orderDir = strtolower((string) $request->input('order.0.dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        if ($orderColIdx !== null && $orderColIdx !== '') {
            $colIdx = (int) $orderColIdx;
            if ($colIdx === 1 || $colIdx === 2 || $colIdx === 3) {
                usort($filteredRows, function ($a, $b) use ($colIdx, $orderDir, $storeCategoryId) {
                    if ($colIdx === 1) {
                        $valA = $storeCategoryId !== 1 ? ($a['material_name'] ?? '') : ($a['art_no'] ?? '');
                        $valB = $storeCategoryId !== 1 ? ($b['material_name'] ?? '') : ($b['art_no'] ?? '');
                        $cmp = strnatcasecmp((string) $valA, (string) $valB);
                    } elseif ($colIdx === 2) {
                        if ($storeCategoryId !== 1) {
                            $cmp = ((float) ($a['current_closing'] ?? 0)) <=> ((float) ($b['current_closing'] ?? 0));
                        } else {
                            $cmp = strnatcasecmp((string) ($a['width'] ?? ''), (string) ($b['width'] ?? ''));
                        }
                    } else {
                        $cmp = ((float) ($a['current_closing'] ?? 0)) <=> ((float) ($b['current_closing'] ?? 0));
                    }
                    return $orderDir === 'desc' ? -$cmp : $cmp;
                });
            } elseif ($colIdx === 0 && $orderDir === 'desc') {
                $filteredRows = array_reverse($filteredRows);
            }
        }

        $start = max(0, (int) $request->input('start', 0));
        $length = (int) $request->input('length', 10);
        $pagedRows = $length > 0
            ? array_slice($filteredRows, $start, $length)
            : array_slice($filteredRows, $start);

        foreach ($pagedRows as $i => &$row) {
            $row['DT_RowIndex'] = $start + $i + 1;
            $row['row_key'] = $storeCategoryId !== 1
                ? ('rm::' . ($row['raw_material_id'] ?? ($row['art_no'] ?? $i)))
                : (($row['art_no'] ?? '') . '::' . ($row['fabric_width_id'] ?? ''));
        }
        unset($row);

        return response()->json([
            'draw' => (int) $request->input('draw', 1),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'total_all' => $totalAll,
            'positive_count' => $positiveCount,
            'auto_show_zero' => $autoShowZero,
            'data' => array_values($pagedRows),
        ]);
    }

    public function adjustFabricClosingBulk(Request $request, \App\Services\FabricStockAdjustmentService $service)
    {
        $storeCategoryId = (int) ($request->input('store_category_id') ?: 1);

        $validated = $request->validate([
            'store_category_id' => 'nullable|integer|in:1,2,7',
            'brand_id' => 'required',
            'style_id' => $storeCategoryId === 1 ? 'required' : 'nullable',
            'reason' => 'required|string|max:255',
            'approved_by' => 'required|string|max:120',
            'items' => 'required|array|min:1',
            'items.*.art_no' => 'nullable|string',
            'items.*.raw_material_id' => 'nullable|integer',
            'items.*.material_name' => 'nullable|string',
            'items.*.fabric_width_id' => 'nullable',
            'items.*.width' => 'nullable|string',
            'items.*.target_closing' => 'required|numeric|min:0',
        ], [
            'brand_id.required' => 'Please select a Brand.',
            'style_id.required' => 'Please select a Style.',
            'items.required' => 'Please enter Target Physical Closing for at least one item.',
            'items.min' => 'Please enter Target Physical Closing for at least one item.',
        ]);

        try {
            $results = $service->adjustBulkClosing(
                $validated['items'],
                $validated['reason'],
                $validated['approved_by'],
                [
                    'store_category_id' => $storeCategoryId,
                    'brand_id' => $validated['brand_id'],
                    'style_id' => $storeCategoryId === 1 ? ($validated['style_id'] ?? null) : null,
                ]
            );

            foreach ($results as $res) {
                $firstAdjId = StockEntryAdjustment::where('adjustment_no', $res['adjustment_no'])->value('id') ?? 0;
                $itemLabel = $storeCategoryId !== 1
                    ? ($res['material_name'] ?? $res['art_no'])
                    : $res['art_no'];
                addLog(
                    'create',
                    'Stock Adjustment',
                    'stock_entry_adjustments',
                    $firstAdjId,
                    ['previous_closing' => $res['previous_closing']],
                    [
                        'store_category_id' => $storeCategoryId,
                        'adjustment_no' => $res['adjustment_no'],
                        'art_no' => $res['art_no'],
                        'raw_material_id' => $res['raw_material_id'] ?? null,
                        'material_name' => $res['material_name'] ?? null,
                        'width' => $res['width'],
                        'target_closing' => $res['target_closing'],
                        'difference' => $res['difference'],
                        'reason' => $validated['reason'],
                        'approved_by' => $validated['approved_by'],
                        'affected_lots' => $res['affected_lots'],
                    ],
                    "Adjusted closing stock for {$itemLabel} ({$res['adjustment_no']}) from {$res['previous_closing']} to {$res['target_closing']}"
                );
            }

            Cache::forget('fabric_bulk_closing_' . (auth()->id() ?? 'guest') . '_' . md5(json_encode([
                'brand_id' => (string) $validated['brand_id'],
                'style_id' => (string) $validated['style_id'],
            ])));

            $count = count($results);
            $successMsg = "Stock Adjusted — Successfully adjusted {$count} Art No(s).";
            session()->flash('success', $successMsg);

            return response()->json([
                'success' => true,
                'message' => $successMsg,
                'redirect_url' => route('stock_entries.adjustment_logs'),
                'data' => $results,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function adjustmentLogs($id = null)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view stock-entry-raw-materials') && !auth()->user()->can('view stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        $query = StockEntryAdjustment::with(['stockEntryItem.stockEntry', 'stockEntryItem.brand', 'stockEntryItem.style', 'rawMaterial', 'creator']);

        if ($id) {
            $query->whereHas('stockEntryItem', function ($q) use ($id) {
                $q->where('stock_entry_id', $id);
            });
        }

        $logs = $query->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->get()
            ->groupBy(function ($item) {
                return preg_replace('/(-A\d+)?(-L\d+)?$/', '', $item->adjustment_no);
            })
            ->map(function ($group) {
                return $group->sortBy('id')->first();
            })
            ->values();

        return view('stock_entry.adjustment_logs', compact('logs'));
    }

    public function adjustmentLogView($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view stock-entry-raw-materials') && !auth()->user()->can('view stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        $log = StockEntryAdjustment::with([
            'stockEntryItem.brand',
            'stockEntryItem.style',
            'stockEntryItem.fabricWidth',
            'stockEntryItem.stockEntry',
            'rawMaterial',
            'creator',
        ])->findOrFail($id);

        $baseAdjNo = preg_replace('/(-A\d+)?(-L\d+)?$/', '', $log->adjustment_no);

        $allAdjustments = StockEntryAdjustment::with([
            'stockEntryItem.fabricWidth',
            'stockEntryItem.stockEntry',
            'rawMaterial',
        ])
            ->where(function ($q) use ($baseAdjNo) {
                $q->where('adjustment_no', $baseAdjNo)
                  ->orWhere('adjustment_no', 'like', $baseAdjNo . '-A%')
                  ->orWhere('adjustment_no', 'like', $baseAdjNo . '-L%');
            })
            ->orderBy('id', 'asc')
            ->get();

        $activityLogsByRecordId = \App\Models\Log::where('table_name', 'stock_entry_adjustments')
            ->whereIn('record_id', $allAdjustments->pluck('id')->all())
            ->get()
            ->keyBy('record_id');

        $groupedItems = $allAdjustments->groupBy(function ($adj) {
            return preg_replace('/-L\d+$/', '', $adj->adjustment_no);
        })->map(function ($itemLots) use ($activityLogsByRecordId) {
            $first = $itemLots->first();
            $stItem = $first->stockEntryItem;
            $artNo = $stItem && $stItem->art_no ? $stItem->art_no : '-';
            $materialName = $first->rawMaterial
                ? $first->rawMaterial->name
                : ($stItem && $stItem->art_no ? $stItem->art_no : '-');
            $materialCode = $first->rawMaterial ? ($first->rawMaterial->code ?? '') : '';
            $width = $stItem && $stItem->fabricWidth
                ? $stItem->fabricWidth->width
                : ($stItem && $stItem->size ? $stItem->size : '-');

            $activityLog = $itemLots->map(fn ($lot) => $activityLogsByRecordId->get($lot->id))->filter()->first();
            $oldValues = $activityLog && $activityLog->old_values ? json_decode($activityLog->old_values, true) : null;
            $newValues = $activityLog && $activityLog->new_values ? json_decode($activityLog->new_values, true) : null;

            $prevStock = isset($oldValues['previous_closing'])
                ? round((float) $oldValues['previous_closing'], 2)
                : round((float) $itemLots->sum('previous_stock'), 2);
            $newStock = isset($newValues['target_closing'])
                ? round((float) $newValues['target_closing'], 2)
                : round((float) $itemLots->sum('new_stock'), 2);
            $diff = isset($newValues['difference'])
                ? round((float) $newValues['difference'], 2)
                : round((float) $itemLots->sum('qty'), 2);

            return [
                'art_no' => $artNo,
                'material_name' => $materialName,
                'material_code' => $materialCode,
                'width' => $width,
                'prev_stock' => $prevStock,
                'new_stock' => $newStock,
                'diff' => $diff,
                'lots' => $itemLots->map(function ($lot) {
                    $lotItem = $lot->stockEntryItem;
                    $lotEntry = $lotItem ? $lotItem->stockEntry : null;
                    $lotMaterial = $lot->rawMaterial
                        ? $lot->rawMaterial->name . ($lot->rawMaterial->code ? ' (' . $lot->rawMaterial->code . ')' : '')
                        : '-';
                    $lotInward = $lotItem ? (float) $lotItem->qty_in : 0;
                    $lotPrevOutward = $lot->qty < 0
                        ? max(0, $lotInward - (float) $lot->previous_stock)
                        : ($lotItem ? (float) $lotItem->qty_out : 0);

                    return [
                        'stock_entry_id' => $lotEntry ? $lotEntry->id : null,
                        'stock_entry_no' => $lotEntry ? $lotEntry->stock_entry_no : '-',
                        'stock_date' => $lotEntry && $lotEntry->stock_date ? \Carbon\Carbon::parse($lotEntry->stock_date)->format('d-m-Y') : '-',
                        'material' => $lotMaterial,
                        'inward' => $lotItem ? number_format($lotInward, 2) : '-',
                        'prev_outward' => $lotItem ? number_format($lotPrevOutward, 2) : '-',
                        'prev_balance' => number_format((float) $lot->previous_stock, 2),
                        'adjusted_qty' => ($lot->qty >= 0 ? '+' : '') . number_format((float) $lot->qty, 2),
                        'is_positive' => $lot->qty >= 0,
                        'new_balance' => number_format((float) $lot->new_stock, 2),
                    ];
                })->values(),
            ];
        })->values();

        $storeCategoryId = (int) ($log->store_category_id ?? ($log->stockEntryItem->store_category_id ?? 1));
        $storeCategoryName = DB::table('store_categories')->where('id', $storeCategoryId)->value('category_name') ?? 'FABRIC';

        return view('stock_entry.adjustment_log_view', compact('log', 'baseAdjNo', 'groupedItems', 'storeCategoryId', 'storeCategoryName'));
    }

    public function exportFinishedGoods(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        return Excel::download(new FinishedGoodsStockExport($request->all()), 'finished_goods_stock_' . date('Ymd_His') . '.xlsx');
    }

    public function exportBarcode(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        return Excel::download(new BarcodeExport($request->all()), 'barcode_export_' . date('Ymd_His') . '.xlsx');
    }

    public function exportRawMaterials(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view stock-entry-raw-materials')) {
            return unauthorizedRedirect();
        }

        return Excel::download(new RawMaterialStockExport($request->all()), 'raw_material_stock_' . date('Ymd_His') . '.xlsx');
    }

    public function importRawMaterials(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('create stock-entry-raw-materials')) {
            return unauthorizedRedirect();
        }

        $request->validate([
            'import_file' => 'required|mimes:csv,txt,xlsx,xls'
        ]);

        try {
            Excel::import(new RawMaterialStockImport, $request->file('import_file'));
            return redirect('stock_entries?tab=raw_materials')->with('success', 'Raw Materials Stock imported successfully.');
        } catch (ValidationException $e) {
            $errorMessages = [];
            foreach ($e->errors() as $messages) {
                if (is_array($messages)) {
                    $errorMessages = array_merge($errorMessages, $messages);
                } else {
                    $errorMessages[] = $messages;
                }
            }
            return redirect('stock_entries?tab=raw_materials')->with('error', implode('<br>', $errorMessages));
        } catch (\Exception $e) {
            LaravelLog::error('Raw material stock import failed', ['exception' => $e]);
            return redirect('stock_entries?tab=raw_materials')->with('error', $e->getMessage());
        }
    }
    public function importFinishedGoods(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        $request->validate([
            'import_file' => 'required|mimes:csv,txt,xlsx,xls'
        ]);

        try {
            set_time_limit(0); // Prevent timeout for large imports
            Excel::import(new FinishedGoodsStockImport, $request->file('import_file'));
            return redirect('stock_entries?tab=finished_goods')->with('success', 'Finished Goods Stock imported successfully.');
        } catch (\Exception $e) {
            return redirect('stock_entries?tab=finished_goods')->with('error', $e->getMessage());
        }
    }

    public function importScrapMaterials(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('create stock-entry-raw-materials')) {
            return unauthorizedRedirect();
        }

        $request->validate([
            'import_file' => 'required|mimes:csv,txt,xlsx,xls'
        ]);

        try {
            Excel::import(new ScrapStockImport, $request->file('import_file'));
            return redirect('stock_entries?tab=raw_materials')->with('success', 'Scrap Materials Stock imported successfully.');
        } catch (ValidationException $e) {
            $errorMessages = [];
            foreach ($e->errors() as $messages) {
                if (is_array($messages)) {
                    $errorMessages = array_merge($errorMessages, $messages);
                } else {
                    $errorMessages[] = $messages;
                }
            }
            return redirect('stock_entries?tab=raw_materials')->with('error', implode('<br>', $errorMessages));
        } catch (\Exception $e) {
            LaravelLog::error('Scrap material stock import failed', ['exception' => $e]);
            return redirect('stock_entries?tab=raw_materials')->with('error', $e->getMessage());
        }
    }

    public function downloadScrapMaterialSample()
    {
        $headers = [
            'Stock Date',
            'Store Category',
            'Scrap Material Name',
            'UOM',
            'Qty In',
            'Price',
            'Remarks'
        ];

        $callback = function () use ($headers) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($file, $headers);
            fputcsv($file, [
                date('d-m-Y'),
                'SCRAP STORE',
                'CANVAS WASTE',
                'KGS',
                '100.50',
                '45.00',
                'Sample scrap remarks'
            ]);
            fclose($file);
        };

        return response()->streamDownload($callback, 'Scrap_Store_Stock_Sample.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function downloadRawMaterialSample()
    {
        $headers = [
            'Stock Date',
            'Warehouse',
            'Store Category',
            'Raw Material',
            'Style',
            'Fabric Width',
            'Color',
            'Brand',
            'Art No',
            'UOM',
            'Qty In',
            'Price',
            'Store Location',
            'Remarks'
        ];

        $callback = function () use ($headers) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($file, $headers);
            fputcsv($file, [
                date('d-m-Y'),
                'HEAD OFFICE',
                'Category Code / Name',
                'Raw Material Code / Name',
                'PRINT',
                '58',
                'Red',
                'CASINO FORMAL',
                'ART-1234',
                'PCS',
                '100',
                '50.00',
                'Store Location Name',
                'Sample import remarks'
            ]);
            fclose($file);
        };

        return response()->streamDownload($callback, 'Raw_Material_Stock_Sample.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function downloadFinishedGoodsSample()
    {
        $headers = [
            'Stock Date',
            'Brand',
            'Warehouse',
            'Product Code',
            'Art No',
            'Size',
            'Color',
            'Style',
            'Sleeve Type',
            'Store Type',
            'Qty In',
            'Qty Out',
            'Price',
            'Store Location',
            'SKU(Barcode)',
            'UOM',
            'Remarks'
        ];

        $callback = function () use ($headers) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($file, $headers);
            fputcsv($file, [
                date('d-m-Y'),
                'CASINO BRAVO',
                'HEAD OFFICE',
                'CB-PRT-FS',
                'CB0906-1',
                '38',
                'BLUE',
                'PRINT',
                'Full',
                'Finished Goods',
                '50',
                '0',
                '499.00',
                'S1',
                'BC309060',
                'PCS',
                'Sample finished goods import'
            ]);
            fputcsv($file, [
                date('d-m-Y'),
                'CASINO BRAVO',
                'HEAD OFFICE',
                'CB-PRT-FS',
                'CB0906-1',
                '38',
                'BLUE',
                'PRINT',
                'Full',
                'Return Goods Store',
                '10',
                '0',
                '499.00',
                'R1',
                'BC309060',
                'PCS',
                'External Customer Sales Return Stock'
            ]);
            fclose($file);
        };

        return response()->streamDownload($callback, 'Finished_Goods_Stock_Sample.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * Apply date / date-range filters (`date`, `from_date`, `to_date`) onto a StockEntry query.
     */
    private function applyStockDateFilters($query, Request $request): void
    {
        $parseDate = function (?string $value): ?string {
            $value = trim((string) $value);
            if ($value === '') {
                return null;
            }
            foreach (['d-m-Y', 'Y-m-d'] as $fmt) {
                try {
                    return Carbon::createFromFormat($fmt, $value)->format('Y-m-d');
                } catch (\Exception $e) {
                }
            }
            return null;
        };

        if ($request->filled('date')) {
            $rawDate = trim((string) $request->date);
            if (str_contains($rawDate, ' to ')) {
                [$fromRaw, $toRaw] = array_pad(explode(' to ', $rawDate, 2), 2, '');
                if ($from = $parseDate($fromRaw)) {
                    $query->whereDate('stock_date', '>=', $from);
                }
                if ($to = $parseDate($toRaw)) {
                    $query->whereDate('stock_date', '<=', $to);
                }
            } elseif ($single = $parseDate($rawDate)) {
                $query->whereDate('stock_date', $single);
            }
        }

        if ($request->filled('from_date') && ($fromDate = $parseDate($request->from_date))) {
            $query->whereDate('stock_date', '>=', $fromDate);
        }

        if ($request->filled('to_date') && ($toDate = $parseDate($request->to_date))) {
            $query->whereDate('stock_date', '<=', $toDate);
        }
    }

    /**
     * View White Stock Physical Inventory Difference Import Page
     */
    public function whiteStockDifferenceImportView()
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods') && !auth()->user()->can('view stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        $historyEntries = StockEntry::where(function ($q) {
                $q->where('remarks', 'like', '%White Stock Physical Inventory Audit Difference%')
                  ->orWhere('stock_entry_no', 'like', 'SE-DIFF-%');
            })
            ->with(['stockEntryItems'])
            ->orderBy('id', 'desc')
            ->get();

        $defaultExcelExists = file_exists('C:/Users/saitech/Downloads/WHITE STOCK DIFFERENCE DETAILS.xlsx');

        return view('stock_entry.white_stock_difference_import', compact('historyEntries', 'defaultExcelExists'));
    }

    /**
     * Preview White Stock Difference parsed from Excel
     */
    public function previewWhiteStockDifference(Request $request)
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        try {
            $filePath = null;
            if ($request->hasFile('import_file')) {
                $filePath = $request->file('import_file')->getRealPath();
            } else {
                $defaultPath = 'C:/Users/saitech/Downloads/WHITE STOCK DIFFERENCE DETAILS.xlsx';
                if (file_exists($defaultPath)) {
                    $filePath = $defaultPath;
                } elseif (file_exists(base_path('WHITE STOCK DIFFERENCE DETAILS.xlsx'))) {
                    $filePath = base_path('WHITE STOCK DIFFERENCE DETAILS.xlsx');
                }
            }

            if (!$filePath || !file_exists($filePath)) {
                return response()->json(['success' => false, 'message' => 'Excel file not found. Please upload WHITE STOCK DIFFERENCE DETAILS.xlsx'], 400);
            }

            $parsedData = $this->parseWhiteStockDifferenceFile($filePath);
            
            $previewRows = [];
            $addCount = 0;
            $addQty = 0;
            $lessCount = 0;
            $lessQty = 0;

            foreach ($parsedData as $entry) {
                $art = $entry['art_no'];
                $sleeve = $entry['sleeve'];
                $size = $entry['size'];
                $qty = $entry['qty'];
                $action = $entry['action'];

                if ($action === 'ADD') {
                    $addCount++;
                    $addQty += $qty;
                } else {
                    $lessCount++;
                    $lessQty += $qty;
                }

                $records = DB::table('stock_entry_items')
                    ->where('stock_type', 'finished_goods')
                    ->where('art_no', $art)
                    ->where('size', $size)
                    ->where('sleeve_type', $sleeve)
                    ->orderByRaw("CASE WHEN barcode IS NOT NULL AND barcode != '' THEN 1 ELSE 2 END ASC")
                    ->orderBy('id', 'desc')
                    ->get();

                $currentStock = (float)($records->sum('qty_in') - $records->sum('qty_out'));
                $diffSigned = ($action === 'ADD' ? +$qty : -$qty);
                $projectedStock = $currentStock + $diffSigned;

                $barcode = $records->first()?->barcode 
                    ?: \App\Http\Controllers\FgStockTakingController::resolveMasterBarcode($art, $size, $sleeve, 7);

                $previewRows[] = [
                    'excel_item'      => $entry['excel_item'],
                    'art_no'          => $art,
                    'sleeve'          => $sleeve,
                    'size'            => $size,
                    'action'          => $action,
                    'qty'             => $qty,
                    'diff_signed'     => $diffSigned,
                    'current_stock'   => $currentStock,
                    'projected_stock' => $projectedStock,
                    'barcode'         => $barcode,
                    'found'           => !$records->isEmpty(),
                ];
            }

            return response()->json([
                'success'    => true,
                'items'      => $previewRows,
                'add_count'  => $addCount,
                'add_qty'    => $addQty,
                'less_count' => $lessCount,
                'less_qty'   => $lessQty,
                'net_diff'   => $addQty - $lessQty,
                'total_rows' => count($previewRows),
            ]);

        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Process and commit White Stock Difference Import
     */
    public function processWhiteStockDifferenceImport(Request $request)
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        try {
            $filePath = null;
            if ($request->hasFile('import_file')) {
                $filePath = $request->file('import_file')->getRealPath();
            } else {
                $defaultPath = 'C:/Users/saitech/Downloads/WHITE STOCK DIFFERENCE DETAILS.xlsx';
                if (file_exists($defaultPath)) {
                    $filePath = $defaultPath;
                } elseif (file_exists(base_path('WHITE STOCK DIFFERENCE DETAILS.xlsx'))) {
                    $filePath = base_path('WHITE STOCK DIFFERENCE DETAILS.xlsx');
                }
            }

            if (!$filePath || !file_exists($filePath)) {
                return redirect()->back()->with('error', 'Excel file not found. Please upload WHITE STOCK DIFFERENCE DETAILS.xlsx');
            }

            $parsedData = $this->parseWhiteStockDifferenceFile($filePath);
            if (empty($parsedData)) {
                return redirect()->back()->with('error', 'No items found in the Excel file.');
            }

            DB::beginTransaction();

            $date = $request->stock_date ?: '2026-11-24';
            $remarks = $request->remarks ?: 'White Stock Physical Inventory Audit Difference (24-11-2026)';
            
            // Generate clean entry number
            $count = StockEntry::whereDate('created_at', Carbon::today())->count();
            $entryNo = 'SE-DIFF-' . date('Ymd') . '-' . str_pad($count + 1, 4, '0', STR_PAD_LEFT);

            $stockEntry = StockEntry::create([
                'stock_entry_no'         => $entryNo,
                'stock_date'             => $date,
                'entry_type'             => 'finished_goods',
                'warehouse_id'           => 3, // HEAD OFFICE
                'store_type_id'          => 3, // REGULAR STORE
                'from_store_location_id' => 155, // A7
                'to_store_location_id'   => 155, // A7
                'remarks'                => $remarks,
                'status'                 => 'Posted',
                'created_by'             => auth()->id() ?? 1,
            ]);

            $totalAdd = 0;
            $totalLess = 0;

            foreach ($parsedData as $entry) {
                $art = $entry['art_no'];
                $sleeve = $entry['sleeve'];
                $size = $entry['size'];
                $qty = (float)$entry['qty'];
                $action = $entry['action'];

                if ($action === 'ADD') {
                    $totalAdd += $qty;
                    $qtyIn = $qty;
                    $qtyOut = 0.00;
                } else {
                    $totalLess += $qty;
                    $qtyIn = 0.00;
                    $qtyOut = $qty;
                }

                $template = StockEntryItem::where('stock_type', 'finished_goods')
                    ->where('art_no', $art)
                    ->where('size', $size)
                    ->where('sleeve_type', $sleeve)
                    ->orderByRaw("CASE WHEN barcode IS NOT NULL AND barcode != '' THEN 1 ELSE 2 END ASC")
                    ->orderBy('id', 'desc')
                    ->first();

                $barcode = $template?->barcode 
                    ?: \App\Http\Controllers\FgStockTakingController::resolveMasterBarcode($art, $size, $sleeve, 7);
                $sku = $template?->sku ?: $barcode;
                $finishedItemCode = $template?->finished_item_code 
                    ?: ($sleeve === 'Full' ? 'CW-WHT-FS' : 'CW-WHT-HS');
                $price = $template?->price ?: 995.00;

                StockEntryItem::create([
                    'stock_entry_id'      => $stockEntry->id,
                    'stock_type'          => 'finished_goods',
                    'art_no'              => $art,
                    'finished_item_code'  => $finishedItemCode,
                    'sku'                 => $sku,
                    'barcode'             => $barcode,
                    'style_id'            => 7, // WHITE
                    'brand_id'            => 7, // CASINO WHITE
                    'sleeve_type'         => $sleeve,
                    'size'                => $size,
                    'store_location_id'   => 155, // A7
                    'warehouse_id'        => 3, // HEAD OFFICE
                    'store_type_id'       => 3,
                    'uom_id'              => 1, // PCS
                    'qty_in'              => $qtyIn,
                    'qty_out'             => $qtyOut,
                    'price'               => $price,
                ]);
            }

            DB::commit();

            return redirect()->route('stock_entries.white_difference_view')
                ->with('success', "Success! Created Stock Entry [{$entryNo}] with " . count($parsedData) . " items (+{$totalAdd} pcs Excess, -{$totalLess} pcs Shortage, Net: " . ($totalAdd - $totalLess) . " pcs).");

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Import failed: ' . $e->getMessage());
        }
    }

    /**
     * Delete / Revert White Stock Difference Entry
     */
    public function deleteWhiteStockDifferenceEntry($id)
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        try {
            $stockEntry = StockEntry::findOrFail($id);
            if (!str_starts_with($stockEntry->stock_entry_no, 'SE-DIFF-') && !str_contains($stockEntry->remarks, 'White Stock Physical Inventory Audit Difference')) {
                return redirect()->back()->with('error', 'Only White Stock Difference entries can be deleted via this action.');
            }

            DB::beginTransaction();
            StockEntryItem::where('stock_entry_id', $stockEntry->id)->forceDelete();
            $entryNo = $stockEntry->stock_entry_no;
            $stockEntry->forceDelete();
            DB::commit();

            return redirect()->route('stock_entries.white_difference_view')
                ->with('success', "Stock Entry [{$entryNo}] and all its items have been deleted. Stock adjustment is cleanly reverted.");
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Delete failed: ' . $e->getMessage());
        }
    }

    /**
     * Internal Excel parser for White Stock Difference file
     */
    protected function parseWhiteStockDifferenceFile(string $filePath): array
    {
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filePath);

        $artMap = [
            'REMI LINEN 050' => 'REMI LINEN 050',
            'SNOWFALL 010'   => 'SNOW FALL 010',
            'SWISS COTTON'   => 'SWISS COTTON',
            'SUNLIGHT 010'   => 'SUN LIGHT 010',
            'LINEN WEAR'     => 'LINEN WEAR',
            'NAWABI COTTON'  => 'NAWABI COTTON',
            'ORGANIC LINEN'  => 'ORGANIC LINEN',
            'RICHMAN WHITE'  => 'RICHMAN WHITE',
            'W09038A'        => 'NAWABI COTTON',
            'W09042A'        => 'RICHMAN WHITE',
            'ZODIAC LINEN'   => 'ZODIAC LINEN',
            'GERMAN'         => 'GERMAN COTTON',
        ];

        $getSleeveType = function ($sl) {
            $sl = trim(strtoupper($sl));
            if ($sl === 'F/S' || $sl === 'FS' || $sl === 'FULL') return 'Full';
            if ($sl === 'H/S' || $sl === 'HS' || $sl === 'HALF') return 'Half';
            return $sl;
        };

        $parseSheet = function ($sheet, $actionType) use ($artMap, $getSleeveType) {
            if (!$sheet) return [];
            $highestRow = $sheet->getHighestRow();
            $sizeCols = [
                'C' => '36', 'D' => '38', 'E' => '40', 'F' => '42',
                'G' => '44', 'H' => '46', 'I' => '48'
            ];
            $items = [];
            $mergeCells = $sheet->getMergeCells();

            for ($row = 6; $row <= $highestRow; $row++) {
                // Get effective Col A respecting merged cells
                $coordA = 'A' . $row;
                $excelItem = trim((string)$sheet->getCell($coordA)->getValue());
                foreach ($mergeCells as $range) {
                    if ($sheet->getCell($coordA)->isInRange($range)) {
                        $parts = explode(':', $range);
                        $excelItem = trim((string)$sheet->getCell($parts[0])->getValue());
                        break;
                    }
                }

                $slRaw = trim((string)$sheet->getCell('B' . $row)->getValue());
                if (empty($excelItem) && empty($slRaw)) continue;
                if (strtoupper($excelItem) === 'TOTAL' || strtoupper($slRaw) === 'TOTAL') continue;

                $dbArt = $artMap[$excelItem] ?? $excelItem;
                $sleeve = $getSleeveType($slRaw);

                foreach ($sizeCols as $col => $size) {
                    $qtyVal = $sheet->getCell($col . $row)->getValue();
                    $qty = is_numeric($qtyVal) ? (int)$qtyVal : 0;
                    if ($qty > 0) {
                        $items[] = [
                            'excel_item' => $excelItem,
                            'art_no'     => $dbArt,
                            'sleeve'     => $sleeve,
                            'size'       => $size,
                            'qty'        => $qty,
                            'action'     => $actionType,
                        ];
                    }
                }
            }
            return $items;
        };

        $addItems = $parseSheet($spreadsheet->getSheetByName('ADD PCS'), 'ADD');
        $lessItems = $parseSheet($spreadsheet->getSheetByName('LESS PCS'), 'LESS');

        return array_merge($addItems, $lessItems);
    }

    /**
     * View Dhoti Stock Physical Inventory Difference Import Page
     */
    public function dhotiStockDifferenceImportView()
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods') && !auth()->user()->can('view stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        $historyEntries = StockEntry::where(function ($q) {
                $q->where('remarks', 'like', '%Dhoti Stock Physical Inventory Audit Difference%')
                  ->orWhere('stock_entry_no', 'like', 'SE-DIFF-DHOTI-%');
            })
            ->with(['stockEntryItems'])
            ->orderBy('id', 'desc')
            ->get();

        $defaultExcelExists = file_exists('C:/Users/saitech/Downloads/DHOTI STOCK DIFFERENCE.xlsx');

        return view('stock_entry.dhoti_stock_difference_import', compact('historyEntries', 'defaultExcelExists'));
    }

    /**
     * Preview Dhoti Stock Difference parsed from Excel
     */
    public function previewDhotiStockDifference(Request $request)
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        try {
            $filePath = null;
            if ($request->hasFile('import_file')) {
                $filePath = $request->file('import_file')->getRealPath();
            } else {
                $defaultPath = 'C:/Users/saitech/Downloads/DHOTI STOCK DIFFERENCE.xlsx';
                if (file_exists($defaultPath)) {
                    $filePath = $defaultPath;
                } elseif (file_exists(base_path('DHOTI STOCK DIFFERENCE.xlsx'))) {
                    $filePath = base_path('DHOTI STOCK DIFFERENCE.xlsx');
                }
            }

            if (!$filePath || !file_exists($filePath)) {
                return response()->json(['success' => false, 'message' => 'Excel file not found. Please upload DHOTI STOCK DIFFERENCE.xlsx'], 400);
            }

            $parsedData = $this->parseDhotiStockDifferenceFile($filePath);
            
            $previewRows = [];
            $addCount = 0;
            $addQty = 0;
            $lessCount = 0;
            $lessQty = 0;

            foreach ($parsedData as $entry) {
                $excelItem = $entry['excel_item'];
                $candidates = $entry['candidates'];
                $sleeve = $entry['sleeve'];
                $size = $entry['size'];
                $qty = $entry['qty'];
                $action = $entry['action'];

                if ($action === 'ADD') {
                    $addCount++;
                    $addQty += $qty;
                } else {
                    $lessCount++;
                    $lessQty += $qty;
                }

                $records = DB::table('stock_entry_items')
                    ->where('stock_type', 'finished_goods')
                    ->whereIn('art_no', $candidates)
                    ->where('size', $size)
                    ->where('sleeve_type', $sleeve)
                    ->orderByRaw("CASE WHEN barcode IS NOT NULL AND barcode != '' THEN 1 ELSE 2 END ASC")
                    ->orderBy('id', 'desc')
                    ->get();

                $currentStock = (float)($records->sum('qty_in') - $records->sum('qty_out'));
                $diffSigned = ($action === 'ADD' ? +$qty : -$qty);
                $projectedStock = $currentStock + $diffSigned;

                $firstRecord = $records->first();
                $matchedArtNo = $firstRecord?->art_no ?: ($candidates[0] ?? $excelItem);
                $brandId = $firstRecord?->brand_id ?: (str_starts_with(strtoupper($excelItem), 'CDC') ? 24 : 10);

                $barcode = $firstRecord?->barcode 
                    ?: \App\Http\Controllers\FgStockTakingController::resolveMasterBarcode($matchedArtNo, $size, $sleeve, $brandId);
                $sku = $firstRecord?->sku ?: $barcode;

                $previewRows[] = [
                    'excel_item'      => $excelItem,
                    'art_no'          => $matchedArtNo,
                    'sleeve'          => $sleeve,
                    'size'            => $size,
                    'action'          => $action,
                    'qty'             => $qty,
                    'diff_signed'     => $diffSigned,
                    'current_stock'   => $currentStock,
                    'projected_stock' => $projectedStock,
                    'barcode'         => $barcode,
                    'sku'             => $sku,
                    'found'           => !$records->isEmpty(),
                ];
            }

            return response()->json([
                'success'    => true,
                'items'      => $previewRows,
                'add_count'  => $addCount,
                'add_qty'    => $addQty,
                'less_count' => $lessCount,
                'less_qty'   => $lessQty,
                'net_diff'   => $addQty - $lessQty,
                'total_rows' => count($previewRows),
            ]);

        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Process and commit Dhoti Stock Difference Import
     */
    public function processDhotiStockDifferenceImport(Request $request)
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        try {
            $filePath = null;
            if ($request->hasFile('import_file')) {
                $filePath = $request->file('import_file')->getRealPath();
            } else {
                $defaultPath = 'C:/Users/saitech/Downloads/DHOTI STOCK DIFFERENCE.xlsx';
                if (file_exists($defaultPath)) {
                    $filePath = $defaultPath;
                } elseif (file_exists(base_path('DHOTI STOCK DIFFERENCE.xlsx'))) {
                    $filePath = base_path('DHOTI STOCK DIFFERENCE.xlsx');
                }
            }

            if (!$filePath || !file_exists($filePath)) {
                return redirect()->back()->with('error', 'Excel file not found. Please upload DHOTI STOCK DIFFERENCE.xlsx');
            }

            $parsedData = $this->parseDhotiStockDifferenceFile($filePath);
            if (empty($parsedData)) {
                return redirect()->back()->with('error', 'No items found in the Dhoti Excel file.');
            }

            DB::beginTransaction();

            $date = $request->stock_date ?: '2026-11-24';
            $remarks = $request->remarks ?: 'Dhoti Stock Physical Inventory Audit Difference (24-11-2026)';
            
            // Generate clean entry number
            $count = StockEntry::whereDate('created_at', Carbon::today())->count();
            $entryNo = 'SE-DIFF-DHOTI-' . date('Ymd') . '-' . str_pad($count + 1, 4, '0', STR_PAD_LEFT);

            $stockEntry = StockEntry::create([
                'stock_entry_no'         => $entryNo,
                'stock_date'             => $date,
                'entry_type'             => 'finished_goods',
                'warehouse_id'           => 3, // HEAD OFFICE
                'store_type_id'          => 3, // REGULAR STORE
                'from_store_location_id' => 155, // A7 / FINISHED GOODS
                'to_store_location_id'   => 155, // A7 / FINISHED GOODS
                'remarks'                => $remarks,
                'status'                 => 'Posted',
                'created_by'             => auth()->id() ?? 1,
            ]);

            $totalAdd = 0;
            $totalLess = 0;

            foreach ($parsedData as $entry) {
                $excelItem = $entry['excel_item'];
                $candidates = $entry['candidates'];
                $sleeve = $entry['sleeve'];
                $size = $entry['size'];
                $qty = (float)$entry['qty'];
                $action = $entry['action'];

                if ($action === 'ADD') {
                    $totalAdd += $qty;
                    $qtyIn = $qty;
                    $qtyOut = 0.00;
                } else {
                    $totalLess += $qty;
                    $qtyIn = 0.00;
                    $qtyOut = $qty;
                }

                // 1. Try to find exact match template by size & sleeve
                $template = StockEntryItem::where('stock_type', 'finished_goods')
                    ->whereIn('art_no', $candidates)
                    ->where('size', $size)
                    ->where('sleeve_type', $sleeve)
                    ->orderByRaw("CASE WHEN barcode IS NOT NULL AND barcode != '' THEN 1 ELSE 2 END ASC")
                    ->orderBy('id', 'desc')
                    ->first();

                // 2. Fallback to any record with candidate art_no to borrow properties
                if (!$template) {
                    $template = StockEntryItem::where('stock_type', 'finished_goods')
                        ->whereIn('art_no', $candidates)
                        ->orderByRaw("CASE WHEN barcode IS NOT NULL AND barcode != '' THEN 1 ELSE 2 END ASC")
                        ->orderBy('id', 'desc')
                        ->first();
                }

                $matchedArtNo = $template?->art_no ?: ($candidates[0] ?? $excelItem);
                $brandId = $template?->brand_id ?: (str_starts_with(strtoupper($excelItem), 'CDC') ? 24 : 10);
                $styleId = $template?->style_id ?: 1;

                $barcode = ($template && $template->size === $size && $template->sleeve_type === $sleeve) ? $template->barcode : null;
                if (empty($barcode)) {
                    $barcode = \App\Http\Controllers\FgStockTakingController::resolveMasterBarcode($matchedArtNo, $size, $sleeve, $brandId);
                }
                $sku = $barcode ?: ($template?->sku ?: $matchedArtNo);

                $finishedItemCode = $template?->finished_item_code 
                    ?: ($sleeve === 'Full' ? 'CDS-PLN-FS' : 'CDS-PLN-HS');
                $price = $template?->price ?: 570.00;
                $storeLocationId = $template?->store_location_id ?: 155;

                StockEntryItem::create([
                    'stock_entry_id'      => $stockEntry->id,
                    'stock_type'          => 'finished_goods',
                    'art_no'              => $matchedArtNo,
                    'finished_item_code'  => $finishedItemCode,
                    'sku'                 => $sku,
                    'barcode'             => $barcode,
                    'style_id'            => $styleId,
                    'brand_id'            => $brandId,
                    'sleeve_type'         => $sleeve,
                    'size'                => $size,
                    'store_location_id'   => $storeLocationId,
                    'warehouse_id'        => 3, // HEAD OFFICE
                    'store_type_id'       => 3,
                    'uom_id'              => 1, // PCS
                    'qty_in'              => $qtyIn,
                    'qty_out'             => $qtyOut,
                    'price'               => $price,
                ]);
            }

            DB::commit();

            return redirect()->route('stock_entries.dhoti_difference_view')
                ->with('success', "Success! Created Dhoti Stock Entry [{$entryNo}] with " . count($parsedData) . " items (+{$totalAdd} pcs ADD, -{$totalLess} pcs LESS, Net: " . ($totalAdd - $totalLess) . " pcs).");

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Import failed: ' . $e->getMessage());
        }
    }

    /**
     * Delete / Revert Dhoti Stock Difference Entry
     */
    public function deleteDhotiStockDifferenceEntry($id)
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        try {
            $stockEntry = StockEntry::findOrFail($id);
            if (!str_contains($stockEntry->stock_entry_no, 'DHOTI') && !str_contains($stockEntry->remarks, 'Dhoti Stock Physical Inventory Audit Difference')) {
                return redirect()->back()->with('error', 'Only Dhoti Stock Difference entries can be deleted via this action.');
            }

            DB::beginTransaction();
            StockEntryItem::where('stock_entry_id', $stockEntry->id)->forceDelete();
            $entryNo = $stockEntry->stock_entry_no;
            $stockEntry->forceDelete();
            DB::commit();

            return redirect()->route('stock_entries.dhoti_difference_view')
                ->with('success', "Stock Entry [{$entryNo}] and all its items have been deleted. Dhoti stock adjustment is cleanly reverted.");
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Delete failed: ' . $e->getMessage());
        }
    }

    /**
     * Internal Excel parser for Dhoti Stock Difference file
     */
    protected function parseDhotiStockDifferenceFile(string $filePath): array
    {
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filePath);
        $items = [];

        foreach (['ADD PCS' => 'ADD', 'LESS PCS' => 'LESS'] as $sheetName => $actionType) {
            $sheet = $spreadsheet->getSheetByName($sheetName);
            if (!$sheet) continue;

            $highestRow = $sheet->getHighestRow();
            $headerRow = 0;
            $itemCol = 'A';
            $sleeveCol = 'B';
            $sizeCols = [];

            // Detect header row dynamically
            for ($r = 1; $r <= 10; $r++) {
                for ($c = 'A'; $c <= 'E'; $c++) {
                    $val = strtoupper(trim((string)$sheet->getCell($c . $r)->getValue()));
                    if (in_array($val, ['ITEM NAME', 'ART NO', 'ITEM'])) {
                        $headerRow = $r;
                        $itemCol = $c;
                        $sleeveCol = chr(ord($c) + 1);
                        break 2;
                    }
                }
            }

            if (!$headerRow) continue;

            $startCol = chr(ord($sleeveCol) + 1);
            for ($c = $startCol; $c <= 'Z'; $c++) {
                $val = trim((string)$sheet->getCell($c . $headerRow)->getValue());
                if (in_array($val, ['36', '38', '40', '42', '44', '46', '48', '50'])) {
                    $sizeCols[$c] = $val;
                } elseif (strtoupper($val) === 'TOTAL') {
                    break;
                }
            }

            $mergeCells = $sheet->getMergeCells();
            $currentItem = '';

            for ($row = $headerRow + 1; $row <= $highestRow; $row++) {
                $coordItem = $itemCol . $row;
                $cellVal = trim((string)$sheet->getCell($coordItem)->getValue());

                $mergedVal = '';
                foreach ($mergeCells as $range) {
                    if ($sheet->getCell($coordItem)->isInRange($range)) {
                        $parts = explode(':', $range);
                        $mergedVal = trim((string)$sheet->getCell($parts[0])->getValue());
                        break;
                    }
                }

                if (!empty($cellVal)) {
                    $currentItem = $cellVal;
                } elseif (!empty($mergedVal)) {
                    $currentItem = $mergedVal;
                }

                $slRaw = trim((string)$sheet->getCell($sleeveCol . $row)->getValue());
                if (empty($currentItem) && empty($slRaw)) continue;
                if (in_array(strtoupper($currentItem), ['TOTAL', 'GRAND TOTAL', 'F/S', 'H/S']) || in_array(strtoupper($slRaw), ['TOTAL', 'GRAND TOTAL'])) continue;

                $sleeve = 'Full';
                $slUpper = strtoupper($slRaw);
                if ($slUpper === 'H/S' || $slUpper === 'HS' || $slUpper === 'HALF') {
                    $sleeve = 'Half';
                }

                $cands = $this->resolveDhotiCandidateArtNumbers($currentItem);

                foreach ($sizeCols as $col => $size) {
                    $qtyVal = $sheet->getCell($col . $row)->getCalculatedValue();
                    $qty = is_numeric($qtyVal) ? (float)$qtyVal : 0;
                    if ($qty > 0) {
                        $items[] = [
                            'excel_item' => $currentItem,
                            'candidates' => $cands,
                            'sleeve'     => $sleeve,
                            'size'       => $size,
                            'qty'        => $qty,
                            'action'     => $actionType,
                        ];
                    }
                }
            }
        }
        return $items;
    }

    /**
     * Helper to resolve candidate art number variations for Dhoti items
     */
    protected function resolveDhotiCandidateArtNumbers(string $excelItem): array
    {
        $clean = trim(preg_replace('/\s+/', ' ', $excelItem));
        $candidates = [$excelItem, $clean];

        $explicit = [
            'CD10003 - 01' => ['CDS10003-01', 'CDS10003-1', 'CD10003 - 01'],
            'CD10003 - 1'  => ['CDS10003-01', 'CDS10003-1', 'CD10003 - 1'],
        ];
        if (isset($explicit[$clean])) {
            return array_unique(array_merge($candidates, $explicit[$clean]));
        }

        if (preg_match('/^([A-Za-z]+)\s*(\d+)$/', $clean, $m)) {
            $prefix = $m[1];
            $num = (int)$m[2];
            $candidates[] = $prefix . ' - ' . sprintf('%02d', $num);
            $candidates[] = $prefix . ' - ' . $num;
            $candidates[] = $prefix . '-' . sprintf('%02d', $num);
            $candidates[] = $prefix . '-' . $num;
            $candidates[] = $prefix . ' ' . sprintf('%02d', $num);
            $candidates[] = $prefix . ' ' . $num;
        } elseif (preg_match('/^([A-Za-z0-9]+)\s*-\s*(\d+)$/', $clean, $m)) {
            $prefix = $m[1];
            $num = (int)$m[2];
            $candidates[] = $prefix . '-' . sprintf('%02d', $num);
            $candidates[] = $prefix . '-' . $num;
            $candidates[] = $prefix . ' - ' . sprintf('%02d', $num);
            $candidates[] = $prefix . ' - ' . $num;
            $candidates[] = $prefix . ' ' . sprintf('%02d', $num);
            $candidates[] = $prefix . ' ' . $num;
        }

        if (preg_match('/^CD(\d+.*)$/i', $clean, $m)) {
            $candidates[] = 'CDS' . $m[1];
            $candidates[] = 'CDS-' . $m[1];
        }

        return array_unique($candidates);
    }

    /**
     * Resolve the target Assorted StoreType ID (SINGLE STORE (ASSORTED))
     */
    protected function resolveAssortedStoreTypeId(): int
    {
        return (int) (StoreType::whereRaw('UPPER(TRIM(store_type_name)) = ?', ['SINGLE STORE (ASSORTED)'])
            ->orWhereRaw('UPPER(store_type_name) LIKE ?', ['%ASSORTED%'])
            ->value('id') ?? 12);
    }

    /**
     * Build grouped convertible stock rows for the given locations/filters.
     */
    protected function queryConvertibleLocationStock(array $storeLocationIds, ?int $brandId, ?int $warehouseId, int $targetStoreTypeId)
    {
        $query = DB::table('stock_entry_items as sei')
            ->join('stock_entries as se', 'sei.stock_entry_id', '=', 'se.id')
            ->leftJoin('store_locations as sl', 'sei.store_location_id', '=', 'sl.id')
            ->leftJoin('brands as b', 'sei.brand_id', '=', 'b.id')
            ->leftJoin('styles as st', 'sei.style_id', '=', 'st.id')
            ->leftJoin('warehouses as w', 'sei.warehouse_id', '=', 'w.id')
            ->leftJoin('store_types as stp', 'sei.store_type_id', '=', 'stp.id')
            ->whereNull('se.deleted_at')
            ->whereNull('sei.deleted_at')
            ->where('sei.stock_type', 'finished_goods')
            ->whereIn('sei.store_location_id', $storeLocationIds)
            ->where(function ($q) use ($targetStoreTypeId) {
                $q->whereNull('sei.store_type_id')
                  ->orWhere('sei.store_type_id', '!=', $targetStoreTypeId);
            });

        if ($brandId) {
            $query->where('sei.brand_id', $brandId);
        }
        if ($warehouseId) {
            $query->where('sei.warehouse_id', $warehouseId);
        }

        return $query->select(
                'sei.warehouse_id',
                DB::raw("COALESCE(w.warehouse_name, '-') as warehouse_name"),
                'sei.store_location_id',
                DB::raw("COALESCE(sl.store_location, '-') as store_location"),
                DB::raw('COALESCE(sei.store_type_id, 3) as source_store_type_id'),
                DB::raw("COALESCE(stp.store_type_name, 'REGULAR STORE') as source_store_name"),
                'sei.brand_id',
                DB::raw("COALESCE(b.brand_name, '-') as brand_name"),
                'sei.style_id',
                DB::raw("COALESCE(st.style_name, '-') as style_name"),
                'sei.art_no',
                'sei.finished_item_code',
                'sei.sku',
                DB::raw('MAX(sei.barcode) as barcode'),
                'sei.size',
                'sei.sleeve_type',
                DB::raw('MAX(sei.color_id) as color_id'),
                DB::raw('MAX(sei.uom_id) as uom_id'),
                DB::raw('COALESCE(MAX(CASE WHEN COALESCE(sei.qty_in, 0) > 0 THEN sei.price END), MAX(sei.price), 0) as price'),
                DB::raw('MAX(sei.store_category_id) as store_category_id'),
                DB::raw('MAX(sei.fabric_type_id) as fabric_type_id'),
                DB::raw('MAX(sei.fit_id) as fit_id'),
                DB::raw('MAX(sei.fabric_width_id) as fabric_width_id'),
                DB::raw('ROUND(SUM(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)), 2) as available_qty')
            )
            ->groupBy(
                'sei.warehouse_id',
                'w.warehouse_name',
                'sei.store_location_id',
                'sl.store_location',
                DB::raw('COALESCE(sei.store_type_id, 3)'),
                'stp.store_type_name',
                'sei.brand_id',
                'b.brand_name',
                'sei.style_id',
                'st.style_name',
                'sei.art_no',
                'sei.finished_item_code',
                'sei.sku',
                'sei.size',
                'sei.sleeve_type'
            )
            ->havingRaw('SUM(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)) > 0.0001')
            ->orderBy('sl.store_location')
            ->orderBy('sei.art_no')
            ->orderBy('sei.size')
            ->get();
    }

    /**
     * Build deterministic row key for preview <-> process selection matching.
     */
    protected function buildLocationAssortedRowKey(object $row): string
    {
        return md5(implode('|', [
            (string) ($row->warehouse_id ?? ''),
            (string) ($row->store_location_id ?? ''),
            (string) ($row->source_store_type_id ?? ''),
            (string) ($row->brand_id ?? ''),
            (string) ($row->style_id ?? ''),
            (string) ($row->art_no ?? ''),
            (string) ($row->finished_item_code ?? ''),
            (string) ($row->sku ?? ''),
            (string) ($row->barcode ?? ''),
            (string) ($row->size ?? ''),
            (string) ($row->sleeve_type ?? ''),
            (string) ($row->color_id ?? ''),
            (string) ($row->uom_id ?? ''),
            (string) ($row->price ?? ''),
        ]));
    }

    /**
     * Bulk Location Stock to Assorted Conversion View
     */
    public function locationAssortedConvertView()
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods') && !auth()->user()->can('view stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        $brands = \App\Models\Brand::active()
            ->whereIn(DB::raw('UPPER(TRIM(brand_name))'), ['CASINO DEAL', 'CASINO BRAVO', 'CASINO GOLD', 'CASINO BRAVO CORE'])
            ->orderBy('brand_name')
            ->get();
        $warehouses = Warehouse::active()->orderBy('warehouse_name')->get();
        $storeLocations = StoreLocation::active()->orderBy('store_location')->get();
        $targetStoreTypeId = $this->resolveAssortedStoreTypeId();
        $targetStore = StoreType::find($targetStoreTypeId);

        $historyEntries = StockEntry::where('entry_type', 'Stock Conversion')
            ->where('remarks', 'like', '%Location to Assorted%')
            ->withCount('stockEntryItems')
            ->orderBy('id', 'desc')
            ->limit(20)
            ->get();

        $historyIds = $historyEntries->pluck('id')->all();
        $locationsByEntry = [];
        if (!empty($historyIds)) {
            $locRows = DB::table('stock_entry_items as sei')
                ->join('store_locations as sl', 'sl.id', '=', 'sei.store_location_id')
                ->whereIn('sei.stock_entry_id', $historyIds)
                ->whereNull('sei.deleted_at')
                ->select('sei.stock_entry_id', 'sl.store_location')
                ->distinct()
                ->orderBy('sl.store_location')
                ->get();
            foreach ($locRows as $lr) {
                $locationsByEntry[$lr->stock_entry_id][] = $lr->store_location;
            }
        }
        foreach ($historyEntries as $he) {
            $he->converted_locations = $locationsByEntry[$he->id] ?? [];
        }

        return view('stock_entry.location_assorted_convert', compact(
            'brands',
            'warehouses',
            'storeLocations',
            'targetStore',
            'historyEntries'
        ));
    }

    /**
     * Preview convertible stock across selected store locations
     */
    public function previewLocationAssorted(Request $request)
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods') && !auth()->user()->can('view stock-entry-finished-goods')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $storeLocationIds = array_values(array_filter(array_map('intval', (array) $request->input('store_location_ids', []))));
        if (empty($storeLocationIds)) {
            return response()->json(['success' => false, 'message' => 'Please select at least one store location.'], 422);
        }

        $brandId = $request->filled('brand_id') ? (int) $request->brand_id : null;
        if (!$brandId) {
            return response()->json(['success' => false, 'message' => 'Please select a Brand.'], 422);
        }
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->warehouse_id : null;
        $targetStoreTypeId = $this->resolveAssortedStoreTypeId();

        $rows = $this->queryConvertibleLocationStock($storeLocationIds, $brandId, $warehouseId, $targetStoreTypeId);

        $items = [];
        $totalQty = 0.0;
        $locationsSet = [];

        foreach ($rows as $row) {
            $qty = round((float) $row->available_qty, 2);
            if ($qty <= 0) {
                continue;
            }
            $rowKey = $this->buildLocationAssortedRowKey($row);
            $totalQty += $qty;
            $locationsSet[$row->store_location_id] = true;

            $items[] = [
                'row_key' => $rowKey,
                'warehouse_name' => $row->warehouse_name,
                'store_location_id' => $row->store_location_id,
                'store_location' => $row->store_location,
                'source_store_name' => $row->source_store_name,
                'brand_name' => $row->brand_name,
                'style_name' => $row->style_name,
                'art_no' => $row->art_no ?: '-',
                'size' => $row->size ?: '-',
                'sleeve_type' => $row->sleeve_type ?: '-',
                'sku' => $row->sku ?: ($row->barcode ?: '-'),
                'barcode' => $row->barcode ?: ($row->sku ?: '-'),
                'price' => round((float) ($row->price ?? 0), 2),
                'available_qty' => $qty,
            ];
        }

        return response()->json([
            'success' => true,
            'items' => $items,
            'total_qty' => round($totalQty, 2),
            'total_skus' => count($items),
            'total_locations' => count($locationsSet),
        ]);
    }

    /**
     * Convert selected location stock into SINGLE STORE (ASSORTED) via Stock Conversion (OUT + IN)
     */
    public function processLocationAssorted(Request $request)
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $storeLocationIds = array_values(array_filter(array_map('intval', (array) $request->input('store_location_ids', []))));
        if (empty($storeLocationIds)) {
            return response()->json(['success' => false, 'message' => 'Please select at least one store location.'], 422);
        }

        $brandId = $request->filled('brand_id') ? (int) $request->brand_id : null;
        if (!$brandId) {
            return response()->json(['success' => false, 'message' => 'Please select a Brand.'], 422);
        }
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->warehouse_id : null;
        $selectedKeys = array_filter((array) $request->input('selected_keys', []));
        $targetLocationMode = $request->input('target_location_mode', 'same');
        $customTargetLocationId = $request->filled('target_location_id') ? (int) $request->target_location_id : null;

        if ($targetLocationMode === 'custom' && !$customTargetLocationId) {
            return response()->json(['success' => false, 'message' => 'Please select a target assorted store location.'], 422);
        }

        $stockDate = $request->input('stock_date') ?: now()->toDateString();
        $remarksInput = trim((string) $request->input('remarks', ''));
        $targetStoreTypeId = $this->resolveAssortedStoreTypeId();

        try {
            $result = DB::transaction(function () use (
                $storeLocationIds,
                $brandId,
                $warehouseId,
                $selectedKeys,
                $targetLocationMode,
                $customTargetLocationId,
                $stockDate,
                $remarksInput,
                $targetStoreTypeId
            ) {
                // Lock matching source StockEntryItem rows to prevent concurrent double conversion
                $lockQuery = StockEntryItem::whereNull('deleted_at')
                    ->where('stock_type', 'finished_goods')
                    ->whereIn('store_location_id', $storeLocationIds)
                    ->where(function ($q) use ($targetStoreTypeId) {
                        $q->whereNull('store_type_id')
                          ->orWhere('store_type_id', '!=', $targetStoreTypeId);
                    });
                if ($brandId) {
                    $lockQuery->where('brand_id', $brandId);
                }
                if ($warehouseId) {
                    $lockQuery->where('warehouse_id', $warehouseId);
                }
                $lockQuery->lockForUpdate()->pluck('id');

                $rows = $this->queryConvertibleLocationStock($storeLocationIds, $brandId, $warehouseId, $targetStoreTypeId);
                $selectedKeyMap = !empty($selectedKeys) ? array_flip($selectedKeys) : null;

                $toConvert = [];
                $totalQty = 0.0;
                $locationNames = [];

                foreach ($rows as $row) {
                    $qty = round((float) $row->available_qty, 2);
                    if ($qty <= 0) {
                        continue;
                    }
                    $rowKey = $this->buildLocationAssortedRowKey($row);
                    if ($selectedKeyMap !== null && !isset($selectedKeyMap[$rowKey])) {
                        continue;
                    }
                    $toConvert[] = $row;
                    $totalQty += $qty;
                    $locationNames[$row->store_location] = true;
                }

                if (empty($toConvert)) {
                    return ['empty' => true];
                }

                $firstWarehouseId = $warehouseId ?: ($toConvert[0]->warehouse_id ?: null);
                $firstSourceStoreId = (int) ($toConvert[0]->source_store_type_id ?: 3);
                $locSummary = implode(', ', array_slice(array_keys($locationNames), 0, 5));
                if (count($locationNames) > 5) {
                    $locSummary .= ' (+' . (count($locationNames) - 5) . ' more)';
                }

                $baseRemarks = 'Location to Assorted Conversion [' . $locSummary . ']';
                if ($remarksInput !== '') {
                    $baseRemarks .= ' - ' . $remarksInput;
                }

                $todayPrefix = 'SE-CONV-' . date('Ymd', strtotime($stockDate)) . '-';
                $existingCount = StockEntry::withTrashed()
                    ->where('stock_entry_no', 'like', $todayPrefix . '%')
                    ->count();

                $outEntryNo = $todayPrefix . str_pad((string) ($existingCount + 1), 4, '0', STR_PAD_LEFT);
                $inEntryNo = $todayPrefix . str_pad((string) ($existingCount + 2), 4, '0', STR_PAD_LEFT);
                $refDoc = 'LOC-ASSORTED-' . date('YmdHis');

                $outEntry = StockEntry::create([
                    'stock_entry_no' => $outEntryNo,
                    'stock_date' => $stockDate,
                    'entry_type' => 'Stock Conversion',
                    'warehouse_id' => $firstWarehouseId,
                    'store_type_id' => $firstSourceStoreId,
                    'reference_document' => $refDoc,
                    'remarks' => $baseRemarks . ' (OUT)',
                    'status' => 'Posted',
                    'created_by' => auth()->id() ?? 1,
                ]);

                $inEntry = StockEntry::create([
                    'stock_entry_no' => $inEntryNo,
                    'stock_date' => $stockDate,
                    'entry_type' => 'Stock Conversion',
                    'warehouse_id' => $firstWarehouseId,
                    'store_type_id' => $targetStoreTypeId,
                    'to_store_location_id' => ($targetLocationMode === 'custom' ? $customTargetLocationId : null),
                    'reference_document' => $refDoc,
                    'remarks' => $baseRemarks . ' (IN)',
                    'status' => 'Posted',
                    'created_by' => auth()->id() ?? 1,
                ]);

                foreach ($toConvert as $row) {
                    $qty = round((float) $row->available_qty, 2);
                    $targetLocId = ($targetLocationMode === 'custom' && $customTargetLocationId)
                        ? $customTargetLocationId
                        : $row->store_location_id;

                    $commonAttrs = [
                        'stock_type' => 'finished_goods',
                        'art_no' => $row->art_no,
                        'finished_item_code' => $row->finished_item_code,
                        'sku' => $row->sku,
                        'barcode' => $row->barcode,
                        'style_id' => $row->style_id,
                        'brand_id' => $row->brand_id,
                        'sleeve_type' => $row->sleeve_type,
                        'size' => $row->size,
                        'color_id' => $row->color_id,
                        'uom_id' => $row->uom_id,
                        'store_category_id' => $row->store_category_id,
                        'fabric_type_id' => $row->fabric_type_id,
                        'fit_id' => $row->fit_id,
                        'fabric_width_id' => $row->fabric_width_id,
                        'warehouse_id' => $row->warehouse_id,
                        'price' => $row->price,
                    ];

                    StockEntryItem::create(array_merge($commonAttrs, [
                        'stock_entry_id' => $outEntry->id,
                        'store_type_id' => $row->source_store_type_id,
                        'store_location_id' => $row->store_location_id,
                        'qty_in' => 0,
                        'qty_out' => $qty,
                    ]));

                    StockEntryItem::create(array_merge($commonAttrs, [
                        'stock_entry_id' => $inEntry->id,
                        'store_type_id' => $targetStoreTypeId,
                        'store_location_id' => $targetLocId,
                        'qty_in' => $qty,
                        'qty_out' => 0,
                    ]));
                }

                return [
                    'empty' => false,
                    'out_entry_id' => $outEntry->id,
                    'out_entry_no' => $outEntryNo,
                    'in_entry_id' => $inEntry->id,
                    'in_entry_no' => $inEntryNo,
                    'total_qty' => round($totalQty, 2),
                    'total_skus' => count($toConvert),
                    'total_locations' => count($locationNames),
                ];
            });

            if (!empty($result['empty'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'No convertible stock found for the selected locations/items (it may already be converted).',
                ], 422);
            }

            return response()->json([
                'success' => true,
                'message' => "Converted {$result['total_qty']} pcs ({$result['total_skus']} SKUs across {$result['total_locations']} locations) to SINGLE STORE (ASSORTED).",
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Conversion failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function fixOverConvertedAssortedView()
    {
        if (auth()->check() && auth()->id() != 1) {
            return unauthorizedRedirect();
        }

        $deletedSplits = StockEntry::onlyTrashed()
            ->where('remarks', 'like', '%Store Location Split%')
            ->orderByDesc('id')
            ->get(['id', 'stock_entry_no', 'stock_date', 'reference_document', 'remarks', 'deleted_at']);

        $result = \App\Console\Commands\FixOverConvertedAssortedStock::buildPlan();

        return view('stock_entry.fix_over_converted_assorted', [
            'deletedSplits' => $deletedSplits,
            'plan' => $result['plan'],
            'skipped' => $result['skipped'],
            'totalDeduct' => $result['total_deduct'],
        ]);
    }

    /**
     * Restore soft-deleted Store Location Split stock entries and their items.
     */
    public function restoreLocationSplits(Request $request)
    {
        if (auth()->check() && auth()->id() != 1) {
            return unauthorizedRedirect();
        }

        $entryIds = StockEntry::onlyTrashed()
            ->where('remarks', 'like', '%Store Location Split%')
            ->pluck('id')
            ->all();

        if (empty($entryIds)) {
            return redirect()
                ->route('stock_entries.fix_over_converted_view')
                ->with('info', 'No deleted Store Location Split entries found.');
        }

        $now = now();
        DB::transaction(function () use ($entryIds, $now) {
            DB::table('stock_entries')
                ->whereIn('id', $entryIds)
                ->update(['deleted_at' => null, 'updated_at' => $now]);
            DB::table('stock_entry_items')
                ->whereIn('stock_entry_id', $entryIds)
                ->update(['deleted_at' => null, 'updated_at' => $now]);
        });

        return redirect()
            ->route('stock_entries.fix_over_converted_view')
            ->with('success', 'Restored ' . count($entryIds) . ' Store Location Split entry(ies). Review the updated conversion adjustments below and click Apply Fix.');
    }

    public function applyFixOverConvertedAssorted(Request $request)
    {
        if (auth()->check() && auth()->id() != 1) {
            return unauthorizedRedirect();
        }

        $result = \App\Console\Commands\FixOverConvertedAssortedStock::buildPlan();
        $plan = $result['plan'];

        if (empty($plan)) {
            return redirect()
                ->route('stock_entries.fix_over_converted_view')
                ->with('info', 'No over-converted Location-to-Assorted stock items found.');
        }

        $updatedCount = \App\Console\Commands\FixOverConvertedAssortedStock::applyPlan($plan);

        return redirect()
            ->route('stock_entries.fix_over_converted_view')
            ->with('success', "Successfully fixed {$updatedCount} over-converted item(s) (total {$result['total_deduct']} pcs adjusted).");
    }

    /**
     * Admin preview page for zeroing negative finished-goods stock at Store + Location level.
     */
    public function zeroNegativeStockView(Request $request)
    {
        if (auth()->check() && auth()->id() != 1) {
            return unauthorizedRedirect();
        }

        $warehouseId = $request->filled('warehouse_id') ? (int) $request->input('warehouse_id') : null;
        $plan = \App\Console\Commands\ZeroNegativeStock::buildPlan($warehouseId);
        $warehouses = Warehouse::whereNull('deleted_at')->orderBy('warehouse_name')->get(['id', 'warehouse_name']);

        $recentAdjustments = StockEntry::where('stock_entry_no', 'like', 'SE-ZNS-%')
            ->orderByDesc('id')
            ->limit(10)
            ->get(['id', 'stock_entry_no', 'stock_date', 'reference_document', 'remarks', 'created_at']);

        return view('stock_entry.zero_negative_stock', [
            'rows' => array_slice($plan['rows'], 0, 500),
            'totalRows' => $plan['total_rows'],
            'distinctSkus' => $plan['distinct_skus'],
            'totalQty' => $plan['total_qty'],
            'warehouses' => $warehouses,
            'selectedWarehouseId' => $warehouseId,
            'recentAdjustments' => $recentAdjustments,
        ]);
    }

    /**
     * Stream full negative stock preview as CSV for Excel verification.
     */
    public function downloadZeroNegativeStockCsv(Request $request)
    {
        if (auth()->check() && auth()->id() != 1) {
            return unauthorizedRedirect();
        }

        $warehouseId = $request->filled('warehouse_id') ? (int) $request->input('warehouse_id') : null;
        $plan = \App\Console\Commands\ZeroNegativeStock::buildPlan($warehouseId);

        $filename = 'negative_stock_preview_' . date('Ymd_His') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        return response()->stream(function () use ($plan) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Warehouse',
                'Store Type',
                'Store Location',
                'Brand',
                'SKU',
                'Art No',
                'Finished Item Code',
                'Size',
                'Price',
                'Current Net Qty',
                'Adjustment IN Qty',
                'New Net Qty',
            ]);
            foreach ($plan['rows'] as $row) {
                fputcsv($handle, [
                    $row['warehouse_name'],
                    $row['store_type_name'],
                    $row['store_location'],
                    $row['brand_name'],
                    $row['sku'],
                    $row['art_no'],
                    $row['finished_item_code'],
                    $row['size'],
                    number_format((float) $row['price'], 2, '.', ''),
                    number_format((float) $row['current_net_qty'], 2, '.', ''),
                    number_format((float) $row['adjust_qty'], 2, '.', ''),
                    '0.00',
                ]);
            }
            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Apply the Store + Location level zero-negative Stock Adjustment (IN) inside a DB transaction.
     */
    public function applyZeroNegativeStock(Request $request)
    {
        if (auth()->check() && auth()->id() != 1) {
            return unauthorizedRedirect();
        }

        $warehouseId = $request->filled('warehouse_id') ? (int) $request->input('warehouse_id') : null;
        $plan = \App\Console\Commands\ZeroNegativeStock::buildPlan($warehouseId);

        if (empty($plan['rows'])) {
            return redirect()
                ->route('stock_entries.zero_negative_view', $warehouseId ? ['warehouse_id' => $warehouseId] : [])
                ->with('info', 'No negative finished-goods stock balances found.');
        }

        $result = \App\Console\Commands\ZeroNegativeStock::applyPlan($plan['rows'], auth()->id());

        return redirect()
            ->route('stock_entries.zero_negative_view', $warehouseId ? ['warehouse_id' => $warehouseId] : [])
            ->with('success', sprintf(
                'Created Stock Entry %s (Ref: %s) — %d row(s) adjusted, total +%.2f qty.',
                $result['stock_entry_no'],
                $result['reference_document'],
                $result['inserted_rows'],
                $result['total_qty']
            ));
    }

    public function addFinishedGoods()
    {
        if (auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        $allBrands = Brand::whereNull('deleted_at')->where('status', 'Active')->where('brand_name', 'not like', '%accessor%')
            ->where('code', 'not like', '%-AS')->whereNotIn('code', ['DAS', 'CAS', 'COM-AS'])->orderBy('brand_name', 'asc')->get();

        $storeTypes = StoreType::whereNull('deleted_at')
            ->where('status', 'Active')
            ->where(function ($q) {
                $q->where('store_type_name', 'not like', '%fabric%')
                  ->where('store_type_name', 'not like', '%accessor%')
                  ->where('store_type_name', 'not like', '%maint%');
            })
            ->orderBy('id', 'desc')
            ->get();

        $warehouses = Warehouse::whereNull('deleted_at')->where('status', 'Active')->orderBy('id', 'desc')->get();
        $storeLocations = StoreLocation::whereNull('deleted_at')->where('status', 'Active')->orderBy('store_location', 'asc')->get();
        $styles = Style::whereNull('deleted_at')->where('status', 'Active')->orderBy('id', 'asc')->get();
        $uoms = Uom::whereNull('deleted_at')->where('status', 'Active')->orderBy('id', 'desc')->get();

        $productSuggestions = [];
        foreach ($allBrands as $b) {
            $bCode = strtoupper(trim((string) ($b->code ?? '')));
            if (!$bCode) continue;
            foreach ($styles as $s) {
                $sCode = strtoupper(trim((string) ($s->code ?? '')));
                if (!$sCode) continue;
                foreach (['FS', 'HS'] as $slv) {
                    $comb = "{$bCode}-{$sCode}-{$slv}";
                    if (!in_array($comb, $productSuggestions, true)) {
                        $productSuggestions[] = $comb;
                    }
                }
            }
        }
        sort($productSuggestions);

        $entryDate = date('d-m-Y');

        return view('stock_entry.finished_goods_add', compact(
            'allBrands',
            'storeTypes',
            'warehouses',
            'storeLocations',
            'styles',
            'uoms',
            'productSuggestions',
            'entryDate'
        ));
    }

    private static function validateFgArtNoForItemCode(string $productName, string $artNo): ?string
    {
        $prodUpper = strtoupper(trim($productName));
        $artUpper = strtoupper(trim($artNo));
        if ($prodUpper === '' || $artUpper === '') {
            return null;
        }

        $itemCode = preg_replace('/-(FS|HS)$/i', '', $prodUpper);

        $rules = [
            'CDW-PLN' => ['pattern' => '/^CDW4\d{4}(?:-\d+)?$/', 'label' => 'CDW40001–CDW49999'],
            'CDW-PRT' => ['pattern' => '/^CDW5\d{4}(?:-\d+)?$/', 'label' => 'CDW50001–CDW59999'],
            'CDW-CKD' => ['pattern' => '/^CDW6\d{4}(?:-\d+)?$/', 'label' => 'CDW60001–CDW69999'],
            'CF-PLN'  => ['pattern' => '/^CF1\d{4}(?:-\d+)?$/', 'label' => 'CF10001–CF19999'],
            'CF-PRT'  => ['pattern' => '/^CF2\d{4}(?:-\d+)?$/', 'label' => 'CF20001–CF29999'],
            'CF-CKD'  => ['pattern' => '/^CF3\d{4}(?:-\d+)?$/', 'label' => 'CF30001–CF39999'],
            'CFC-PLN' => ['pattern' => '/^CFC7\d{3}(?:-\d+)?$/', 'label' => 'CFC7001–CFC7999'],
            'CB-PLN'  => ['pattern' => '/^(?:CB1\d{3}|CBC8\d{3})(?:-\d+)?$/', 'label' => 'CB1001–CB1999 or CBC8001–CBC8999'],
            'CB-PRT'  => ['pattern' => '/^CB2\d{3}(?:-\d+)?$/', 'label' => 'CB2001–CB2999'],
            'CB-CKD'  => ['pattern' => '/^CB3\d{3}(?:-\d+)?$/', 'label' => 'CB3001–CB3999'],
            'CC-PLN'  => ['pattern' => '/^CC[56]\d{3}(?:-\d+)?$/', 'label' => 'CC5001–CC6999'],
            'CDC-PLN' => ['pattern' => '/^CDC6\d{3}(?:-\d+)?$/', 'label' => 'CDC6001–CDC6999'],
        ];

        if (isset($rules[$itemCode])) {
            if (!preg_match($rules[$itemCode]['pattern'], $artUpper)) {
                return "Art No '{$artUpper}' does not match Item Code '{$itemCode}' (Expected: {$rules[$itemCode]['label']}).";
            }
        } elseif ($itemCode === 'CW-WHT' || $itemCode === 'CDS-PLN') {
            if (preg_match('/^(CDW|CF|CFC|CB|CBC|CC|CDC)\d/', $artUpper)) {
                return "Art No '{$artUpper}' is a numeric code belonging to another brand, not valid for '{$itemCode}'.";
            }
        }

        return null;
    }

    public function storeFinishedGoods(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        $cleanUnicode = fn($v) => $v === null ? null : trim(preg_replace('/[\x{00A0}\x{200B}\x{200E}\x{200F}\x{FEFF}]/u', ' ', (string) $v));
        $cleanSku = fn($v) => $v === null ? null : trim(preg_replace('/[\s\x{00A0}\x{200B}\x{200E}\x{200F}\x{FEFF}]+/u', '', (string) $v));

        $rawItems = $request->input('items', []);
        if (is_array($rawItems)) {
            foreach ($rawItems as $k => $it) {
                if (!is_array($it)) continue;
                if (isset($it['product_name'])) $rawItems[$k]['product_name'] = strtoupper($cleanUnicode($it['product_name']));
                if (isset($it['art_no'])) $rawItems[$k]['art_no'] = strtoupper($cleanUnicode($it['art_no']));
                if (isset($it['size'])) $rawItems[$k]['size'] = $cleanUnicode($it['size']);
                if (isset($it['sleeve_type'])) $rawItems[$k]['sleeve_type'] = $cleanUnicode($it['sleeve_type']);
                if (isset($it['remarks'])) $rawItems[$k]['remarks'] = $cleanUnicode($it['remarks']);
                if (isset($it['sku'])) $rawItems[$k]['sku'] = $cleanSku($it['sku']);
            }
            $request->merge(['items' => $rawItems]);
        }
        if ($request->has('remarks')) {
            $request->merge(['remarks' => $cleanUnicode($request->input('remarks'))]);
        }

        $customAttributes = [
            'warehouse_id' => 'Warehouse',
            'store_type_id' => 'Store Type',
            'entry_date' => 'Stock Date',
            'items' => 'Stock Items',
        ];
        if (is_array($request->input('items'))) {
            foreach ($request->input('items') as $idx => $it) {
                $rowNum = $idx + 1;
                $customAttributes["items.{$idx}.product_name"] = "Row #{$rowNum} Item Name";
                $customAttributes["items.{$idx}.art_no"] = "Row #{$rowNum} Art No";
                $customAttributes["items.{$idx}.style_id"] = "Row #{$rowNum} Style";
                $customAttributes["items.{$idx}.size"] = "Row #{$rowNum} Size";
                $customAttributes["items.{$idx}.qty_in"] = "Row #{$rowNum} Qty In";
                $customAttributes["items.{$idx}.mrp"] = "Row #{$rowNum} MRP";
                $customAttributes["items.{$idx}.price"] = "Row #{$rowNum} WSP";
                $customAttributes["items.{$idx}.sku"] = "Row #{$rowNum} SKU";
            }
        }

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'warehouse_id' => 'required|exists:warehouses,id',
            'store_type_id' => 'required|exists:store_types,id',
            'entry_date' => 'required|string',
            'remarks' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.product_name' => 'required|string|max:255',
            'items.*.art_no' => 'required|string|max:100',
            'items.*.style_id' => 'required|exists:styles,id',
            'items.*.size' => 'required|string|max:50',
            'items.*.sleeve_type' => 'nullable|string|max:20',
            'items.*.qty_in' => 'required|integer|min:1',
            'items.*.mrp' => 'nullable|numeric|min:0',
            'items.*.price' => 'nullable|numeric|min:0',
            'items.*.store_location_id' => 'nullable|exists:store_locations,id',
            'items.*.sku' => 'required|string|max:100',
            'items.*.uom_id' => 'nullable|exists:uoms,id',
            'items.*.remarks' => 'nullable|string|max:255',
        ], [
            'items.*.qty_in.integer' => ':attribute must be a whole number (no decimals).',
            'items.*.qty_in.min' => ':attribute must be at least 1.',
        ], $customAttributes);

        $validator->after(function ($v) use ($request) {
            $items = $request->input('items', []);
            if (!is_array($items)) return;

            $allBrandsWithCode = Brand::whereNotNull('code')->where('code', '!=', '')->orderByRaw('LENGTH(code) DESC')->get();
            $allStyles = Style::all();
            $seenSkus = [];

            foreach ($items as $idx => $it) {
                $rowNum = $idx + 1;
                $prod = trim((string) ($it['product_name'] ?? ''));
                $artNo = preg_replace('/^([A-Za-z]+)-(\d)/', '$1$2', trim((string) ($it['art_no'] ?? '')));
                $styleId = !empty($it['style_id']) ? (int) $it['style_id'] : null;
                $size = trim((string) ($it['size'] ?? ''));
                $sku = trim((string) ($it['sku'] ?? ''));
                $rawSleeve = trim((string) ($it['sleeve_type'] ?? 'FULL'));
                $sleeve = (strcasecmp($rawSleeve, 'half') === 0 || strcasecmp($rawSleeve, 'h/s') === 0) ? 'HALF' : 'FULL';

                if ($prod !== '' && str_contains($prod, '/')) {
                    $v->errors()->add("items.{$idx}.product_name", "Row #{$rowNum}: Item Name '{$prod}' cannot contain slashes ('/'). Use 'FS' or 'HS'.");
                }

                if ($prod !== '' && $artNo !== '') {
                    $artRangeErr = self::validateFgArtNoForItemCode($prod, $artNo);
                    if ($artRangeErr !== null) {
                        $v->errors()->add("items.{$idx}.art_no", "Row #{$rowNum}: {$artRangeErr}");
                    }
                }

                $brandByCode = null;
                if ($prod !== '') {
                    $parts = explode('-', $prod);
                    if (count($parts) < 3) {
                        $v->errors()->add("items.{$idx}.product_name", "Row #{$rowNum}: Invalid Item Name '{$prod}'. Expected format like CF-PRT-FS.");
                    } else {
                        $brandPart = trim($parts[0]);
                        $stylePart = trim($parts[1]);

                        $brandByCode = Brand::whereRaw('UPPER(TRIM(code)) = ?', [strtoupper($brandPart)])->first();
                        if (!$brandByCode) {
                            $v->errors()->add("items.{$idx}.product_name", "Row #{$rowNum}: Brand prefix '{$brandPart}' does not exist in Brands master.");
                        }

                        $styleByCode = $allStyles->first(fn($s) => strcasecmp(trim((string) $s->code), $stylePart) === 0 || strcasecmp(trim((string) $s->style_name), $stylePart) === 0);
                        if (!$styleByCode) {
                            $v->errors()->add("items.{$idx}.product_name", "Row #{$rowNum}: Style '{$stylePart}' does not exist in Styles master.");
                        } elseif ($styleId && $styleId !== (int) $styleByCode->id) {
                            $v->errors()->add("items.{$idx}.style_id", "Row #{$rowNum}: Selected Style does not match '{$stylePart}' ({$styleByCode->style_name}).");
                        }
                    }

                    $prodUpper = strtoupper($prod);
                    if ((str_ends_with($prodUpper, '-FS') || str_ends_with($prodUpper, ' FS')) && $sleeve === 'HALF') {
                        $v->errors()->add("items.{$idx}.sleeve_type", "Row #{$rowNum}: Item Name has FS, sleeve must be Full.");
                    } elseif ((str_ends_with($prodUpper, '-HS') || str_ends_with($prodUpper, ' HS')) && $sleeve === 'FULL') {
                        $v->errors()->add("items.{$idx}.sleeve_type", "Row #{$rowNum}: Item Name has HS, sleeve must be Half.");
                    }
                }

                if ($sku !== '' && $size !== '') {
                    if (isset($seenSkus[$sku]) && strcasecmp($seenSkus[$sku]['size'], $size) !== 0) {
                        $v->errors()->add("items.{$idx}.sku", "Row #{$rowNum}: SKU '{$sku}' duplicated with different Size '{$size}' (Row #{$seenSkus[$sku]['rowNum']} has '{$seenSkus[$sku]['size']}').");
                    } else {
                        $seenSkus[$sku] = ['size' => $size, 'rowNum' => $rowNum];
                    }

                    $existingItem = StockEntryItem::where('sku', $sku)->where('stock_type', 'finished_goods')->whereNotNull('size')->first();
                    if ($existingItem && strcasecmp(trim((string) $existingItem->size), $size) !== 0) {
                        $v->errors()->add("items.{$idx}.sku", "Row #{$rowNum}: SKU '{$sku}' already exists in stock with Size '{$existingItem->size}'.");
                    }
                }
            }
        });

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $validated = $validator->validated();
        $warehouseId = (int) $validated['warehouse_id'];
        $storeTypeId = (int) $validated['store_type_id'];
        $headerRemarks = trim((string) ($validated['remarks'] ?? ''));
        $stockDate = Carbon::parse($validated['entry_date'])->format('Y-m-d');
        $defaultUomId = Uom::where('uom_code', 'PCS')->orWhere('uom_name', 'PIECES')->value('id') ?? Uom::value('id') ?? 1;

        $stockEntryNo = null;
        $totalQty = 0;

        DB::transaction(function () use ($validated, $warehouseId, $storeTypeId, $headerRemarks, $stockDate, $defaultUomId, &$stockEntryNo, &$totalQty) {
            $lastEntry = StockEntry::where('stock_entry_no', 'REGEXP', '^SE[0-9]+$')
                ->orderByRaw('CAST(SUBSTRING(stock_entry_no, 3) AS UNSIGNED) DESC')
                ->lockForUpdate()
                ->first();
            $nextNumber = $lastEntry ? (int) substr($lastEntry->stock_entry_no, 2) + 1 : 1;
            $stockEntryNo = 'SE' . str_pad((string) $nextNumber, 5, '0', STR_PAD_LEFT);

            $totalAmount = 0;
            $preparedRows = [];

            foreach ($validated['items'] as $it) {
                $productName = strtoupper(trim((string) $it['product_name']));
                $artNo = preg_replace('/^([A-Za-z]+)-(\d)/', '$1$2', strtoupper(trim((string) $it['art_no'])));
                $styleId = (int) $it['style_id'];
                $size = trim((string) $it['size']);
                $rawSleeve = trim((string) ($it['sleeve_type'] ?? 'FULL'));
                $sleeveType = (strcasecmp($rawSleeve, 'half') === 0 || strcasecmp($rawSleeve, 'h/s') === 0) ? 'Half' : 'Full';
                $qtyIn = (int) $it['qty_in'];
                $uomId = !empty($it['uom_id']) ? (int) $it['uom_id'] : $defaultUomId;
                $locationId = !empty($it['store_location_id']) ? (int) $it['store_location_id'] : null;

                $brandCode = str_contains($productName, '-') ? strtoupper(trim(explode('-', $productName)[0])) : '';
                $brandId = $brandCode !== '' ? Brand::whereRaw('UPPER(TRIM(code)) = ?', [$brandCode])->value('id') : null;

                // Server-side price enforcement from item_prices if active price exists
                $itemPrice = ItemPrice::where('status', 'Active')
                    ->where(function ($q) use ($artNo) {
                        $q->where('art_no', $artNo)->orWhereRaw('TRIM(art_no) = ?', [$artNo]);
                    })
                    ->where('finished_item_code', $productName)
                    ->where('size', $size)
                    ->where('effective_from', '<=', $stockDate)
                    ->orderByDesc('effective_from')
                    ->orderByDesc('id')
                    ->first();

                $wsp = $itemPrice && floatval($itemPrice->unit_price) > 0
                    ? floatval($itemPrice->unit_price)
                    : (isset($it['price']) && $it['price'] !== '' ? floatval($it['price']) : 0.0);

                // Resolve SKU from barcode_masters if present, otherwise use computed SKU
                $masterSku = BarcodeMaster::where('art_no', $artNo)
                    ->where('size', $size)
                    ->whereIn('sleeve_type', $sleeveType === 'Half' ? ['H/S', 'Half', 'HALF', 'HS'] : ['F/S', 'Full', 'FULL', 'FS'])
                    ->value('barcode_no');
                $sku = $masterSku ?: trim((string) $it['sku']);

                $totalQty += $qtyIn;
                $totalAmount += ($qtyIn * $wsp);

                $preparedRows[] = [
                    'stock_type' => 'finished_goods',
                    'art_no' => $artNo,
                    'finished_item_code' => $productName,
                    'sku' => $sku,
                    'barcode' => $sku,
                    'style_id' => $styleId,
                    'brand_id' => $brandId ? (int) $brandId : null,
                    'sleeve_type' => $sleeveType,
                    'size' => $size,
                    'store_location_id' => $locationId,
                    'warehouse_id' => $warehouseId,
                    'store_type_id' => $storeTypeId,
                    'uom_id' => $uomId,
                    'qty_in' => $qtyIn,
                    'qty_out' => 0.00,
                    'price' => $wsp,
                ];
            }

            $headerData = [
                'stock_entry_no' => $stockEntryNo,
                'price' => round($totalAmount, 2),
                'stock_date' => $stockDate,
                'entry_type' => 'Finished Goods',
                'warehouse_id' => $warehouseId,
                'store_type_id' => $storeTypeId,
                'remarks' => $headerRemarks ?: 'Finished Goods Stock Entry',
                'status' => 'Posted',
                'created_by' => auth()->id() ?? 1,
            ];

            $stockEntry = StockEntry::create($headerData);

            foreach ($preparedRows as $row) {
                $row['stock_entry_id'] = $stockEntry->id;
                StockEntryItem::create($row);
            }

            $userName = createdByName(auth()->id());
            addLog(
                'create',
                'Stock Entry',
                'stock_entries',
                $stockEntry->id,
                null,
                array_merge($headerData, ['total_qty' => $totalQty, 'items' => $preparedRows]),
                "Finished Goods Stock Entry {$stockEntryNo} ({$totalQty} pcs) Created by {$userName}"
            );
        });

        return redirect('stock_entries?tab=finished_goods')
            ->with('success', "Finished Goods Stock Entry {$stockEntryNo} ({$totalQty} pcs) posted successfully.");
    }

    /**
     * Preview brand-wise decimal quantities in finished_goods stock_entry_items.
     */
    public function decimalStockAuditView(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        $brandId = $request->filled('brand_id') ? (int) $request->input('brand_id') : null;
        $storeTypeId = $request->filled('store_type_id') ? (int) $request->input('store_type_id') : null;
        $includeDeleted = $request->boolean('include_deleted');

        $brands = Brand::whereNull('deleted_at')
            ->where('status', 'Active')
            ->where('brand_name', 'not like', '%accessor%')
            ->where('code', 'not like', '%-AS')
            ->orderBy('brand_name', 'asc')
            ->get();

        $storeTypes = StoreType::whereNull('deleted_at')
            ->where('status', 'Active')
            ->whereIn('id', [3, 12])
            ->orderBy('id', 'asc')
            ->get();

        // Brand-wise active summary
        $brandSummary = DB::table('stock_entry_items as sei')
            ->join('stock_entries as se', 'se.id', '=', 'sei.stock_entry_id')
            ->leftJoin('brands as b', 'b.id', '=', 'sei.brand_id')
            ->where('sei.stock_type', 'finished_goods')
            ->whereNull('sei.deleted_at')
            ->whereNull('se.deleted_at')
            ->whereRaw('(sei.qty_in <> FLOOR(sei.qty_in) OR sei.qty_out <> FLOOR(sei.qty_out))')
            ->select(
                'sei.brand_id',
                DB::raw("COALESCE(b.brand_name, 'NO BRAND') as brand_name"),
                DB::raw('COUNT(*) as row_count'),
                DB::raw('SUM(sei.qty_in) as total_in'),
                DB::raw('SUM(sei.qty_out) as total_out')
            )
            ->groupBy('sei.brand_id', 'b.brand_name')
            ->orderBy('brand_name')
            ->get();

        // 1. Individual decimal rows
        $rowsQuery = DB::table('stock_entry_items as sei')
            ->join('stock_entries as se', 'se.id', '=', 'sei.stock_entry_id')
            ->leftJoin('brands as b', 'b.id', '=', 'sei.brand_id')
            ->leftJoin('store_types as st', 'st.id', '=', DB::raw('COALESCE(sei.store_type_id, se.store_type_id)'))
            ->leftJoin('store_locations as sl', 'sl.id', '=', 'sei.store_location_id')
            ->where('sei.stock_type', 'finished_goods')
            ->whereRaw('(sei.qty_in <> FLOOR(sei.qty_in) OR sei.qty_out <> FLOOR(sei.qty_out))');

        if (!$includeDeleted) {
            $rowsQuery->whereNull('sei.deleted_at')->whereNull('se.deleted_at');
        }
        if ($brandId) {
            $rowsQuery->where('sei.brand_id', $brandId);
        }
        if ($storeTypeId) {
            $rowsQuery->whereRaw('COALESCE(sei.store_type_id, se.store_type_id) = ?', [$storeTypeId]);
        }

        $decimalRows = $rowsQuery->select(
            'sei.id as item_id',
            'se.id as entry_id',
            'se.stock_entry_no',
            'se.stock_date',
            'se.entry_type',
            'se.status as entry_status',
            DB::raw("COALESCE(b.brand_name, 'NO BRAND') as brand_name"),
            DB::raw("COALESCE(st.store_type_name, 'NO STORE TYPE') as store_type_name"),
            DB::raw("COALESCE(sl.store_location, '-') as store_location"),
            'sei.finished_item_code',
            'sei.art_no',
            'sei.size',
            'sei.sleeve_type',
            'sei.sku',
            'sei.qty_in',
            'sei.qty_out',
            'sei.deleted_at as item_deleted_at',
            'se.deleted_at as entry_deleted_at'
        )->orderByDesc('sei.id')->limit(300)->get();

        // 2. Net stock decimal summary (active + Posted)
        $netQuery = DB::table('stock_entry_items as sei')
            ->join('stock_entries as se', 'se.id', '=', 'sei.stock_entry_id')
            ->leftJoin('brands as b', 'b.id', '=', 'sei.brand_id')
            ->leftJoin('store_types as st', 'st.id', '=', DB::raw('COALESCE(sei.store_type_id, se.store_type_id)'))
            ->leftJoin('store_locations as sl', 'sl.id', '=', 'sei.store_location_id')
            ->where('sei.stock_type', 'finished_goods')
            ->whereNull('sei.deleted_at')
            ->whereNull('se.deleted_at')
            ->where('se.status', 'Posted');

        if ($brandId) {
            $netQuery->where('sei.brand_id', $brandId);
        }
        if ($storeTypeId) {
            $netQuery->whereRaw('COALESCE(sei.store_type_id, se.store_type_id) = ?', [$storeTypeId]);
        }

        $netDecimalRows = $netQuery->select(
            DB::raw("COALESCE(b.brand_name, 'NO BRAND') as brand_name"),
            DB::raw("COALESCE(st.store_type_name, 'NO STORE TYPE') as store_type_name"),
            DB::raw("COALESCE(sl.store_location, '-') as store_location"),
            'sei.finished_item_code',
            'sei.art_no',
            'sei.size',
            'sei.sku',
            DB::raw('SUM(sei.qty_in) as total_in'),
            DB::raw('SUM(sei.qty_out) as total_out'),
            DB::raw('SUM(sei.qty_in - sei.qty_out) as net_qty')
        )
        ->groupBy('b.brand_name', 'st.store_type_name', 'sl.store_location', 'sei.finished_item_code', 'sei.art_no', 'sei.size', 'sei.sku')
        ->havingRaw('net_qty <> FLOOR(net_qty)')
        ->orderBy('brand_name')
        ->get();

        $bulkPlan = self::buildDecimalBulkFixPlan($brandId, $storeTypeId);

        return view('stock_entry.decimal_stock_audit', compact(
            'brands',
            'storeTypes',
            'brandId',
            'storeTypeId',
            'includeDeleted',
            'brandSummary',
            'decimalRows',
            'netDecimalRows',
            'bulkPlan'
        ));
    }

    /**
     * Build a largest-remainder whole-number rebalance plan per (stock_entry_id, sku).
     */
    private static function buildDecimalBulkFixPlan(?int $brandId, ?int $storeTypeId): array
    {
        $query = DB::table('stock_entry_items as sei')
            ->join('stock_entries as se', 'se.id', '=', 'sei.stock_entry_id')
            ->where('sei.stock_type', 'finished_goods')
            ->whereNull('sei.deleted_at')
            ->whereNull('se.deleted_at')
            ->whereRaw('(sei.qty_in <> FLOOR(sei.qty_in) OR sei.qty_out <> FLOOR(sei.qty_out))');

        if ($brandId) {
            $query->where('sei.brand_id', $brandId);
        }
        if ($storeTypeId) {
            $query->whereRaw('COALESCE(sei.store_type_id, se.store_type_id) = ?', [$storeTypeId]);
        }

        $rows = $query->select('sei.id', 'sei.stock_entry_id', 'sei.sku', 'sei.qty_in', 'sei.qty_out')
            ->orderBy('sei.stock_entry_id')
            ->orderBy('sei.sku')
            ->orderBy('sei.id')
            ->get();

        $allocate = function (array $values): array {
            $sum = array_sum($values);
            $target = (int) round($sum);
            $floors = [];
            $rems = [];
            foreach ($values as $idx => $val) {
                $f = (int) floor($val);
                $floors[$idx] = $f;
                $rems[$idx] = $val - $f;
            }
            $leftover = $target - array_sum($floors);
            if ($leftover > 0) {
                arsort($rems);
                foreach (array_keys($rems) as $idx) {
                    if ($leftover <= 0) break;
                    $floors[$idx]++;
                    $leftover--;
                }
            }
            return $floors;
        };

        $groups = [];
        foreach ($rows as $r) {
            $key = $r->stock_entry_id . '|' . $r->sku;
            $groups[$key][] = $r;
        }

        $updates = [];
        $beforeIn = 0.0;
        $beforeOut = 0.0;
        $afterIn = 0;
        $afterOut = 0;

        foreach ($groups as $grpRows) {
            $inVals = array_map(fn($r) => (float) $r->qty_in, $grpRows);
            $outVals = array_map(fn($r) => (float) $r->qty_out, $grpRows);
            $newIns = $allocate($inVals);
            $newOuts = $allocate($outVals);

            foreach ($grpRows as $i => $r) {
                $beforeIn += (float) $r->qty_in;
                $beforeOut += (float) $r->qty_out;
                $afterIn += $newIns[$i];
                $afterOut += $newOuts[$i];

                if ((float) $r->qty_in != (float) $newIns[$i] || (float) $r->qty_out != (float) $newOuts[$i]) {
                    $updates[] = [
                        'id' => (int) $r->id,
                        'qty_in' => $newIns[$i],
                        'qty_out' => $newOuts[$i],
                    ];
                }
            }
        }

        return [
            'row_count' => count($updates),
            'before_in' => round($beforeIn, 2),
            'after_in' => $afterIn,
            'before_out' => round($beforeOut, 2),
            'after_out' => $afterOut,
            'updates' => $updates,
        ];
    }

    /**
     * Apply bulk whole-number rebalance for all active decimal rows matching the filter.
     */
    public function bulkFixDecimalStock(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        $brandId = $request->filled('brand_id') ? (int) $request->input('brand_id') : null;
        $storeTypeId = $request->filled('store_type_id') ? (int) $request->input('store_type_id') : null;

        $plan = self::buildDecimalBulkFixPlan($brandId, $storeTypeId);
        if (empty($plan['updates'])) {
            return back()->with('info', 'No active decimal rows found to update.');
        }

        $now = now();
        DB::transaction(function () use ($plan, $now) {
            foreach ($plan['updates'] as $u) {
                DB::table('stock_entry_items')
                    ->where('id', $u['id'])
                    ->update([
                        'qty_in' => $u['qty_in'],
                        'qty_out' => $u['qty_out'],
                        'updated_at' => $now,
                    ]);
            }
        });

        return back()->with('success', "Bulk Auto-Fix completed: {$plan['row_count']} row(s) updated to whole numbers (In: {$plan['before_in']} → {$plan['after_in']}, Out: {$plan['before_out']} → {$plan['after_out']}).");
    }

    /**
     * Apply whole-number fix to a single decimal stock_entry_items row.
     */
    public function fixDecimalStock(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        $validated = $request->validate([
            'item_id' => 'required|integer|exists:stock_entry_items,id',
            'action' => 'required|in:floor,ceil,round,delete,custom',
            'qty_in' => 'nullable|integer|min:0',
            'qty_out' => 'nullable|integer|min:0',
        ]);

        $item = StockEntryItem::withTrashed()->findOrFail($validated['item_id']);

        DB::transaction(function () use ($item, $validated) {
            if ($validated['action'] === 'delete') {
                $item->deleted_at = now();
                $item->save();
                return;
            }

            if ($validated['action'] === 'custom') {
                $item->qty_in = (int) ($validated['qty_in'] ?? floor((float) $item->qty_in));
                $item->qty_out = (int) ($validated['qty_out'] ?? floor((float) $item->qty_out));
            } elseif ($validated['action'] === 'floor') {
                $item->qty_in = floor((float) $item->qty_in);
                $item->qty_out = floor((float) $item->qty_out);
            } elseif ($validated['action'] === 'ceil') {
                $item->qty_in = ceil((float) $item->qty_in);
                $item->qty_out = ceil((float) $item->qty_out);
            } elseif ($validated['action'] === 'round') {
                $item->qty_in = round((float) $item->qty_in);
                $item->qty_out = round((float) $item->qty_out);
            }
            $item->save();
        });

        return back()->with('success', "Updated Stock Entry Item #{$item->id} ({$item->sku}) successfully.");
    }
}
