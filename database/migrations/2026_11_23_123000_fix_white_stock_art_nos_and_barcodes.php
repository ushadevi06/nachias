<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. GERMAN to GERMAN COTTON
        if (Schema::hasTable('open_stock_entry_logs')) {
            DB::table('open_stock_entry_logs')->where('art_no', 'GERMAN')->update([
                'art_no' => 'GERMAN COTTON',
                'sku' => DB::raw("REPLACE(sku, 'BCGERMAN', 'BCGERMANCOTTON')"),
                'price' => 430.00,
                'mrp' => 645.00,
                'updated_at' => now(),
            ]);
        }

        if (Schema::hasTable('stock_entry_items')) {
            DB::table('stock_entry_items')->where('art_no', 'GERMAN')->update([
                'art_no' => 'GERMAN COTTON',
                'sku' => DB::raw("REPLACE(sku, 'BCGERMAN', 'BCGERMANCOTTON')"),
                'barcode' => DB::raw("REPLACE(barcode, 'BCGERMAN', 'BCGERMANCOTTON')"),
                'price' => 430.00,
                'updated_at' => now(),
            ]);
        }

        if (Schema::hasTable('stock_taking_items')) {
            // Delete redundant GERMAN placeholder items where BCGERMANCOTTON already exists
            $redundant = DB::table('stock_taking_items as s1')
                ->join('stock_taking_items as s2', function ($j) {
                    $j->on('s1.session_id', '=', 's2.session_id')
                      ->on('s2.sku', '=', DB::raw("REPLACE(s1.sku, 'BCGERMAN', 'BCGERMANCOTTON')"));
                })
                ->where('s1.art_no', 'GERMAN')
                ->pluck('s1.id');
            if ($redundant->isNotEmpty()) {
                DB::table('stock_taking_items')->whereIn('id', $redundant)->delete();
            }

            DB::table('stock_taking_items')->where('art_no', 'GERMAN')->update([
                'art_no' => 'GERMAN COTTON',
                'sku' => DB::raw("REPLACE(sku, 'BCGERMAN', 'BCGERMANCOTTON')"),
                'rate' => 430.00,
                'updated_at' => now(),
            ]);
        }

        // 2. 0910... to W0910... (13 art nos)
        $mapping = [
            '09100-1' => 'W09100-1',
            '09100-2' => 'W09100-2',
            '09100-3' => 'W09100-3',
            '09103-1' => 'W09103-1',
            '09103-2' => 'W09103-2',
            '09102-5' => 'W09102-5',
            '09102-6' => 'W09102-6',
            '09101-1' => 'W09101-1',
            '09101-2' => 'W09101-2',
            '09101-3' => 'W09101-3',
            '09102-4' => 'W09102-4',
            '09103-4' => 'W09103-4',
            '09102-3' => 'W09102-3',
        ];

        foreach ($mapping as $old => $new) {
            if (Schema::hasTable('open_stock_entry_logs')) {
                DB::table('open_stock_entry_logs')->where('art_no', $old)->update([
                    'art_no' => $new,
                    'price' => 690.00,
                    'mrp' => 1035.00,
                    'updated_at' => now(),
                ]);
            }
            if (Schema::hasTable('stock_entry_items')) {
                DB::table('stock_entry_items')->where('art_no', $old)->update([
                    'art_no' => $new,
                    'price' => 690.00,
                    'updated_at' => now(),
                ]);
            }
            if (Schema::hasTable('stock_taking_items')) {
                DB::table('stock_taking_items')->where('art_no', $old)->update([
                    'art_no' => $new,
                    'rate' => 690.00,
                    'updated_at' => now(),
                ]);
            }
        }

        // 3. Sleeve SKU mismatches in open_stock_entry_logs
        if (Schema::hasTable('open_stock_entry_logs')) {
            DB::table('open_stock_entry_logs')
                ->where('sleeve_type', 'Half')
                ->where('sku', 'like', '%01')
                ->update([
                    'sku' => DB::raw("CONCAT(SUBSTRING(sku, 1, LENGTH(sku) - 2), '02')"),
                    'updated_at' => now(),
                ]);

            DB::table('open_stock_entry_logs')
                ->where('sleeve_type', 'Full')
                ->where('sku', 'like', '%02')
                ->update([
                    'sku' => DB::raw("CONCAT(SUBSTRING(sku, 1, LENGTH(sku) - 2), '01')"),
                    'updated_at' => now(),
                ]);
        }

        // 4. Missing barcode_masters
        if (Schema::hasTable('barcode_masters')) {
            DB::statement("
                INSERT IGNORE INTO barcode_masters (barcode_no, item_code, art_no, item_name, sleeve_type, size, quantity, brand_id, style_id, created_at, updated_at)
                VALUES 
                ('BCRICHMANWHITE4802', 'CW-WHT-HS', 'RICHMAN WHITE', 'CASINO WHITE WHITE H/S', 'H/S', '48', 10.00, 7, 7, NOW(), NOW()),
                ('BCZODIACLINEN4801', 'CW-WHT-FS', 'ZODIAC LINEN', 'CASINO WHITE WHITE F/S', 'F/S', '48', 10.00, 7, 7, NOW(), NOW())
            ");
        }

        // 5. ROYAL WHITE art_no and SKU normalization (remove spaces around '-' and strip extra '0' in barcode)
        if (Schema::hasTable('open_stock_entry_logs')) {
            DB::table('open_stock_entry_logs')
                ->where('art_no', 'like', 'ROYAL WHITE%')
                ->update([
                    'art_no' => DB::raw("REPLACE(REPLACE(art_no, ' - ', '-'), ' -', '-')"),
                    'sku' => DB::raw("REPLACE(sku, 'BCROYALWHITE0', 'BCROYALWHITE')"),
                    'price' => 460.00,
                    'mrp' => 690.00,
                    'updated_at' => now(),
                ]);
        }

        if (Schema::hasTable('stock_entry_items')) {
            DB::table('stock_entry_items')
                ->where('art_no', 'like', 'ROYAL WHITE%')
                ->update([
                    'art_no' => DB::raw("REPLACE(REPLACE(art_no, ' - ', '-'), ' -', '-')"),
                    'sku' => DB::raw("REPLACE(sku, 'BCROYALWHITE0', 'BCROYALWHITE')"),
                    'barcode' => DB::raw("REPLACE(barcode, 'BCROYALWHITE0', 'BCROYALWHITE')"),
                    'price' => 460.00,
                    'updated_at' => now(),
                ]);
        }

        if (Schema::hasTable('stock_taking_items')) {
            $redundantRoyal = DB::table('stock_taking_items as s1')
                ->join('stock_taking_items as s2', function ($j) {
                    $j->on('s1.session_id', '=', 's2.session_id')
                      ->on('s1.sku', '=', DB::raw("REPLACE(s2.sku, 'BCROYALWHITE', 'BCROYALWHITE0')"));
                })
                ->where('s1.art_no', 'like', 'ROYAL WHITE%')
                ->pluck('s1.id');
            if ($redundantRoyal->isNotEmpty()) {
                DB::table('stock_taking_items')->whereIn('id', $redundantRoyal)->delete();
            }

            DB::table('stock_taking_items')
                ->where('art_no', 'like', 'ROYAL WHITE%')
                ->update([
                    'art_no' => DB::raw("REPLACE(REPLACE(art_no, ' - ', '-'), ' -', '-')"),
                    'sku' => DB::raw("REPLACE(sku, 'BCROYALWHITE0', 'BCROYALWHITE')"),
                    'rate' => 460.00,
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
    }
};
