<?php

namespace App\Exports;

use App\Models\StoreLocation;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class StoreLocationSampleExport implements WithHeadings, FromArray, ShouldAutoSize
{
    public function headings(): array
    {
        return [
            'Store Location *',
            'Warehouse *',
            'Status'
        ];
    }

    public function array(): array
    {
        return StoreLocation::whereNull('deleted_at')
            ->orderBy('id')
            ->get(['store_location', 'warehouse_id', 'status'])
            ->map(function ($loc) {
                return [
                    $loc->store_location,
                    $loc->warehouse_id ?? '',
                    $loc->status,
                ];
            })
            ->toArray();
    }
}

