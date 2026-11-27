-- ==============================================================================
-- LIVE DEPLOYMENT SCRIPT: BARCODE NORMALIZATION & ALIAS TABLE
-- Nachias ERP - Safe & Verified for Live Server Execution
-- ==============================================================================

-- STEP 1: CREATE ALIAS TABLE (If not already created)
CREATE TABLE IF NOT EXISTS `barcode_aliases` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `brand_id` int(10) unsigned NOT NULL,
  `old_barcode` varchar(100) NOT NULL,
  `new_barcode` varchar(100) NOT NULL,
  `art_no` varchar(100) DEFAULT NULL,
  `size` varchar(50) DEFAULT NULL,
  `sleeve_type` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_old_barcode` (`old_barcode`),
  KEY `idx_new_barcode` (`new_barcode`),
  KEY `idx_brand_id` (`brand_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

START TRANSACTION;

-- STEP 2: UPDATE THE EXACT 38 ROGUE ROWS IN stock_entry_items & stock_taking_items
-- CDC6001-11
UPDATE stock_entry_items SET sku = 'BC6001113602', barcode = 'BC6001113602' WHERE sku = 'BC60010113602' OR barcode = 'BC60010113602';
UPDATE stock_taking_items SET sku = 'BC6001113602' WHERE sku = 'BC60010113602';

UPDATE stock_entry_items SET sku = 'BC6001113802', barcode = 'BC6001113802' WHERE sku = 'BC60010113802' OR barcode = 'BC60010113802';
UPDATE stock_taking_items SET sku = 'BC6001113802' WHERE sku = 'BC60010113802';

UPDATE stock_entry_items SET sku = 'BC6001114001', barcode = 'BC6001114001' WHERE sku = 'BC60010114001' OR barcode = 'BC60010114001';
UPDATE stock_taking_items SET sku = 'BC6001114001' WHERE sku = 'BC60010114001';

UPDATE stock_entry_items SET sku = 'BC6001114002', barcode = 'BC6001114002' WHERE sku = 'BC60010114002' OR barcode = 'BC60010114002';
UPDATE stock_taking_items SET sku = 'BC6001114002' WHERE sku = 'BC60010114002';

UPDATE stock_entry_items SET sku = 'BC6001114201', barcode = 'BC6001114201' WHERE sku = 'BC60010114201' OR barcode = 'BC60010114201';
UPDATE stock_taking_items SET sku = 'BC6001114201' WHERE sku = 'BC60010114201';

UPDATE stock_entry_items SET sku = 'BC6001114202', barcode = 'BC6001114202' WHERE sku = 'BC60010114202' OR barcode = 'BC60010114202';
UPDATE stock_taking_items SET sku = 'BC6001114202' WHERE sku = 'BC60010114202';

UPDATE stock_entry_items SET sku = 'BC6001114402', barcode = 'BC6001114402' WHERE sku = 'BC60010114402' OR barcode = 'BC60010114402';
UPDATE stock_taking_items SET sku = 'BC6001114402' WHERE sku = 'BC60010114402';

-- CDC6001-12
UPDATE stock_entry_items SET sku = 'BC6001123802', barcode = 'BC6001123802' WHERE sku = 'BC60010123802' OR barcode = 'BC60010123802';
UPDATE stock_taking_items SET sku = 'BC6001123802' WHERE sku = 'BC60010123802';

UPDATE stock_entry_items SET sku = 'BC6001124002', barcode = 'BC6001124002' WHERE sku = 'BC60010124002' OR barcode = 'BC60010124002';
UPDATE stock_taking_items SET sku = 'BC6001124002' WHERE sku = 'BC60010124002';

UPDATE stock_entry_items SET sku = 'BC6001124402', barcode = 'BC6001124402' WHERE sku = 'BC60010124402' OR barcode = 'BC60010124402';
UPDATE stock_taking_items SET sku = 'BC6001124402' WHERE sku = 'BC60010124402';

-- CDC6001-13
UPDATE stock_entry_items SET sku = 'BC6001133602', barcode = 'BC6001133602' WHERE sku = 'BC60010133602' OR barcode = 'BC60010133602';
UPDATE stock_taking_items SET sku = 'BC6001133602' WHERE sku = 'BC60010133602';

UPDATE stock_entry_items SET sku = 'BC6001133801', barcode = 'BC6001133801' WHERE sku = 'BC60010133801' OR barcode = 'BC60010133801';
UPDATE stock_taking_items SET sku = 'BC6001133801' WHERE sku = 'BC60010133801';

