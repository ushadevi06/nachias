<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class EmployeeServiceMatrixExport implements FromView, ShouldAutoSize
{
    protected $title;
    protected $columns;
    protected $rows;
    protected $totals;
    protected $meta;
    protected $filters;

    public function __construct($title, $columns, $rows, $totals, $meta, $filters = [])
    {
        $this->title = $title;
        $this->columns = $columns;
        $this->rows = $rows;
        $this->totals = $totals;
        $this->meta = $meta;
        $this->filters = $filters;
    }

    public function view(): View
    {
        return view('reports.production_report._employee_service_matrix_excel', [
            'title' => $this->title,
            'columns' => $this->columns,
            'rows' => $this->rows,
            'totals' => $this->totals,
            'meta' => $this->meta,
            'filters' => $this->filters,
        ]);
    }
}

