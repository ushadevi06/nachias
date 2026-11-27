<?php

namespace App\Imports;

use App\Models\Brand;
use App\Models\Color;
use App\Models\StockEntry;
use App\Models\StockEntryItem;
use App\Models\StoreLocation;
use App\Models\StoreType;
use App\Models\Style;
use App\Models\Uom;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;

class FinishedGoodsStockImport implements ToCollection, WithHeadingRow, SkipsEmptyRows
{
    protected array $entryMap = [];
    protected array $uomCache = [];
    protected array $storeLocationCache = [];
    protected array $storeTypeCache = [];
    protected array $warehouseCache = [];
    protected array $brandCache = [];
    protected array $colorCache = [];
    protected array $styleCache = [];
    protected ?Collection $allBrandsCache = null;

    public function collection(Collection $rows)
    {
        $errors = [];

        DB::transaction(function () use ($rows, &$errors) {
            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2;

                if ($this->isBlankRow($row)) {
                    continue;
                }

                try {
                    $this->importRow($row);
                } catch (\Exception $e) {
                    $errors[] = "Row {$rowNumber}: " . $e->getMessage();
                }
            }

            if (!empty($errors)) {
                throw new \Exception(implode('<br>', $errors));
            }
        });
    }

    protected function importRow($row): void
    {
        $stockDate = $this->parseDate($this->getRowValue($row, ['stock_date', 'stockdate']), 'Stock Date is required.');
        $productCode = $this->nullableTrim($this->getRowValue($row, ['product_code', 'productcode', 'product_cod', 'product_code_finished_item_code', 'product_codefinished_item_code']));
        $artNo = $this->nullableTrim($this->getRowValue($row, ['art_no', 'artno']));
        $finishedItemCode = $productCode;
        $uom = $this->resolveUom($this->getRowValue($row, ['uom_id', 'uomid', 'uom']));
        $storeLocation = $this->resolveStoreLocation($this->getRowValue($row, ['store_location_id', 'storelocationid', 'store_location', 'store_loca', 'storeloca']));
        $storeType = $this->resolveStoreType($this->getRowValue($row, ['store_type', 'storetype', 'store_type_id', 'storetypeid', 'store_name', 'store']));
        $warehouse = $this->resolveWarehouse($this->getRowValue($row, ['warehouse', 'warehouse_id', 'warehouse_name']));
        $qtyIn = $this->parseNumber($this->getRowValue($row, ['qty_in', 'qtyin']), 'Qty In is required.');
        $qtyOut = $this->parseOptionalNumber($this->getRowValue($row, ['qty_out', 'qtyout'])) ?? 0;
        
        if ($qtyOut < 0) {
            throw new \Exception('Qty Out cannot be negative.');
        }

        if ($qtyOut >= $qtyIn) {
            throw new \Exception("Qty Out ({$qtyOut}) cannot be greater than or equal to Qty In ({$qtyIn}). Qty Out must be strictly less than Qty In.");
        }
        $price = $this->parseNumber($this->getRowValue($row, ['price']), 'Price is required.');
        $remarks = trim((string) ($this->getRowValue($row, ['remarks']) ?? ''));
        $color = $this->resolveColor($this->getRowValue($row, ['color_id', 'colorid', 'color']));
        $brandVal = $this->getRowValue($row, ['brand', 'brand_id', 'brand_name', 'brand_code']);
        
        if (!$artNo) {
            throw new \Exception('Art No is required.');
        }

        if (!$finishedItemCode) {
            throw new \Exception('Product Code is required.');
        }

        if (str_contains($finishedItemCode, '/')) {
            throw new \Exception("Product Code '{$finishedItemCode}' cannot contain slashes ('/'). Please use 'FS' or 'HS' instead of 'F/S' or 'H/S' (e.g. CF-PRT-FS).");
        }

        // If Art No is CRYSTAL, style should always be WHITE
        if (strtoupper(trim($artNo)) === 'CRYSTAL') {
            $style = $this->resolveStyle('WHITE');
        } else {
            $styleVal = $this->getRowValue($row, ['style_id', 'styleid', 'style']);
            if ($styleVal === null || trim((string)$styleVal) === '') {
                throw new \Exception('Style is required.');
            }
            $style = $this->resolveStyle($styleVal);
        }
        $rawSku = $this->getRowValue($row, ['sku', 'sku_barcode', 'skubarcode', 'sku_barcode_', 'sku_barco']);
        $sku = $this->nullableTrim($rawSku);
        if ($sku !== null) {
            $sku = preg_replace('/[\s\x{00A0}\x{200B}\x{FEFF}]+/u', '', $sku);
            $sku = preg_replace('/^BC([0-9]{4,5})0([1-9][0-9])([0-9]{4})$/', 'BC$1$2$3', $sku);
            $sku = $sku === '' ? null : $sku;
        }

        // 1. Detect Brand from Art No
        $brandByArt = $this->resolveBrandByArtNo($artNo);

        // 2. Detect Brand from Brand column (if provided in Excel)
        $brandByCol = null;
        if ($brandVal !== null && trim((string)$brandVal) !== '') {
            $brandByCol = $this->resolveBrand($brandVal);
            if (!$brandByCol) {
                throw new \Exception("Brand '{$brandVal}' does not exist in the Brands master.");
            }
        }

        // 3. Detect Brand and Style from Product Code (e.g. CF-PLN-FS -> CF and PLN)
        $brandByProductCode = null;
        $parts = explode('-', $finishedItemCode);
        if (count($parts) >= 2) {
            $brandPart = trim($parts[0]);
            $stylePart = trim($parts[1]);
            
            $brandByProductCode = $this->resolveBrand($brandPart);
            if (!$brandByProductCode) {
                throw new \Exception("Brand '{$brandPart}' from Product Code '{$finishedItemCode}' does not exist in the Brands master.");
            }

            $styleExists = \App\Models\Style::where('code', $stylePart)->orWhere('style_name', $stylePart)->exists();
            if (!$styleExists) {
                throw new \Exception("Style '{$stylePart}' from Product Code '{$finishedItemCode}' does not exist in the Styles master.");
            }
        }

        // STRICT VALIDATION: Check for brand mismatches
        if ($brandByArt && $brandByProductCode && $brandByArt->id !== $brandByProductCode->id) {
            throw new \Exception("Art No '{$artNo}' belongs to Brand '{$brandByArt->brand_name}' ({$brandByArt->code}), but Product Code '{$finishedItemCode}' specifies Brand '{$brandByProductCode->brand_name}' ({$brandByProductCode->code}). Please correct the Art No or Product Code in your Excel sheet.");
        }

        if ($brandByArt && $brandByCol && $brandByArt->id !== $brandByCol->id) {
            throw new \Exception("Art No '{$artNo}' belongs to Brand '{$brandByArt->brand_name}' ({$brandByArt->code}), but Brand column specifies '{$brandByCol->brand_name}'. Please correct the Excel sheet.");
        }

        if ($brandByProductCode && $brandByCol && $brandByProductCode->id !== $brandByCol->id) {
            throw new \Exception("Brand column '{$brandByCol->brand_name}' does not match Product Code '{$finishedItemCode}' (Brand: '{$brandByProductCode->brand_name}'). Please correct the Excel sheet.");
        }

        $resolvedBrand = $brandByArt ?? $brandByProductCode ?? $brandByCol;
        if (!$resolvedBrand) {
            throw new \Exception("Could not determine Brand for Art No '{$artNo}' and Product Code '{$finishedItemCode}'. Please provide a valid Brand in the Excel sheet.");
        }

        $size = $this->nullableTrim($this->getRowValue($row, ['size']));
        if (!$size) {
            throw new \Exception('Size is required.');
        }

        $sleeveType = $this->nullableTrim($this->getRowValue($row, ['sleeve_type', 'sleevetype', 'sleeve_typ']));
        if ($sleeveType !== null) {
            if ($sleeveType !== 'Full' && $sleeveType !== 'Half') {
                if (strtoupper($sleeveType) === 'FULL' || strtoupper($sleeveType) === 'HALF' || strtolower($sleeveType) === 'full' || strtolower($sleeveType) === 'half') {
                    throw new \Exception("Sleeve Type '{$sleeveType}' must be entered as 'Full' or 'Half' (not 'FULL' or 'HALF').");
                } else {
                    throw new \Exception("Invalid Sleeve Type '{$sleeveType}'. Sleeve Type must be 'Full' or 'Half'.");
                }
            }
        }

        if ($sleeveType && $finishedItemCode) {
            $expectedSuffix = ($sleeveType === 'Full') ? 'FS' : 'HS';
            if (preg_match('/(FS|HS)$/i', $finishedItemCode, $matches)) {
                $actualSuffix = strtoupper($matches[1]);
                if ($actualSuffix !== $expectedSuffix) {
                    throw new \Exception("Sleeve Type '{$sleeveType}' does not match Product Code '{$finishedItemCode}'. Expected Product Code suffix: -{$expectedSuffix}.");
                }
            }
        }

        if (empty($sku)) {
            throw new \Exception("SKU(Barcode) is required for Art No '{$artNo}' and Size '{$size}'.");
        }

        $existing = \App\Models\StockEntryItem::where('sku', $sku)
            ->where('stock_type', 'finished_goods')
            ->first();
        
        if ($existing && $existing->size !== $size) {
            throw new \Exception("Barcode {$sku} already exists with Size {$existing->size}. Duplicate barcodes are not allowed.");
        }

        $entryKey = implode('|', [
            $stockDate->format('Y-m-d'),
            $storeLocation->id,
            $storeType->id,
            $warehouse?->id ?? '',
            $remarks,
        ]);

        if (!isset($this->entryMap[$entryKey])) {
            $stockEntry = StockEntry::create([
                'stock_entry_no' => $this->generateStockEntryNo(),
                'stock_date' => $stockDate->format('Y-m-d'),
                'entry_type' => 'Finished Goods',
                'to_store_location_id' => $storeLocation->id,
                'store_type_id' => $storeType->id,
                'warehouse_id' => $warehouse?->id ?? null,
                'remarks' => $remarks ?: null,
                'status' => 'Posted',
                'created_by' => auth()->id() ?? 1,
                'price' => 0,
            ]);

            $this->entryMap[$entryKey] = $stockEntry;
        }

        $stockEntry = $this->entryMap[$entryKey];

        StockEntryItem::create([
            'stock_entry_id' => $stockEntry->id,
            'stock_type' => 'finished_goods',
            'item_id' => null,
            'art_no' => $artNo,
            'finished_item_code' => $finishedItemCode,
            'size' => $size,
            'color_id' => $color?->id,
            'style_id' => $style?->id,
            'brand_id' => $resolvedBrand?->id,
            'sleeve_type' => $sleeveType,
            'store_location_id' => $storeLocation->id,
            'store_type_id' => $storeType->id,
            'warehouse_id' => $warehouse?->id ?? $stockEntry->warehouse_id ?? null,
            'uom_id' => $uom->id,
            'qty_in' => $qtyIn,
            'qty_out' => $qtyOut,
            'price' => $price,
            'sku' => $sku,
        ]);

        $stockEntry->price = (float) $stockEntry->price + $price;
        if (empty($stockEntry->remarks) && $remarks !== '') {
            $stockEntry->remarks = $remarks;
        }
        if (empty($stockEntry->to_store_location_id)) {
            $stockEntry->to_store_location_id = $storeLocation->id;
        }
        if (empty($stockEntry->store_type_id)) {
            $stockEntry->store_type_id = $storeType->id;
        }
        if (empty($stockEntry->warehouse_id) && $warehouse) {
            $stockEntry->warehouse_id = $warehouse->id;
        }
        $stockEntry->save();
    }

    protected function isBlankRow($row): bool
    {
        return empty(array_filter($row->toArray(), fn ($value) => $value !== null && trim((string) $value) !== ''));
    }

    protected function parseDate($value, string $message): Carbon
    {
        if ($value === null || $value === '') {
            throw new \Exception($message);
        }

        if (is_numeric($value)) {
            return Carbon::instance(\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($value));
        }

        $formats = ['d-m-Y', 'd/m/Y', 'd-m-y', 'd/m/y', 'Y-m-d', 'Y/m/d'];
        foreach ($formats as $format) {
            try {
                $parsed = Carbon::createFromFormat($format, trim((string) $value));
                if ($parsed->year < 100) {
                    $parsed->addYears(2000);
                }
                return $parsed;
            } catch (\Exception $e) {
            }
        }

        try {
            return Carbon::parse($value);
        } catch (\Exception $e) {
            throw new \Exception("Stock Date '{$value}' is invalid. Please use DD-MM-YYYY format.");
        }
    }

    protected function parseNumber($value, string $message): float
    {
        if ($value === null || $value === '') {
            throw new \Exception($message);
        }

        return (float) $value;
    }

    protected function getRowValue($row, array $keys)
    {
        foreach ($keys as $key) {
            if (isset($row[$key])) {
                return $row[$key];
            }
        }

        return null;
    }

    protected function parseOptionalNumber($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (float) $value;
    }

    protected function resolveUom($value): Uom
    {
        $lookup = $this->nullableTrim($value);
        if (!$lookup) {
            throw new \Exception('UOM ID is required.');
        }

        if (array_key_exists($lookup, $this->uomCache)) {
            return $this->uomCache[$lookup];
        }

        $record = Uom::query()
            ->when(is_numeric($lookup), function ($query) use ($lookup) {
                $query->where('id', (int) $lookup);
            }, function ($query) use ($lookup) {
                $query->where('uom_code', $lookup)
                    ->orWhere('uom_name', $lookup);
            })
            ->first();

        if (!$record) {
            throw new \Exception("UOM '{$lookup}' was not found.");
        }

        $this->uomCache[$lookup] = $record;

        return $record;
    }

    protected function resolveStoreLocation($value): StoreLocation
    {
        $lookup = $this->nullableTrim($value);
        if (!$lookup) {
            throw new \Exception('Store Location is required.');
        }
     
        if (array_key_exists($lookup, $this->storeLocationCache)) {
            return $this->storeLocationCache[$lookup];
        }

        $record = StoreLocation::query()
            ->where('store_location', $lookup)
            ->when(is_numeric($lookup), function ($query) use ($lookup) {
                $query->orWhere('id', (int) $lookup);
            })
            ->first();

        if (!$record) {
            throw new \Exception("Store Location '{$lookup}' was not found.");
        }

        $this->storeLocationCache[$lookup] = $record;

        return $record;
    }

    protected function resolveStoreType($value): StoreType
    {
        $lookup = $this->nullableTrim($value);

        if (!$lookup) {
            $default = StoreType::where('id', 3)->orWhere('store_type_name', 'FINISHED GOODS')->first();
            if ($default) {
                return $default;
            }
            return StoreType::firstOrCreate(['store_type_name' => 'FINISHED GOODS'], ['status' => 'Active', 'created_by' => 1]);
        }

        if (array_key_exists($lookup, $this->storeTypeCache)) {
            return $this->storeTypeCache[$lookup];
        }

        $upper = strtoupper($lookup);

        $record = StoreType::query()
            ->when(is_numeric($lookup), function ($query) use ($lookup) {
                $query->where('id', (int) $lookup);
            }, function ($query) use ($lookup) {
                $query->where('store_type_name', $lookup);
            })
            ->first();

        if (!$record) {
            if (str_contains($upper, 'SINGLE') || str_contains($upper, 'ASSORT')) {
                $record = StoreType::where('id', 12)->orWhere('store_type_name', 'LIKE', '%SINGLE%')->first();
            } elseif (str_contains($upper, 'RETURN') || str_contains($upper, 'SALES RETURN') || str_contains($upper, 'CUSTOMER RETURN')) {
                $record = StoreType::where('id', 14)->orWhere('store_type_name', 'LIKE', '%RETURN%')->first();
            } elseif (str_contains($upper, 'DAMAGE') || str_contains($upper, 'DAMAGED') || str_contains($upper, 'DEFECT') || str_contains($upper, 'REWORK')) {
                $record = StoreType::where('id', 6)->orWhere('store_type_name', 'LIKE', '%DAMAGE%')->first();
            } elseif (str_contains($upper, 'FINISHED') || str_contains($upper, 'SETWISE') || str_contains($upper, 'MAIN')) {
                $record = StoreType::where('id', 3)->orWhere('store_type_name', 'LIKE', '%FINISHED%')->first();
            }
        }

        if (!$record) {
            throw new \Exception("Store Type '{$lookup}' was not found in Store Types master.");
        }

        $this->storeTypeCache[$lookup] = $record;

        return $record;
    }

    protected function resolveBrandByArtNo(?string $artNo): ?Brand
    {
        if (!$artNo) {
            return null;
        }

        $artUpper = strtoupper(trim($artNo));
        if ($this->allBrandsCache === null) {
            $this->allBrandsCache = Brand::whereNotNull('code')
                ->where('code', '!=', '')
                ->orderByRaw('LENGTH(code) DESC')
                ->get();
        }

        foreach ($this->allBrandsCache as $b) {
            if (str_starts_with($artUpper, strtoupper($b->code))) {
                return $b;
            }
        }

        return null;
    }

    protected function resolveBrand(?string $brandCode): ?Brand
    {
        if (!$brandCode) {
            return null;
        }

        if (array_key_exists($brandCode, $this->brandCache)) {
            return $this->brandCache[$brandCode];
        }

        $record = Brand::query()
            ->where('code', $brandCode)
            ->orWhere('brand_name', $brandCode)
            ->first();

        $this->brandCache[$brandCode] = $record;

        return $record;
    }

    protected function resolveWarehouse($value): ?Warehouse
    {
        $lookup = $this->nullableTrim($value);
        if (!$lookup) {
            return null;
        }

        if (array_key_exists($lookup, $this->warehouseCache)) {
            return $this->warehouseCache[$lookup];
        }

        $record = Warehouse::query()
            ->where('warehouse_name', $lookup)
            ->when(is_numeric($lookup), function ($query) use ($lookup) {
                $query->orWhere('id', (int) $lookup);
            })
            ->first();

        if (!$record) {
            throw new \Exception("Warehouse '{$lookup}' was not found in Warehouse master.");
        }

        $this->warehouseCache[$lookup] = $record;

        return $record;
    }

    protected function resolveColor($value): ?Color
    {
        $lookup = $this->nullableTrim($value);
        if (!$lookup) {
            return null;
        }

        if (array_key_exists($lookup, $this->colorCache)) {
            return $this->colorCache[$lookup];
        }

        $record = Color::query()
            ->where('color_name', $lookup)
            ->when(is_numeric($lookup), function ($query) use ($lookup) {
                $query->orWhere('id', (int) $lookup);
            })
            ->first();

        if (!$record) {
            throw new \Exception("Color '{$lookup}' was not found.");
        }

        $this->colorCache[$lookup] = $record;

        return $record;
    }

    protected function resolveStyle($value): ?Style
    {
        $lookup = $this->nullableTrim($value);
        if (!$lookup) {
            return null;
        }

        if (array_key_exists($lookup, $this->styleCache)) {
            return $this->styleCache[$lookup];
        }

        $record = Style::query()
            ->where('style_name', $lookup)
            ->orWhere('code', $lookup)
            ->when(is_numeric($lookup), function ($query) use ($lookup) {
                $query->orWhere('id', (int) $lookup);
            })
            ->first();

        if (!$record) {
            throw new \Exception("Style '{$lookup}' was not found.");
        }

        $this->styleCache[$lookup] = $record;

        return $record;
    }

    protected function nullableTrim($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = preg_replace('/[\x{00A0}\x{200B}\x{200E}\x{200F}\x{FEFF}]/u', ' ', (string) $value);
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    protected function generateStockEntryNo(): string
    {
        $maxSequence = StockEntry::withTrashed()->where('stock_entry_no', 'REGEXP', '^SE[0-9]+$')->selectRaw('MAX(CAST(SUBSTRING(stock_entry_no, 3) AS UNSIGNED)) as max_sequence')->value('max_sequence');

        $nextSequence = ((int) $maxSequence) + 1;
        $stockEntryNo = 'SE' . str_pad((string) $nextSequence, 5, '0', STR_PAD_LEFT);

        while (StockEntry::withTrashed()->where('stock_entry_no', $stockEntryNo)->exists()) {
            $nextSequence++;
            $stockEntryNo = 'SE' . str_pad((string) $nextSequence, 5, '0', STR_PAD_LEFT);
        }

        return $stockEntryNo;
    }
}
