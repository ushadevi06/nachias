<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\CoreMaterialPlannerSettingController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\CountryController;
use App\Http\Controllers\StateController;
use App\Http\Controllers\CityController;
use App\Http\Controllers\PlaceController;
use App\Http\Controllers\UomController;
use App\Http\Controllers\PartyController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\TaxProCredentialController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\PurchaseInvoiceController;
use App\Http\Controllers\DebitNoteController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\ServiceProviderController;
use App\Http\Controllers\RetailerController;
use App\Http\Controllers\SalesAgentController;
use App\Http\Controllers\ShippingMethodController;
use App\Http\Controllers\TransportModeController;
use App\Http\Controllers\DriverController;
use App\Http\Controllers\StoreCategoryController;
use App\Http\Controllers\RawMaterialController;
use App\Http\Controllers\StandardConsumptionController;
use App\Http\Controllers\BrandCategoryController;

use App\Http\Controllers\ItemController;
use App\Http\Controllers\GrnEntryController;
use App\Http\Controllers\StockEntryController;
use App\Http\Controllers\FgStockTakingController;
use App\Http\Controllers\StockConsumableReturnController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\SalesInvoiceController;
use App\Http\Controllers\TransportBookingController;
use App\Http\Controllers\OldSalesInvoiceController;
use App\Http\Controllers\CreditNoteController;
use App\Http\Controllers\JobCardEntryController;
use App\Http\Controllers\ProductionController;
use App\Http\Controllers\SwatchController;
use App\Http\Controllers\SwatchSeasonController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\TaskManagementController;
use App\Http\Controllers\DocumentRepositoryController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\EmployeeAttendanceController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\LeaveTypeController;
use App\Http\Controllers\OvertimeController;
use App\Http\Controllers\SalaryController;
use App\Http\Controllers\PayslipController;
use App\Http\Controllers\PayrollReportController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ChargeController;
use App\Http\Controllers\FabricTypeController;
use App\Http\Controllers\PurchaseCommissionAgentController;
use App\Http\Controllers\SizeRatioController;
use App\Http\Controllers\StoreLocationController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\ZoneController;
use App\Http\Controllers\SalesMarketingReportController;
use App\Http\Controllers\WarehouseReportController;
use App\Http\Controllers\ProductionReportController;
use App\Http\Controllers\OperationStageController;
use App\Http\Controllers\TaxTypeController;
use App\Http\Controllers\TaxController;
use App\Http\Controllers\PurchaseReportController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\AjaxController;
use App\Http\Controllers\FitController;
use App\Http\Controllers\PattiTypeController;
use App\Http\Controllers\CollarTypeController;
use App\Http\Controllers\CuffTypeController;
use App\Http\Controllers\FgMinStockController;
use App\Http\Controllers\PocketTypeController;
use App\Http\Controllers\BottomCutController;
use App\Http\Controllers\ColorController;
use App\Http\Controllers\StyleController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\ProductionServiceController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\ResourceController;
use App\Http\Controllers\ProductionReceiptController;
use App\Http\Controllers\ProcessGroupController;
use App\Http\Controllers\SeasonController;
use App\Http\Controllers\TicketManagementController;
use App\Http\Controllers\FabricSizeController;
use App\Http\Controllers\ItemPriceController;
use App\Http\Controllers\ChatbotController;


Route::get('/', function () {
    return view('login');
});

Route::match(['get', 'post'], 'login', [AuthController::class, 'authentication'])->name('login');
Route::get('auto-backup-drive', [App\Http\Controllers\BackupController::class, 'autoBackupToDrive']);

/* Public Customer Document Verification (Accessible via QR Code scan on mobile) - Streams Merged PDF */
Route::get('doc/view/{encryptedId}', [SalesInvoiceController::class, 'publicDeliveryDocView'])->name('sales_invoices.public_doc_view')->where('encryptedId', '.*');

Route::get('doc/pdf/merged/{encryptedId}', [SalesInvoiceController::class, 'publicDeliveryDocView'])->name('sales_invoices.public_merged_pdf')->where('encryptedId', '.*');

Route::get('doc/pdf/invoice/{id}', [SalesInvoiceController::class, 'publicInvoicePdf'])->name('sales_invoices.public_invoice_pdf')->where('id', '.*');

Route::get('doc/pdf/delivery-order/{id}', [SalesInvoiceController::class, 'publicDeliveryOrderPdf'])->name('sales_invoices.public_do_pdf')->where('id', '.*');

/* View / Stream Monthly Payroll Summary Report PDF directly in browser */
Route::get('view-payroll-report-pdf', [HomeController::class, 'viewPayrollSummaryPdf'])->name('payroll.view_report_pdf');
Route::get('payroll-summary-pdf', [HomeController::class, 'viewPayrollSummaryPdf']);

