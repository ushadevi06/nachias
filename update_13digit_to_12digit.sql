-- =====================================================================
-- ONLY UPDATE QUERIES: 13-Digit Rogue Barcodes to 12-Digit Clean Barcodes
-- Target Tables: stock_entry_items & stock_taking_items
-- No table creation, No barcode_aliases table required.
-- Generated: 2026-11-27 11:02:56
-- =====================================================================

START TRANSACTION;

-- ---------------------------------------------------------------------
-- METHOD 1: 3 FAST BULK UPDATES (Recommended - One click execution)
-- Cuts out the extra 7th-digit '0' from all 13-digit barcodes (e.g. BC60010113801 -> BC6001113801)
-- ---------------------------------------------------------------------

-- 1. Update stock_entry_items table (sku column)
UPDATE stock_entry_items 
SET sku = CONCAT(SUBSTRING(sku, 1, 6), SUBSTRING(sku, 8)) 
WHERE LENGTH(sku) = 13 AND sku REGEXP '^BC[0-9]{4}0[1-9][0-9][0-9]{4}$';

-- 2. Update stock_entry_items table (barcode column)
UPDATE stock_entry_items 
SET barcode = CONCAT(SUBSTRING(barcode, 1, 6), SUBSTRING(barcode, 8)) 
WHERE LENGTH(barcode) = 13 AND barcode REGEXP '^BC[0-9]{4}0[1-9][0-9][0-9]{4}$';

-- 3. Update stock_taking_items table (sku column)
UPDATE stock_taking_items 
SET sku = CONCAT(SUBSTRING(sku, 1, 6), SUBSTRING(sku, 8)) 
WHERE LENGTH(sku) = 13 AND sku REGEXP '^BC[0-9]{4}0[1-9][0-9][0-9]{4}$';

-- ---------------------------------------------------------------------
-- METHOD 2: INDIVIDUAL EXACT BARCODE UPDATES (61 Barcodes)
-- ---------------------------------------------------------------------

-- CG1077-10 Size 38 (Half)
UPDATE stock_entry_items SET sku = 'BC1077103802' WHERE sku = 'BC10770103802';
UPDATE stock_entry_items SET barcode = 'BC1077103802' WHERE barcode = 'BC10770103802';
UPDATE stock_taking_items SET sku = 'BC1077103802' WHERE sku = 'BC10770103802';

-- CDC6001-11 Size 36 (Full)
UPDATE stock_entry_items SET sku = 'BC6001113601' WHERE sku = 'BC60010113601';
UPDATE stock_entry_items SET barcode = 'BC6001113601' WHERE barcode = 'BC60010113601';
UPDATE stock_taking_items SET sku = 'BC6001113601' WHERE sku = 'BC60010113601';

-- CDC6001-11 Size 36 (Half)
UPDATE stock_entry_items SET sku = 'BC6001113602' WHERE sku = 'BC60010113602';
UPDATE stock_entry_items SET barcode = 'BC6001113602' WHERE barcode = 'BC60010113602';
UPDATE stock_taking_items SET sku = 'BC6001113602' WHERE sku = 'BC60010113602';

-- CDC6001-11 Size 38 (Full)
UPDATE stock_entry_items SET sku = 'BC6001113801' WHERE sku = 'BC60010113801';
UPDATE stock_entry_items SET barcode = 'BC6001113801' WHERE barcode = 'BC60010113801';
UPDATE stock_taking_items SET sku = 'BC6001113801' WHERE sku = 'BC60010113801';

-- CDC6001-11 Size 38 (Half)
UPDATE stock_entry_items SET sku = 'BC6001113802' WHERE sku = 'BC60010113802';
UPDATE stock_entry_items SET barcode = 'BC6001113802' WHERE barcode = 'BC60010113802';
UPDATE stock_taking_items SET sku = 'BC6001113802' WHERE sku = 'BC60010113802';

-- CDC6001-11 Size 40 (Full)
UPDATE stock_entry_items SET sku = 'BC6001114001' WHERE sku = 'BC60010114001';
UPDATE stock_entry_items SET barcode = 'BC6001114001' WHERE barcode = 'BC60010114001';
UPDATE stock_taking_items SET sku = 'BC6001114001' WHERE sku = 'BC60010114001';