UPDATE stock_entry_items SET sku = 'BC6001133802', barcode = 'BC6001133802' WHERE sku = 'BC60010133802' OR barcode = 'BC60010133802';
UPDATE stock_taking_items SET sku = 'BC6001133802' WHERE sku = 'BC60010133802';

UPDATE stock_entry_items SET sku = 'BC6001134201', barcode = 'BC6001134201' WHERE sku = 'BC60010134201' OR barcode = 'BC60010134201';
UPDATE stock_taking_items SET sku = 'BC6001134201' WHERE sku = 'BC60010134201';

UPDATE stock_entry_items SET sku = 'BC6001134202', barcode = 'BC6001134202' WHERE sku = 'BC60010134202' OR barcode = 'BC60010134202';
UPDATE stock_taking_items SET sku = 'BC6001134202' WHERE sku = 'BC60010134202';

UPDATE stock_entry_items SET sku = 'BC6001134402', barcode = 'BC6001134402' WHERE sku = 'BC60010134402' OR barcode = 'BC60010134402';
UPDATE stock_taking_items SET sku = 'BC6001134402' WHERE sku = 'BC60010134402';

-- CDC6001-14
UPDATE stock_entry_items SET sku = 'BC6001143602', barcode = 'BC6001143602' WHERE sku = 'BC60010143602' OR barcode = 'BC60010143602';
UPDATE stock_taking_items SET sku = 'BC6001143602' WHERE sku = 'BC60010143602';

UPDATE stock_entry_items SET sku = 'BC6001143801', barcode = 'BC6001143801' WHERE sku = 'BC60010143801' OR barcode = 'BC60010143801';
UPDATE stock_taking_items SET sku = 'BC6001143801' WHERE sku = 'BC60010143801';

UPDATE stock_entry_items SET sku = 'BC6001144002', barcode = 'BC6001144002' WHERE sku = 'BC60010144002' OR barcode = 'BC60010144002';
UPDATE stock_taking_items SET sku = 'BC6001144002' WHERE sku = 'BC60010144002';

UPDATE stock_entry_items SET sku = 'BC6001144202', barcode = 'BC6001144202' WHERE sku = 'BC60010144202' OR barcode = 'BC60010144202';
UPDATE stock_taking_items SET sku = 'BC6001144202' WHERE sku = 'BC60010144202';

UPDATE stock_entry_items SET sku = 'BC6001144402', barcode = 'BC6001144402' WHERE sku = 'BC60010144402' OR barcode = 'BC60010144402';
UPDATE stock_taking_items SET sku = 'BC6001144402' WHERE sku = 'BC60010144402';

-- CDC6001-15
UPDATE stock_entry_items SET sku = 'BC6001153602', barcode = 'BC6001153602' WHERE sku = 'BC60010153602' OR barcode = 'BC60010153602';
UPDATE stock_taking_items SET sku = 'BC6001153602' WHERE sku = 'BC60010153602';

UPDATE stock_entry_items SET sku = 'BC6001153801', barcode = 'BC6001153801' WHERE sku = 'BC60010153801' OR barcode = 'BC60010153801';
UPDATE stock_taking_items SET sku = 'BC6001153801' WHERE sku = 'BC60010153801';

UPDATE stock_entry_items SET sku = 'BC6001153802', barcode = 'BC6001153802' WHERE sku = 'BC60010153802' OR barcode = 'BC60010153802';
UPDATE stock_taking_items SET sku = 'BC6001153802' WHERE sku = 'BC60010153802';

UPDATE stock_entry_items SET sku = 'BC6001154401', barcode = 'BC6001154401' WHERE sku = 'BC60010154401' OR barcode = 'BC60010154401';
UPDATE stock_taking_items SET sku = 'BC6001154401' WHERE sku = 'BC60010154401';

UPDATE stock_entry_items SET sku = 'BC6001154402', barcode = 'BC6001154402' WHERE sku = 'BC60010154402' OR barcode = 'BC60010154402';
UPDATE stock_taking_items SET sku = 'BC6001154402' WHERE sku = 'BC60010154402';

-- CDC6001-16
UPDATE stock_entry_items SET sku = 'BC6001163602', barcode = 'BC6001163602' WHERE sku = 'BC60010163602' OR barcode = 'BC60010163602';
UPDATE stock_taking_items SET sku = 'BC6001163602' WHERE sku = 'BC60010163602';

