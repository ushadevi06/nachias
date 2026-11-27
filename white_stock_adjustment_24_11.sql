-- ==========================================================================
-- NACHIAS WHITE STOCK PHYSICAL INVENTORY AUDIT ADJUSTMENT (24-11-2026)
-- Total ADD: +46 pcs (5 items) | Total LESS: -127 pcs (26 items)
-- 100% Verified against merged cell visual table structure
-- Generated on: 2026-11-27 19:29:11
-- ==========================================================================

START TRANSACTION;

-- #1: REMI LINEN 050 | REMI LINEN 050 | Full | Size: 36 | +1 (Excess) (Barcode: BCREMILINEN0503601)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` + 1, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 73162;

-- #2: SNOWFALL 010 | SNOW FALL 010 | Full | Size: 44 | +15 (Excess) (Barcode: BCSNOWFALL0104401)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` + 15, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77868;

-- #3: SNOWFALL 010 | SNOW FALL 010 | Full | Size: 46 | +11 (Excess) (Barcode: BCSNOWFALL0104601)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` + 11, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 73310;

-- #4: SNOWFALL 010 | SNOW FALL 010 | Full | Size: 48 | +17 (Excess) (Barcode: BCSNOWFALL0104801)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` + 17, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 73222;

-- #5: SWISS COTTON | SWISS COTTON | Half | Size: 40 | +2 (Excess) (Barcode: BCSWISSCOTTON4002)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` + 2, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77874;

-- #6: REMI LINEN 050 | REMI LINEN 050 | Half | Size: 44 | -3 (Shortage) (Barcode: BCREMILINEN0504402)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 3, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77861;

-- #7: SNOWFALL 010 | SNOW FALL 010 | Full | Size: 36 | -2 (Shortage) (Barcode: BCSNOWFALL0103601)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 2, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77864;

-- #8: SNOWFALL 010 | SNOW FALL 010 | Full | Size: 38 | -4 (Shortage) (Barcode: BCSNOWFALL0103801)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 4, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77907;

-- #9: SNOWFALL 010 | SNOW FALL 010 | Full | Size: 40 | -3 (Shortage) (Barcode: BCSNOWFALL0104001)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 3, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77866;

-- #10: SNOWFALL 010 | SNOW FALL 010 | Full | Size: 42 | -9 (Shortage) (Barcode: BCSNOWFALL0104201)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 9, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77867;

-- #11: SNOWFALL 010 | SNOW FALL 010 | Half | Size: 36 | -4 (Shortage) (Barcode: BCSNOWFALL0103602)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 4, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77869;

-- #12: SNOWFALL 010 | SNOW FALL 010 | Half | Size: 38 | -5 (Shortage) (Barcode: BCSNOWFALL0103802)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 5, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77870;

-- #13: SUNLIGHT 010 | SUN LIGHT 010 | Full | Size: 44 | -2 (Shortage) (Barcode: BCSUNLIGHT0104401)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 2, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77872;

-- #14: LINEN WEAR | LINEN WEAR | Full | Size: 40 | -1 (Shortage) (Barcode: BCLINENWEAR4001)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 1, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77856;

-- #15: NAWABI COTTON | NAWABI COTTON | Full | Size: 36 | -2 (Shortage) (Barcode: BCNAWABICOTTON3601)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 2, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77857;

-- #16: ORGANIC LINEN | ORGANIC LINEN | Full | Size: 40 | -1 (Shortage) (Barcode: BCORGANICLINEN4001)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 1, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77858;

-- #17: ORGANIC LINEN | ORGANIC LINEN | Full | Size: 44 | -2 (Shortage) (Barcode: BCORGANICLINEN4401)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 2, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77859;

-- #18: ORGANIC LINEN | ORGANIC LINEN | Half | Size: 36 | -1 (Shortage) (Barcode: BCORGANICLINEN3602)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 1, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77860;

-- #19: RICHMAN WHITE | RICHMAN WHITE | Full | Size: 44 | -1 (Shortage) (Barcode: BCRICHMANWHITE4401)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 1, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77862;

-- #20: RICHMAN WHITE | RICHMAN WHITE | Half | Size: 36 | -1 (Shortage) (Barcode: BCRICHMANWHITE3602)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 1, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77863;

-- #21: W09038A | W09038 A | Full | Size: 46 | -4 (Shortage) (Barcode: BC09038A4601)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 4, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 73049;

-- #22: W09038A | W09038 A | Half | Size: 38 | -18 (Shortage) (Barcode: BCW090380A3802)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 18, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77875;

-- #23: W09038A | W09038 A | Half | Size: 40 | -20 (Shortage) (Barcode: BC09038A4002)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 20, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 73046;

-- #24: W09038A | W09038 A | Half | Size: 42 | -20 (Shortage) (Barcode: BCW090380A4202)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 20, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77876;

-- #25: W09038A | W09038 A | Half | Size: 44 | -2 (Shortage) (Barcode: BC09038A4402)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 2, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 73048;

-- #26: W09038A | W09038 A | Half | Size: 46 | -5 (Shortage) (Barcode: BCW090380A4602)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 5, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77877;

-- #27: W09042A | W09042 A | Full | Size: 38 | -1 (Shortage) (Barcode: BC09042A3801)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 1, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 73051;

-- #28: W09042A | W09042 A | Full | Size: 40 | -11 (Shortage) (Barcode: BCW09042A4001)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 11, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 73052;

-- #29: W09042A | W09042 A | Full | Size: 46 | -1 (Shortage) (Barcode: BC09042A4601)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 1, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 73053;

-- #30: W09042A | W09042 A | Half | Size: 46 | -2 (Shortage) (Barcode: BC09042A4602)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 2, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 73054;

-- #31: GERMAN | GERMAN COTTON | Full | Size: 44 | -2 (Shortage) (Barcode: BCGERMANCOTTON4401)
UPDATE `stock_entry_items` SET `qty_in` = `qty_in` - 2, `updated_at` = '2026-11-27 19:29:11' WHERE `id` = 77855;

COMMIT;
-- ==========================================================================
-- END OF WHITE STOCK ADJUSTMENT SCRIPT
-- ==========================================================================