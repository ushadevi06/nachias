<?php

namespace App\Http\Controllers;

use App\Models\SwatchSeason;
use Illuminate\Http\Request;

class SwatchSeasonController extends Controller
{
    public function index(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view swatch-seasons') && !auth()->user()->can('view swatches')) {
            return unauthorizedRedirect();
        }

        if ($request->ajax()) {
            $seasons = SwatchSeason::latest()->get();

            $data = [];
            $i = 1;

            foreach ($seasons as $row) {
                $status = '
                <label class="switch switch-success switch-lg">
                    <input type="checkbox" class="switch-input swatch-season-status-toggle"
                        data-id="' . $row->id . '" ' . ($row->status == "Active" ? "checked" : "") . '>
                    <span class="switch-toggle-slider">
                        <span class="switch-on"></span>
                        <span class="switch-off"></span>
                    </span>
                </label>
                <div class="status_msg_' . $row->id . ' mt-1"></div>';

                $action = '<div class="button-box">';

                if (auth()->id() == 1 || auth()->user()->can('edit swatch-seasons') || auth()->user()->can('edit swatches')) {
                    $action .= '<a href="' . url('swatch_seasons/add/' . $row->id) . '" class="btn btn-edit"><i class="icon-base ri ri-edit-box-line"></i></a>';
                }

                if (auth()->id() == 1 || auth()->user()->can('delete swatch-seasons') || auth()->user()->can('delete swatches')) {
                    $action .= '<a href="javascript:;" class="btn btn-delete" onclick="delete_data(\'' . url('swatch_seasons/delete/' . $row->id) . '\')"><i class="icon-base ri ri-delete-bin-line"></i></a>';
                }

                $action .= '</div>';

                $data[] = [
                    'DT_RowIndex'   => $i++,
                    'season_code'   => $row->season_code,
                    'name'          => $row->name ?? '-',
                    'status'        => $status,
                    'action'        => $action,
                ];
            }

            return response()->json(['data' => $data]);
        }

        return view('swatch_seasons.view');
    }

    public function add(Request $request, $id = null)
    {
        if ($id) {
            if (auth()->id() != 1 && !auth()->user()->can('edit swatch-seasons') && !auth()->user()->can('edit swatches')) {
                return unauthorizedRedirect();
            }
        } else {
            if (auth()->id() != 1 && !auth()->user()->can('create swatch-seasons') && !auth()->user()->can('create swatches')) {
                return unauthorizedRedirect();
            }
        }

        $swatchSeason = $id ? SwatchSeason::findOrFail($id) : null;

        if ($request->isMethod('post')) {
            $rules = [
                'season_code' => [
                    'required',
                    'string',
                    'min:2',
                    'max:50',
                    'not_regex:/^0+$/',
                    'unique:swatch_seasons,season_code,' . $id . ',id,deleted_at,NULL'
                ],
                'name'     => 'nullable|string|max:150',
                'status'   => 'required|in:Active,Inactive'
            ];
            $messages = [
                '*.required' => 'This field is required.',
                '*.unique'   => 'This field already exists.',
                'season_code.not_regex' => 'This field is an invalid format.',
                '*.min'      => 'This field must be at least :min characters.',
                '*.max'      => 'This field should not be more than :max characters.',
            ];
            $request->validate($rules, $messages);

            $data = [
                'season_code' => strtoupper(trim($request->season_code)),
                'name'        => trim($request->name),
                'status'      => $request->status,
            ];

            if ($id) {
                $data['updated_by'] = auth()->id();
                SwatchSeason::where('id', $id)->update($data);
                session()->flash('success', 'Swatch Season updated successfully');
            } else {
                $data['created_by'] = auth()->id();
                SwatchSeason::create($data);
                session()->flash('success', 'Swatch Season created successfully');
            }

            return redirect('swatch_seasons');
        }

        return view('swatch_seasons.add', compact('swatchSeason'));
    }

    public function destroy($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('delete swatch-seasons') && !auth()->user()->can('delete swatches')) {
            return unauthorizedRedirect();
        }

        $season = SwatchSeason::findOrFail($id);
        $season->delete();

        return response()->json([
            'status'  => 'success',
            'message' => 'Swatch Season deleted successfully.',
        ]);
    }

    public function updateStatus(Request $request, $id)
    {
        $season = SwatchSeason::findOrFail($id);
        $newStatus = $season->status === 'Active' ? 'Inactive' : 'Active';
        $season->status = $newStatus;
        $season->updated_by = auth()->id();
        $season->save();

        return response()->json([
            'status'  => 'success',
            'message' => 'Status updated successfully.',
            'new_status' => $newStatus,
        ]);
    }
}