-- CDC6001-11 Size 40 (Half)
UPDATE stock_entry_items SET sku = 'BC6001114002' WHERE sku = 'BC60010114002';
UPDATE stock_entry_items SET barcode = 'BC6001114002' WHERE barcode = 'BC60010114002';
UPDATE stock_taking_items SET sku = 'BC6001114002' WHERE sku = 'BC60010114002';

-- CDC6001-11 Size 42 (Full)
UPDATE stock_entry_items SET sku = 'BC6001114201' WHERE sku = 'BC60010114201';
UPDATE stock_entry_items SET barcode = 'BC6001114201' WHERE barcode = 'BC60010114201';
UPDATE stock_taking_items SET sku = 'BC6001114201' WHERE sku = 'BC60010114201';

-- CDC6001-11 Size 42 (Half)
UPDATE stock_entry_items SET sku = 'BC6001114202' WHERE sku = 'BC60010114202';
UPDATE stock_entry_items SET barcode = 'BC6001114202' WHERE barcode = 'BC60010114202';
UPDATE stock_taking_items SET sku = 'BC6001114202' WHERE sku = 'BC60010114202';

-- CDC6001-11 Size 44 (Full)
UPDATE stock_entry_items SET sku = 'BC6001114401' WHERE sku = 'BC60010114401';
UPDATE stock_entry_items SET barcode = 'BC6001114401' WHERE barcode = 'BC60010114401';
UPDATE stock_taking_items SET sku = 'BC6001114401' WHERE sku = 'BC60010114401';

-- CDC6001-11 Size 44 (Half)
UPDATE stock_entry_items SET sku = 'BC6001114402' WHERE sku = 'BC60010114402';
UPDATE stock_entry_items SET barcode = 'BC6001114402' WHERE barcode = 'BC60010114402';
UPDATE stock_taking_items SET sku = 'BC6001114402' WHERE sku = 'BC60010114402';

-- CDC6001-12 Size 36 (Full)
UPDATE stock_entry_items SET sku = 'BC6001123601' WHERE sku = 'BC60010123601';
UPDATE stock_entry_items SET barcode = 'BC6001123601' WHERE barcode = 'BC60010123601';
UPDATE stock_taking_items SET sku = 'BC6001123601' WHERE sku = 'BC60010123601';

-- CDC6001-12 Size 36 (Half)
UPDATE stock_entry_items SET sku = 'BC6001123602' WHERE sku = 'BC60010123602';
UPDATE stock_entry_items SET barcode = 'BC6001123602' WHERE barcode = 'BC60010123602';
UPDATE stock_taking_items SET sku = 'BC6001123602' WHERE sku = 'BC60010123602';

-- CDC6001-12 Size 38 (Full)
UPDATE stock_entry_items SET sku = 'BC6001123801' WHERE sku = 'BC60010123801';
UPDATE stock_entry_items SET barcode = 'BC6001123801' WHERE barcode = 'BC60010123801';
UPDATE stock_taking_items SET sku = 'BC6001123801' WHERE sku = 'BC60010123801';

-- CDC6001-12 Size 38 (Half)
UPDATE stock_entry_items SET sku = 'BC6001123802' WHERE sku = 'BC60010123802';
UPDATE stock_entry_items SET barcode = 'BC6001123802' WHERE barcode = 'BC60010123802';
UPDATE stock_taking_items SET sku = 'BC6001123802' WHERE sku = 'BC60010123802';

-- CDC6001-12 Size 40 (Full)
UPDATE stock_entry_items SET sku = 'BC6001124001' WHERE sku = 'BC60010124001';
UPDATE stock_entry_items SET barcode = 'BC6001124001' WHERE barcode = 'BC60010124001';
UPDATE stock_taking_items SET sku = 'BC6001124001' WHERE sku = 'BC60010124001';

-- CDC6001-12 Size 40 (Half)
UPDATE stock_entry_items SET sku = 'BC6001124002' WHERE sku = 'BC60010124002';
UPDATE stock_entry_items SET barcode = 'BC6001124002' WHERE barcode = 'BC60010124002';
UPDATE stock_taking_items SET sku = 'BC6001124002' WHERE sku = 'BC60010124002';