Route::middleware(['auth.admin', 'auth.session', 'role.active', 'employee.active'])->group(function () {
    Route::match(['get', 'post'], '/dashboard', [HomeController::class, 'index']);
    Route::get('/dashboard/service-wip', [HomeController::class, 'getServiceWipDetails']);
    Route::get('/dashboard/fabric-utilisation', [HomeController::class, 'getFabricUtilisationAjax']);
    Route::get('/dashboard/fabric-utilisation-job-cards', [HomeController::class, 'getFabricUtilisationJobCardsAjax']);
    Route::get('/dashboard/core-material-planner', [HomeController::class, 'getCoreMaterialPlannerAjax']);
    Route::get('/dashboard/core-planner', [HomeController::class, 'getCoreMaterialPlannerAjax']);
    Route::get('/dashboard/supplier-performance', [HomeController::class, 'getSupplierPerformanceAjax']);
    Route::get('/dashboard/supplier-orders-drilldown', [HomeController::class, 'getSupplierOrdersDrilldown']);
    Route::get('/dashboard/supplier-debit-notes-drilldown', [HomeController::class, 'getSupplierDebitNotesDrilldown']);
    Route::get('/dashboard/creditors-aging', [HomeController::class, 'getCreditorsAgingAjax']);
    Route::get('/dashboard/fabric-drilldown', [HomeController::class, 'fabricInventoryDrilldown']);
    Route::get('/dashboard/accessories-drilldown', [HomeController::class, 'accessoriesInventoryDrilldown']);
    Route::get('/dashboard/cutting-job-cards', [HomeController::class, 'getCuttingJobCardsAjax']);
    Route::get('/dashboard/production-cost', [HomeController::class, 'getProductionCostAjax']);
    Route::get('/dashboard/payroll-unit-summary', [HomeController::class, 'getPayrollUnitSummaryAjax']);
    Route::get('/dashboard/payroll-summary-pdf', [HomeController::class, 'downloadPayrollSummaryPdf'])->name('dashboard.payroll-summary-pdf');
    Route::get('/dashboard/export-sales-mis-pdf', [HomeController::class, 'exportDailySalesMisPdf'])->name('dashboard.export-sales-mis-pdf');
    Route::get('/core-material-settings', [CoreMaterialPlannerSettingController::class, 'index']);
    Route::match(['get', 'post'], '/core-material-settings/add/{id?}', [CoreMaterialPlannerSettingController::class, 'add']);
    Route::get('/core-material-settings/delete/{id}', [CoreMaterialPlannerSettingController::class, 'delete']);
    Route::post('/core-material-settings/status/{id}', [CoreMaterialPlannerSettingController::class, 'updateStatus']);
    Route::get('/core-material-settings/get-art-brand/{art_no}', [CoreMaterialPlannerSettingController::class, 'getArtNoDetails']);
    Route::match(['get', 'post'], 'profile', [AuthController::class, 'profile']);
    Route::match(['get', 'post'], 'logout', [AuthController::class, 'logout']);


    /* Chatbot */
    Route::get('/chatbot', [ChatbotController::class, 'index'])->name('chatbot.index');
    Route::post('/chatbot/message', [ChatbotController::class, 'sendMessage'])->name('chatbot.message');
    Route::post('/chatbot/transcribe', [ChatbotController::class, 'transcribeAudio'])->name('chatbot.transcribe');
    Route::get('/chatbot/sessions', [ChatbotController::class, 'getSessions'])->name('chatbot.sessions');
    Route::post('/chatbot/sessions/save', [ChatbotController::class, 'saveSession'])->name('chatbot.sessions.save');
    Route::post('/chatbot/sessions/delete', [ChatbotController::class, 'deleteSession'])->name('chatbot.sessions.delete');
    Route::post('/chatbot/sessions/rename', [ChatbotController::class, 'renameSession'])->name('chatbot.sessions.rename');
    Route::post('/chatbot/sessions/clear-all', [ChatbotController::class, 'clearAllSessions'])->name('chatbot.sessions.clear_all');

    /* Roles */
    Route::get('/roles', [RoleController::class, 'index']);
    Route::match(['GET', 'POST'], '/roles/add/{id?}', [RoleController::class, 'add']);
    Route::post('roles/status/{id}', [RoleController::class, 'updateStatus']);
    Route::get('/roles/delete/{id}', [RoleController::class, 'destroy']);

    /* Ajax */
    Route::get('get-cities/{state_id}', [AjaxController::class, 'fetchCities']);
    Route::get('get-zones/{state_id}', [AjaxController::class, 'fetchZones']);
    Route::get('get-zones-by-city/{city_id}', [AjaxController::class, 'fetchZonesByCity']);
    Route::get('/get-places/{city_id}', [AjaxController::class, 'fetchPlaces']);
    Route::get('/raw-materials-by-category/{categoryId}', [AjaxController::class, 'getRawMaterialsByCategory']);
    Route::get('/get_charges', [AjaxController::class, 'getCharges']);
    Route::get('get-materials-by-category/{category_id}', [AjaxController::class, 'getMaterialsByCategory']);
    Route::get('get-brands-by-category/{category_id}', [AjaxController::class, 'getBrandsByCategory']);
    Route::get('ajax/search_raw_materials', [AjaxController::class, 'searchRawMaterials']);
    Route::get('ajax/search_customers', [AjaxController::class, 'searchCustomers']);
    Route::get('get-employees-by-plant/{plantId?}/{stageId?}', [AjaxController::class, 'getEmployeesByPlant']);

    Route::get('get-service-providers-by-stage/{stageId}', [AjaxController::class, 'getServiceProvidersByStage']);
    Route::get('get-services-by-stage/{stageId}', [AjaxController::class, 'getServicesByStage']);
    Route::get('get-item-details/{id}', [AjaxController::class, 'getItemDetails']);
    Route::get('get-items-by-brand-category/{brandCategoryId}', [AjaxController::class, 'getItemsByBrandCategory']);
    Route::get('get-customer-details/{id}', [AjaxController::class, 'getCustomerDetails']);
    Route::get('get-agents-by-zone/{zone_id}', [AjaxController::class, 'fetchAgentsByZone']);
    Route::get('get-finished-item-details/{code}/{color_id}', [SalesOrderController::class, 'getFinishedItemDetails']);
    Route::get('get-finished-item-stock', [SalesOrderController::class, 'getFinishedItemStock']);

    /* Employees */
    Route::get('employees', [EmployeeController::class, 'index']);
    Route::get('employees/view/{id}', [EmployeeController::class, 'view']);
    Route::get('employees/add/{id?}', [EmployeeController::class, 'add']);
    Route::post('employees/add/{id?}', [EmployeeController::class, 'add']);
    Route::post('employees/status/{id}', [EmployeeController::class, 'updateStatus']);
    Route::get('employees/delete/{id}', [EmployeeController::class, 'destroy']);
    Route::post('employees/import', [EmployeeController::class, 'import']);
    Route::get('employees/download-sample', [EmployeeController::class, 'downloadSample']);
    Route::get('employees/export-excel', [EmployeeController::class, 'exportExcel']);

    /* Shipping Methods */
    Route::get('shipping_methods', [ShippingMethodController::class, 'index']);
    Route::match(['get', 'post'], 'shipping_methods/add/{id?}', [ShippingMethodController::class, 'add']);
    Route::get('shipping_methods/delete/{id}', [ShippingMethodController::class, 'destroy']);
    Route::post('shipping_methods/status/{id}', [ShippingMethodController::class, 'updateStatus']);

    /* Transport Modes */
    Route::get('transport_modes', [TransportModeController::class, 'index']);
    Route::match(['get', 'post'], 'transport_modes/add/{id?}', [TransportModeController::class, 'add']);
    Route::get('transport_modes/delete/{id}', [TransportModeController::class, 'destroy']);
    Route::post('transport_modes/status/{id}', [TransportModeController::class, 'updateStatus']);

    /* Drivers */
    Route::get('drivers', [DriverController::class, 'index']);
    Route::match(['get', 'post'], 'drivers/add/{id?}', [DriverController::class, 'add']);
    Route::get('drivers/delete/{id}', [DriverController::class, 'destroy']);
    Route::post('drivers/status/{id}', [DriverController::class, 'updateStatus']);

    /* States */
    Route::get('/states', [StateController::class, 'index']);
    Route::match(['get', 'post'], '/states/add/{id?}', [StateController::class, 'add']);
    Route::post('states/status/{id}', [StateController::class, 'updateStatus']);
    Route::get('/states/delete/{id}', [StateController::class, 'destroy']);

    /* Cities */
    Route::get('cities', [CityController::class, 'index']);
    Route::match(['get', 'post'], 'cities/add/{id?}', [CityController::class, 'add']);
    Route::post('cities/status/{id}', [CityController::class, 'updateStatus']);
    Route::get('cities/delete/{id}', [CityController::class, 'destroy']);

    /* Places */
    Route::get('/places', [PlaceController::class, 'index']);
    Route::match(['get', 'post'], 'places/add/{id?}', [PlaceController::class, 'add']);
    Route::post('places/status/{id}', [PlaceController::class, 'updateStatus']);
    Route::get('/places/delete/{id}', [PlaceController::class, 'destroy']);

    /* UOM */
    Route::get('/uoms', [UomController::class, 'index']);
    Route::match(['get', 'post'], '/uoms/add/{id?}', [UomController::class, 'add']);
    Route::get('/uoms/delete/{id}', [UomController::class, 'destroy']);
    Route::post('/uoms/status/{id}', [UomController::class, 'updateStatus']);

    /* Leave Types */
    Route::get('/leave_types', [LeaveTypeController::class, 'index']);
    Route::match(['get', 'post'], '/leave_types/add/{id?}', [LeaveTypeController::class, 'add']);
    Route::get('/leave_types/delete/{id}', [LeaveTypeController::class, 'destroy']);
    Route::post('/leave_types/status/{id}', [LeaveTypeController::class, 'updateStatus']);
    Route::get('/leave-types', [LeaveTypeController::class, 'index']);

    /* Colors */
    Route::get('/colors', [ColorController::class, 'index']);
    Route::match(['get', 'post'], '/colors/add/{id?}', [ColorController::class, 'add']);
    Route::get('/colors/delete/{id}', [ColorController::class, 'destroy']);
    Route::post('/colors/status/{id}', [ColorController::class, 'updateStatus']);

    /* Operation Stages */
    Route::get('/operation_stages', [OperationStageController::class, 'index']);
    Route::get('/operation_stages/add/{id?}', [OperationStageController::class, 'add']);
    Route::post('/operation_stages/add/{id?}', [OperationStageController::class, 'add']);
    Route::get('/operation_stages/delete/{id}', [OperationStageController::class, 'destroy']);
    Route::post('/operation_stages/status/{id}', [OperationStageController::class, 'updateStatus']);

    /* Charges */
    Route::get('/charges', [ChargeController::class, 'index']);
    Route::match(['GET', 'POST'], '/charges/add/{id?}', [ChargeController::class, 'add']);
    Route::get('/charges/delete/{id}', [ChargeController::class, 'destroy']);
    Route::post('/charges/status/{id}', [ChargeController::class, 'updateStatus']);

    /* Fabric type */
    Route::get('/fabric_type', [FabricTypeController::class, 'index']);
    Route::match(['GET', 'POST'], '/fabric_type/add/{id?}', [FabricTypeController::class, 'add']);
    Route::get('/fabric_type/delete/{id}', [FabricTypeController::class, 'destroy']);
    Route::post('/fabric_type/status/{id}', [FabricTypeController::class, 'updateStatus']);

    /* Fabric Size (Width) */
    Route::get('/fabric-sizes', [FabricSizeController::class, 'index']);
    Route::match(['GET', 'POST'], '/fabric-sizes/add/{id?}', [FabricSizeController::class, 'add']);
    Route::get('/fabric-sizes/delete/{id}', [FabricSizeController::class, 'destroy']);
    Route::post('/fabric-sizes/status/{id}', [FabricSizeController::class, 'updateStatus']);

    /* Purchase Commission Agents */
    Route::get('purchase_commission_agent', [PurchaseCommissionAgentController::class, 'index']);
    Route::match(['GET', 'POST'], '/purchase_commission_agent/add/{id?}', [PurchaseCommissionAgentController::class, 'add']);
    Route::get('purchase_commission_agents/view/{id}', [PurchaseCommissionAgentController::class, 'view']);
    Route::post('purchase_commission_agent/status/{id}', [PurchaseCommissionAgentController::class, 'updateStatus']);
    Route::get('purchase_commission_agent/delete/{id}', [PurchaseCommissionAgentController::class, 'destroy']);

    /* Store location */
    Route::get('/store_location', [StoreLocationController::class, 'index']);
    Route::get('/store_location/download-sample', [StoreLocationController::class, 'downloadSample']);
    Route::post('/store_location/import', [StoreLocationController::class, 'import']);
    Route::match(['GET', 'POST'], '/store_location/add/{id?}', [StoreLocationController::class, 'add']);
    Route::get('/store_location/delete/{id}', [StoreLocationController::class, 'destroy']);
    Route::post('/store_location/status/{id}', [StoreLocationController::class, 'updateStatus']);

    /* Warehouse Master */
    Route::get('/warehouses', [\App\Http\Controllers\WarehouseController::class, 'index']);
    Route::match(['GET', 'POST'], '/warehouses/add/{id?}', [\App\Http\Controllers\WarehouseController::class, 'add']);
    Route::get('/warehouses/delete/{id}', [\App\Http\Controllers\WarehouseController::class, 'destroy']);
    Route::post('/warehouses/status/{id}', [\App\Http\Controllers\WarehouseController::class, 'updateStatus']);

    /* Departments */
    Route::get('/departments', [DepartmentController::class, 'index']);
    Route::match(['GET', 'POST'], '/departments/add/{id?}', [DepartmentController::class, 'add']);
    Route::get('/department/delete/{id}', [DepartmentController::class, 'destroy']);
    Route::post('/department/status/{id}', [DepartmentController::class, 'updateStatus']);

    /* Devices */
    Route::get('/devices', [DeviceController::class, 'index']);
    Route::match(['GET', 'POST'], '/devices/add/{id?}', [DeviceController::class, 'add']);

    /* Styles */
    Route::get('/styles', [StyleController::class, 'index']);
    Route::match(['GET', 'POST'], '/styles/add/{id?}', [StyleController::class, 'add']);
    Route::get('/styles/delete/{id}', [StyleController::class, 'destroy']);
    Route::post('/styles/status/{id}', [StyleController::class, 'updateStatus']);

    /* Tax */
    Route::get('/taxes', [TaxController::class, 'index']);
    Route::match(['GET', 'POST'], '/taxes/add/{id?}', [TaxController::class, 'add']);
    Route::get('/tax/delete/{id}', [TaxController::class, 'destroy']);
    Route::post('/tax/status/{id}', [TaxController::class, 'updateStatus']);

    /* Fits */
    Route::get('/fits', [FitController::class, 'index']);
    Route::match(['GET', 'POST'], '/fits/add/{id?}', [FitController::class, 'add']);
    Route::get('/fits/delete/{id}', [FitController::class, 'destroy']);
    Route::post('/fits/status/{id}', [FitController::class, 'updateStatus']);

    /* FG Min Stocks */
    Route::get('/fg-min-stocks', [FgMinStockController::class, 'index']);
    Route::match(['GET', 'POST'], '/fg-min-stocks/add/{id?}', [FgMinStockController::class, 'add']);
    Route::get('/fg-min-stocks/delete/{id}', [FgMinStockController::class, 'destroy']);
    Route::post('/fg-min-stocks/status/{id}', [FgMinStockController::class, 'updateStatus']);
    Route::get('/fg-min-stocks/search', [FgMinStockController::class, 'searchStockItems']);

    /* Patti Types */
    Route::get('/patti_types', [PattiTypeController::class, 'index']);
    Route::match(['GET', 'POST'], '/patti_types/add/{id?}', [PattiTypeController::class, 'add']);
    Route::get('/patti_types/delete/{id}', [PattiTypeController::class, 'destroy']);
    Route::post('/patti_types/status/{id}', [PattiTypeController::class, 'updateStatus']);

    /* Collar Types */
    Route::get('/collar_types', [CollarTypeController::class, 'index']);
    Route::match(['GET', 'POST'], '/collar_types/add/{id?}', [CollarTypeController::class, 'add']);
    Route::get('/collar_types/delete/{id}', [CollarTypeController::class, 'destroy']);
    Route::post('/collar_types/status/{id}', [CollarTypeController::class, 'updateStatus']);

    /* Cuff Types */
    Route::get('/cuff_types', [CuffTypeController::class, 'index']);
    Route::match(['GET', 'POST'], '/cuff_types/add/{id?}', [CuffTypeController::class, 'add']);
    Route::get('/cuff_types/delete/{id}', [CuffTypeController::class, 'destroy']);
    Route::post('/cuff_types/status/{id}', [CuffTypeController::class, 'updateStatus']);

    /* Pocket Types */
    Route::get('/pocket_types', [PocketTypeController::class, 'index']);
    Route::match(['GET', 'POST'], '/pocket_types/add/{id?}', [PocketTypeController::class, 'add']);
    Route::get('/pocket_types/delete/{id}', [PocketTypeController::class, 'destroy']);
    Route::post('/pocket_types/status/{id}', [PocketTypeController::class, 'updateStatus']);

    /* Bottom Cuts */
    Route::get('/bottom_cuts', [BottomCutController::class, 'index']);
    Route::match(['GET', 'POST'], '/bottom_cuts/add/{id?}', [BottomCutController::class, 'add']);
    Route::get('/bottom_cuts/delete/{id}', [BottomCutController::class, 'destroy']);
    Route::post('/bottom_cuts/status/{id}', [BottomCutController::class, 'updateStatus']);

    /* Process Groups */
    Route::get('/process_groups', [ProcessGroupController::class, 'index']);
    Route::match(['GET', 'POST'], '/process_groups/add/{id?}', [ProcessGroupController::class, 'add']);
    Route::get('/process_groups/delete/{id}', [ProcessGroupController::class, 'destroy']);
    Route::post('/process_groups/status/{id}', [ProcessGroupController::class, 'updateStatus']);

    /* Seasons */
    Route::get('/seasons', [SeasonController::class, 'index']);
    Route::match(['GET', 'POST'], '/seasons/add/{id?}', [SeasonController::class, 'add']);
    Route::get('/seasons/delete/{id}', [SeasonController::class, 'destroy']);
    Route::post('/seasons/status/{id}', [SeasonController::class, 'updateStatus']);

    /* Brands */
    Route::get('brands', [BrandController::class, 'index']);
    Route::match(['GET', 'POST'], 'brands/add/{id?}', [BrandController::class, 'add']);
    Route::get('brands/delete/{id}', [BrandController::class, 'destroy']);
    Route::post('brands/status/{id}', [BrandController::class, 'updateStatus']);

    /* Zone */
    Route::get('/zones', [ZoneController::class, 'index']);
    Route::match(['GET', 'POST'], 'zones/add/{id?}', [ZoneController::class, 'add']);
    Route::get('/zones/delete/{id}', [ZoneController::class, 'destroy']);
    Route::post('/zones/status/{id}', [ZoneController::class, 'updateStatus']);

    /* Size & ratio */
    Route::get('size_ratio', [SizeRatioController::class, 'index']);
    Route::match(['GET', 'POST'], '/size_ratio/add/{id?}', [SizeRatioController::class, 'add']);
    Route::get('size_ratio/delete/{id}', [SizeRatioController::class, 'destroy']);
    Route::post('size_ratio/status/{id}', [SizeRatioController::class, 'updateStatus']);

    /* Customer */
    Route::get('customers', [CustomerController::class, 'index']);
    Route::match(['GET', 'POST'], 'customers/add/{id?}', [CustomerController::class, 'add']);
    Route::post('customers/status/{id}', [CustomerController::class, 'updateStatus']);
    Route::get('customers/view/{id}', [CustomerController::class, 'view']);
    Route::get('customers/delete/{id}', [CustomerController::class, 'destroy']);
    Route::post('customers/import', [CustomerController::class, 'import']);
    Route::get('customers/download-sample', [CustomerController::class, 'downloadSample']);
    Route::get('customers/export-excel', [CustomerController::class, 'exportExcel']);

    /* Customer/Suppliers */
    Route::get('/suppliers', [SupplierController::class, 'index']);
    Route::match(['GET', 'POST'], '/suppliers/add/{id?}', [SupplierController::class, 'add']);
    Route::get('/supplier/delete/{id}', [SupplierController::class, 'destroy']);
    Route::post('/supplier/status/{id}', [SupplierController::class, 'updateStatus']);
    Route::get('/suppliers/view_details/{id}', [SupplierController::class, 'view']);
    Route::post('/suppliers/import', [SupplierController::class, 'import']);
    Route::get('/suppliers/download-sample', [SupplierController::class, 'downloadSample']);

    /* Service Providers */
    Route::get('service_providers', [ServiceProviderController::class, 'index']);
    Route::match(['get', 'post'], 'service_providers/add', [ServiceProviderController::class, 'add']);
    Route::post('/service_provider/status/{id}', [ServiceProviderController::class, 'updateStatus']);
    Route::match(['get', 'post'], 'service_providers/add/{id}', [ServiceProviderController::class, 'add']);
    Route::get('service_providers/view/{id}', [ServiceProviderController::class, 'view']);
    Route::get('service_provider/delete/{id}', [ServiceProviderController::class, 'destroy']);

    /* Retailers */
    Route::get('retailers', [RetailerController::class, 'index']);
    Route::match(['GET', 'POST'], 'retailers/add/{id?}', [RetailerController::class, 'add']);
    Route::get('retailers/view/{id}', [RetailerController::class, 'view']);
    Route::get('retailers/delete/{id}', [RetailerController::class, 'destroy']);
    Route::post('retailers/status/{id}', [RetailerController::class, 'updateStatus']);
    Route::get('retailers/export-excel', [RetailerController::class, 'exportExcel']);

    /* Sales Agents */
    Route::get('sales_agents', [SalesAgentController::class, 'index']);
    Route::match(['GET', 'POST'], 'sales_agents/add/{id?}', [SalesAgentController::class, 'add']);
    Route::get('sales_agents/view/{id}', [SalesAgentController::class, 'view']);
    Route::get('sales_agent/delete/{id}', [SalesAgentController::class, 'destroy']);
    Route::post('sales_agent/status/{id}', [SalesAgentController::class, 'updateStatus']);

    /* Purchase Order */
    Route::get('/purchase_orders', [PurchaseOrderController::class, 'index'])->name('purchase_orders.index');
    Route::match(['GET', 'POST'], 'purchase_orders/add/{id?}', [PurchaseOrderController::class, 'add']);
    Route::get('/purchase_orders/view/{id}', [PurchaseOrderController::class, 'view'])->name('purchase_orders.view');
    Route::get('purchase_orders/download-pdf/{id}', [PurchaseOrderController::class, 'downloadPdf']);
    Route::get('purchase_orders/print/{id}', [PurchaseOrderController::class, 'print']);
    Route::get('/purchase_orders/delete/{id}', [PurchaseOrderController::class, 'destroy'])->name('purchase_orders.delete');
    Route::post('/purchase_orders/status/{id}', [PurchaseOrderController::class, 'updateStatus'])->name('purchase_orders.status');
    Route::post('/purchase_orders/toggle-self-close/{id}', [PurchaseOrderController::class, 'toggleSelfClose']);

    /* Purchase Invoice */
    Route::get('purchase_invoices', [PurchaseInvoiceController::class, 'index']);
    Route::match(['GET', 'POST'], 'purchase_invoices/add/{id?}', [PurchaseInvoiceController::class, 'add']);
    Route::get('purchase_invoices/view/{id}', [PurchaseInvoiceController::class, 'view']);
    Route::get('purchase_invoices/delete/{id}', [PurchaseInvoiceController::class, 'destroy']);
    Route::post('purchase_invoices/update-status/{id}', [PurchaseInvoiceController::class, 'updateStatus']);
    Route::get('purchase_invoices/get-po-details/{id}', [PurchaseInvoiceController::class, 'getPurchaseOrderDetails']);
    Route::post('purchase_invoices/get-po-details-multi', [PurchaseInvoiceController::class, 'getPurchaseOrderDetailsMulti']);
    Route::get('purchase_invoices/get-pos-by-supplier/{supplier_id}', [PurchaseInvoiceController::class, 'getPurchaseOrdersBySupplier']);
    Route::get('purchase_invoices/get-items/{id}', [PurchaseInvoiceController::class, 'getInvoiceItems']);
    Route::get('purchase_invoices/download-pdf/{id}', [PurchaseInvoiceController::class, 'downloadPdf']);
    Route::get('purchase_invoices/print/{id}', [PurchaseInvoiceController::class, 'print']);
    Route::delete('purchase_invoices/delete-charge/{id}', [PurchaseInvoiceController::class, 'deleteCharge']);

    /* Swatch Management (Under Purchase) */
    Route::get('swatches', [SwatchController::class, 'index'])->name('swatches.index');
    Route::match(['GET', 'POST'], 'swatches/add/{id?}', [SwatchController::class, 'add'])->name('swatches.add');
    Route::get('swatches/get-art-price', [SwatchController::class, 'getArtPrice'])->name('swatches.getArtPrice');
    Route::get('swatches/view/{id}', [SwatchController::class, 'show'])->name('swatches.view');
    Route::get('swatches/delete/{id}', [SwatchController::class, 'destroy'])->name('swatches.delete');
    Route::post('swatches/status/{id}', [SwatchController::class, 'updateStatus'])->name('swatches.status');
    Route::match(['GET', 'POST'], 'swatches/issue/{id?}', [SwatchController::class, 'issue'])->name('swatches.issue');
    Route::match(['GET', 'POST'], 'swatches/scan', [SwatchController::class, 'scan'])->name('swatches.scan');
    Route::match(['GET', 'POST'], 'swatches/return/{id?}', [SwatchController::class, 'returnSwatch'])->name('swatches.return');
    Route::get('swatches/exceptions', [SwatchController::class, 'exceptions'])->name('swatches.exceptions');

    /* Swatch Seasons (Master) */
    Route::get('swatch_seasons', [SwatchSeasonController::class, 'index'])->name('swatch_seasons.index');
    Route::match(['GET', 'POST'], 'swatch_seasons/add/{id?}', [SwatchSeasonController::class, 'add'])->name('swatch_seasons.add');
    Route::get('swatch_seasons/delete/{id}', [SwatchSeasonController::class, 'destroy'])->name('swatch_seasons.delete');
    Route::post('swatch_seasons/status/{id}', [SwatchSeasonController::class, 'updateStatus'])->name('swatch_seasons.status');

    /* Raw Material Category */
    Route::get('store_categories', [StoreCategoryController::class, 'index']);
    Route::match(['GET', 'POST'], 'store_categories/add/{id?}', [StoreCategoryController::class, 'add']);
    Route::get('store_categories/delete/{id}', [StoreCategoryController::class, 'destroy']);
    Route::post('store_categories/status/{id}', [StoreCategoryController::class, 'updateStatus']);

    /* Raw Material  */
    Route::get('raw_materials', [RawMaterialController::class, 'index']);
    Route::match(['GET', 'POST'], 'raw_materials/add/{id?}', [RawMaterialController::class, 'add']);
    Route::get('raw_materials/delete/{id}', [RawMaterialController::class, 'destroy']);
    Route::post('raw_materials/status/{id}', [RawMaterialController::class, 'updateStatus']);
    Route::post('raw_materials/import', [RawMaterialController::class, 'import']);
    Route::get('raw_materials/download-sample', [RawMaterialController::class, 'downloadSample']);

    /* Standard Consumption */
    Route::get('standard_consumptions', [StandardConsumptionController::class, 'index']);
    Route::match(['GET', 'POST'], 'standard_consumptions/add/{id?}', [StandardConsumptionController::class, 'add']);
    Route::get('standard_consumptions/delete/{id}', [StandardConsumptionController::class, 'destroy']);
    Route::post('standard_consumptions/status/{id}', [StandardConsumptionController::class, 'updateStatus']);

    /* Brand Category */
    Route::get('brand_categories', [BrandCategoryController::class, 'index']);
    Route::match(['GET', 'POST'], 'brand_categories/add/{id?}', [BrandCategoryController::class, 'add']);
    Route::get('brand_categories/delete/{id}', [BrandCategoryController::class, 'destroy']);
    Route::post('brand_categories/status/{id}', [BrandCategoryController::class, 'updateStatus']);

    /* Item */
    Route::get('items', [ItemController::class, 'index']);
    Route::match(['get', 'post'], 'items/add/{id?}', [ItemController::class, 'add']);
    Route::get('items/view/{id}', [ItemController::class, 'view']);
    Route::get('items/delete/{id}', [ItemController::class, 'destroy']);
    Route::post('items/status/{id}', [ItemController::class, 'updateStatus']);
    Route::get('items/filter', [ItemController::class, 'filter']);

    /* Item Price */
    Route::get('item_prices', [ItemPriceController::class, 'index']);
    Route::match(['get', 'post'], 'item_prices/add/{id?}', [ItemPriceController::class, 'add']);
    Route::get('item_prices/delete/{id}', [ItemPriceController::class, 'destroy']);
    Route::post('item_prices/status/{id}', [ItemPriceController::class, 'updateStatus']);
    Route::get('item_prices/export-excel', [ItemPriceController::class, 'exportExcel']);
    Route::post('item_prices/import', [ItemPriceController::class, 'import']);
    Route::get('item_prices/download-sample', [ItemPriceController::class, 'downloadSample']);
    Route::get('item_prices/get_art_nos', [ItemPriceController::class, 'getArtNos']);
    Route::get('item_prices/search_items', [ItemPriceController::class, 'searchItems']);

    /* Grn Entry */
    Route::get('grn_entries', [GrnEntryController::class, 'index']);
    Route::match(['get', 'post'], 'grn_entries/add/{id?}', [GrnEntryController::class, 'add']);
    Route::match(['delete', 'post'], 'grn_entries/delete/{id}', [GrnEntryController::class, 'destroy']);
    Route::post('grn_entries/status/{id}', [GrnEntryController::class, 'updateStatus']);
    Route::get('grn_entries/get-invoice-details/{id}', [GrnEntryController::class, 'getInvoiceDetails']);
    Route::get('grn_entries/view/{id}', [GrnEntryController::class, 'view']);
    Route::get('grn_entries/print/{id}', [GrnEntryController::class, 'print']);
    Route::get('grn_entries/download-pdf/{id}', [GrnEntryController::class, 'downloadPdf']);

    /* Stock Entry */
    Route::get('stock_entries/get-grn-items/{id}', [StockEntryController::class, 'getGrnEntryItems']);
    Route::get('stock_entries/get-items/{id}', [StockEntryController::class, 'getEntryItems']);
    Route::get('stock_entries', [StockEntryController::class, 'index']);
    Route::match(['get', 'post'], 'stock_entries/add/{id?}', [StockEntryController::class, 'add']);
    Route::post('stock_entries/quick-adjustment', [StockEntryController::class, 'quickAdjustment'])->name('stock_entries.quick_adjustment');
    Route::get('stock_entries/adjustment-logs/{id?}', [StockEntryController::class, 'adjustmentLogs'])->name('stock_entries.adjustment_logs');
    Route::get('stock_entries/adjustment-logs/view/{id}', [StockEntryController::class, 'adjustmentLogView'])->name('stock_entries.adjustment_log_view');
    Route::get('stock_entries/fabric-adjust-closing', [StockEntryController::class, 'adjustFabricClosingPage'])->name('stock_entries.fabric_adjust_closing_page');
    Route::get('stock_entries/fabric-closing-summary', [StockEntryController::class, 'getFabricClosingSummary'])->name('stock_entries.fabric_closing_summary');
    Route::get('stock_entries/fabric-bulk-closing-summary', [StockEntryController::class, 'getFabricBulkClosingSummary'])->name('stock_entries.fabric_bulk_closing_summary');
    Route::post('stock_entries/fabric-adjust-closing', [StockEntryController::class, 'adjustFabricClosing'])->name('stock_entries.fabric_adjust_closing');
    Route::post('stock_entries/fabric-adjust-closing-bulk', [StockEntryController::class, 'adjustFabricClosingBulk'])->name('stock_entries.fabric_adjust_closing_bulk');
    Route::get('stock_entries/view/{id}/{entry_type?}', [StockEntryController::class, 'view']);
    Route::post('stock_entries/import-raw-materials', [StockEntryController::class, 'importRawMaterials']);
    Route::post('stock_entries/import-finished-goods', [StockEntryController::class, 'importFinishedGoods']);
    Route::post('stock_entries/import-scrap-materials', [StockEntryController::class, 'importScrapMaterials']);
    Route::get('stock_entries/download-raw-material-sample', [StockEntryController::class, 'downloadRawMaterialSample']);
    Route::get('stock_entries/download-finished-goods-sample', [StockEntryController::class, 'downloadFinishedGoodsSample']);
    Route::get('stock_entries/download-scrap-material-sample', [StockEntryController::class, 'downloadScrapMaterialSample']);

    /* White Stock Physical Audit Difference Import */
    Route::get('stock_entries/white-stock-difference-import', [StockEntryController::class, 'whiteStockDifferenceImportView'])->name('stock_entries.white_difference_view');
    Route::post('stock_entries/white-stock-difference-preview', [StockEntryController::class, 'previewWhiteStockDifference'])->name('stock_entries.white_difference_preview');
    Route::post('stock_entries/white-stock-difference-import', [StockEntryController::class, 'processWhiteStockDifferenceImport'])->name('stock_entries.white_difference_import');
    Route::post('stock_entries/white-stock-difference-delete/{id}', [StockEntryController::class, 'deleteWhiteStockDifferenceEntry'])->name('stock_entries.white_difference_delete');

    /* Dhoti Stock Physical Audit Difference Import */
    Route::get('stock_entries/dhoti-stock-difference-import', [StockEntryController::class, 'dhotiStockDifferenceImportView'])->name('stock_entries.dhoti_difference_view');
    Route::post('stock_entries/dhoti-stock-difference-preview', [StockEntryController::class, 'previewDhotiStockDifference'])->name('stock_entries.dhoti_difference_preview');
    Route::post('stock_entries/dhoti-stock-difference-import', [StockEntryController::class, 'processDhotiStockDifferenceImport'])->name('stock_entries.dhoti_difference_import');
    Route::post('stock_entries/dhoti-stock-difference-delete/{id}', [StockEntryController::class, 'deleteDhotiStockDifferenceEntry'])->name('stock_entries.dhoti_difference_delete');

    /* Bulk Location Stock to Assorted Conversion */
    Route::get('stock_entries/location-assorted-convert', [StockEntryController::class, 'locationAssortedConvertView'])->name('stock_entries.location_assorted_view');
    Route::post('stock_entries/location-assorted-preview', [StockEntryController::class, 'previewLocationAssorted'])->name('stock_entries.location_assorted_preview');
    Route::post('stock_entries/location-assorted-process', [StockEntryController::class, 'processLocationAssorted'])->name('stock_entries.location_assorted_process');

    /* Stock Movement Module (FG to Assorted) */
    Route::get('stock_movements', [\App\Http\Controllers\StockMovementController::class, 'index'])->name('stock_movements.index');
    Route::get('stock_movements/add', [\App\Http\Controllers\StockMovementController::class, 'add'])->name('stock_movements.add');
    Route::get('stock_movements/location-audit', [\App\Http\Controllers\StockMovementController::class, 'locationAudit'])->name('stock_movements.location_audit');
    Route::post('stock_movements/location-audit/preview', [\App\Http\Controllers\StockMovementController::class, 'locationAuditPreview'])->name('stock_movements.location_audit_preview');
    Route::post('stock_movements/location-audit/sync', [\App\Http\Controllers\StockMovementController::class, 'syncLocationAudit'])->name('stock_movements.location_audit_sync');
    Route::post('stock_movements/preview', [\App\Http\Controllers\StockMovementController::class, 'preview'])->name('stock_movements.preview');
    Route::post('stock_movements', [\App\Http\Controllers\StockMovementController::class, 'store'])->name('stock_movements.store');
    Route::get('stock_movements/{id}', [\App\Http\Controllers\StockMovementController::class, 'show'])->name('stock_movements.show');
    Route::post('stock_movements/{id}/cancel', [\App\Http\Controllers\StockMovementController::class, 'cancel'])->name('stock_movements.cancel');
    Route::get('stock_entries/fix-over-converted-assorted', [StockEntryController::class, 'fixOverConvertedAssortedView'])->name('stock_entries.fix_over_converted_view');
    Route::post('stock_entries/fix-over-converted-assorted', [StockEntryController::class, 'applyFixOverConvertedAssorted'])->name('stock_entries.fix_over_converted_apply');
    Route::post('stock_entries/restore-location-splits', [StockEntryController::class, 'restoreLocationSplits'])->name('stock_entries.restore_location_splits');
    Route::get('stock_entries/zero-negative-stock', [StockEntryController::class, 'zeroNegativeStockView'])->name('stock_entries.zero_negative_view');
    Route::get('stock_entries/zero-negative-stock/csv', [StockEntryController::class, 'downloadZeroNegativeStockCsv'])->name('stock_entries.zero_negative_csv');
    Route::post('stock_entries/zero-negative-stock', [StockEntryController::class, 'applyZeroNegativeStock'])->name('stock_entries.zero_negative_apply');
    Route::get('stock_entries/finished-goods/add', [StockEntryController::class, 'addFinishedGoods'])->name('stock_entries.finished_goods_add');
    Route::post('stock_entries/finished-goods/store', [StockEntryController::class, 'storeFinishedGoods'])->name('stock_entries.finished_goods_store');
    Route::get('stock_entries/decimal-stock-audit', [StockEntryController::class, 'decimalStockAuditView'])->name('stock_entries.decimal_stock_audit');
    Route::post('stock_entries/decimal-stock-audit/fix', [StockEntryController::class, 'fixDecimalStock'])->name('stock_entries.decimal_stock_fix');
    Route::post('stock_entries/decimal-stock-audit/bulk-fix', [StockEntryController::class, 'bulkFixDecimalStock'])->name('stock_entries.decimal_stock_bulk_fix');
    Route::get('labels/print/{id}', [\App\Http\Controllers\LabelController::class, 'print']);

    /* FG Stock Taking */
    Route::get('fg_stock_taking', [FgStockTakingController::class, 'index']);
    Route::get('fg_stock_taking/logs', [FgStockTakingController::class, 'logs']);
    Route::get('fg_stock_taking/sessions', [FgStockTakingController::class, 'sessionsList']);
    Route::get('fg_stock_taking/session/{id}', [FgStockTakingController::class, 'showSession']);
    Route::post('fg_stock_taking/load-brand', [FgStockTakingController::class, 'loadBrandSession']);
    Route::get('fg_stock_taking/search-items', [FgStockTakingController::class, 'searchItems']);
    Route::post('fg_stock_taking/quick-check', [FgStockTakingController::class, 'quickCheck']);
    Route::post('fg_stock_taking/session/{id}/scan', [FgStockTakingController::class, 'scan']);
    Route::post('fg_stock_taking/session/{id}/finalize', [FgStockTakingController::class, 'finalize']);
    Route::get('fg_stock_taking/split-finalized-locations', [FgStockTakingController::class, 'splitFinalizedLocations']);
    Route::get('fg_stock_taking/fix-half-invoice-skus', [FgStockTakingController::class, 'fixHalfInvoiceSkus']);
    Route::get('fg_stock_taking/merge-finalized-open-stock', [FgStockTakingController::class, 'mergeFinalizedOpenStock']);
    Route::post('fg_stock_taking/session/{id}/undo', [FgStockTakingController::class, 'undoScan']);
    Route::post('fg_stock_taking/session/{id}/reset', [FgStockTakingController::class, 'resetSession']);
    Route::delete('fg_stock_taking/session/{id}', [FgStockTakingController::class, 'deleteSession']);
    Route::post('fg_stock_taking/session/{id}/delete', [FgStockTakingController::class, 'deleteSession']);
    Route::get('fg_stock_taking/session/{id}/items', [FgStockTakingController::class, 'itemsData']);
    Route::get('fg_stock_taking/session/{id}/export', [FgStockTakingController::class, 'exportExcel']);
    Route::get('fg_stock_taking/session/{id}/pdf', [FgStockTakingController::class, 'exportPdf']);
    Route::get('fg_stock_taking/open-stock-entry', [FgStockTakingController::class, 'openStockEntryPage']);
    Route::get('fg_stock_taking/open-stock-entry/edit/{id}', [FgStockTakingController::class, 'openStockEntryPage']);
    Route::post('fg_stock_taking/open-stock-entry', [FgStockTakingController::class, 'storeOpenStockEntry']);
    Route::get('fg_stock_taking/get-item-price', [FgStockTakingController::class, 'getItemPrice']);
    Route::get('fg_stock_taking/open-stock-logs', [FgStockTakingController::class, 'openStockLogs']);
    Route::get('fg_stock_taking/open-stock-logs-data', [FgStockTakingController::class, 'openStockLogsData']);
    Route::get('fg_stock_taking/open-stock-logs/export', [FgStockTakingController::class, 'exportOpenStockLogs']);
    Route::get('fg_stock_taking/open-stock-logs/details', [FgStockTakingController::class, 'openStockEntryDetails']);
    Route::get('fg_stock_taking/open-stock-logs/view/{entry_no}', [FgStockTakingController::class, 'openStockEntryView']);
    Route::delete('fg_stock_taking/open-stock-logs/{id}', [FgStockTakingController::class, 'deleteOpenStockLog']);
    Route::post('fg_stock_taking/open-stock-logs/{id}/delete', [FgStockTakingController::class, 'deleteOpenStockLog']);
    Route::post('fg_stock_taking/import-white-stock-matrix', [FgStockTakingController::class, 'importWhiteStockMatrix']);

    /* Store */
    Route::get('stock_consumables_returns', [StockConsumableReturnController::class, 'index']);
    Route::get('add_stock_consumables_return', [StockConsumableReturnController::class, 'add']);
    Route::get('stock_consumables_returns/view/{id}', [StockConsumableReturnController::class, 'view']);

    /* Sales Order */
    Route::get('sales_orders/fix-old-items', [SalesOrderController::class, 'fixOldItems']);
    Route::get('sales_orders/update-categories', [SalesOrderController::class, 'updateCategories']);
    Route::get('sales_orders', [SalesOrderController::class, 'index']);
    Route::match(['GET', 'POST'], 'sales_orders/add/{id?}', [SalesOrderController::class, 'add']);
    Route::get('sales_orders/view/{id}', [SalesOrderController::class, 'view']);
    Route::get('sales_orders/download-pdf/{id}', [SalesOrderController::class, 'downloadPdf']);
    Route::get('sales_orders/print/{id}', [SalesOrderController::class, 'print']);
    Route::get('sales_orders/picklist/{id}', [SalesOrderController::class, 'picklist']);
    Route::get('sales_orders/picklist-pdf/{id}', [SalesOrderController::class, 'picklistPdf']);
    Route::get('sales_orders/delete/{id}', [SalesOrderController::class, 'destroy']);
    Route::post('sales_orders/status/{id}', [SalesOrderController::class, 'updateStatus']);
    Route::post('sales_orders/bulk-update-status', [SalesOrderController::class, 'bulkUpdateStatus']);
    Route::post('sales_orders/update-delay-reason/{id}', [SalesOrderController::class, 'updateDelayReason']);
    Route::get('sales_orders/search-stock-items', [SalesOrderController::class, 'searchStockItems']);
    Route::get('sales_orders/sync-orderaxe', [SalesOrderController::class, 'syncOrderaxe']);
    Route::get('sales_orders/update-request-dates', [SalesOrderController::class, 'updateRequestDatesByMonth']);
    Route::get('sales_orders/clean-addresses', [SalesOrderController::class, 'cleanAddresses']);
    Route::get('stock_entries/export-finished-goods', [StockEntryController::class, 'exportFinishedGoods']);
    Route::get('stock_entries/export-barcode', [StockEntryController::class, 'exportBarcode']);
    Route::get('stock_entries/export-raw-materials', [StockEntryController::class, 'exportRawMaterials']);
    Route::delete('sales_orders/delete-charge/{id}', [SalesOrderController::class, 'deleteCharge']);

    /* Sales Invoice */
    Route::get('sales_invoices/report', [SalesInvoiceController::class, 'report']);
    Route::get('sales_invoices/report/export', [SalesInvoiceController::class, 'exportReport']);
    Route::get('sales_invoices/report/export_items', [SalesInvoiceController::class, 'exportItemsReport']);
    Route::get('sales_invoices', [SalesInvoiceController::class, 'index']);
    Route::get('sales_invoices/get_next_invoice_no', [SalesInvoiceController::class, 'getNextInvoiceNo']);
    Route::get('sales_invoices/get-store-stock-items', [SalesInvoiceController::class, 'getStoreStockItems']);
    Route::match(['GET', 'POST'], 'sales_invoices/add/{id?}', [SalesInvoiceController::class, 'add']);
    Route::get('sales_invoices/view/{id}', [SalesInvoiceController::class, 'view']);
    Route::get('sales_invoices/download-pdf/{id}', [SalesInvoiceController::class, 'downloadPdf']);
    Route::get('sales_invoices/accounts-copy/{id}', [SalesInvoiceController::class, 'downloadAccountsCopyPdf'])->name('sales_invoices.accounts_copy_pdf');
    Route::get('sales_invoices/print/{id}', [SalesInvoiceController::class, 'print']);
    Route::get('sales_invoices/download/{id}', [SalesInvoiceController::class, 'downloadPdf']);
    Route::post('sales_invoices/status/{id}', [SalesInvoiceController::class, 'updateStatus']);
    Route::get('sales_invoices/get-sale-order-details/{id}', [SalesInvoiceController::class, 'getSaleOrderDetails']);
    Route::get('sales_invoices/get-customer-sales-orders', [SalesInvoiceController::class, 'getCustomerSalesOrders']);
    Route::match(['GET', 'POST'], 'sales_invoices/get-multiple-sale-orders-details', [SalesInvoiceController::class, 'getMultipleSaleOrdersDetails']);
    Route::get('sales_invoices/calculate-distance', [SalesInvoiceController::class, 'calculateDistance']);
    Route::get('sales_invoices/print-sticker/{id}', [SalesInvoiceController::class, 'printSticker']);
    Route::get('sales_invoices/transport-sticker/{id}', [SalesInvoiceController::class, 'printTransportSticker']);
    Route::get('sales_invoices/courier-sticker/{id}', [SalesInvoiceController::class, 'printCourierSticker']);
    Route::get('sales_invoices/carton-box-sticker/{id}', [SalesInvoiceController::class, 'printCartonBoxSticker'])->name('sales_invoices.carton_box_sticker');
    Route::match(['GET', 'POST'], 'sales_invoices/kachathu-cover/{id}', [SalesInvoiceController::class, 'printKachathuCover'])->name('sales_invoices.kachathu_cover');
    Route::get('sales_invoices/delivery-order/{id}', [SalesInvoiceController::class, 'downloadDeliveryOrder']);
    Route::get('sales_invoices/open-delivery-order/{id}', [SalesInvoiceController::class, 'downloadOpenDeliveryOrder']);
    Route::get('sales_invoices/scan-items/{id}', [SalesInvoiceController::class, 'scanItems']);
    Route::post('sales_invoices/save-scan-progress/{id}', [SalesInvoiceController::class, 'saveScanProgress'])->name('sales_invoices.save_scan_progress');
    Route::post('sales_invoices/complete-dispatch/{id}', [SalesInvoiceController::class, 'completeDispatch'])->name('sales_invoices.complete_dispatch');
    Route::post('sales_invoices/update-checking-status/{id}', [SalesInvoiceController::class, 'updateCheckingStatus'])->name('sales_invoices.update_checking_status');
    Route::post('sales_invoices/update-accounts-status/{id}', [SalesInvoiceController::class, 'updateAccountsStatus'])->name('sales_invoices.update_accounts_status');
    Route::post('sales_invoices/update-lr-details/{id}', [SalesInvoiceController::class, 'updateLrDetails'])->name('sales_invoices.update_lr_details');
    Route::post('sales_invoices/update_delivery_status', [SalesInvoiceController::class, 'updateDeliveryStatus'])->name('sales_invoices.update_delivery_status');
    Route::post('sales_invoices/generate-einvoice/{id}', [SalesInvoiceController::class, 'generateEInvoice']);
    Route::post('sales_invoices/get-irn/{id}', [SalesInvoiceController::class, 'getIrn']);
    Route::post('sales_invoices/generate-ewaybill/{id}', [SalesInvoiceController::class, 'generateEWayBill']);
    Route::post('sales_invoices/cancel-einvoice/{id}', [SalesInvoiceController::class, 'cancelEInvoice']);
    Route::post('sales_invoices/cancel-ewaybill/{id}', [SalesInvoiceController::class, 'cancelEWayBill']);
    Route::get('sales_invoices/recreate/{id}', [SalesInvoiceController::class, 'recreate']);

    /* Transport Handover & LR Register */
    Route::get('transport_bookings', [TransportBookingController::class, 'index'])->name('transport_bookings.index');
    Route::get('transport_bookings/sync_existing', [TransportBookingController::class, 'syncExistingInvoices'])->name('transport_bookings.sync_existing');
    Route::get('transport_bookings/print_sheet', [TransportBookingController::class, 'printSheet'])->name('transport_bookings.print_sheet');
    Route::post('transport_bookings/{id}/reset_lr', [TransportBookingController::class, 'resetLr'])->name('transport_bookings.reset_lr');
    Route::post('transport_bookings/{id}/reset_lr', [TransportBookingController::class, 'resetLr'])->name('transport_bookings.reset_lr');    
    Route::post('transport_bookings/{id}/record_lr', [TransportBookingController::class, 'recordLr'])->name('transport_bookings.record_lr');
    Route::post('transport_bookings/{id}/mark_picked', [TransportBookingController::class, 'markPicked'])->name('transport_bookings.mark_picked');
    Route::match(['GET', 'POST'], 'transport_bookings/payment_clearance', [TransportBookingController::class, 'paymentClearance'])->name('transport_bookings.payment_clearance');
    Route::get('transport_bookings/print_clearance_pdf', [TransportBookingController::class, 'printClearancePdf'])->name('transport_bookings.print_clearance_pdf');
    Route::get('transport_bookings/{id}/dispatch_card', [TransportBookingController::class, 'dispatchCard'])->name('transport_bookings.dispatch_card');
    Route::get('transport_bookings/{id}/dispatch_card_pdf', [TransportBookingController::class, 'dispatchCardPdf'])->name('transport_bookings.dispatch_card_pdf');
    Route::post('transport_bookings/{id}/send_dispatch_email', [TransportBookingController::class, 'sendDispatchEmail'])->name('transport_bookings.send_dispatch_email');

    /* Old Sales Invoices (Archive) */
    Route::get('old_sales_invoices', [OldSalesInvoiceController::class, 'index']);
    Route::post('old_sales_invoices/import', [OldSalesInvoiceController::class, 'import']);
    Route::get('old_sales_invoices/view/{id}', [OldSalesInvoiceController::class, 'view']);
    Route::get('old_sales_invoices/pdf/{id}', [OldSalesInvoiceController::class, 'downloadPdf']);
    Route::get('old_sales_invoices/bulk-zip', [OldSalesInvoiceController::class, 'downloadBulkZip']);
    Route::get('old_sales_invoices/delete/{id}', [OldSalesInvoiceController::class, 'destroy']);

    /* Credit Notes */
    Route::get('credit_notes', [CreditNoteController::class, 'index']);
    Route::match(['GET', 'POST'], 'credit_notes/add/{id?}', [CreditNoteController::class, 'add']);
    Route::get('credit_notes/view/{id}', [CreditNoteController::class, 'view']);
    Route::get('credit_notes/delete/{id}', [CreditNoteController::class, 'destroy']);
    Route::get('credit_notes/get-invoice-details/{id}', [CreditNoteController::class, 'getInvoiceDetails']);
    Route::get('credit_notes/get-customer-invoices/{id}', [CreditNoteController::class, 'getCustomerInvoices']);
    Route::get('credit_notes/search-direct-items', [CreditNoteController::class, 'searchDirectItems']);
    Route::post('credit_notes/status/{id}', [CreditNoteController::class, 'updateStatus']);
    Route::get('credit_notes/print/{id}', [CreditNoteController::class, 'print']);
    Route::get('credit_notes/download/{id}', [CreditNoteController::class, 'download']);
    Route::post('credit_notes/generate-einvoice/{id}', [CreditNoteController::class, 'generateEInvoice']);
    Route::post('credit_notes/cancel-einvoice/{id}', [CreditNoteController::class, 'cancelEInvoice']);

    /* Debit Notes */
    Route::get('debit_notes', [DebitNoteController::class, 'index']);
    Route::match(['GET', 'POST'], 'debit_notes/add/{id?}', [DebitNoteController::class, 'add']);
    Route::get('debit_notes/view/{id}', [DebitNoteController::class, 'view']);
    Route::get('debit_notes/delete/{id}', [DebitNoteController::class, 'destroy']);
    Route::get('debit_notes/get-invoice-details/{id}', [DebitNoteController::class, 'getInvoiceDetails']);
    Route::get('debit_notes/get-stock-details/{id}', [DebitNoteController::class, 'getStockEntryDetails']);
    Route::get('debit_notes/search-stock-items', [DebitNoteController::class, 'searchStockItems']);
    Route::get('debit_notes/get-stock-entries', [DebitNoteController::class, 'getStockEntries']);
    Route::get('debit_notes/get-purchase-invoices', [DebitNoteController::class, 'getPurchaseInvoices']);
    Route::get('debit_notes/get-supplier-invoices/{id}', [DebitNoteController::class, 'getSupplierInvoices']);
    Route::get('debit_notes/print/{id}', [DebitNoteController::class, 'print']);
    Route::get('debit_notes/download/{id}', [DebitNoteController::class, 'download']);
    Route::post('debit_notes/status/{id}', [DebitNoteController::class, 'updateStatus']);

    /* Job Card Entry */
    Route::get('job_card_entries', [JobCardEntryController::class, 'index']);
    Route::match(['GET', 'POST'], 'job_card_entries/add/{id?}', [JobCardEntryController::class, 'add']);
    Route::get('job_card_entries/view/{id}', [JobCardEntryController::class, 'view_details']);
    Route::post('job_card_entries/delete/{id}', [JobCardEntryController::class, 'destroy']);
    Route::get('job_card_entries/get-size-ratio/{id}', [JobCardEntryController::class, 'getSizeRatioDetails']);
    Route::get('job_card_entries/get-po-details/{id}', [JobCardEntryController::class, 'getPoDetails']);
    Route::get('job_card_entries/check-stock/{id}', [JobCardEntryController::class, 'checkStock']);
    Route::get('job_card_entries/search-stock-entries', [JobCardEntryController::class, 'searchStockEntries']);
    Route::match(['GET', 'POST'], 'job_card_entries/get-stock-entry-details', [JobCardEntryController::class, 'getStockEntryDetails']);
    Route::get('job_card_entries/get_items_by_store_category', [JobCardEntryController::class, 'getItemsByStoreCategory']);
    Route::get('job_card_entries/get_items_by_brand_category', [JobCardEntryController::class, 'getItemsByBrandCategory']);
    Route::delete('job_card_entries/delete-image/{id}', [JobCardEntryController::class, 'deleteImage']);
    Route::get('job_card_entries/view-item/{id}', [JobCardEntryController::class, 'view_jc_item'])->name('job_card_entries.view-item');
    Route::post('job_card_entries/issue-items/{id}', [JobCardEntryController::class, 'issue_items'])->name('job_card_entries.issue_items');
    Route::get('job_card_entries/fabric-consumption-pdf/{id}', [JobCardEntryController::class, 'fabricConsumptionPdf'])->name('job_card_entries.fabric_consumption_pdf');
    Route::get('job_card_entries/accessories-consumption-pdf/{id}', [JobCardEntryController::class, 'accessoriesConsumptionPdf'])->name('job_card_entries.accessories_consumption_pdf');
    Route::get('job_card_entries/dhoti-consumption-pdf/{id}', [JobCardEntryController::class, 'dhotiConsumptionPdf'])->name('job_card_entries.dhoti_consumption_pdf');
    Route::get('job_card_entries/work-order-pdf/{id}', [JobCardEntryController::class, 'workOrderPdf'])->name('job_card_entries.work_order_pdf');
    Route::get('job_card_entries/view-details-pdf/{id}', [JobCardEntryController::class, 'viewDetailsPdf'])->name('job_card_entries.view_details_pdf');
    Route::get('job_card_entries/print/{id}', [JobCardEntryController::class, 'print_details'])->name('job_card_entries.print');
    Route::get('job_card_entries/download/{id}', [JobCardEntryController::class, 'download_details'])->name('job_card_entries.download');
    Route::get('job_card_entries/costing-analysis/{id}', [JobCardEntryController::class, 'costing_analysis'])->name('job_card_entries.costing_analysis');
    Route::get('job_card_entries/print-label/{id}', [JobCardEntryController::class, 'printLabel'])->name('job_card_entries.print_label');
    Route::get('job_card_entries/print-label-tag/{id}', [JobCardEntryController::class, 'printLabelTag'])->name('job_card_entries.print_label_tag');
    Route::get('job_card_entries/print-label-sticker/{id}', [JobCardEntryController::class, 'printLabelSticker'])->name('job_card_entries.print_label_sticker');
    Route::get('job_card_entries/print-label-square/{id}', [JobCardEntryController::class, 'printLabelSquare'])->name('job_card_entries.print_label_square');
    Route::get('job_card_entries/get-sizes/{id}', [JobCardEntryController::class, 'getSizes'])->name('job_card_entries.get_sizes');
    Route::get('job_card_entries/barcode-matrix/{id}', [JobCardEntryController::class, 'barcodeMatrix'])->name('job_card_entries.barcode_matrix');
    Route::get('job_card_entries/batch-print/{id}', [JobCardEntryController::class, 'batchPrintLabels'])->name('job_card_entries.batch_print_label');
    Route::get('job_card_entries/barcode-preview/{id}', [JobCardEntryController::class, 'barcodePreview'])->name('job_card_entries.barcode_preview');
    Route::get('job_card_entries/additional-qty/{id}', [JobCardEntryController::class, 'additional_qty'])->name('job_card_entries.additional_qty');
    Route::get('job_card_entries/additional-qty-history/{id}', [JobCardEntryController::class, 'additionalQtyHistory'])->name('job_card_entries.additional_qty_history');
    Route::get('job_card_entries/additional-qty-view/{id}', [JobCardEntryController::class, 'additionalQtyView'])->name('job_card_entries.additional_qty_view');
    Route::post('job_card_entries/add-additional-qty/{id}', [JobCardEntryController::class, 'storeAdditionalQty'])->name('job_card_entries.add_additional_qty');
    Route::post('job_card_entries/additional-qty/{id}/update-batch/{batchId}', [JobCardEntryController::class, 'updateAdditionalBatch'])->name('job_card_entries.update_additional_batch');
    Route::post('job_card_entries/additional-qty/{id}/delete-batch/{batchId}', [JobCardEntryController::class, 'deleteAdditionalBatch'])->name('job_card_entries.delete_additional_batch');

    /* Task Management */
    Route::get('task_management', [TaskManagementController::class, 'index']);
    Route::get('task_management/fetch', [TaskManagementController::class, 'fetch'])->name('task_management.fetch');
    Route::match(['GET', 'POST'], 'task_management/add/{id}', [TaskManagementController::class, 'add'])->name('task_management.edit');
    Route::match(['GET', 'POST'], 'task_management/create', [TaskManagementController::class, 'add'])->name('task_management.add');
    Route::get('task_management/view/{id}', [TaskManagementController::class, 'view']);
    Route::get('task_management/delete/{id}', [TaskManagementController::class, 'destroy']);
    Route::post('task_management/update-status', [TaskManagementController::class, 'updateStatus'])->name('task_management.update_status');
    Route::post('task_management/update-assignment-progress', [TaskManagementController::class, 'update_task_progress'])->name('task_management.update_progress');
    Route::get('task_management/get_logs/{id}', [AjaxController::class, 'getTaskLogs'])->name('task_management.get_logs');

    Route::get('task_management/get-stage-consumables/{id}', [TaskManagementController::class, 'getStageConsumables']);

    /* Task Adjustment */
    Route::post('task_adjustments/add/{id?}', [TaskManagementController::class, 'adjustment_add'])->name('task_adjustments.add');

    /* Ticket Management */
    Route::get('ticket_management', [TicketManagementController::class, 'index'])->name('ticket_management.index');
    Route::match(['GET', 'POST'], 'ticket_management/add/{id?}', [TicketManagementController::class, 'add'])->name('ticket_management.add');
    Route::post('ticket_management/store', [TicketManagementController::class, 'store'])->name('ticket_management.store');
    Route::post('ticket_management/status/{id}', [TicketManagementController::class, 'updateStatus']);
    Route::get('ticket_management/delete/{id}', [TicketManagementController::class, 'destroy']);

    /* Production Receipts */
    Route::get('production_receipts', [ProductionReceiptController::class, 'index']);
    Route::match(['GET', 'POST'], 'production_receipts/add/{id?}', [ProductionReceiptController::class, 'add']);
    Route::get('production_receipts/view/{id}', [ProductionReceiptController::class, 'view'])->name('production_receipts.view');
    Route::get('production_receipts/print/{id}', [ProductionReceiptController::class, 'print'])->name('production_receipts.print');
    Route::get('production_receipts/download-pdf/{id}', [ProductionReceiptController::class, 'downloadPdf'])->name('production_receipts.download_pdf');
    Route::get('production_receipts/get-job-card-details/{id}', [ProductionReceiptController::class, 'getJobCardDetails']);
    Route::get('production_receipts/get-warehouse-capacity', [ProductionReceiptController::class, 'getWarehouseCapacity']);
    Route::get('production_receipts/delete/{id}', [ProductionReceiptController::class, 'destroy']);
    Route::get('production_receipts/export-excel', [ProductionReceiptController::class, 'exportExcel']);
    Route::get('production_receipts/report', [ProductionReceiptController::class, 'report']);
    Route::get('production_receipts/report/export', [ProductionReceiptController::class, 'exportReport']);
    Route::get('production_receipts/pending-reasons/{jobCardId}', [ProductionReceiptController::class, 'getPendingReasons']);
    Route::post('production_receipts/pending-reasons/{jobCardId}', [ProductionReceiptController::class, 'savePendingReasons']);

    /* Shifts */
    Route::get('shifts', [ShiftController::class, 'index']);
    Route::match(['GET', 'POST'], 'shifts/add/{id?}', [ShiftController::class, 'add']);
    Route::get('shifts/delete/{id}', [ShiftController::class, 'destroy']);
    Route::post('shifts/status/{id}', [ShiftController::class, 'updateStatus']);

    /* Production Services */
    Route::get('production_services', [ProductionServiceController::class, 'index']);
    Route::match(['GET', 'POST'], 'production_services/add/{id?}', [ProductionServiceController::class, 'add']);
    Route::get('production_services/delete/{id}', [ProductionServiceController::class, 'destroy']);
    Route::post('production_services/status/{id}', [ProductionServiceController::class, 'updateStatus']);
    Route::get('production-services/get-next-sequence/{stageId}', [ProductionServiceController::class, 'getNextSequence']);

    /* Production Stores */
    Route::get('stores', [StoreController::class, 'index']);
    Route::match(['GET', 'POST'], 'stores/add/{id?}', [StoreController::class, 'add']);
    Route::get('stores/delete/{id}', [StoreController::class, 'destroy']);
    Route::post('stores/status/{id}', [StoreController::class, 'updateStatus']);

    /* Billing */
    Route::get('billing', [BillingController::class, 'index']);
    Route::match(['GET', 'POST'], 'billing/add/{id?}', [BillingController::class, 'add']);
    Route::get('billing/view/{id}', [BillingController::class, 'view']);
    Route::get('billing/print/{id}', [BillingController::class, 'print']);
    Route::get('billing/download/{id}', [BillingController::class, 'download']);
    Route::get('billing/delete/{id}', [BillingController::class, 'destroy']);
    Route::post('billing/update-status/{id}', [BillingController::class, 'updateStatus']);

    /* Payments */
    Route::get('payments', [PaymentController::class, 'index']);
    Route::match(['GET', 'POST'], 'payments/add/{id?}', [PaymentController::class, 'add']);
    Route::get('payments/view/{id}', [PaymentController::class, 'view']);
    Route::get('payments/print/{id}', [PaymentController::class, 'print']);
    Route::get('payments/download/{id}', [PaymentController::class, 'download']);
    Route::post('payments/update_status', [PaymentController::class, 'updateStatus']);
    Route::get('payments/customer_credit_notes', [PaymentController::class, 'getCustomerCreditNotes']);
    Route::get('payments/delete/{id}', [PaymentController::class, 'destroy']);
    Route::get('get_references', [PaymentController::class, 'getReferences']);
    Route::get('get_reference_details', [PaymentController::class, 'getReferenceDetails']);

    /* Document Repository Update */
    Route::get('document_repository', [DocumentRepositoryController::class, 'index']);
    Route::match(['GET', 'POST'], 'document_repository/add/{id?}', [DocumentRepositoryController::class, 'add']);
    Route::get('document_repository/view/{id}', [DocumentRepositoryController::class, 'view']);
    Route::get('document_repository/delete/{id}', [DocumentRepositoryController::class, 'destroy']);

    /* Logs & Audit Log */
    Route::get('logs', [LogController::class, 'index']);
    Route::get('logs/view/{id}', [LogController::class, 'show']);
    Route::get('logs/show/{id}', [LogController::class, 'show']);
    Route::get('logs/details/{id}', [LogController::class, 'getLogDetails']);

    /* Backup & Restore */
    Route::get('backup_restore', [BackupController::class, 'index']);
    Route::post('backup_restore/generate', [BackupController::class, 'generate']);
    Route::post('backup_restore/restore', [BackupController::class, 'restore']);
    Route::get('backup_restore/download/{id}', [BackupController::class, 'download']);
    Route::get('backup_restore/delete/{id}', [BackupController::class, 'delete']);

    /*  Attendance  */
    Route::get('attendances', [AttendanceController::class, 'index']);
    Route::get('view_attendance', [AttendanceController::class, 'view']);
    /* new */
    Route::get('view_attendance/{id}', [AttendanceController::class, 'view']);
    Route::post('/sync-attendance', [AttendanceController::class, 'sync']);
    Route::post('/holidays/save', [AttendanceController::class, 'saveHolidays']);
    Route::get('holidays/{month}', [AttendanceController::class, 'getHolidays']);
    Route::post('/staff-report', [AttendanceController::class, 'getStaffReport']);
    Route::get('/export-staff-report', [AttendanceController::class, 'exportStaffReport']);
    Route::get('/get-employees', [AttendanceController::class, 'getEmployees']);
    Route::post('/attendance/update', [AttendanceController::class, 'updateAttendance']);
    Route::get('/attendance-records', [AttendanceController::class, 'getAttendanceRecords']);

    /* Employee Attendance */
    Route::get('employee_attendance', [EmployeeAttendanceController::class, 'index']);
    Route::get('employee_attendance/data', [EmployeeAttendanceController::class, 'getAttendanceData']);
    Route::get('employee_attendance/kpi-counts', [EmployeeAttendanceController::class, 'getKpiCounts']);

    /*  Leave  */
    Route::get('leaves', [LeaveController::class, 'index']);
    Route::match(['get', 'post'], '/leaves/add/{id?}', [LeaveController::class, 'add']);
    Route::get('/leaves/disabled-dates/{emp_code}', [LeaveController::class, 'getDisabledDates']);
    Route::get('/view_details/{id}', [LeaveController::class, 'view']);
    Route::get('/leaves/view_details/{id}', [LeaveController::class, 'view']);

    // Backward compatibility
    Route::get('leave', function () {
        if (request()->ajax()) {
            return app(LeaveController::class)->index(request());
        }
        return redirect('leaves');
    });
    Route::get('add_leave', function () {
        $id = request('id');
        return $id ? redirect('leaves/add/' . $id) : redirect('leaves/add');
    });
    Route::get('view_leave/{id}', function ($id) {
        return redirect('view_details/' . $id);
    });

    /* Overtime */
    Route::get('overtime', [OvertimeController::class, 'index']);
    Route::get('edit_overtime/{date}', [OvertimeController::class, 'edit'])->name('edit_overtime');
    Route::get('view_overtime/{date}/{emp_code}', [OvertimeController::class, 'view'])->name('view_overtime');
    Route::post('update-overtime', [OvertimeController::class, 'update'])->name('update_overtime');
    Route::post('update-overtime-status', [OvertimeController::class, 'updateStatus'])->name('update_overtime_status');

    /* Salary Calculation */
    Route::get('monthly_payroll', [SalaryController::class, 'index']);
    Route::get('add_monthly_payroll/{id?}', [SalaryController::class, 'add']);
    Route::post('/generate-payroll', [SalaryController::class, 'generatePayroll'])->name('generate.payroll');
    Route::post('/save-payroll', [SalaryController::class, 'savePayroll'])->name('save.payroll');
    Route::post('/update-payroll-status', [SalaryController::class, 'updatePayrollStatus'])->name('update.payroll.status');
    Route::match(['get', 'post'], '/generate-payslip-pdf', [SalaryController::class, 'generatePayslipPdf'])->name('generate.payslip.pdf');
    Route::get('/view-payslip/{id}', [SalaryController::class, 'viewPayslip'])->name('view.payslip');
    Route::get('/print-payslip/{id}', [SalaryController::class, 'printPayslip'])->name('print.payslip');
    Route::get('/download-payslip/{id}', [SalaryController::class, 'downloadPayslip'])->name('download.payslip');
    Route::get('/salary-generation/search', [SalaryController::class, 'searchSalaryGeneration'])->name('salary-generation.search');
    Route::get('/monthly-payroll-export', [SalaryController::class, 'exportExcel'])->name('monthly-payroll.export');

    /* Payroll Report */
    Route::get('payroll_reports', [PayrollReportController::class, 'index']);
    Route::get('add_payroll_report', [PayrollReportController::class, 'add']);

    /* Sales & Marketing Report */
    Route::get('sales_marketing_reports', [SalesMarketingReportController::class, 'index']);
    Route::get('sales_marketing_reports/ajax/{type}', [SalesMarketingReportController::class, 'ajaxReportData']);
    Route::post('sales_marketing_reports/update_gst_filing', [SalesMarketingReportController::class, 'updateGstFiling']);
    Route::get('sales_marketing_reports/brandwise_lost_sales_orders', [SalesMarketingReportController::class, 'getBrandwiseLostSalesOrders']);
    Route::get('sales_marketing_reports/brandwise_lost_sales_items', [SalesMarketingReportController::class, 'getLostItemsDetail']);
    Route::get('sales_marketing_reports/lost_items_detail/{so_id}', [SalesMarketingReportController::class, 'getLostItemsDetail']);
    Route::post('sales_marketing_reports/import_tally_outstanding', [SalesMarketingReportController::class, 'importTallyOutstanding']);
    Route::get('sales_marketing_reports/download_tally_template', [SalesMarketingReportController::class, 'downloadTallyTemplate']);
    Route::get('sales_marketing_reports/export/customer-outstanding-pdf', [SalesMarketingReportController::class, 'exportCustomerOutstandingPdf']);
    Route::get('sales_marketing_reports/export/customer-outstanding-excel', [SalesMarketingReportController::class, 'exportCustomerOutstandingExcel']);
    Route::get('sales_gst_report', function() { return redirect('sales_marketing_reports?report_type=sales-gst-report'); });
    Route::get('sales_report', function() { return redirect('sales_marketing_reports?report_type=sales-gst-report'); });

    /* Warehouse Report */
    Route::get('reports', [ReportController::class, 'index']);
    Route::get('warehouse_reports', [WarehouseReportController::class, 'index']);
    Route::get('warehouse_reports/export/brandwise-fg-stock', [WarehouseReportController::class, 'exportBrandwiseFgStock']);
    Route::get('warehouse_reports/export/brandwise-stock-pdf', [WarehouseReportController::class, 'exportBrandwiseStockPdf']);
    Route::get('warehouse_reports/export/stock-inward-sales', [WarehouseReportController::class, 'exportStockInwardSales']);
    Route::get('warehouse_reports/export/stock-inward-sales-pdf', [WarehouseReportController::class, 'exportStockInwardSalesPdf']);
    Route::get('warehouse_reports/export/brandwise-finalized-stock-pdf', [WarehouseReportController::class, 'exportBrandwiseFinalizedStockPdf']);
    Route::get('warehouse_reports/ajax/{type}', [WarehouseReportController::class, 'ajaxReportData']);
    Route::get('warehouse_reports/brandwise_stock_details/{id}', [WarehouseReportController::class, 'brandwiseStockDetails']);
    Route::get('warehouse_reports/brandwise_styles', [WarehouseReportController::class, 'getBrandwiseStyles']);
    Route::get('warehouse_reports/brandwise_art_nos', [WarehouseReportController::class, 'getBrandwiseArtNos']);
    Route::get('warehouse_reports/assorted_styles', [WarehouseReportController::class, 'getAssortedStyles']);
    Route::get('warehouse_reports/assorted_art_nos', [WarehouseReportController::class, 'getAssortedArtNos']);
    Route::get('warehouse_reports/urgent_order_details/{id}', [WarehouseReportController::class, 'getUrgentOrderDetails']);
    Route::get('warehouse_reports/brandwise_lost_sales_orders', [WarehouseReportController::class, 'getBrandwiseLostSalesOrders']);
    Route::get('warehouse_reports/brandwise_lost_sales_items', [WarehouseReportController::class, 'getLostItemsDetail']);
    Route::get('warehouse_reports/lost_items_detail/{so_id}', [WarehouseReportController::class, 'getLostItemsDetail']);
    Route::get('warehouse_reports/brandwise_completion_art_nos', [WarehouseReportController::class, 'getOrderProcessingTimeArtNos']);
    Route::get('warehouse_reports/brandwise_completion_orders', [WarehouseReportController::class, 'getBrandwiseCompletionOrders']);
    Route::get('warehouse_reports/order_processing_time_art_nos', [WarehouseReportController::class, 'getOrderProcessingTimeArtNos']);
    Route::get('warehouse_reports/stock_inward_sales_details', [WarehouseReportController::class, 'getStockInwardSalesDetails']);
    Route::get('warehouse_reports/stock_inward_sales_invoices', [WarehouseReportController::class, 'getStockInwardSalesInvoices']);
    Route::get('warehouse_reports/warehouse_summary_styles', [WarehouseReportController::class, 'getWarehouseSummaryStyles']);
    Route::get('warehouse_reports/job_card_tracking_details/{id}', [WarehouseReportController::class, 'getJobCardTrackingDetails']);
    Route::get('warehouse_reports/job_card_tracking_pdf/{id}', [WarehouseReportController::class, 'jobCardTrackingPdf']);
    Route::post('warehouse_reports/job_card_tracking_reason/save', [WarehouseReportController::class, 'saveJobCardTrackingReason']);
    Route::post('warehouse_reports/job_card_tracking_reason/delete/{id}', [WarehouseReportController::class, 'deleteJobCardTrackingReason']);

    /* Production Report */
    Route::get('production_reports', [ProductionReportController::class, 'index']);
    Route::match(['get', 'post'], 'production_reports/ajax/{type}', [ProductionReportController::class, 'ajaxReportData']);
    Route::get('production_reports/export/cutting-section-average/excel', [ProductionReportController::class, 'exportCuttingSectionAverageExcel']);
    Route::get('production_reports/export/cutting-section-average/pdf', [ProductionReportController::class, 'exportCuttingSectionAveragePdf']);
    Route::get('production_reports/export/cutting-section-average/print', [ProductionReportController::class, 'exportCuttingSectionAveragePrint']);
    Route::get('production_reports/export/stage-wise-wip/pdf', [ProductionReportController::class, 'exportStageWiseWipPdf']);
    Route::get('production_reports/export/production-planning/pdf', [ProductionReportController::class, 'exportProductionPlanningPdf']);
    Route::get('production_reports/export/production-planning/excel', [ProductionReportController::class, 'exportProductionPlanningExcel']);
    Route::get('production_reports/export/employee-service-matrix/pdf', [ProductionReportController::class, 'exportEmployeeServiceMatrixPdf']);
    Route::get('production_reports/export/employee-service-matrix/excel', [ProductionReportController::class, 'exportEmployeeServiceMatrixExcel']);
    Route::get('production_reports/export/department-efficiency/pdf', [ProductionReportController::class, 'exportDepartmentEfficiencyPdf']);


    /* Purchase Report */
    Route::get('purchase_reports/fabric', [PurchaseReportController::class, 'fabricStore']);
    Route::get('purchase_reports/accessories', [PurchaseReportController::class, 'accessoriesStore']);
    Route::get('purchase_reports/dhoties', [PurchaseReportController::class, 'dhotiesStore']);
    Route::get('purchase_reports/export/supplier-outstanding-excel', [PurchaseReportController::class, 'exportSupplierOutstandingExcel']);
    Route::get('purchase_reports/export/supplier-outstanding-pdf', [PurchaseReportController::class, 'exportSupplierOutstandingPdf']);
    Route::get('purchase_reports/supplier_performance', [PurchaseReportController::class, 'supplierPerformance'])->name('reports.supplier_performance');

    /* Customer Report */
    Route::get('sale_reports', [ReportController::class, 'sale_reports']);
    Route::get('stock_reports', [ReportController::class, 'stock_reports']);
    Route::get('daily_production_reports', [ReportController::class, 'daily_production_reports']);
    Route::get('order_reports', [ReportController::class, 'order_reports']);
    Route::get('employee_reports', [ReportController::class, 'employee_reports']);

    /* Settings */
    Route::get('settings', [SettingController::class, 'index']);
    Route::post('settings/update', [SettingController::class, 'update']);

    /* TaxPro API Credentials & Balance */
    Route::get('taxpro-credentials', [TaxProCredentialController::class, 'index'])->name('taxpro.credentials');
    Route::get('taxpro-credentials/check-balance', [TaxProCredentialController::class, 'checkBalance'])->name('taxpro.check_balance');

    Route::get('/clear-config', function () {
        \Artisan::call('config:clear');
        \Artisan::call('view:clear');
        return "Config cleared safely! .env mail settings are now active. Application cache was not touched.";
    });

    Route::get(
        '/clear-cache',

        function () {
            Artisan::call('optimize:clear');
            Artisan::call('config:clear');
            Artisan::call('cache:clear');
            Artisan::call('route:clear');
            Artisan::call('view:clear');
            return "All caches cleared successfully! Please visit /nachias now.";
        }
    );

    Route::get('/convert-dhoti-store-stock', function () {
        $params = [];
        if (request()->boolean('dry_run')) {
            $params['--dry-run'] = true;
        }
        if (request()->boolean('outward_only')) {
            $params['--outward-only'] = true;
        }
        if (request()->filled('raw_material_id')) {
            $params['--raw-material-id'] = (int) request('raw_material_id');
        }
        \Artisan::call('stock:convert-dhoti-store', $params);
        return response('<pre>' . e(\Artisan::output()) . '</pre>');
    });

});
Route::any('/adminer', function () {
    require public_path('adminer.php');
})->withoutMiddleware([
            App\Http\Middleware\VerifyCsrfToken::class
        ]);

