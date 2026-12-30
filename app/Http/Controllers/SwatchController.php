<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Models\Season;
use App\Models\Brand;
use App\Models\Style;
use App\Models\SizeRatio;
use App\Models\User;
use App\Models\SalesAgent;
use App\Models\ItemPrice;
use App\Models\RawMaterial;
use App\Models\Swatch;
use App\Models\SwatchItem;

class SwatchController extends Controller
{
    /**
     * Swatch List & Dashboard View (Fits / Master DataTable Pattern)
     */
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $query = Swatch::with(['brand', 'season', 'receiver', 'issuer', 'items']);

            if ($request->filled('season_code')) {
                $query->where('season_code', $request->season_code);
            }

            if ($request->filled('brand_id')) {
                $query->where('brand_id', $request->brand_id);
            }

            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            $swatches = $query->orderBy('id', 'desc')->get();

            $data = [];
            $i = 1;

            foreach ($swatches as $swatch) {
                $brandName = $swatch->brand->brand_name ?? ($swatch->brand->code ?? '-');
                $issuerName = $swatch->issuer->name ?? '-';
                $receiverName = $swatch->receiver->name ?? '-';
                $seasonCode = $swatch->season_code ?? '-';
                $swatchNo = $swatch->swatch_no ?? ('SW-' . $swatch->id);

                $isActive = ($swatch->status === 'Active' || $swatch->status === 'Assigned to Sales' || $swatch->status === 'Registered');

                $status = '
                <label class="switch switch-success switch-lg">
                    <input type="checkbox" class="switch-input swatch-status-toggle"
                        data-id="' . $swatch->id . '" ' . ($isActive ? "checked" : "") . '>
                    <span class="switch-toggle-slider">
                        <span class="switch-on"></span>
                        <span class="switch-off"></span>
                    </span>
                </label>
                <div class="status_msg_' . $swatch->id . ' mt-1"></div>';

                $action = '<div class="d-inline-block text-nowrap">';
                $action .= '<a href="' . url('swatches/add/' . $swatch->id) . '" class="btn btn-edit me-1" title="Edit"><i class="icon-base ri ri-edit-box-line"></i></a>';
                $action .= '<button class="btn dropdown-toggle hide-arrow p-0" data-bs-toggle="dropdown"><i class="icon-base ri ri-more-2-fill"></i></button>';
                $action .= '<div class="dropdown-menu dropdown-menu-end m-0">';
                $action .= '<a href="' . url('swatches/view/' . $swatch->id) . '" class="dropdown-item"><i class="icon-base ri ri-eye-line me-2"></i>View</a>';
                $action .= '<a href="' . url('swatches/issue/' . $swatch->id) . '" class="dropdown-item"><i class="icon-base ri ri-list-check-2 me-2"></i>Issue Item</a>';
                $action .= '<a href="' . url('swatches/return/' . $swatch->id) . '" class="dropdown-item"><i class="icon-base ri ri-arrow-go-back-line me-2"></i>Return Swatch</a>';
                $action .= '<div class="dropdown-divider"></div>';
                $action .= '<a href="javascript:;" onclick="delete_data(\'' . url('swatches/delete/' . $swatch->id) . '\')" class="dropdown-item text-danger"><i class="icon-base ri ri-delete-bin-line me-2"></i>Delete</a>';
                $action .= '</div></div>';

                $data[] = [
                    'DT_RowIndex'    => $i++,
                    'swatch_no'      => '<strong>' . e($swatchNo) . '</strong>',
                    'brand'          => e($brandName),
                    'season_code'    => '<span class="badge bg-secondary">' . e($seasonCode) . '</span>',
                    'issued_by'      => e($issuerName),
                    'status'         => $status,
                    'assigned_sales' => e($receiverName),
                    'action'         => $action,
                ];
            }