-- CDC6001-12 Size 42 (Full)
UPDATE stock_entry_items SET sku = 'BC6001124201' WHERE sku = 'BC60010124201';
UPDATE stock_entry_items SET barcode = 'BC6001124201' WHERE barcode = 'BC60010124201';
UPDATE stock_taking_items SET sku = 'BC6001124201' WHERE sku = 'BC60010124201';

-- CDC6001-12 Size 42 (Half)
UPDATE stock_entry_items SET sku = 'BC6001124202' WHERE sku = 'BC60010124202';
UPDATE stock_entry_items SET barcode = 'BC6001124202' WHERE barcode = 'BC60010124202';
UPDATE stock_taking_items SET sku = 'BC6001124202' WHERE sku = 'BC60010124202';

-- CDC6001-12 Size 44 (Full)
UPDATE stock_entry_items SET sku = 'BC6001124401' WHERE sku = 'BC60010124401';
UPDATE stock_entry_items SET barcode = 'BC6001124401' WHERE barcode = 'BC60010124401';
UPDATE stock_taking_items SET sku = 'BC6001124401' WHERE sku = 'BC60010124401';

-- CDC6001-12 Size 44 (Half)
UPDATE stock_entry_items SET sku = 'BC6001124402' WHERE sku = 'BC60010124402';
UPDATE stock_entry_items SET barcode = 'BC6001124402' WHERE barcode = 'BC60010124402';
UPDATE stock_taking_items SET sku = 'BC6001124402' WHERE sku = 'BC60010124402';

-- CDC6001-13 Size 36 (Full)
UPDATE stock_entry_items SET sku = 'BC6001133601' WHERE sku = 'BC60010133601';
UPDATE stock_entry_items SET barcode = 'BC6001133601' WHERE barcode = 'BC60010133601';
UPDATE stock_taking_items SET sku = 'BC6001133601' WHERE sku = 'BC60010133601';

-- CDC6001-13 Size 36 (Half)
UPDATE stock_entry_items SET sku = 'BC6001133602' WHERE sku = 'BC60010133602';
UPDATE stock_entry_items SET barcode = 'BC6001133602' WHERE barcode = 'BC60010133602';
UPDATE stock_taking_items SET sku = 'BC6001133602' WHERE sku = 'BC60010133602';

-- CDC6001-13 Size 38 (Full)
UPDATE stock_entry_items SET sku = 'BC6001133801' WHERE sku = 'BC60010133801';
UPDATE stock_entry_items SET barcode = 'BC6001133801' WHERE barcode = 'BC60010133801';
UPDATE stock_taking_items SET sku = 'BC6001133801' WHERE sku = 'BC60010133801';

-- CDC6001-13 Size 38 (Half)
UPDATE stock_entry_items SET sku = 'BC6001133802' WHERE sku = 'BC60010133802';
UPDATE stock_entry_items SET barcode = 'BC6001133802' WHERE barcode = 'BC60010133802';
UPDATE stock_taking_items SET sku = 'BC6001133802' WHERE sku = 'BC60010133802';

-- CDC6001-13 Size 40 (Full)
UPDATE stock_entry_items SET sku = 'BC6001134001' WHERE sku = 'BC60010134001';
UPDATE stock_entry_items SET barcode = 'BC6001134001' WHERE barcode = 'BC60010134001';
UPDATE stock_taking_items SET sku = 'BC6001134001' WHERE sku = 'BC60010134001';

-- CDC6001-13 Size 40 (Half)
UPDATE stock_entry_items SET sku = 'BC6001134002' WHERE sku = 'BC60010134002';
UPDATE stock_entry_items SET barcode = 'BC6001134002' WHERE barcode = 'BC60010134002';
UPDATE stock_taking_items SET sku = 'BC6001134002' WHERE sku = 'BC60010134002';

-- CDC6001-13 Size 42 (Full)
UPDATE stock_entry_items SET sku = 'BC6001134201' WHERE sku = 'BC60010134201';
UPDATE stock_entry_items SET barcode = 'BC6001134201' WHERE barcode = 'BC60010134201';
UPDATE stock_taking_items SET sku = 'BC6001134201' WHERE sku = 'BC60010134201';