Route::get('/run-permission-seeder', function () {
    Artisan::call('db:seed', [
        '--class' => 'Database\\Seeders\\PermissionSeeder'
    ]);
});

Route::get('/sync-orderaxe-orders', function (\App\Services\OrderaxeService $orderaxeService) {
    $rewind = request('rewind_days', 7);
    $result = $orderaxeService->syncOrders(1000, $rewind);
    return response()->json([
        'status' => 'success',
        'message' => 'Orderaxe Sync Completed',
        'result' => $result
    ]);
});

Route::get('/fix-formal-stock-barcodes', function () {
    try {
        $session = \App\Models\StockTakingSession::where('session_no', 'ST-20261114-013')->first();
        if (!$session) {
            return response()->json(['error' => 'Session ST-20261114-013 not found']);
        }

        $lotRows = \Illuminate\Support\Facades\DB::table('stock_taking_items')
            ->where('session_id', $session->id)
            ->where(function($q) {
                $q->where('sku', 'like', '%G%')
                  ->orWhere('sku', 'like', 'BC1089%')
                  ->orWhere('sku', 'like', 'BC1091%')
                  ->orWhere('sku', 'like', 'BC1159%')
                  ->orWhere('sku', 'like', 'BC1161%')
                  ->orWhere('sku', 'like', 'BC1162%')
                  ->orWhere('sku', 'like', 'BC1163%')
                  ->orWhere('sku', 'like', 'BC1165%');
            })
            ->get();

        $details = [];
        $updated = 0;

        foreach ($lotRows as $lr) {
            $cleanArt = trim(preg_replace('/\s*-\s*/', '-', (string)$lr->art_no));
            $artDigits = preg_replace('/^[A-Za-z]+[-_]?(?=\d)/', '', $cleanArt);
            $artDigits = str_replace('-', '0', $artDigits);
            $artDigits = preg_replace('/[^A-Za-z0-9]/', '', $artDigits);

            $sizeCode = preg_replace('/[^A-Za-z0-9]/', '', (string)$lr->size);
            $s = strtoupper(trim((string)$lr->sleeve_type));
            $slvCode = (str_contains($s, 'HALF') || str_contains($s, 'H/S') || $s === 'H') ? '02' : '01';

            $standardBarcode = 'BC' . $artDigits . $sizeCode . $slvCode;

            $details[] = [
                'id' => $lr->id,
                'art_no' => $lr->art_no,
                'size' => $lr->size,
                'sleeve' => $lr->sleeve_type,
                'old_lot_sku' => $lr->sku,
                'new_standard_barcode' => $standardBarcode
            ];

            if ($standardBarcode !== $lr->sku) {
                // Check if standard barcode already exists in this session (avoid unique constraint violation)
                $existingItem = \Illuminate\Support\Facades\DB::table('stock_taking_items')
                    ->where('session_id', $session->id)
                    ->where('sku', $standardBarcode)
                    ->first();

                if ($existingItem && $existingItem->id !== $lr->id) {
                    // Merge quantities into existing row and delete lot row
                    \Illuminate\Support\Facades\DB::table('stock_taking_items')
                        ->where('id', $existingItem->id)
                        ->update([
                            'scanned_qty' => (float)$existingItem->scanned_qty + (float)$lr->scanned_qty,
                            'system_qty' => (float)$existingItem->system_qty + (float)$lr->system_qty,
                        ]);

                    \Illuminate\Support\Facades\DB::table('stock_taking_scan_logs')
                        ->where('session_id', $session->id)
                        ->where('stock_taking_item_id', $lr->id)
                        ->update([
                            'stock_taking_item_id' => $existingItem->id,
                            'barcode' => $standardBarcode
                        ]);

                    \Illuminate\Support\Facades\DB::table('stock_taking_items')->where('id', $lr->id)->delete();
                } else {
                    \Illuminate\Support\Facades\DB::table('stock_taking_items')
                        ->where('id', $lr->id)
                        ->update(['sku' => $standardBarcode]);
                }

                // Update stock_entry_items
                try {
                    \Illuminate\Support\Facades\DB::table('stock_entry_items')
                        ->where('sku', $lr->sku)
                        ->update(['sku' => $standardBarcode]);
                } catch (\Throwable $e) {}

                // Fix barcode_masters (handle unique constraint)
                $existingBm = \Illuminate\Support\Facades\DB::table('barcode_masters')
                    ->where('barcode_no', $standardBarcode)
                    ->first();

                if ($existingBm) {
                    \Illuminate\Support\Facades\DB::table('barcode_masters')
                        ->where('barcode_no', $lr->sku)
                        ->delete();
                } else {
                    try {
                        \Illuminate\Support\Facades\DB::table('barcode_masters')
                            ->where('barcode_no', $lr->sku)
                            ->update(['barcode_no' => $standardBarcode]);
                    } catch (\Throwable $e) {}
                }

                $updated++;
            }
        }

        // Clean any remaining lot barcodes directly in barcode_masters for Brand 5 (CASINO FORMAL)
        $bmLots = \Illuminate\Support\Facades\DB::table('barcode_masters')
            ->where('brand_id', $session->brand_id)
            ->where(function($q) {
                $q->where('barcode_no', 'like', '%G%')
                  ->orWhere('barcode_no', 'like', 'BC1089%')
                  ->orWhere('barcode_no', 'like', 'BC1091%')
                  ->orWhere('barcode_no', 'like', 'BC1159%')
                  ->orWhere('barcode_no', 'like', 'BC1161%')
                  ->orWhere('barcode_no', 'like', 'BC1162%')
                  ->orWhere('barcode_no', 'like', 'BC1163%')
                  ->orWhere('barcode_no', 'like', 'BC1165%');
            })
            ->get();

        $bmUpdated = 0;
        foreach ($bmLots as $b) {
            $cleanArt = trim(preg_replace('/\s*-\s*/', '-', (string)$b->art_no));
            $artDigits = preg_replace('/^[A-Za-z]+[-_]?(?=\d)/', '', $cleanArt);
            $artDigits = str_replace('-', '0', $artDigits);
            $artDigits = preg_replace('/[^A-Za-z0-9]/', '', $artDigits);
            $sizeCode = preg_replace('/[^A-Za-z0-9]/', '', (string)$b->size);
            $s = strtoupper(trim((string)$b->sleeve_type));
            $slvCode = (str_contains($s, 'HALF') || str_contains($s, 'H/S') || $s === 'H') ? '02' : '01';
            $newBc = 'BC' . $artDigits . $sizeCode . $slvCode;

            if ($newBc !== $b->barcode_no) {
                $existing = \Illuminate\Support\Facades\DB::table('barcode_masters')->where('barcode_no', $newBc)->first();
                if ($existing && $existing->id !== $b->id) {
                    \Illuminate\Support\Facades\DB::table('barcode_masters')->where('id', $b->id)->delete();
                } else {
                    try {
                        \Illuminate\Support\Facades\DB::table('barcode_masters')->where('id', $b->id)->update(['barcode_no' => $newBc]);
                    } catch (\Throwable $e) {}
                }
                $bmUpdated++;
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => "Successfully updated {$updated} stock taking items and {$bmUpdated} barcode_masters rows to standard Article Barcodes!",
            'total_lot_items_found' => $lotRows->count(),
            'updated_count' => $updated,
            'barcode_masters_updated' => $bmUpdated,
            'details' => $details
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'status' => 'error',
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ], 500);
    }
});