UPDATE stock_entry_items SET sku = 'BC6001163802', barcode = 'BC6001163802' WHERE sku = 'BC60010163802' OR barcode = 'BC60010163802';
UPDATE stock_taking_items SET sku = 'BC6001163802' WHERE sku = 'BC60010163802';

UPDATE stock_entry_items SET sku = 'BC6001164001', barcode = 'BC6001164001' WHERE sku = 'BC60010164001' OR barcode = 'BC60010164001';
UPDATE stock_taking_items SET sku = 'BC6001164001' WHERE sku = 'BC60010164001';

UPDATE stock_entry_items SET sku = 'BC6001164002', barcode = 'BC6001164002' WHERE sku = 'BC60010164002' OR barcode = 'BC60010164002';
UPDATE stock_taking_items SET sku = 'BC6001164002' WHERE sku = 'BC60010164002';

UPDATE stock_entry_items SET sku = 'BC6001164201', barcode = 'BC6001164201' WHERE sku = 'BC60010164201' OR barcode = 'BC60010164201';
UPDATE stock_taking_items SET sku = 'BC6001164201' WHERE sku = 'BC60010164201';

UPDATE stock_entry_items SET sku = 'BC6001164202', barcode = 'BC6001164202' WHERE sku = 'BC60010164202' OR barcode = 'BC60010164202';
UPDATE stock_taking_items SET sku = 'BC6001164202' WHERE sku = 'BC60010164202';

UPDATE stock_entry_items SET sku = 'BC6001164401', barcode = 'BC6001164401' WHERE sku = 'BC60010164401' OR barcode = 'BC60010164401';
UPDATE stock_taking_items SET sku = 'BC6001164401' WHERE sku = 'BC60010164401';

UPDATE stock_entry_items SET sku = 'BC6001164402', barcode = 'BC6001164402' WHERE sku = 'BC60010164402' OR barcode = 'BC60010164402';
UPDATE stock_taking_items SET sku = 'BC6001164402' WHERE sku = 'BC60010164402';

-- CDW40113-12
UPDATE stock_entry_items SET sku = 'BC40113123602', barcode = 'BC40113123602' WHERE sku = 'BC401130123602' OR barcode = 'BC401130123602';
UPDATE stock_taking_items SET sku = 'BC40113123602' WHERE sku = 'BC401130123602';

-- CDW50608-14
UPDATE stock_entry_items SET sku = 'BC50608144401', barcode = 'BC50608144401' WHERE sku = 'BC506080144401' OR barcode = 'BC506080144401';
UPDATE stock_taking_items SET sku = 'BC50608144401' WHERE sku = 'BC506080144401';

-- CF30828-14
UPDATE stock_entry_items SET sku = 'BC30828143801', barcode = 'BC30828143801' WHERE sku = 'BC308280143801' OR barcode = 'BC308280143801';
UPDATE stock_taking_items SET sku = 'BC30828143801' WHERE sku = 'BC308280143801';

-- CG1077-10
UPDATE stock_entry_items SET sku = 'BC1077103802', barcode = 'BC1077103802' WHERE sku = 'BC10770103802' OR barcode = 'BC10770103802';
UPDATE stock_taking_items SET sku = 'BC1077103802' WHERE sku = 'BC10770103802';

