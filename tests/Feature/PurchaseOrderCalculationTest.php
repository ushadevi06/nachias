<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\PurchaseCommissionAgent;
use App\Models\PurchaseOrder;
use App\Models\RawMaterial;
use App\Models\StoreCategory;
use App\Models\StoreType;
use App\Models\Style;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PurchaseOrderCalculationTest extends TestCase
{
    use DatabaseTransactions;

    private function authenticateUser(): User
    {
        $user = User::first() ?? User::factory()->create();
        $this->actingAs($user);
        return $user;
    }

    private function baseDependencies(int $storeTypeId = 1): array
    {
        $supplier = Supplier::where('status', 'Active')->first()
            ?? Supplier::create(['name' => 'Unit Test Supplier', 'code' => 'SUP-UT', 'status' => 'Active']);

        $storeType = StoreType::find($storeTypeId)
            ?? StoreType::create(['id' => $storeTypeId, 'store_type_name' => $storeTypeId === 1 ? 'Fabric' : 'Accessories', 'status' => 'Active']);

        $storeCategory = StoreCategory::find($storeTypeId)
            ?? StoreCategory::first()
            ?? StoreCategory::create(['category_name' => 'Fabric', 'status' => 'Active']);

        $uom = Uom::first() ?? Uom::create(['uom_code' => 'MTR', 'uom_name' => 'Meter', 'status' => 'Active']);
        $brand = Brand::first() ?? Brand::create(['brand_name' => 'Test Brand', 'status' => 'Active']);
        $style = Style::first() ?? Style::create(['style_name' => 'Plain', 'status' => 'Active']);
        $rawMaterial = RawMaterial::first() ?? RawMaterial::create([
            'name' => 'Test Fabric',
            'code' => 'RM-UT-1',
            'store_category_id' => $storeCategory->id,
            'uom_id' => $uom->id,
            'status' => 'Active',
        ]);

        return compact('supplier', 'storeType', 'storeCategory', 'uom', 'brand', 'style', 'rawMaterial');
    }

    public function test_fabric_po_same_state_with_discount_commission_and_round_off_add(): void
    {
        $this->authenticateUser();
        $deps = $this->baseDependencies(1);
        $agent = PurchaseCommissionAgent::first()
            ?? PurchaseCommissionAgent::create(['name' => 'Test Agent', 'status' => 'Active']);

        // Qty: 100 * 125.50 = 12,550.00
        // Discount 10% = 1,255.00; Commission 2% = 251.00
        // Taxable = 12,550.00 - 1,255.00 - 251.00 = 11,044.00
        // CGST 2.5% = 276.10, SGST 2.5% = 276.10 => Tax = 552.20
        // Before round off = 11,596.20; Round off Add 0.80 => Total = 11,597.00
        $poNo = 'PO-UT-' . uniqid();
        $payload = [
            'po_number' => $poNo,
            'po_date' => now()->format('d-m-Y'),
            'reference_no' => 'REF-UT-001',
            'reference_date' => now()->format('d-m-Y'),
            'due_date' => now()->addDays(15)->format('d-m-Y'),
            'supplier_id' => $deps['supplier']->id,
            'store_type_id' => $deps['storeType']->id,
            'purchase_commission_agent_id' => $agent->id,
            'commission' => 2,
            'order_type' => 'Core Order',
            'status' => 'Approved',
            'other_state' => 'no',
            'total_qty' => 100,
            'sub_total' => 12550.00,
            'discount_percent' => 10,
            'discount_amount' => 1255.00,
            'taxable_amount' => 11044.00,
            'cgst_percent' => 2.5,
            'sgst_percent' => 2.5,
            'igst_percent' => 0,
            'tax_amount' => 552.20,
            'round_off_type' => 'Add',
            'round_off' => 0.80,
            'items' => [
                [
                    'store_category_id' => $deps['storeCategory']->id,
                    'raw_material_id' => $deps['rawMaterial']->id,
                    'uom_id' => $deps['uom']->id,
                    'brand_id' => $deps['brand']->id,
                    'style_id' => $deps['style']->id,
                    'quantity' => 100,
                    'rate' => 125.50,
                    'remarks' => 'Test item',
                ],
            ],
        ];

        $response = $this->post('/purchase_orders/add', $payload);
        $response->assertSessionHasNoErrors();

        $po = PurchaseOrder::where('po_number', $poNo)->firstOrFail();
        $this->assertEquals(12550.00, (float) $po->sub_total);
        $this->assertEquals(1255.00, (float) $po->discount_amount);
        $this->assertEquals(11044.00, (float) $po->taxable_amount);
        $this->assertEquals(552.20, (float) $po->tax_amount);
        $this->assertEquals(11597.00, (float) $po->total_amount);
        $this->assertEquals(1, $po->items()->count());
        $this->assertEquals(12550.00, (float) $po->items()->first()->amount);
    }

    public function test_fabric_po_inter_state_igst_with_round_off_less(): void
    {
        $this->authenticateUser();
        $deps = $this->baseDependencies(1);

        // Qty: 50 * 200 = 10,000.00; IGST 5% = 500.00; Round off Less 0.50 => 10,499.50
        $poNo = 'PO-UT-' . uniqid();
        $payload = [
            'po_number' => $poNo,
            'po_date' => now()->format('d-m-Y'),
            'reference_no' => 'REF-UT-002',
            'reference_date' => now()->format('d-m-Y'),
            'due_date' => now()->addDays(15)->format('d-m-Y'),
            'supplier_id' => $deps['supplier']->id,
            'store_type_id' => $deps['storeType']->id,
            'order_type' => 'Core Order',
            'status' => 'Approved',
            'other_state' => 'yes',
            'total_qty' => 50,
            'sub_total' => 10000.00,
            'discount_percent' => 0,
            'discount_amount' => 0,
            'taxable_amount' => 10000.00,
            'cgst_percent' => 0,
            'sgst_percent' => 0,
            'igst_percent' => 5,
            'tax_amount' => 500.00,
            'round_off_type' => 'Less',
            'round_off' => 0.50,
            'items' => [
                [
                    'store_category_id' => $deps['storeCategory']->id,
                    'raw_material_id' => $deps['rawMaterial']->id,
                    'uom_id' => $deps['uom']->id,
                    'brand_id' => $deps['brand']->id,
                    'style_id' => $deps['style']->id,
                    'quantity' => 50,
                    'rate' => 200,
                    'remarks' => 'Inter-state item',
                ],
            ],
        ];

        $response = $this->post('/purchase_orders/add', $payload);
        $response->assertSessionHasNoErrors();

        $po = PurchaseOrder::where('po_number', $poNo)->firstOrFail();
        $this->assertTrue((bool) $po->other_state);
        $this->assertEquals(10499.50, (float) $po->total_amount);
    }

    public function test_sgst_must_equal_cgst_validation(): void
    {
        $this->authenticateUser();
        $deps = $this->baseDependencies(1);

        $payload = [
            'po_number' => 'PO-UT-' . uniqid(),
            'po_date' => now()->format('d-m-Y'),
            'reference_no' => 'REF-UT-003',
            'reference_date' => now()->format('d-m-Y'),
            'due_date' => now()->addDays(15)->format('d-m-Y'),
            'supplier_id' => $deps['supplier']->id,
            'store_type_id' => $deps['storeType']->id,
            'order_type' => 'Core Order',
            'status' => 'Draft',
            'other_state' => 'no',
            'cgst_percent' => 9,
            'sgst_percent' => 6,
            'items' => [
                [
                    'store_category_id' => $deps['storeCategory']->id,
                    'raw_material_id' => $deps['rawMaterial']->id,
                    'uom_id' => $deps['uom']->id,
                    'brand_id' => $deps['brand']->id,
                    'style_id' => $deps['style']->id,
                    'quantity' => 10,
                    'rate' => 100,
                ],
            ],
        ];

        $response = $this->post('/purchase_orders/add', $payload);
        $response->assertSessionHasErrors(['sgst_percent']);
    }

    public function test_round_off_cannot_be_negative_or_exceed_99_99(): void
    {
        $this->authenticateUser();
        $deps = $this->baseDependencies(1);

        $payload = [
            'po_number' => 'PO-UT-' . uniqid(),
            'po_date' => now()->format('d-m-Y'),
            'reference_no' => 'REF-UT-004',
            'reference_date' => now()->format('d-m-Y'),
            'due_date' => now()->addDays(15)->format('d-m-Y'),
            'supplier_id' => $deps['supplier']->id,
            'store_type_id' => $deps['storeType']->id,
            'order_type' => 'Core Order',
            'status' => 'Draft',
            'round_off_type' => 'Add',
            'round_off' => 150,
            'items' => [
                [
                    'store_category_id' => $deps['storeCategory']->id,
                    'raw_material_id' => $deps['rawMaterial']->id,
                    'uom_id' => $deps['uom']->id,
                    'brand_id' => $deps['brand']->id,
                    'style_id' => $deps['style']->id,
                    'quantity' => 10,
                    'rate' => 100,
                ],
            ],
        ];

        $response = $this->post('/purchase_orders/add', $payload);
        $response->assertSessionHasErrors(['round_off']);
    }

    public function test_approved_po_requires_positive_grand_total(): void
    {
        $this->authenticateUser();
        $deps = $this->baseDependencies(1);

        $payload = [
            'po_number' => 'PO-UT-' . uniqid(),
            'po_date' => now()->format('d-m-Y'),
            'reference_no' => 'REF-UT-005',
            'reference_date' => now()->format('d-m-Y'),
            'due_date' => now()->addDays(15)->format('d-m-Y'),
            'supplier_id' => $deps['supplier']->id,
            'store_type_id' => $deps['storeType']->id,
            'order_type' => 'Core Order',
            'status' => 'Approved',
            'taxable_amount' => 0,
            'tax_amount' => 0,
            'round_off_type' => 'Add',
            'round_off' => 0,
            'items' => [
                [
                    'store_category_id' => $deps['storeCategory']->id,
                    'raw_material_id' => $deps['rawMaterial']->id,
                    'uom_id' => $deps['uom']->id,
                    'brand_id' => $deps['brand']->id,
                    'style_id' => $deps['style']->id,
                    'quantity' => 10,
                    'rate' => 0,
                ],
            ],
        ];

        $response = $this->post('/purchase_orders/add', $payload);
        $response->assertSessionHasErrors(['status']);
    }

    public function test_backend_recomputes_totals_even_if_tampered_in_request(): void
    {
        $this->authenticateUser();
        $deps = $this->baseDependencies(1);

        // True math: 20 * 150 = 3000; 10% disc = 300; taxable = 2700; 5% IGST = 135; total = 2835
        $poNo = 'PO-UT-' . uniqid();
        $payload = [
            'po_number' => $poNo,
            'po_date' => now()->format('d-m-Y'),
            'reference_no' => 'REF-UT-006',
            'reference_date' => now()->format('d-m-Y'),
            'due_date' => now()->addDays(15)->format('d-m-Y'),
            'supplier_id' => $deps['supplier']->id,
            'store_type_id' => $deps['storeType']->id,
            'order_type' => 'Core Order',
            'status' => 'Approved',
            'other_state' => 'yes',
            'total_qty' => 999,
            'sub_total' => 1,
            'discount_percent' => 10,
            'discount_amount' => 0,
            'taxable_amount' => 1,
            'igst_percent' => 5,
            'tax_amount' => 0,
            'round_off_type' => 'Add',
            'round_off' => 0,
            'items' => [
                [
                    'store_category_id' => $deps['storeCategory']->id,
                    'raw_material_id' => $deps['rawMaterial']->id,
                    'uom_id' => $deps['uom']->id,
                    'brand_id' => $deps['brand']->id,
                    'style_id' => $deps['style']->id,
                    'quantity' => 20,
                    'rate' => 150,
                ],
            ],
        ];

        $response = $this->post('/purchase_orders/add', $payload);
        $response->assertSessionHasNoErrors();

        $po = PurchaseOrder::where('po_number', $poNo)->firstOrFail();
        $this->assertEquals(20.00, (float) $po->total_qty);
        $this->assertEquals(3000.00, (float) $po->sub_total);
        $this->assertEquals(300.00, (float) $po->discount_amount);
        $this->assertEquals(2700.00, (float) $po->taxable_amount);
        $this->assertEquals(135.00, (float) $po->tax_amount);
        $this->assertEquals(2835.00, (float) $po->total_amount);
    }

    public function test_backend_rejects_negative_net_amount(): void
    {
        $this->authenticateUser();
        $deps = $this->baseDependencies(1);
        $agent = PurchaseCommissionAgent::first()
            ?? PurchaseCommissionAgent::create(['name' => 'Test Agent', 'status' => 'Active']);

        $payload = [
            'po_number' => 'PO-UT-' . uniqid(),
            'po_date' => now()->format('d-m-Y'),
            'reference_no' => 'REF-UT-007',
            'reference_date' => now()->format('d-m-Y'),
            'due_date' => now()->addDays(15)->format('d-m-Y'),
            'supplier_id' => $deps['supplier']->id,
            'store_type_id' => $deps['storeType']->id,
            'purchase_commission_agent_id' => $agent->id,
            'commission' => 50,
            'discount_percent' => 60,
            'order_type' => 'Core Order',
            'status' => 'Draft',
            'items' => [
                [
                    'store_category_id' => $deps['storeCategory']->id,
                    'raw_material_id' => $deps['rawMaterial']->id,
                    'uom_id' => $deps['uom']->id,
                    'brand_id' => $deps['brand']->id,
                    'style_id' => $deps['style']->id,
                    'quantity' => 10,
                    'rate' => 100,
                ],
            ],
        ];

        $response = $this->post('/purchase_orders/add', $payload);
        $response->assertSessionHasErrors(['discount_percent']);
    }
}
