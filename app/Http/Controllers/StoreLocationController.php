<?php

namespace App\Http\Controllers;

use App\Models\StoreLocation;
use App\Models\Warehouse;
use App\Models\StockEntryItem;
use App\Models\StockEntry;
use App\Models\ProductionReceipt;
use App\Exports\StoreLocationSampleExport;
use App\Imports\StoreLocationImport;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StorelocationController extends Controller
{
    public function index(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view store-location')) {
            return unauthorizedRedirect();
        }
        if ($request->ajax()) {

            $locations = StoreLocation::with('warehouse')->orderBy('id','desc')->get();
            $data = [];
            $count = 1;

            foreach ($locations as $loc) {

                $checked = $loc->status === 'Active' ? 'checked' : '';

                $status = '
                <label class="switch switch-success switch-lg">
                    <input type="checkbox" class="switch-input store-status-toggle" data-id="' . $loc->id . '" ' . $checked . '>
                    <span class="switch-toggle-slider"></span>
                </label>
                <div class="status_msg_' . $loc->id . '"></div>';
                $action = '<div class="button-box">';

                if (auth()->id() == 1 || auth()->user()->can('edit store-location')) {
                    $action .= '<a href="' . url('store_location/add/' . $loc->id) . '" class="btn btn-edit"><i class="icon-base ri ri-edit-box-line"></i></a>';
                }

                if (auth()->id() == 1 || auth()->user()->can('delete store-location')) {
                    $action .= '<a href="javascript:;" class="btn btn-delete" onclick="delete_data(\'' . url('store_location/delete/' . $loc->id) . '\')"><i class="icon-base ri ri-delete-bin-line"></i></a>';
                }

                $action .= '</div>';

                $data[] = [
                    'DT_RowIndex' => $count++,
                    'store_location' => $loc->store_location,
                    'warehouse' => $loc->warehouse ? $loc->warehouse->warehouse_name : '-',
                    'status' => $status,
                    'action' => $action
                ];
            }

            return response()->json(['data' => $data]);
        }

        return view('store_location.view');
    }

    public function add(Request $request, $id = null)
    {
        if ($id) {
            if (auth()->id() != 1 && !auth()->user()->can('edit store-location')) {
                return unauthorizedRedirect();
            }
        } else {
            if (auth()->id() != 1 && !auth()->user()->can('create store-location')) {
                return unauthorizedRedirect();
            }
        }
        $storeLocation = $id ? StoreLocation::findOrFail($id) : null;
        $warehouses = Warehouse::where('status', 'Active')
            ->when($storeLocation && $storeLocation->warehouse_id, function ($q) use ($storeLocation) {
                $q->orWhere('id', $storeLocation->warehouse_id);
            })
            ->orderBy('warehouse_name')
            ->get();
        $oldData = $storeLocation ? $storeLocation->toArray() : null;
        if ($request->isMethod('post')) {
            $request->validate([
                'store_location' => [
                    'required',
                    'string',
                    'min:2',
                    'max:50',
                    'not_regex:/^0+$/',
                    'unique:store_locations,store_location,' . $id . ',id,deleted_at,NULL'
                ],
                'warehouse_id' => 'required|exists:warehouses,id,deleted_at,NULL',
                'status' => 'required|in:Active,Inactive'
            ],[
                '*.required' => 'This field is required.',
                '*.unique'   => 'This field already exists.',
                'store_location.not_regex' => 'This field is an invalid format.',
                '*.min'      => 'This field must be at least :min characters.',
                '*.max'      => 'This field should not be more than :max characters.',
            ]);

            $data = $request->only(['store_location', 'warehouse_id', 'status']);

            if ($id) {
                $data['updated_by'] = auth()->id();
                StoreLocation::where('id', $id)->update($data);
                $newData = StoreLocation::find($id)->toArray();
                addLog('update', 'Store Location', 'store_locations', $id, $oldData, $newData);
                $msg = 'Store Location updated successfully';
            } else {
                $data['created_by'] = auth()->id();
                $storeLocation = StoreLocation::create($data);
                $newData = $storeLocation->toArray();
                addLog('create', 'Store Location', 'store_locations', $storeLocation->id, null, $newData);
                $msg = 'Store Location added successfully';
            }
            return redirect('store_location')->with('success', $msg);
        }

        return view('store_location.add', compact('storeLocation', 'warehouses'));
    }


    public function destroy($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('delete store-location')) {
            return unauthorizedRedirect();
        }
        $storeLocation = StoreLocation::findOrFail($id);
        $references = [
            [StockEntryItem::class, 'store_location_id', 'Stock Entry Items'],
            [StockEntry::class, 'from_store_location_id', 'Stock Entries (From Location)'],
            [StockEntry::class, 'to_store_location_id', 'Stock Entries (To Location)'],
            [ProductionReceipt::class, 'store_location_id', 'Production Receipts'],
        ];
        foreach ($references as [$model, $column, $label]) {
            if ($model::where($column, $id)->exists()) {
                return redirect('store_location')->with('danger', "This store location is currently referenced in {$label} and cannot be deleted.");
            }
        }
        $oldData = $storeLocation->toArray();
        $storeLocation->delete();
        addLog('delete', 'Store Location', 'store_locations', $id, $oldData, null);
        return redirect('store_location')->with('success', 'Store Location deleted successfully');
    }

    public function updateStatus(Request $request, $id)
    {
        $storeLocation = StoreLocation::findOrFail($id);
        $oldData = $storeLocation->toArray();
        $storeLocation->status = $request->status;
        $storeLocation->save();
        $newData = $storeLocation->toArray();
        addLog('update_status', 'Store Location Status', 'store_locations', $id, $oldData, $newData);
        return response()->json(['success' => true]);
    }

    public function downloadSample()
    {
        if (auth()->id() != 1 && !auth()->user()->can('create store-location')) {
            return unauthorizedRedirect();
        }

        return Excel::download(new StoreLocationSampleExport(), 'store_locations_sample.xlsx');
    }

    public function import(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('create store-location')) {
            return unauthorizedRedirect();
        }

        $request->validate([
            'import_file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ], [
            'import_file.required' => 'Please select an Excel file to import.',
            'import_file.mimes' => 'The file must be an Excel spreadsheet (.xlsx, .xls) or .csv file.',
            'import_file.max' => 'The file size cannot exceed 10MB.',
        ]);

        try {
            $importer = new StoreLocationImport();
            Excel::import($importer, $request->file('import_file'));
            $count = $importer->getImportedCount();
            return redirect('store_location')->with('success', "{$count} Store Location(s) imported successfully.");
        } catch (ValidationException $e) {
            $errorList = [];
            foreach ($e->errors() as $messages) {
                foreach ((array) $messages as $msg) {
                    $errorList[] = $msg;
                }
            }
            $formattedError = '<div class="fw-bold mb-1"><i class="ri ri-error-warning-line me-1"></i> Import Failed — Please fix the following errors in your Excel file:</div><ul class="mb-0 ps-3" style="font-size: 13.5px; line-height: 1.6;">' . implode('', array_map(fn($m) => '<li>' . e($m) . '</li>', $errorList)) . '</ul>';
            return redirect('store_location')->with('error', $formattedError);
        } catch (\Exception $e) {
            return redirect('store_location')->with('error', 'Import failed: ' . $e->getMessage());
        }
    }
}
