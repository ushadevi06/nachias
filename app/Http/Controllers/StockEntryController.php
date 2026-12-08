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
use App\Models\Log;
use Illuminate\Http\Request;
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
                        'job_card_no' => $jobCardNo,
                        'item_name' => '<span class="badge bg-label-info">' . $itemCount . ' Items</span>',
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
                $query = StockEntry::with(['grnEntry', 'warehouse', 'storeType', 'stockEntryItems.rawMaterial', 'stockEntryItems.storeCategory', 'stockEntryItems.storeType', 'stockEntryItems.grnEntryItem', 'stockEntryItems.item', 'stockEntryItems.fabricType', 'stockEntryItems.warehouse']);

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
                                $q2->where('grn_number', 'like', "%{$search}%");
                            })
                            ->orWhereHas('productionReceipt.jobCard', function ($qpr) use ($search) {
                                $qpr->where('job_card_no', 'like', "%{$search}%");
                            })
                            ->orWhereHas('stockEntryItems', function ($q3) use ($search) {
                                $q3->where('art_no', 'like', "%{$search}%")
                                    ->orWhere('finished_item_code', 'like', "%{$search}%")
                                    ->orWhereHas('rawMaterial', function ($q4) use ($search) {
                                        $q4->where('name', 'like', "%{$search}%");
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
                        'job_card_no' => $jobCardNo,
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

        return view('stock_entry.view', compact('warehouses', 'storeTypes'));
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

    public function adjustmentLogs($id = null)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view stock-entry-raw-materials') && !auth()->user()->can('view stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        $query = StockEntryAdjustment::with(['stockEntryItem.stockEntry', 'rawMaterial', 'creator']);

        if ($id) {
            $query->whereHas('stockEntryItem', function ($q) use ($id) {
                $q->where('stock_entry_id', $id);
            });
        }

        $logs = $query->orderBy('created_at', 'desc')->get();

        return view('stock_entry.adjustment_logs', compact('logs'));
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
            ->leftJoin('store_locations as sl', 'sei.store_location_id', '=', 'sl.id')
            ->leftJoin('brands as b', 'sei.brand_id', '=', 'b.id')
            ->leftJoin('styles as st', 'sei.style_id', '=', 'st.id')
            ->leftJoin('warehouses as w', 'sei.warehouse_id', '=', 'w.id')
            ->leftJoin('store_types as stp', 'sei.store_type_id', '=', 'stp.id')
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
                'sei.barcode',
                'sei.size',
                'sei.sleeve_type',
                'sei.color_id',
                'sei.uom_id',
                'sei.price',
                'sei.store_category_id',
                'sei.fabric_type_id',
                'sei.fit_id',
                'sei.fabric_width_id',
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
                'sei.barcode',
                'sei.size',
                'sei.sleeve_type',
                'sei.color_id',
                'sei.uom_id',
                'sei.price',
                'sei.store_category_id',
                'sei.fabric_type_id',
                'sei.fit_id',
                'sei.fabric_width_id'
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
            ->whereIn(DB::raw('UPPER(TRIM(brand_name))'), ['CASINO DEAL', 'CASINO BRAVO'])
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
}