-- CDC6001-13 Size 42 (Half)
UPDATE stock_entry_items SET sku = 'BC6001134202' WHERE sku = 'BC60010134202';
UPDATE stock_entry_items SET barcode = 'BC6001134202' WHERE barcode = 'BC60010134202';
UPDATE stock_taking_items SET sku = 'BC6001134202' WHERE sku = 'BC60010134202';

-- CDC6001-13 Size 44 (Full)
UPDATE stock_entry_items SET sku = 'BC6001134401' WHERE sku = 'BC60010134401';
UPDATE stock_entry_items SET barcode = 'BC6001134401' WHERE barcode = 'BC60010134401';
UPDATE stock_taking_items SET sku = 'BC6001134401' WHERE sku = 'BC60010134401';

-- CDC6001-13 Size 44 (Half)
UPDATE stock_entry_items SET sku = 'BC6001134402' WHERE sku = 'BC60010134402';
UPDATE stock_entry_items SET barcode = 'BC6001134402' WHERE barcode = 'BC60010134402';
UPDATE stock_taking_items SET sku = 'BC6001134402' WHERE sku = 'BC60010134402';

-- CDC6001-14 Size 36 (Full)
UPDATE stock_entry_items SET sku = 'BC6001143601' WHERE sku = 'BC60010143601';
UPDATE stock_entry_items SET barcode = 'BC6001143601' WHERE barcode = 'BC60010143601';
UPDATE stock_taking_items SET sku = 'BC6001143601' WHERE sku = 'BC60010143601';

-- CDC6001-14 Size 36 (Half)
UPDATE stock_entry_items SET sku = 'BC6001143602' WHERE sku = 'BC60010143602';
UPDATE stock_entry_items SET barcode = 'BC6001143602' WHERE barcode = 'BC60010143602';
UPDATE stock_taking_items SET sku = 'BC6001143602' WHERE sku = 'BC60010143602';

-- CDC6001-14 Size 38 (Full)
UPDATE stock_entry_items SET sku = 'BC6001143801' WHERE sku = 'BC60010143801';
UPDATE stock_entry_items SET barcode = 'BC6001143801' WHERE barcode = 'BC60010143801';
UPDATE stock_taking_items SET sku = 'BC6001143801' WHERE sku = 'BC60010143801';

-- CDC6001-14 Size 38 (Half)
UPDATE stock_entry_items SET sku = 'BC6001143802' WHERE sku = 'BC60010143802';
UPDATE stock_entry_items SET barcode = 'BC6001143802' WHERE barcode = 'BC60010143802';
UPDATE stock_taking_items SET sku = 'BC6001143802' WHERE sku = 'BC60010143802';

-- CDC6001-14 Size 40 (Full)
UPDATE stock_entry_items SET sku = 'BC6001144001' WHERE sku = 'BC60010144001';
UPDATE stock_entry_items SET barcode = 'BC6001144001' WHERE barcode = 'BC60010144001';
UPDATE stock_taking_items SET sku = 'BC6001144001' WHERE sku = 'BC60010144001';

-- CDC6001-14 Size 40 (Half)
UPDATE stock_entry_items SET sku = 'BC6001144002' WHERE sku = 'BC60010144002';
UPDATE stock_entry_items SET barcode = 'BC6001144002' WHERE barcode = 'BC60010144002';
UPDATE stock_taking_items SET sku = 'BC6001144002' WHERE sku = 'BC60010144002';

-- CDC6001-14 Size 42 (Full)
UPDATE stock_entry_items SET sku = 'BC6001144201' WHERE sku = 'BC60010144201';
UPDATE stock_entry_items SET barcode = 'BC6001144201' WHERE barcode = 'BC60010144201';
UPDATE stock_taking_items SET sku = 'BC6001144201' WHERE sku = 'BC60010144201';

-- CDC6001-14 Size 42 (Half)
UPDATE stock_entry_items SET sku = 'BC6001144202' WHERE sku = 'BC60010144202';
UPDATE stock_entry_items SET barcode = 'BC6001144202' WHERE barcode = 'BC60010144202';
UPDATE stock_taking_items SET sku = 'BC6001144202' WHERE sku = 'BC60010144202';

