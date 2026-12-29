<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class ProductionPlanningExport implements FromView, ShouldAutoSize
{
    protected $title;
    protected $groups;
    protected $meta;
    protected $filters;

    public function __construct($title, $groups, $meta, $filters = [])
    {
        $this->title = $title;
        $this->groups = $groups;
        $this->meta = $meta;
        $this->filters = $filters;
    }

    public function view(): View
    {
        return view('reports.production_report._production_planning_excel', [
            'title' => $this->title,
            'groups' => $this->groups,
            'meta' => $this->meta,
            'filters' => $this->filters,
        ]);
    }
}