-- STEP 3: INSERT ALIAS MAPPINGS (So old printed stickers still scan without error)
INSERT INTO `barcode_aliases` (`brand_id`, `old_barcode`, `new_barcode`, `art_no`, `size`, `sleeve_type`, `created_at`, `updated_at`) VALUES
(24, 'BC60010113602', 'BC6001113602', 'CDC6001-11', '36', 'Half', NOW(), NOW()),
(24, 'BC60010113802', 'BC6001113802', 'CDC6001-11', '38', 'Half', NOW(), NOW()),
(24, 'BC60010114001', 'BC6001114001', 'CDC6001-11', '40', 'Full', NOW(), NOW()),
(24, 'BC60010114002', 'BC6001114002', 'CDC6001-11', '40', 'Half', NOW(), NOW()),
(24, 'BC60010114201', 'BC6001114201', 'CDC6001-11', '42', 'Full', NOW(), NOW()),
(24, 'BC60010114202', 'BC6001114202', 'CDC6001-11', '42', 'Half', NOW(), NOW()),
(24, 'BC60010114402', 'BC6001114402', 'CDC6001-11', '44', 'Half', NOW(), NOW()),
(24, 'BC60010123802', 'BC6001123802', 'CDC6001-12', '38', 'Half', NOW(), NOW()),
(24, 'BC60010124002', 'BC6001124002', 'CDC6001-12', '40', 'Half', NOW(), NOW()),
(24, 'BC60010124402', 'BC6001124402', 'CDC6001-12', '44', 'Half', NOW(), NOW()),
(24, 'BC60010133602', 'BC6001133602', 'CDC6001-13', '36', 'Half', NOW(), NOW()),
(24, 'BC60010133801', 'BC6001133801', 'CDC6001-13', '38', 'Full', NOW(), NOW()),
(24, 'BC60010133802', 'BC6001133802', 'CDC6001-13', '38', 'Half', NOW(), NOW()),
(24, 'BC60010134201', 'BC6001134201', 'CDC6001-13', '42', 'Full', NOW(), NOW()),
(24, 'BC60010134202', 'BC6001134202', 'CDC6001-13', '42', 'Half', NOW(), NOW()),
(24, 'BC60010134402', 'BC6001134402', 'CDC6001-13', '44', 'Half', NOW(), NOW()),
(24, 'BC60010143602', 'BC6001143602', 'CDC6001-14', '36', 'Half', NOW(), NOW()),
(24, 'BC60010143801', 'BC6001143801', 'CDC6001-14', '38', 'Full', NOW(), NOW()),
(24, 'BC60010144002', 'BC6001144002', 'CDC6001-14', '40', 'Half', NOW(), NOW()),
(24, 'BC60010144202', 'BC6001144202', 'CDC6001-14', '42', 'Half', NOW(), NOW()),
(24, 'BC60010144402', 'BC6001144402', 'CDC6001-14', '44', 'Half', NOW(), NOW()),
(24, 'BC60010153602', 'BC6001153602', 'CDC6001-15', '36', 'Half', NOW(), NOW()),
(24, 'BC60010153801', 'BC6001153801', 'CDC6001-15', '38', 'Full', NOW(), NOW()),
(24, 'BC60010153802', 'BC6001153802', 'CDC6001-15', '38', 'Half', NOW(), NOW()),
(24, 'BC60010154401', 'BC6001154401', 'CDC6001-15', '44', 'Full', NOW(), NOW()),
(24, 'BC60010154402', 'BC6001154402', 'CDC6001-15', '44', 'Half', NOW(), NOW()),
(24, 'BC60010163602', 'BC6001163602', 'CDC6001-16', '36', 'Half', NOW(), NOW()),
(24, 'BC60010163802', 'BC6001163802', 'CDC6001-16', '38', 'Half', NOW(), NOW()),
(24, 'BC60010164001', 'BC6001164001', 'CDC6001-16', '40', 'Full', NOW(), NOW()),
(24, 'BC60010164002', 'BC6001164002', 'CDC6001-16', '40', 'Half', NOW(), NOW()),
(24, 'BC60010164201', 'BC6001164201', 'CDC6001-16', '42', 'Full', NOW(), NOW()),
(24, 'BC60010164202', 'BC6001164202', 'CDC6001-16', '42', 'Half', NOW(), NOW()),
(24, 'BC60010164401', 'BC6001164401', 'CDC6001-16', '44', 'Full', NOW(), NOW()),
(24, 'BC60010164402', 'BC6001164402', 'CDC6001-16', '44', 'Half', NOW(), NOW()),
(9,  'BC401130123602', 'BC40113123602', 'CDW40113-12', '36', 'Half', NOW(), NOW()),
(9,  'BC506080144401', 'BC50608144401', 'CDW50608-14', '44', 'Full', NOW(), NOW()),
(17, 'BC308280143801', 'BC30828143801', 'CF30828-14', '38', 'Full', NOW(), NOW()),
(23, 'BC10770103802', 'BC1077103802', 'CG1077-10', '38', 'Half', NOW(), NOW())
ON DUPLICATE KEY UPDATE new_barcode = VALUES(new_barcode), updated_at = NOW();

COMMIT;

-- STEP 4: SCAN SPEED OPTIMIZATION INDEXES (Crucial for < 100ms scan speed on large DB)
CREATE INDEX IF NOT EXISTS `idx_sei_brand_sku` ON `stock_entry_items` (`brand_id`, `sku`);
CREATE INDEX IF NOT EXISTS `idx_sei_brand_barcode` ON `stock_entry_items` (`brand_id`, `barcode`);