-- CDC6001-14 Size 44 (Full)
UPDATE stock_entry_items SET sku = 'BC6001144401' WHERE sku = 'BC60010144401';
UPDATE stock_entry_items SET barcode = 'BC6001144401' WHERE barcode = 'BC60010144401';
UPDATE stock_taking_items SET sku = 'BC6001144401' WHERE sku = 'BC60010144401';

-- CDC6001-14 Size 44 (Half)
UPDATE stock_entry_items SET sku = 'BC6001144402' WHERE sku = 'BC60010144402';
UPDATE stock_entry_items SET barcode = 'BC6001144402' WHERE barcode = 'BC60010144402';
UPDATE stock_taking_items SET sku = 'BC6001144402' WHERE sku = 'BC60010144402';

-- CDC6001-15 Size 36 (Full)
UPDATE stock_entry_items SET sku = 'BC6001153601' WHERE sku = 'BC60010153601';
UPDATE stock_entry_items SET barcode = 'BC6001153601' WHERE barcode = 'BC60010153601';
UPDATE stock_taking_items SET sku = 'BC6001153601' WHERE sku = 'BC60010153601';

-- CDC6001-15 Size 36 (Half)
UPDATE stock_entry_items SET sku = 'BC6001153602' WHERE sku = 'BC60010153602';
UPDATE stock_entry_items SET barcode = 'BC6001153602' WHERE barcode = 'BC60010153602';
UPDATE stock_taking_items SET sku = 'BC6001153602' WHERE sku = 'BC60010153602';

-- CDC6001-15 Size 38 (Full)
UPDATE stock_entry_items SET sku = 'BC6001153801' WHERE sku = 'BC60010153801';
UPDATE stock_entry_items SET barcode = 'BC6001153801' WHERE barcode = 'BC60010153801';
UPDATE stock_taking_items SET sku = 'BC6001153801' WHERE sku = 'BC60010153801';

-- CDC6001-15 Size 38 (Half)
UPDATE stock_entry_items SET sku = 'BC6001153802' WHERE sku = 'BC60010153802';
UPDATE stock_entry_items SET barcode = 'BC6001153802' WHERE barcode = 'BC60010153802';
UPDATE stock_taking_items SET sku = 'BC6001153802' WHERE sku = 'BC60010153802';

-- CDC6001-15 Size 40 (Full)
UPDATE stock_entry_items SET sku = 'BC6001154001' WHERE sku = 'BC60010154001';
UPDATE stock_entry_items SET barcode = 'BC6001154001' WHERE barcode = 'BC60010154001';
UPDATE stock_taking_items SET sku = 'BC6001154001' WHERE sku = 'BC60010154001';

-- CDC6001-15 Size 40 (Half)
UPDATE stock_entry_items SET sku = 'BC6001154002' WHERE sku = 'BC60010154002';
UPDATE stock_entry_items SET barcode = 'BC6001154002' WHERE barcode = 'BC60010154002';
UPDATE stock_taking_items SET sku = 'BC6001154002' WHERE sku = 'BC60010154002';

-- CDC6001-15 Size 42 (Full)
UPDATE stock_entry_items SET sku = 'BC6001154201' WHERE sku = 'BC60010154201';
UPDATE stock_entry_items SET barcode = 'BC6001154201' WHERE barcode = 'BC60010154201';
UPDATE stock_taking_items SET sku = 'BC6001154201' WHERE sku = 'BC60010154201';

-- CDC6001-15 Size 42 (Half)
UPDATE stock_entry_items SET sku = 'BC6001154202' WHERE sku = 'BC60010154202';
UPDATE stock_entry_items SET barcode = 'BC6001154202' WHERE barcode = 'BC60010154202';
UPDATE stock_taking_items SET sku = 'BC6001154202' WHERE sku = 'BC60010154202';

-- CDC6001-15 Size 44 (Full)
UPDATE stock_entry_items SET sku = 'BC6001154401' WHERE sku = 'BC60010154401';
UPDATE stock_entry_items SET barcode = 'BC6001154401' WHERE barcode = 'BC60010154401';
UPDATE stock_taking_items SET sku = 'BC6001154401' WHERE sku = 'BC60010154401';

