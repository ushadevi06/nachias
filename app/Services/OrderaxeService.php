<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Customer;
use App\Models\Item;
use App\Models\StockEntryItem;
use App\Models\ItemPrice;
use App\Models\SalesAgent;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class OrderaxeService
{
    protected $baseUrl;
    protected $clientId;
    protected $clientSecret;
    protected array $missingCustomers = [];

    public function __construct()
    {
        $this->baseUrl = config('services.orderaxe.base_url');
        $this->clientId = config('services.orderaxe.client_id');
        $this->clientSecret = config('services.orderaxe.client_secret');
    }

    public function getToken()
    {
        $response = Http::withOptions(['verify' => false])->timeout(300)->post($this->baseUrl . '/script/generateJwt', [
            'clientId' => $this->clientId,
            'clientSecret' => $this->clientSecret
        ]);

        if ($response->successful()) {
            return $response->json('token');
        }

        Log::error('Orderaxe Auth Failed', ['response' => $response->body()]);
        return null;
    }

    public function fetchOrders($timestamp = 0, $limit = 100)
    {
        $token = $this->getToken();
        if (!$token) return null;

        $authHeader = (stripos($token, 'Bearer ') === 0) ? $token : 'Bearer ' . $token;

        $response = Http::withOptions(['verify' => false])
            ->timeout(300)
            ->withHeaders([
                'Authorization' => $authHeader,
                'Accept' => 'application/json'
            ])
            ->get($this->baseUrl . '/tpc/v1/orders', [
                'timestamp' => $timestamp,
                'limit' => $limit
            ]);

        if ($response->successful()) {
            return $response->json('data');
        }

        Log::error('Orderaxe Fetch Orders Failed', ['response' => $response->body()]);
        return null;
    }

    public function syncOrders($limit = 1000, $rewindDays = null)
    {
        $limit = (!empty($limit) && (int)$limit > 0) ? (int)$limit : 1000;
        $bufferDays = $rewindDays ? (int)$rewindDays : 7;
        
        $latestOrder = \App\Models\SalesOrder::whereNotNull('orderaxe_id')->orderBy('id', 'desc')->first();
        if ($latestOrder && $latestOrder->created_at) {
            $currentTimestamp = (strtotime($latestOrder->created_at) - ($bufferDays * 24 * 60 * 60)) * 1000;
        } else {
            $currentTimestamp = 0;
        }

        $createdCount = 0;
        $updatedCount = 0;
        $skipCount = 0;
        $failCount = 0;
        $totalProcessed = 0;
        $this->missingCustomers = [];

        while ($totalProcessed < $limit) {
            $orders = $this->fetchOrders($currentTimestamp, 100);

            if (!$orders || empty($orders)) {
                break;
            }

            $maxTimestamp = $currentTimestamp;
            $batchTimestamps = [];
            foreach ($orders as $orderData) {
                $status = $this->processOrder($orderData);
                if ($status === 'created') {
                    $createdCount++;
                } elseif ($status === 'updated' || $status === 'synced') {
                    $updatedCount++;
                } elseif ($status === 'skipped') {
                    $skipCount++;
                } else {
                    $failCount++;
                }
                $totalProcessed++;

                $transMs = $orderData['transfer_to_erp_on'] ?? $orderData['submitted_on'] ?? $orderData['created_at'] ?? $orderData['order_date'] ?? 0;
                $batchTimestamps[] = $transMs;
                if ($transMs > $maxTimestamp) {
                    $maxTimestamp = $transMs;
                }

                if ($totalProcessed >= $limit) {
                    break;
                }
            }

            if ($maxTimestamp <= $currentTimestamp) {
                break;
            }

            // Smart advance: Orderaxe returns max 5 items per call.
            // If the batch ended with duplicate timestamps, advance only up to the timestamp before the duplicate cluster,
            // so sibling orders in the same bulk millisecond are never skipped.
            $lastTs = end($batchTimestamps);
            $uniqueTimestamps = array_values(array_unique($batchTimestamps));
            if (count($orders) >= 5 && count($uniqueTimestamps) > 1 && substr_count(implode(',', $batchTimestamps), (string)$lastTs) > 1) {
                $secondHighest = $uniqueTimestamps[count($uniqueTimestamps) - 2];
                $nextTimestamp = $secondHighest + 1;
            } else {
                $nextTimestamp = $maxTimestamp + 1;
            }

            if ($nextTimestamp <= $currentTimestamp) {
                break;
            }
            $currentTimestamp = $nextTimestamp;
        }

        $syncCount = $createdCount + $updatedCount;

        return [
            'synced' => $syncCount,
            'created' => $createdCount,
            'updated' => $updatedCount,
            'skipped' => $skipCount,
            'failed' => $failCount,
            'missing_customers' => array_values(array_unique($this->missingCustomers)),
        ];
    }

    protected function processOrder($orderData)
    {
        try {
            $orderAxeId = $orderData['_id'] ?? null;
            $orderNo = $orderData['order_no'] ?? null;

            if (!$orderNo) {
                Log::info('Orderaxe Sync: Skipped order with empty order_no.');
                return 'skipped';
            }

            if (in_array($orderNo, ['100008782', '100008821'])) {
                Log::info('Orderaxe Sync: Skipped ignored order_no.', ['order_no' => $orderNo]);
                return 'skipped';
            }

            $transferMs = $orderData['transfer_to_erp_on'] ?? $orderData['submitted_on'] ?? $orderData['updated_at'] ?? $orderData['order_date'] ?? $orderData['date'] ?? $orderData['created_at'] ?? 0;
            if ($transferMs > 0) {
                $dt = new \DateTime('@' . (int)($transferMs / 1000));
                $dt->setTimezone(new \DateTimeZone('Asia/Kolkata'));
                $transferDate = $dt->format('Y-m-d');
                if ($transferDate < '2026-07-02') {
                    return 'skipped';
                }
            }
            $soDate = date('Y-m-d');

            $orderaxeRefId = $orderData['retailer']['reference_id'] ?? null;
            $deliveryDate = null;
            if (!empty($orderData['delivery_date'])) {
                $delDt = new \DateTime('@' . (int)($orderData['delivery_date'] / 1000));
                $delDt->setTimezone(new \DateTimeZone('Asia/Kolkata'));
                $deliveryDate = $delDt->format('Y-m-d');
            }

            $createdMs = $orderData['order_date'] ?? $orderData['created_at'] ?? $orderData['submitted_on'] ?? 0;
            $requestDate = $soDate;
            if ($createdMs > 0) {
                $cDt = new \DateTime('@' . (int)($createdMs / 1000));
                $cDt->setTimezone(new \DateTimeZone('Asia/Kolkata'));
                $requestDate = $cDt->format('Y-m-d');
            }

            $existingOrder = SalesOrder::where('order_no', $orderNo)->first();
            
            if ($existingOrder) {
                return 'skipped';
            }

            $customerData = $orderData['retailer'] ?? [];
            $referenceId = trim($customerData['reference_id'] ?? '');
            $customerName = trim($customerData['alias']['name'] ?? ($customerData['org']['name'] ?? ''));
            $cityName = trim($customerData['alias']['address']['city'] ?? '');
            $customer = null;

            if (!empty($customerName)) {
                $fullNormalizedName = mb_strtolower(preg_replace('/\s*-\s*/', '-', preg_replace('/\s+/', ' ', $customerName)));
                $cleanedCustomerName = trim(preg_replace('/\s*\([^)]*\)\s*/', ' ', $customerName));
                $normalizedName = mb_strtolower(preg_replace('/\s*-\s*/', '-', preg_replace('/\s+/', ' ', $cleanedCustomerName)));

                // 1. Exact / normalized match with full name first (preserves "(New)" etc.)
                $customer = Customer::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($customerName)])->first();

                if (!$customer) {
                    $customer = Customer::whereRaw(
                        "REPLACE(REPLACE(LOWER(TRIM(name)), ' - ', '-'), '  ', ' ') = ?",
                        [$fullNormalizedName]
                    )->first();
                }

                // 2. Fallback match without parenthetical suffix
                if (!$customer && $cleanedCustomerName !== '') {
                    $customer = Customer::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($cleanedCustomerName)])->first();
                }

                if (!$customer && $normalizedName !== '') {
                    $customer = Customer::whereRaw(
                        "REPLACE(REPLACE(LOWER(TRIM(name)), ' - ', '-'), '  ', ' ') = ?",
                        [$normalizedName]
                    )->first();
                }

                if (!$customer && !empty($cityName)) {
                    $normalizedWithCity = mb_strtolower(preg_replace('/\s*-\s*/', '-', preg_replace('/\s+/', ' ', $cleanedCustomerName . '-' . $cityName)));
                    $customer = Customer::whereRaw(
                        "REPLACE(REPLACE(LOWER(TRIM(name)), ' - ', '-'), '  ', ' ') = ?",
                        [$normalizedWithCity]
                    )->first();
                }
            }

            if (!$customer) {
                $displayName = $customerName ?: 'Unknown Orderaxe Customer';
                $this->missingCustomers[] = "{$displayName} (Order #{$orderNo})";
                Log::warning('Orderaxe Sync: Customer not found. Skipping order.', [
                    'customer_name' => $displayName,
                    'reference_id' => $referenceId,
                    'city' => $cityName,
                    'order_no' => $orderNo
                ]);
                return 'skipped';
            }

            $agentId = null;
            if (!empty($orderData['distributor']['name'])) {
                $distributorName = trim($orderData['distributor']['name']);
                $salesAgent = SalesAgent::whereRaw('LOWER(name) = ?', [strtolower($distributorName)])->first();
                if ($salesAgent) {
                    $agentId = $salesAgent->id;
                }
            }

            $zoneId = null;
            if (!empty($orderData['distributor']['reference_id'])) {
                $refZone = trim($orderData['distributor']['reference_id']);
                if (preg_match('/Zone-(\d+)/i', $refZone, $matches)) {
                    $num = $matches[1];
                    if ($num == 1) {
                        $zoneModel = \App\Models\Zone::where('zone_name', 'like', '%Zone%I%')->orWhere('zone_name', 'like', '%Zone%1%')->first();
                    } else {
                        $zoneModel = \App\Models\Zone::where('zone_name', 'like', '%Zone%' . $num . '%')->first();
                    }
                    if ($zoneModel) {
                        $zoneId = $zoneModel->id;
                    }
                }
            }

            if (!$zoneId && $customer) {
                $zoneId = $customer->zone_id;
            }

            DB::beginTransaction();

            $salesOrder = SalesOrder::create([
                'so_no'        => SalesOrder::generateSoNo(),
                'order_no'     => $orderNo,
                'orderaxe_id'  => $orderAxeId,
                'orderaxe_ref_id' => $orderaxeRefId,
                'so_date'      => $soDate,
                'request_date' => $requestDate,
                'delivery_date'=> $deliveryDate,
                'customer_id'  => $customer->id,
                'agent_id'     => $agentId,
                'status'       => 'Pending',
                'submitted_by' => isset($orderData['updated_by']) && is_array($orderData['updated_by'])
                    ? ($orderData['updated_by'][0]['name'] ?? $orderData['updated_by']['name'] ?? null)
                    : null,
                'total_qty'    => $orderData['overall_quantity'] ?? 0,
                'total_amount' => $orderData['total_amount'] ?? 0,
                'order_type'   => 'Customer Order',
                'store_id'     => null,
                'season_id'    => null,
                'zone_id'      => $zoneId,
                'created_by'   => 1,
                'billing_address' => $this->formatAddress($customerData['alias']['address'] ?? []),
                'shipping_address' => $this->formatAddress($customerData['alias']['address'] ?? []),
                'internal_remarks' => $orderData['remarks'] ?? null, 
            ]);
            $products = $orderData['products'] ?? [];
            $totalQty = 0;
            $totalAmount = 0;
            $syncedItemsCount = 0;
            foreach ($products as $product) {
                $combinations = $product['combinations'] ?? []; 
                foreach ($combinations as $itemData) {
                    $barcode = $itemData['barcode'] ?? null;    
                    $qty = $itemData['quantity'] ?? 0;  
                    if ((float) $qty <= 0) {
                        Log::info('Orderaxe Sync: Skipped item with zero/negative quantity.', [
                            'order_no' => $orderNo,
                            'barcode' => $barcode,
                            'qty' => $qty,
                        ]);
                        continue;
                    }       
                    $rate = $itemData['price'] ?? $itemData['rate'] ?? $itemData['mrp'] ?? 0;             
                    $artNo = null;
                    $stockEntryItem = null;

                    $attributes = $itemData['attributes'] ?? []; 
                    $apiSize = null;
                    $apiColor = null;
                    $apiFit = null;

                    foreach ($attributes as $attr) {
                        $attrId = $attr['attr_id'] ?? null;
                        $attrName = strtolower($attr['name'] ?? $attr['key'] ?? '');
                        $attrVal = $attr['value'] ?? $attr['val'] ?? null;

                        if ($attrId === '672d9a34a4af6e35050547fd' || $attrName === 'size') {
                            $apiSize = $attrVal;
                        } elseif ($attrId === '672d9a34a4af6e35050547fe' || $attrName === 'color') {
                            $apiColor = $attrVal;
                        } elseif ($attrId === '672d9a34a4af6e35050547ff' || $attrName === 'fit' || $attrName === 'sleeve') {
                            $apiFit = $attrVal;
                        }
                    }

                    $finishedItemCode = null;
                    $colorId = null;
                    $uomId = 'PCS';
                    $sizeId = null;
                    $sleeveType = null;
                    $barcodeMaster = null;

                    $orderaxeItemName = $product['name'] ?? $product['title'] ?? $product['product_name'] ?? $itemData['name'] ?? $itemData['title'] ?? $itemData['variationDescription'] ?? null;

                    if ($barcode) {
                        $barcode = trim($barcode);

                        $sleeveDbValues = [];
                        if ($apiFit) {
                            $apiFitUpper = strtoupper(trim($apiFit));
                            if ($apiFitUpper === 'FS' || $apiFitUpper === 'F/S' || $apiFitUpper === 'FULL') {
                                $sleeveDbValues = ['Full', 'F/S', 'Fs', 'Full Sleeve', 'F/S Sleeve'];
                            } elseif ($apiFitUpper === 'HS' || $apiFitUpper === 'H/S' || $apiFitUpper === 'HALF') {
                                $sleeveDbValues = ['Half', 'H/S', 'Hs', 'Half Sleeve', 'H/S Sleeve'];
                            } else {
                                $sleeveDbValues = [$apiFit];
                            }
                        }

                        $stockEntryItemQuery = StockEntryItem::where(function ($q) use ($barcode) {
                                $q->where('sku', $barcode)
                                  ->orWhere('barcode', $barcode);
                            })
                            ->where('stock_type', 'finished_goods');

                        if (!empty($apiSize)) {
                            $stockEntryItemQuery->where('size', $apiSize);
                        }

                        if (!empty($sleeveDbValues)) {
                            $stockEntryItemQuery->whereIn('sleeve_type', $sleeveDbValues);
                        }

                        $stockEntryItem = $stockEntryItemQuery->orderByRaw('(qty_in - qty_out) > 0 DESC')->orderBy('id', 'desc')->first();
                        
                        if ($stockEntryItem) {
                            $artNo = $stockEntryItem->art_no;
                            $finishedItemCode = $stockEntryItem->finished_item_code;
                            $colorId = $stockEntryItem->color_id;
                            $uomId = $stockEntryItem->uom_id ?? 'PCS';
                            $sizeId = $stockEntryItem->size ?? $apiSize;
                            $sleeveType = $stockEntryItem->sleeve_type;
                        } else {
                            $artNo = $this->formatArtNoWithColor($orderaxeItemName, $apiColor);
                            
                            Log::warning('Orderaxe Sync: Exact StockEntryItem match failed (barcode + size + sleeve). Using Orderaxe name and generated Art No.', [
                                'barcode' => $barcode,
                                'size' => $apiSize,
                                'sleeve' => $apiFit,
                                'order_no' => $orderNo
                            ]);
                        }

                        if (!$sizeId) {
                            $sizeId = $apiSize;
                        }

                        if ($finishedItemCode && empty($itemData['price']) && empty($itemData['rate'])) {
                            $itemPrice = ItemPrice::where('finished_item_code', $finishedItemCode)->where('status', 'Active')->where('effective_from', '<=', date('Y-m-d'))->orderBy('effective_from', 'desc')->first();

                            if ($itemPrice) {
                                $rate = $itemPrice->selling_price;
                            }
                        }
                    } else {
                        $artNo = $this->formatArtNoWithColor($orderaxeItemName, $apiColor);
                        if (!$sizeId) {
                            $sizeId = $apiSize;
                        }
                    }

                    $amount = $qty * $rate;
                    $totalQty += $qty;
                    $totalAmount += $amount;
                    $syncedItemsCount++;

                    SalesOrderItem::create([
                        'sale_order_id' => $salesOrder->id,
                        'item_id' => null,
                        'brand_cat_id' => null,
                        'category_name' => $product['category']['name'] ?? null,
                        'categories_path_val' => $product['categories_path_val'] ?? null,
                        'qty' => $qty,
                        'rate' => $rate,
                        'mrp' => $itemData['mrp'] ?? 0,
                        'amount' => $amount,
                        'art_no' => $artNo,
                        'item_name' => $orderaxeItemName,
                        'stock_entry_item_id' => $stockEntryItem->id ?? null,
                        'sku' => $barcode,
                        'color_id' => $colorId,
                        'api_color' => $apiColor,
                        'uom_id' => 'PCS',
                        'size_id' => $sizeId,
                        'sleeve' => $apiFit ? [$apiFit] : ($sleeveType ? [$sleeveType] : null),
                    ]);
                }
            }
             if ($syncedItemsCount === 0) {
                DB::rollBack();
                Log::info('Orderaxe Sync: Skipped order because all items have zero/negative stock.', [
                    'order_no' => $orderNo,
                ]);
                return 'skipped';
            }
            $setting = \App\Models\Setting::first();
            $businessStateId = $setting ? $setting->state_id : null;
            $customerStateId = $customer->state_id;

            $otherState = 0;
            $cgstPercent = 0.00;
            $sgstPercent = 0.00;
            $igstPercent = 0.00;

            if ($businessStateId && $customerStateId) {
                if ($businessStateId != $customerStateId) {
                    $otherState = 1;
                    $igstPercent = floatval($setting->igst ?? 18.00);
                } else {
                    $otherState = 0;
                    $cgstPercent = floatval($setting->cgst ?? 9.00);
                    $sgstPercent = floatval($setting->sgst ?? 9.00);
                }
            } else {
                $otherState = 0;
                $cgstPercent = floatval($setting->cgst ?? 9.00);
                $sgstPercent = floatval($setting->sgst ?? 9.00);
            }

            $totalTaxPercent = $otherState ? $igstPercent : ($cgstPercent + $sgstPercent);
            $taxAmount = round($totalAmount * ($totalTaxPercent / 100), 2);
            $grandTotal = $totalAmount + $taxAmount;

            $agentCommValue = 0;
            if ($agentId) {
                $agent = \App\Models\SalesAgent::find($agentId);
                if ($agent) {
                    $agentCommValue = (float) ($agent->commission_value ?? 0);
                }
            }
            $commAmount = $totalQty * $agentCommValue;

            $salesOrder->update([
                'total_qty' => $totalQty,
                'sub_total_qty' => $totalAmount,
                'commission_percent' => $agentCommValue,
                'commission_amount' => $commAmount,
                'taxable_amount' => $totalAmount,
                'other_state' => $otherState,
                'cgst_percent' => $cgstPercent,
                'sgst_percent' => $sgstPercent,
                'igst_percent' => $igstPercent,
                'tax_amount' => $taxAmount,
                'total_amount' => $grandTotal,
            ]);

            if (function_exists('addLog')) {
                addLog('create', 'Sale Order', 'sales_orders', $salesOrder->id, null, $salesOrder->toArray(), "Sale Order #{$salesOrder->so_no} created from Orderaxe sync");
            }

            DB::commit();
            return 'created';

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Orderaxe Sync Error for Order ' . ($orderData['order_no'] ?? 'Unknown'), [
                'error' => $e->getMessage()
            ]);
            return 'failed';
        }
    }
    private function formatArtNoWithColor(?string $itemName, $apiColor): ?string
    {
        if (!$itemName) {
            return null;
        }

        $artNo = strtoupper(trim(str_ireplace('Aero Cut', '', $itemName)));
        $cleanColor = strtoupper(trim((string) ($apiColor ?? '')));

        if ($artNo !== '' && $cleanColor !== '' && ctype_digit($cleanColor) && !str_ends_with($artNo, '-' . $cleanColor)) {
            $artNo .= '-' . $cleanColor;
        }

        return $artNo !== '' ? $artNo : null;
    }

    private function formatAddress(array $address): string
    {
        $parts = array_filter([
            $address['address_line1'] ?? '',
            $address['address_line2'] ?? '',
            $address['city'] ?? '',
        ]);

        $cleanedParts = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if (!empty($part)) {
                $lines = preg_split('/\r\n|\r|\n/', $part);
                foreach ($lines as $line) {
                    $line = trim($line);
                    if (!empty($line)) {
                        $lastPart = end($cleanedParts);
                        if (!$lastPart || strtolower($lastPart) !== strtolower($line)) {
                            if (!in_array(strtolower($line), array_map('strtolower', $cleanedParts))) {
                                $cleanedParts[] = $line;
                            }
                        }
                    }
                }
            }
        }

        return implode(', ', $cleanedParts);
    }
}