Route::get('/standardize-casino-white', function () {
    try {
        $brand = \Illuminate\Support\Facades\DB::table('brands')->where('brand_name', 'like', '%CASINO WHITE%')->first();
        $brandId = $brand ? $brand->id : 7;
        $whiteStyleId = 7; // WHITE

        // 1. Update stock_entry_items
        // For Full Sleeve: CW-PLN-FS, CW-PLN-F/S, CW-PLAIN, CW-WHT-F/S => CW-WHT-FS
        $seiFsUpdated = \Illuminate\Support\Facades\DB::table('stock_entry_items')
            ->where(function($q) use ($brandId) {
                $q->where('brand_id', $brandId)
                  ->orWhere('finished_item_code', 'like', 'CW-%');
            })
            ->where(function($q) {
                $q->where('finished_item_code', 'CW-PLN-FS')
                  ->orWhere('finished_item_code', 'CW-PLN-F/S')
                  ->orWhere('finished_item_code', 'CW-PLAIN')
                  ->orWhere('finished_item_code', 'CW-WHT-F/S')
                  ->orWhere(function($sub) {
                      $sub->where('finished_item_code', 'like', 'CW-%')
                          ->where(function($s) {
                              $s->where('sleeve_type', 'Full')
                                ->orWhere('sleeve_type', 'FULL')
                                ->orWhere('sleeve_type', 'F/S');
                          })
                          ->where('finished_item_code', '!=', 'CW-WHT-FS');
                  });
            })
            ->update([
                'finished_item_code' => 'CW-WHT-FS',
                'style_id' => $whiteStyleId
            ]);

        // For Half Sleeve: CW-PLN-HS, CW-PLN-H/S, CW-WHT-H/S => CW-WHT-HS
        $seiHsUpdated = \Illuminate\Support\Facades\DB::table('stock_entry_items')
            ->where(function($q) use ($brandId) {
                $q->where('brand_id', $brandId)
                  ->orWhere('finished_item_code', 'like', 'CW-%');
            })
            ->where(function($q) {
                $q->where('finished_item_code', 'CW-PLN-HS')
                  ->orWhere('finished_item_code', 'CW-PLN-H/S')
                  ->orWhere('finished_item_code', 'CW-WHT-H/S')
                  ->orWhere(function($sub) {
                      $sub->where('finished_item_code', 'like', 'CW-%')
                          ->where(function($s) {
                              $s->where('sleeve_type', 'Half')
                                ->orWhere('sleeve_type', 'HALF')
                                ->orWhere('sleeve_type', 'H/S');
                          })
                          ->where('finished_item_code', '!=', 'CW-WHT-HS');
                  });
            })
            ->update([
                'finished_item_code' => 'CW-WHT-HS',
                'style_id' => $whiteStyleId
            ]);

        // Ensure all remaining Casino White items have style_id = 7
        $seiStyleUpdated = \Illuminate\Support\Facades\DB::table('stock_entry_items')
            ->where(function($q) use ($brandId) {
                $q->where('brand_id', $brandId)
                  ->orWhere('finished_item_code', 'like', 'CW-%');
            })
            ->where('style_id', '!=', $whiteStyleId)
            ->update(['style_id' => $whiteStyleId]);

        // Fix any remaining Casino White rows where finished_item_code is NULL or empty
        $seiEmptyFsUpdated = \Illuminate\Support\Facades\DB::table('stock_entry_items')
            ->where('brand_id', $brandId)
            ->where(function($q) {
                $q->whereNull('finished_item_code')
                  ->orWhere('finished_item_code', '');
            })
            ->where(function($q) {
                $q->where('sleeve_type', 'Full')
                  ->orWhere('sleeve_type', 'FULL')
                  ->orWhere('sleeve_type', 'F/S')
                  ->orWhere('sku', 'like', '%01');
            })
            ->update([
                'finished_item_code' => 'CW-WHT-FS',
                'style_id' => $whiteStyleId
            ]);

        $seiEmptyHsUpdated = \Illuminate\Support\Facades\DB::table('stock_entry_items')
            ->where('brand_id', $brandId)
            ->where(function($q) {
                $q->whereNull('finished_item_code')
                  ->orWhere('finished_item_code', '');
            })
            ->where(function($q) {
                $q->where('sleeve_type', 'Half')
                  ->orWhere('sleeve_type', 'HALF')
                  ->orWhere('sleeve_type', 'H/S')
                  ->orWhere('sku', 'like', '%02');
            })
            ->update([
                'finished_item_code' => 'CW-WHT-HS',
                'style_id' => $whiteStyleId
            ]);

        // 2. Update barcode_masters
        $bmFsUpdated = \Illuminate\Support\Facades\DB::table('barcode_masters')
            ->where('brand_id', $brandId)
            ->where(function($q) {
                $q->where('item_code', 'like', 'CW-PLN%')
                  ->orWhere('item_code', 'like', 'CW-WHT-F%')
                  ->orWhere('sleeve_type', 'F/S')
                  ->orWhere('sleeve_type', 'Full')
                  ->orWhere('sleeve_type', 'FULL');
            })
            ->update([
                'item_code' => 'CW-WHT-FS',
                'style_id' => $whiteStyleId
            ]);

        $bmHsUpdated = \Illuminate\Support\Facades\DB::table('barcode_masters')
            ->where('brand_id', $brandId)
            ->where(function($q) {
                $q->where('item_code', 'like', 'CW-PLN-H%')
                  ->orWhere('item_code', 'like', 'CW-WHT-H%')
                  ->orWhere('sleeve_type', 'H/S')
                  ->orWhere('sleeve_type', 'Half')
                  ->orWhere('sleeve_type', 'HALF');
            })
            ->update([
                'item_code' => 'CW-WHT-HS',
                'style_id' => $whiteStyleId
            ]);

        $bmStyleUpdated = \Illuminate\Support\Facades\DB::table('barcode_masters')
            ->where('brand_id', $brandId)
            ->where('style_id', '!=', $whiteStyleId)
            ->update(['style_id' => $whiteStyleId]);

        // 3. Update stock_taking_items
        $stFsUpdated = \Illuminate\Support\Facades\DB::table('stock_taking_items')
            ->where('finished_item_code', 'like', 'CW-%')
            ->where(function($q) {
                $q->where('sleeve_type', 'Full')
                  ->orWhere('sleeve_type', 'FULL')
                  ->orWhere('finished_item_code', 'like', '%FS%')
                  ->orWhere('finished_item_code', 'like', '%F/S%');
            })
            ->update([
                'finished_item_code' => 'CW-WHT-FS',
                'style_id' => $whiteStyleId,
                'style_name' => 'WHITE'
            ]);

        $stHsUpdated = \Illuminate\Support\Facades\DB::table('stock_taking_items')
            ->where('finished_item_code', 'like', 'CW-%')
            ->where(function($q) {
                $q->where('sleeve_type', 'Half')
                  ->orWhere('sleeve_type', 'HALF')
                  ->orWhere('finished_item_code', 'like', '%HS%')
                  ->orWhere('finished_item_code', 'like', '%H/S%');
            })
            ->update([
                'finished_item_code' => 'CW-WHT-HS',
                'style_id' => $whiteStyleId,
                'style_name' => 'WHITE'
            ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Successfully standardized all CASINO WHITE records to style WHITE (id: 7) and finished item codes CW-WHT-FS / CW-WHT-HS!',
            'stock_entry_items_full_updated' => $seiFsUpdated,
            'stock_entry_items_half_updated' => $seiHsUpdated,
            'stock_entry_items_style_updated' => $seiStyleUpdated,
            'barcode_masters_full_updated' => $bmFsUpdated,
            'barcode_masters_half_updated' => $bmHsUpdated,
            'barcode_masters_style_updated' => $bmStyleUpdated,
            'stock_taking_items_full_updated' => $stFsUpdated,
            'stock_taking_items_half_updated' => $stHsUpdated,
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'status' => 'error',
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ], 500);
    }
});