-- CDC6001-15 Size 44 (Half)
UPDATE stock_entry_items SET sku = 'BC6001154402' WHERE sku = 'BC60010154402';
UPDATE stock_entry_items SET barcode = 'BC6001154402' WHERE barcode = 'BC60010154402';
UPDATE stock_taking_items SET sku = 'BC6001154402' WHERE sku = 'BC60010154402';

-- CDC6001-16 Size 36 (Full)
UPDATE stock_entry_items SET sku = 'BC6001163601' WHERE sku = 'BC60010163601';
UPDATE stock_entry_items SET barcode = 'BC6001163601' WHERE barcode = 'BC60010163601';
UPDATE stock_taking_items SET sku = 'BC6001163601' WHERE sku = 'BC60010163601';

-- CDC6001-16 Size 36 (Half)
UPDATE stock_entry_items SET sku = 'BC6001163602' WHERE sku = 'BC60010163602';
UPDATE stock_entry_items SET barcode = 'BC6001163602' WHERE barcode = 'BC60010163602';
UPDATE stock_taking_items SET sku = 'BC6001163602' WHERE sku = 'BC60010163602';

-- CDC6001-16 Size 38 (Full)
UPDATE stock_entry_items SET sku = 'BC6001163801' WHERE sku = 'BC60010163801';
UPDATE stock_entry_items SET barcode = 'BC6001163801' WHERE barcode = 'BC60010163801';
UPDATE stock_taking_items SET sku = 'BC6001163801' WHERE sku = 'BC60010163801';

-- CDC6001-16 Size 38 (Half)
UPDATE stock_entry_items SET sku = 'BC6001163802' WHERE sku = 'BC60010163802';
UPDATE stock_entry_items SET barcode = 'BC6001163802' WHERE barcode = 'BC60010163802';
UPDATE stock_taking_items SET sku = 'BC6001163802' WHERE sku = 'BC60010163802';

-- CDC6001-16 Size 40 (Full)
UPDATE stock_entry_items SET sku = 'BC6001164001' WHERE sku = 'BC60010164001';
UPDATE stock_entry_items SET barcode = 'BC6001164001' WHERE barcode = 'BC60010164001';
UPDATE stock_taking_items SET sku = 'BC6001164001' WHERE sku = 'BC60010164001';

-- CDC6001-16 Size 40 (Half)
UPDATE stock_entry_items SET sku = 'BC6001164002' WHERE sku = 'BC60010164002';
UPDATE stock_entry_items SET barcode = 'BC6001164002' WHERE barcode = 'BC60010164002';
UPDATE stock_taking_items SET sku = 'BC6001164002' WHERE sku = 'BC60010164002';

-- CDC6001-16 Size 42 (Full)
UPDATE stock_entry_items SET sku = 'BC6001164201' WHERE sku = 'BC60010164201';
UPDATE stock_entry_items SET barcode = 'BC6001164201' WHERE barcode = 'BC60010164201';
UPDATE stock_taking_items SET sku = 'BC6001164201' WHERE sku = 'BC60010164201';

-- CDC6001-16 Size 42 (Half)
UPDATE stock_entry_items SET sku = 'BC6001164202' WHERE sku = 'BC60010164202';
UPDATE stock_entry_items SET barcode = 'BC6001164202' WHERE barcode = 'BC60010164202';
UPDATE stock_taking_items SET sku = 'BC6001164202' WHERE sku = 'BC60010164202';

-- CDC6001-16 Size 44 (Full)
UPDATE stock_entry_items SET sku = 'BC6001164401' WHERE sku = 'BC60010164401';
UPDATE stock_entry_items SET barcode = 'BC6001164401' WHERE barcode = 'BC60010164401';
UPDATE stock_taking_items SET sku = 'BC6001164401' WHERE sku = 'BC60010164401';

-- CDC6001-16 Size 44 (Half)
UPDATE stock_entry_items SET sku = 'BC6001164402' WHERE sku = 'BC60010164402';
UPDATE stock_entry_items SET barcode = 'BC6001164402' WHERE barcode = 'BC60010164402';
UPDATE stock_taking_items SET sku = 'BC6001164402' WHERE sku = 'BC60010164402';

COMMIT;