            return response()->json(['data' => $data]);
        }

        $seasons = Season::where('status', 'Active')
            ->whereNotNull('swatch_name')
            ->where('swatch_name', '!=', '')
            ->orderBy('swatch_name', 'asc')
            ->get();
        $brands = Brand::active()->finishedGoods()->orderBy('brand_name', 'asc')->get();
        if ($brands->isEmpty()) {
            $brands = Brand::active()->orderBy('brand_name', 'asc')->get();
        }

        return view('swatches.view', compact('seasons', 'brands'));
    }

    /**
     * AJAX Toggle Swatch Status (Like Fits / Master Pattern)
     */
    public function updateStatus(Request $request, $id)
    {
        $swatch = Swatch::findOrFail($id);
        $newStatus = $request->status === 'Active' ? 'Active' : 'Inactive';
        $swatch->status = $newStatus;
        $swatch->save();
        $swatch->items()->update(['status' => $newStatus]);

        return response()->json(['success' => true]);
    }

    /**
     * Add / Edit Swatch Form
     */
    public function add(Request $request, $id = null)
    {
        if ($request->isMethod('post')) {
            $rules = [
                'season_code' => ['required', 'string', 'max:50', 'exists:seasons,season_code'],
                'brand_id'    => ['required', 'exists:brands,id'],
                'issued_by'   => ['required', 'exists:users,id'],
                'received_by' => ['nullable', 'exists:users,id'],
                'items'       => ['required', 'array', 'min:1'],
                'items.*.art_no'              => ['required', 'string', 'max:100'],
                'items.*.style_id'            => ['required', 'exists:styles,id'],
                'items.*.mrp'                 => ['required', 'numeric', 'min:0'],
                'items.*.size_ratio_id'       => ['required', 'exists:size_ratios,id'],
                'items.*.sleeve'              => ['required', 'string', 'in:F/s,H/s,F/s & H/s'],
                'items.*.material_name'       => ['required', 'string', 'max:255'],
                'items.*.no_of_swatches'      => ['required', 'integer', 'min:1'],
                'items.*.no_of_sample_shirts' => ['required', 'integer', 'min:0'],
                'items.*.fabric_stock'        => ['nullable', 'numeric', 'min:0'],
                'items.*.fabric_consumption'  => ['nullable', 'numeric', 'min:0'],
                'items.*.files.*'             => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf,doc,docx', 'max:5120'],
            ];

            $messages = [
                '*.required' => 'This field is required.',
                '*.exists'   => 'Selected value is invalid.',
                '*.numeric'  => 'This field must be a valid number.',
                '*.integer'  => 'This field must be a valid whole number.',
                '*.min'      => 'This field must be at least :min.',
                '*.max'      => 'This field should not be more than :max.',
                'items.required' => 'At least one item is required.',
                'items.min'      => 'At least one item is required.',
                'items.*.art_no.required'              => 'Art No is required.',
                'items.*.style_id.required'            => 'Style is required.',
                'items.*.mrp.required'                 => 'MRP is required.',
                'items.*.mrp.numeric'                  => 'MRP must be a valid number.',
                'items.*.mrp.min'                      => 'MRP cannot be negative.',
                'items.*.size_ratio_id.required'       => 'Sizes is required.',
                'items.*.sleeve.required'              => 'Sleeve is required.',
                'items.*.material_name.required'       => 'Material Name is required.',
                'items.*.no_of_swatches.required'      => 'No. of Swatches is required.',
                'items.*.no_of_swatches.min'           => 'No. of Swatches must be at least 1.',
                'items.*.no_of_sample_shirts.required' => 'No. of Sample Shirt is required.',
                'items.*.no_of_sample_shirts.min'      => 'No. of Sample Shirt cannot be negative.',
                'items.*.fabric_stock.numeric'         => 'Fabric Stocks must be a valid number.',
                'items.*.fabric_stock.min'             => 'Fabric Stocks cannot be negative.',
                'items.*.fabric_consumption.numeric'   => 'Consumption per shirt must be a valid number.',
                'items.*.fabric_consumption.min'       => 'Consumption per shirt cannot be negative.',
                'items.*.files.*.mimes'                => 'Upload a valid file (.jpg, .jpeg, .png, .webp, .pdf, .doc, .docx).',
                'items.*.files.*.max'                  => 'Uploaded file cannot exceed 5MB.',
            ];

            $validator = Validator::make($request->all(), $rules, $messages);

            $validator->after(function ($validator) use ($request, $id) {
                if (is_array($request->items)) {
                    $seen = [];
                    $styleIds = array_filter(array_column($request->items, 'style_id'));
                    $styleMap = !empty($styleIds) ? Style::whereIn('id', $styleIds)->pluck('style_name', 'id') : collect();

                    foreach ($request->items as $index => $item) {
                        $artNo = trim($item['art_no'] ?? '');
                        $styleId = $item['style_id'] ?? '';
                        $rowNum = $index + 1;
                        $styleName = $styleMap[$styleId] ?? 'Style';

                        if ($artNo !== '' && $styleId !== '') {
                            $key = strtolower($artNo) . '_' . $styleId;

                            // 1. In-form Duplicate Check: same Art No + Style within the current submission
                            if (isset($seen[$key])) {
                                $prevRow = $seen[$key] + 1;
                                $validator->errors()->add(
                                    "items.{$index}.art_no",
                                    "Duplicate entry: Art No '{$artNo}' with Style '{$styleName}' is already added in Row #{$prevRow}."
                                );
                            } else {
                                $seen[$key] = $index;

                                // 2. Database Duplicate Check: same Art No + Style already exists in another Swatch for the same Season & Brand
                                if ($request->filled('season_code') && $request->filled('brand_id')) {
                                    $existingQuery = SwatchItem::where('art_no', $artNo)
                                        ->where('style_id', $styleId)
                                        ->whereHas('swatch', function($q) use ($request, $id) {
                                            $q->where('season_code', $request->season_code)
                                              ->where('brand_id', $request->brand_id)
                                              ->whereNull('deleted_at');
                                            if ($id) {
                                                $q->where('id', '!=', $id);
                                            }
                                        });

                                    $existingItem = $existingQuery->with('swatch')->first();
                                    if ($existingItem && $existingItem->swatch) {
                                        $swatchCode = $existingItem->swatch->swatch_no ?? ('Swatch #' . $existingItem->swatch_id);
                                        $validator->errors()->add(
                                            "items.{$index}.art_no",
                                            "Art No '{$artNo}' with Style '{$styleName}' already exists in {$swatchCode} for this Season & Brand."
                                        );
                                    }
                                }
                            }
                        }

                        // Check consumption vs stock if both provided
                        $stock = isset($item['fabric_stock']) && $item['fabric_stock'] !== '' ? floatval($item['fabric_stock']) : null;
                        $cons = isset($item['fabric_consumption']) && $item['fabric_consumption'] !== '' ? floatval($item['fabric_consumption']) : null;
                        if ($stock !== null && $cons !== null && $stock > 0 && $cons > 0 && $cons > $stock) {
                            $validator->errors()->add("items.{$index}.fabric_consumption", 'Consumption cannot exceed fabric stock.');
                        }

                        // Check variant_qtys sum does not exceed Est. Shirt Qty
                        if ($stock !== null && $cons !== null && $stock > 0 && $cons > 0 && !empty($item['variant_qtys']) && is_array($item['variant_qtys'])) {
                            $estQty = floor($stock / $cons);
                            $variantSum = array_sum(array_map('intval', $item['variant_qtys']));
                            if ($variantSum > $estQty) {
                                $validator->errors()->add("items.{$index}.fabric_stock", "Size & Sleeve breakdown total ({$variantSum} pcs) cannot exceed Est. Shirt Qty ({$estQty} pcs).");
                            }
                        }
                    }
                }
            });

            if ($validator->fails()) {
                return back()->withInput()->withErrors($validator);
            }

            $validated = $validator->validated();

            // Save or Update Swatch Record in DB
            $swatch = $id ? Swatch::findOrFail($id) : new Swatch();
            if (!$id) {
                $count = Swatch::withTrashed()->count();
                $swatch->swatch_no = 'SW-' . date('Y') . '-' . str_pad($count + 1, 4, '0', STR_PAD_LEFT);
            }
            $swatch->season_code = $request->season_code;
            $swatch->brand_id    = $request->brand_id;
            $swatch->issued_by   = $request->issued_by;
            $swatch->received_by = $request->filled('received_by') ? $request->received_by : null;
            $swatch->issue_date  = date('Y-m-d');
            
            // Set status: if Assigned Sales Executive is provided -> 'Assigned to Sales', otherwise 'Registered'
            if ($request->filled('received_by')) {
                $swatch->status = 'Assigned to Sales';
            } else {
                $swatch->status = $id && $swatch->status ? $swatch->status : 'Registered';
            }
            $swatch->created_by  = auth()->id() ?? 1;
            $swatch->save();

            if ($id) {
                $swatch->items()->delete();
            }

            foreach ($request->items as $idx => $itemData) {
                $stock = isset($itemData['fabric_stock']) && $itemData['fabric_stock'] !== '' ? floatval($itemData['fabric_stock']) : 0;
                $cons = isset($itemData['fabric_consumption']) && $itemData['fabric_consumption'] !== '' ? floatval($itemData['fabric_consumption']) : 0;
                $est = ($cons > 0 && $stock > 0) ? floor($stock / $cons) : 0;

                $uploadedFiles = [];
                if ($request->hasFile("items.{$idx}.files")) {
                    $uploadDir = public_path('uploads/swatches');
                    if (!file_exists($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }
                    foreach ($request->file("items.{$idx}.files") as $file) {
                        if ($file && $file->isValid()) {
                            $filename = time() . '_' . uniqid() . '_' . preg_replace('/[^A-Za-z0-9.\-_]/', '_', $file->getClientOriginalName());
                            $file->move($uploadDir, $filename);
                            $uploadedFiles[] = 'uploads/swatches/' . $filename;
                        }
                    }
                }

                SwatchItem::create([
                    'swatch_id'           => $swatch->id,
                    'art_no'              => $itemData['art_no'],
                    'style_id'            => $itemData['style_id'] ?? null,
                    'mrp'                 => $itemData['mrp'] ?? 0,
                    'size_ratio_id'       => $itemData['size_ratio_id'] ?? null,
                    'sleeve'              => $itemData['sleeve'] ?? 'F/s & H/s',
                    'material_name'       => $itemData['material_name'] ?? null,
                    'no_of_swatches'      => $itemData['no_of_swatches'] ?? 1,
                    'no_of_sample_shirts' => $itemData['no_of_sample_shirts'] ?? 1,
                    'fabric_stock'        => $stock,
                    'fabric_consumption'  => $cons,
                    'est_shirts'          => $est,
                    'variant_qtys'        => $itemData['variant_qtys'] ?? null,
                    'files'               => $uploadedFiles,
                    'status'              => $swatch->status,
                ]);
            }

            return redirect('swatches')->with('success', 'Swatch entry registered successfully!');
        }

        $swatch = $id ? Swatch::with('items')->find($id) : null;
        $seasons = Season::where('status', 'Active')
            ->whereNotNull('swatch_name')
            ->where('swatch_name', '!=', '')
            ->orderBy('swatch_name', 'asc')
            ->get();
        $brands = Brand::active()->finishedGoods()->orderBy('brand_name', 'asc')->get();
        if ($brands->isEmpty()) {
            $brands = Brand::active()->orderBy('brand_name', 'asc')->get();
        }
        $users = User::where('status', 'Active')->orderBy('name', 'asc')->get();
        $styles = Style::active()->orderBy('style_name', 'asc')->get();
        $sizeRatios = SizeRatio::active()->orderBy('id', 'asc')->get();
        $materials = RawMaterial::where('status', 'Active')
            ->where(function($q) {
                $q->where('store_category_id', 1)
                  ->orWhereNull('store_category_id');
            })
            ->orderBy('name', 'asc')
            ->get();
        if ($materials->isEmpty()) {
            $materials = RawMaterial::where('status', 'Active')->orderBy('name', 'asc')->get();
        }

        return view('swatches.add', compact('seasons', 'brands', 'users', 'styles', 'sizeRatios', 'materials', 'swatch'));
    }

    /**
     * Delete Swatch
     */
    public function destroy($id)
    {
        $swatch = Swatch::findOrFail($id);
        $swatch->items()->delete();
        $swatch->delete();
        return redirect('swatches')->with('success', 'Swatch deleted successfully!');
    }

    /**
     * Fetch 36 size Full Size MRP from ItemPrice by art_no
     */
    public function getArtPrice(Request $request)
    {
        $artNo = trim($request->get('art_no', ''));
        if (empty($artNo)) {
            return response()->json(['found' => false, 'mrp' => '']);
        }

        $itemPrice = ItemPrice::where('art_no', $artNo)
            ->where('size', '36')
            ->where(function($q) {
                $q->where('finished_item_code', 'LIKE', '%FS%')
                  ->orWhere('finished_item_code', 'LIKE', '%-FS')
                  ->orWhere('finished_item_code', 'LIKE', '%F/S%');
            })
            ->where('status', 'Active')
            ->orderBy('id', 'desc')
            ->first();

        if (!$itemPrice) {
            $itemPrice = ItemPrice::where('art_no', $artNo)->where('size', '36')->where('status', 'Active')->orderBy('id', 'desc')->first();
        }

        if (!$itemPrice) {
            $itemPrice = ItemPrice::where('art_no', $artNo)->where('status', 'Active')->orderBy('id', 'desc')->first();
        }

        if ($itemPrice && $itemPrice->selling_price) {
            return response()->json([
                'found' => true,
                'mrp' => number_format((float)$itemPrice->selling_price, 2, '.', ''),
                'size' => $itemPrice->size,
                'item_code' => $itemPrice->finished_item_code
            ]);
        }

        return response()->json([
            'found' => false,
            'mrp' => ''
        ]);
    }

    /**
     * Show / View Swatch Details
     */
    public function show($id)
    {
        $swatch = Swatch::with(['brand', 'season', 'issuer', 'receiver', 'items.style', 'items.sizeRatio'])->findOrFail($id);
        return view('swatches.view_details', compact('swatch'));
    }

    public function serveFile($path)
    {
        $cleanPath = ltrim(str_replace('..', '', $path), '/');
        $publicFile = public_path($cleanPath);
        if (file_exists($publicFile) && is_file($publicFile)) {
            return response()->file($publicFile);
        }
        $storageFile = storage_path('app/public/' . $cleanPath);
        if (file_exists($storageFile) && is_file($storageFile)) {
            return response()->file($storageFile);
        }
        abort(404);
    }

    /**
     * Issue Swatch to Sales
     */
    public function issue(Request $request, $id = null)
    {
        $swatch = $id ? Swatch::with(['items.style', 'receiver', 'issuer', 'brand'])->find($id) : null;
        $salesAgents = SalesAgent::active()->orderBy('name', 'asc')->get();

        if ($request->isMethod('post')) {
            $request->validate([
                'sales_person'        => 'required|exists:sales_agents,id',
                'issue_date'          => 'required',
                'return_expected_by'  => 'nullable',
                'item_ids'            => 'required|array|min:1',
                'signature_file'      => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
            ], [
                'sales_person.required' => 'Please select a Sales Executive.',
                'item_ids.required'     => 'Please select at least one swatch item to issue.',
                'item_ids.min'          => 'Please select at least one swatch item to issue.',
            ]);

            if ($swatch) {
                $swatch->status = 'Assigned to Sales';
                $swatch->received_by = $request->sales_person;
                if ($request->filled('issue_date')) {
                    $swatch->issue_date = date('Y-m-d', strtotime($request->issue_date));
                }

                $signaturePath = null;
                $sigDir = public_path('uploads/swatches/signatures');
                if ($request->hasFile('signature_file')) {
                    if (!file_exists($sigDir)) {
                        mkdir($sigDir, 0755, true);
                    }
                    $sigFile = $request->file('signature_file');
                    $sigName = 'sig_' . $swatch->id . '_' . time() . '.' . $sigFile->getClientOriginalExtension();
                    $sigFile->move($sigDir, $sigName);
                    $signaturePath = 'uploads/swatches/signatures/' . $sigName;
                } elseif ($request->filled('signature_data')) {
                    $imgData = $request->signature_data;
                    if (str_contains($imgData, 'base64,')) {
                        $imgData = explode('base64,', $imgData)[1];
                        $decoded = base64_decode($imgData);
                        if ($decoded !== false) {
                            if (!file_exists($sigDir)) {
                                mkdir($sigDir, 0755, true);
                            }
                            $sigName = 'sig_' . $swatch->id . '_' . time() . '.png';
                            file_put_contents($sigDir . DIRECTORY_SEPARATOR . $sigName, $decoded);
                            $signaturePath = 'uploads/swatches/signatures/' . $sigName;
                        }
                    }
                }

                $meta = [
                    'expected_return_date' => $request->filled('return_expected_by') ? date('Y-m-d', strtotime($request->return_expected_by)) : null,
                    'signature_path' => $signaturePath,
                    'issued_at' => now()->toDateTimeString(),
                    'issued_by' => auth()->id() ?? 1,
                    'issued_pcs' => $request->issue_pcs ?? [],
                ];
                $swatch->remarks = json_encode($meta);
                if ($signaturePath) {
                    $swatch->signature_file = $signaturePath;
                }
                if ($request->filled('return_expected_by')) {
                    $swatch->expected_return_date = date('Y-m-d', strtotime($request->return_expected_by));
                }
                $swatch->save();

                // Update selected items status
                if (!empty($request->item_ids)) {
                    $swatch->items()->whereIn('id', $request->item_ids)->update(['status' => 'Assigned to Sales']);
                }
            }

            return redirect('swatches')->with('success', 'Swatch items issued to sales executive successfully!');
        }

        return view('swatches.issue', compact('swatch', 'salesAgents'));
    }

    /**
     * Production Barcode Scan Validation
     */
    public function scan()
    {
        return view('swatches.scan');
    }

    /**
     * Return Swatch & Acknowledgement
     */
    public function returnSwatch(Request $request, $id = null)
    {
        $swatch = $id ? Swatch::with(['items.style', 'receiver', 'issuer', 'brand'])->find($id) : null;
        $salesAgents = SalesAgent::active()->orderBy('name', 'asc')->get();

        if ($request->isMethod('post')) {
            $request->validate([
                'return_date' => 'required',
                'condition'   => 'required|in:Good,Damaged,Faded',
                'item_ids'    => 'required|array|min:1',
            ], [
                'return_date.required' => 'Please select Return Date.',
                'item_ids.required'    => 'Please select at least one swatch item to return.',
                'item_ids.min'         => 'Please select at least one swatch item to return.',
            ]);

            if ($swatch) {
                $existingMeta = json_decode($swatch->remarks ?? '{}', true);
                if (!is_array($existingMeta)) {
                    $existingMeta = [];
                }

                $existingMeta['return'] = [
                    'return_date'      => date('Y-m-d', strtotime($request->return_date)),
                    'condition'        => $request->condition,
                    'surrendered_by'   => $request->sales_person ?? $swatch->received_by,
                    'received_by_user' => auth()->id() ?? 1,
                    'returned_pcs'     => $request->return_pcs ?? [],
                    'returned_at'      => now()->toDateTimeString(),
                ];

                $swatch->remarks = json_encode($existingMeta);
                if ($request->filled('sales_person') && empty($swatch->received_by)) {
                    $swatch->received_by = $request->sales_person;
                }

                if (!empty($request->item_ids)) {
                    $swatch->items()->whereIn('id', $request->item_ids)->update(['status' => 'Returned']);
                }

                $remainingUnreturned = $swatch->items()->where('status', '!=', 'Returned')->count();
                $swatch->status = $remainingUnreturned === 0 ? 'Returned' : 'Partially Returned';
                $swatch->save();
            }

            return redirect('swatches')->with('success', 'Swatch return recorded successfully!');
        }

        return view('swatches.return', compact('swatch', 'salesAgents'));
    }

    /**
     * Exception / Discrepancy Report
     */
    public function exceptions()
    {
        return view('swatches.exceptions');
    }
}
