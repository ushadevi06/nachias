<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class SwatchController extends Controller
{
    /**
     * Swatch List & Dashboard View (Standard ERP View)
     */
    public function index(Request $request)
    {
        $stats = [
            'total_generated'    => 1280,
            'assigned_to_sales'  => 1042,
            'in_prod_with_swatch'=> 198,
            'in_prod_no_swatch'  => 32,
            'returned_by_sales'  => 810,
            'closed'             => 778,
            'open_with_sales'    => 232,
        ];

        $brandSummary = [
            ['brand' => 'Deal', 'generated' => 220, 'assigned' => 182, 'in_prod_swatch' => 34, 'in_prod_no_swatch' => 6, 'returned' => 143, 'open' => 39],
            ['brand' => 'Formal', 'generated' => 340, 'assigned' => 275, 'in_prod_swatch' => 56, 'in_prod_no_swatch' => 10, 'returned' => 210, 'open' => 65],
            ['brand' => 'Whites', 'generated' => 160, 'assigned' => 128, 'in_prod_swatch' => 22, 'in_prod_no_swatch' => 5, 'returned' => 96, 'open' => 32],
            ['brand' => 'Bravo', 'generated' => 320, 'assigned' => 262, 'in_prod_swatch' => 46, 'in_prod_no_swatch' => 8, 'returned' => 201, 'open' => 61],
            ['brand' => 'Dhoti Core', 'generated' => 240, 'assigned' => 195, 'in_prod_swatch' => 40, 'in_prod_no_swatch' => 3, 'returned' => 160, 'open' => 35],
        ];

        $swatchList = [
            ['id' => 1, 's_no' => 1, 'season_code' => 'B10', 'brand' => 'Formal', 'art_no' => 'CF31050-1', 'mrp' => 795, 'material_name' => 'Poly Cotton', 'swatch_status' => 'Assigned to Sales', 'prod_status' => 'In Production', 'stock_meters' => '1,250.00 m', 'est_shirts' => '1,042', 'sales_person' => 'Sivaraman', 'return_status' => '-'],
            ['id' => 2, 's_no' => 2, 'season_code' => 'B10', 'brand' => 'Formal', 'art_no' => 'CF31050-2', 'mrp' => 795, 'material_name' => 'Poly Cotton', 'swatch_status' => 'Assigned to Sales', 'prod_status' => 'In Production', 'stock_meters' => '1,240.00 m', 'est_shirts' => '1,033', 'sales_person' => 'Sivaraman', 'return_status' => '-'],
            ['id' => 3, 's_no' => 3, 'season_code' => 'B10', 'brand' => 'Formal', 'art_no' => 'CF31053-1', 'mrp' => 645, 'material_name' => 'Poly Cotton', 'swatch_status' => 'Assigned to Sales', 'prod_status' => 'In Production', 'stock_meters' => '980.00 m', 'est_shirts' => '817', 'sales_person' => 'Sivaraman', 'return_status' => '-'],
            ['id' => 4, 's_no' => 4, 'season_code' => 'B10', 'brand' => 'Formal', 'art_no' => 'CF31053-2', 'mrp' => 645, 'material_name' => 'Poly Cotton', 'swatch_status' => 'Assigned to Sales', 'prod_status' => 'In Production', 'stock_meters' => '985.00 m', 'est_shirts' => '821', 'sales_person' => 'Ramesh', 'return_status' => '-'],
            ['id' => 5, 's_no' => 5, 'season_code' => 'C20', 'brand' => 'Formal', 'art_no' => 'CF31060-2', 'mrp' => 645, 'material_name' => 'Poly Cotton', 'swatch_status' => 'In Production (No Swatch)', 'prod_status' => 'In Production', 'stock_meters' => '1,100.00 m', 'est_shirts' => '917', 'sales_person' => '-', 'return_status' => '-'],
            ['id' => 6, 's_no' => 6, 'season_code' => 'C20', 'brand' => 'Formal', 'art_no' => 'CF31060-3', 'mrp' => 645, 'material_name' => 'Poly Cotton', 'swatch_status' => 'Assigned to Sales', 'prod_status' => 'In Production', 'stock_meters' => '1,020.00 m', 'est_shirts' => '850', 'sales_person' => 'Ramesh', 'return_status' => '-'],
            ['id' => 7, 's_no' => 7, 'season_code' => 'C20', 'brand' => 'Formal', 'art_no' => 'CF31061-1', 'mrp' => 645, 'material_name' => 'Poly Cotton', 'swatch_status' => 'Assigned to Sales', 'prod_status' => 'In Production', 'stock_meters' => '1,050.00 m', 'est_shirts' => '875', 'sales_person' => 'Karthik', 'return_status' => '-'],
            ['id' => 8, 's_no' => 8, 'season_code' => 'C20', 'brand' => 'Formal', 'art_no' => 'CF31061-2', 'mrp' => 645, 'material_name' => 'Poly Cotton', 'swatch_status' => 'Assigned to Sales', 'prod_status' => 'In Production', 'stock_meters' => '1,030.00 m', 'est_shirts' => '858', 'sales_person' => 'Karthik', 'return_status' => '-'],
            ['id' => 9, 's_no' => 9, 'season_code' => 'C20', 'brand' => 'Formal', 'art_no' => 'CF31066-1', 'mrp' => 645, 'material_name' => 'Poly Cotton', 'swatch_status' => 'Assigned to Sales', 'prod_status' => 'In Production', 'stock_meters' => '960.00 m', 'est_shirts' => '800', 'sales_person' => 'Senthil', 'return_status' => '-'],
            ['id' => 10, 's_no' => 10, 'season_code' => 'C20', 'brand' => 'Formal', 'art_no' => 'CF31066-2', 'mrp' => 645, 'material_name' => 'Poly Cotton', 'swatch_status' => 'In Production (No Swatch)', 'prod_status' => 'In Production', 'stock_meters' => '945.00 m', 'est_shirts' => '788', 'sales_person' => '-', 'return_status' => '-'],
        ];

        return view('swatches.view', compact('stats', 'brandSummary', 'swatchList'));
    }

    /**
     * Add Swatch Form
     */
    public function add($id = null)
    {
        return view('swatches.add');
    }

    /**
     * Show / View Swatch Details
     */
    public function show($id)
    {
        return redirect()->route('swatches.index');
    }

    /**
     * Issue Swatch to Sales
     */
    public function issue($id = null)
    {
        return view('swatches.issue');
    }

    /**
     * Production Barcode Scan Validation
     */
    public function scan()
    {
        return view('swatches.scan');
    }

    /**
     * Return Swatch & FG Clearance Check
     */
    public function returnSwatch($id = null)
    {
        return view('swatches.return');
    }

    /**
     * Exception / Discrepancy Report
     */
    public function exceptions()
    {
        return view('swatches.exceptions');
    }
}
