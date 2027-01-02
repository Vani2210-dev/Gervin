<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\AiapplicationController;
use App\Http\Controllers\AuthenticationController;
use App\Http\Controllers\ChartController;
use App\Http\Controllers\ComponentspageController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FormsController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TableController;
use App\Http\Controllers\UsersController;
use App\Http\Controllers\CryptocurrencyController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\WoodBoardController;
use App\Http\Controllers\CncTemplateController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\AccountingController;
use App\Http\Controllers\ElectronicInvoiceController;
use App\Http\Controllers\TaxProductController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\QrCodeGeneratorController;
use App\Http\Controllers\OrderSequenceController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\ManufactureStepController;
use App\Http\Controllers\DispatchPackageController;
use App\Http\Controllers\DeliveryPackageController;
use App\Http\Controllers\PackingPackageController;
use App\Http\Controllers\QrScanController;
use App\Http\Controllers\QrDamageReportController;
use App\Http\Controllers\CustomerPaymentController;
use App\Http\Controllers\GlassPriceController;
use App\Http\Controllers\MinLatePriceController;
use App\Http\Controllers\MarketGroupController;
use App\Http\Controllers\PressingOrderController;

Route::middleware(['auth'])->group(function () {
    Route::controller(DashboardController::class)->group(function () {
        Route::get('/', 'index')->name('index');
    });

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
});

// PWA Assets (fallback nếu webroot public_html tách riêng khỏi thư mục public của git)
Route::get('/manifest.json', function () {
    $path = file_exists(base_path('public/manifest.json')) ? base_path('public/manifest.json') : public_path('manifest.json');
    if (file_exists($path)) {
        return response()->file($path, ['Content-Type' => 'application/manifest+json; charset=utf-8']);
    }
    return response()->json([
        'id' => '/',
        'name' => 'Phần mềm Gỗ Gervin',
        'short_name' => 'Gỗ Gervin',
        'start_url' => '/',
        'scope' => '/',
        'display' => 'standalone',
        'background_color' => '#ffffff',
        'theme_color' => '#ffffff',
        'icons' => [
            ['src' => '/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => '/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
            ['src' => '/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => '/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ],
    ], 200, ['Content-Type' => 'application/manifest+json; charset=utf-8']);
});

Route::get('/sw.js', function () {
    $path = file_exists(base_path('public/sw.js')) ? base_path('public/sw.js') : public_path('sw.js');
    $content = file_exists($path)
        ? file_get_contents($path)
        : "self.addEventListener('install',()=>self.skipWaiting());self.addEventListener('activate',e=>e.waitUntil(self.clients.claim()));self.addEventListener('fetch',e=>{if(e.request.method!=='GET')return;e.respondWith(fetch(e.request));});";
    return response($content, 200, [
        'Content-Type' => 'application/javascript; charset=utf-8',
        'Service-Worker-Allowed' => '/',
        'Cache-Control' => 'no-cache, no-store, must-revalidate',
    ]);
});

Route::get('/{icon}', function (string $icon) {
    $path = file_exists(base_path('public/' . $icon)) ? base_path('public/' . $icon) : public_path($icon);
    abort_unless(file_exists($path), 404);
    return response()->file($path, [
        'Content-Type' => 'image/png',
        'Cache-Control' => 'public, max-age=86400',
    ]);
})->where('icon', 'icon-192\.png|icon-512\.png|apple-touch-icon\.png');

Route::controller(HomeController::class)->group(function () {
    Route::get('calendar-Main','calendarMain')->name('calendarMain');
    Route::get('chatempty','chatempty')->name('chatempty');
    Route::get('chat-message','chatMessage')->name('chatMessage');
    Route::get('chat-profile','chatProfile')->name('chatProfile');
    Route::get('email','email')->name('email');
    Route::get('faq','faq')->name('faq');
    Route::get('gallery','gallery')->name('gallery');
    Route::get('image-upload','imageUpload')->name('imageUpload');
    Route::get('kanban','kanban')->name('kanban');
    Route::get('page-error','pageError')->name('pageError');
    Route::get('pricing','pricing')->name('pricing');
    Route::get('starred','starred')->name('starred');
    Route::get('terms-condition','termsCondition')->name('termsCondition');
    Route::get('veiw-details','veiwDetails')->name('veiwDetails');
    Route::get('widgets','widgets')->name('widgets');
});

// aiApplication
Route::prefix('aiapplication')->group(function () {
    Route::controller(AiapplicationController::class)->group(function () {
        Route::get('/code-generator', 'codeGenerator')->name('codeGenerator');
        Route::get('/code-generatornew', 'codeGeneratorNew')->name('codeGeneratorNew');
        Route::get('/image-generator','imageGenerator')->name('imageGenerator');
        Route::get('/text-generator','textGenerator')->name('textGenerator');
        Route::get('/text-generatornew','textGeneratorNew')->name('textGeneratorNew');
        Route::get('/video-generator','videoGenerator')->name('videoGenerator');
        Route::get('/voice-generator','voiceGenerator')->name('voiceGenerator');
    });
});

// Authentication (legacy redirects to Breeze routes)
Route::prefix('authentication')->group(function () {
    Route::get('/sign-in', function () {
        return redirect()->route('login');
    })->name('signin');
    Route::get('/sign-up', function () {
        return redirect()->route('register');
    })->name('signup');
    Route::get('/forgot-password', function () {
        return redirect()->route('password.request');
    })->name('forgotPassword');
});

// chart
Route::prefix('chart')->group(function () {
    Route::controller(ChartController::class)->group(function () {
        Route::get('/column-chart', 'columnChart')->name('columnChart');
        Route::get('/line-chart', 'lineChart')->name('lineChart');
        Route::get('/pie-chart', 'pieChart')->name('pieChart');
    });
});

// Componentpage
Route::prefix('componentspage')->group(function () {
    Route::controller(ComponentspageController::class)->group(function () {
        Route::get('/alert', 'alert')->name('alert');
        Route::get('/avatar', 'avatar')->name('avatar');
        Route::get('/badges', 'badges')->name('badges');
        Route::get('/button', 'button')->name('button');
        Route::get('/calendar', 'calendar')->name('calendar');
        Route::get('/card', 'card')->name('card');
        Route::get('/carousel', 'carousel')->name('carousel');
        Route::get('/colors', 'colors')->name('colors');
        Route::get('/dropdown', 'dropdown')->name('dropdown');
        Route::get('/imageupload', 'imageUpload')->name('imageUpload');
        Route::get('/list', 'list')->name('list');
        Route::get('/pagination', 'pagination')->name('pagination');
        Route::get('/progress', 'progress')->name('progress');
        Route::get('/radio', 'radio')->name('radio');
        Route::get('/star-rating', 'starRating')->name('starRating');
        Route::get('/switch', 'switch')->name('switch');
        Route::get('/tabs', 'tabs')->name('tabs');
        Route::get('/tags', 'tags')->name('tags');
        Route::get('/tooltip', 'tooltip')->name('tooltip');
        Route::get('/typography', 'typography')->name('typography');
        Route::get('/videos', 'videos')->name('videos');
    });
});

// Cryptocurrency
Route::prefix('cryptocurrency')->group(function () {
    Route::controller(CryptocurrencyController::class)->group(function () {
        Route::get('/wallet','wallet')->name('wallet');
    });
});

// Dashboard
Route::middleware(['auth'])->prefix('dashboard')->group(function () {
    Route::controller(DashboardController::class)->group(function () {
        Route::get('/index', 'index')->name('index');
        Route::get('/index-2', 'index2')->name('index2');
        Route::get('/index-3', 'index3')->name('index3');
        Route::get('/index-4', 'index4')->name('index4');
        Route::get('/index-5','index5')->name('index5');
        Route::get('/index-6','index6')->name('index6');
        Route::get('/index-7','index7')->name('index7');
        Route::get('/index-8','index8')->name('index8');
        Route::get('/index-9','index9')->name('index9');
    });
});

// Forms
Route::prefix('forms')->group(function () {
    Route::controller(FormsController::class)->group(function () {
        Route::get('/form', 'form')->name('form');
        Route::get('/form-layout', 'formLayout')->name('formLayout');
        Route::get('/form-validation', 'formValidation')->name('formValidation');
        Route::get('/wizard', 'wizard')->name('wizard');
    });
});

// Invoice
Route::prefix('invoice')->group(function () {
    Route::controller(InvoiceController::class)->group(function () {
        Route::get('/invoice-add', 'invoiceAdd')->name('invoiceAdd');
        Route::get('/invoice-edit', 'invoiceEdit')->name('invoiceEdit');
        Route::get('/invoice-list', 'invoiceList')->name('invoiceList');
        Route::get('/invoice-preview', 'invoicePreview')->name('invoicePreview');
    });
});

// Settings
Route::prefix('settings')->group(function () {
    Route::controller(SettingsController::class)->group(function () {
        Route::get('/company', 'company')->name('company');
        Route::get('/currencies', 'currencies')->name('currencies');
        Route::get('/language', 'language')->name('language');
        Route::get('/notification', 'notification')->name('notification');
        Route::get('/notification-alert', 'notificationAlert')->name('notificationAlert');
        Route::get('/payment-gateway', 'paymentGateway')->name('paymentGateway');
        Route::get('/theme', 'theme')->name('theme');
    });
});

// Table
Route::prefix('table')->group(function () { 
    Route::controller(TableController::class)->group(function () {
        Route::get('/table-basic', 'tableBasic')->name('tableBasic');
        Route::get('/table-data', 'tableData')->name('tableData');
    });
});

// Users
Route::middleware(['auth'])->prefix('users')->group(function () {
    Route::controller(UsersController::class)->group(function () {
        Route::get('/', 'index')->name('users.index');
        Route::get('/add', 'create')->name('users.create');
        Route::post('/', 'store')->name('users.store');
        Route::get('/users-grid', 'usersGrid')->name('usersGrid');
        Route::get('/view-profile', 'viewProfile')->name('viewProfile');
        Route::post('/view-profile', 'updateProfile')->name('updateProfile');
        Route::get('/{user}/edit', 'edit')->name('users.edit');
        Route::put('/{user}', 'update')->name('users.update');
        Route::delete('/{user}', 'destroy')->name('users.destroy');
        Route::get('/{user}/avatar', 'avatar')->name('users.avatar');
        Route::get('/{user}', 'show')->name('users.show');
    });
});

// Roles
Route::middleware(['auth'])->resource('roles', RoleController::class);

// Media
Route::middleware(['auth'])->prefix('media')->name('media.')->group(function () {
    Route::get('/', [MediaController::class, 'index'])->name('index');
    Route::post('/', [MediaController::class, 'store'])->name('store');
    Route::post('/folder', [MediaController::class, 'createFolder'])->name('folder');
    Route::delete('/{filename}', [MediaController::class, 'destroy'])->name('destroy')->where('filename', '.*');
    Route::get('/serve/{filename}', [MediaController::class, 'serve'])->name('serve')->where('filename', '.*');
    Route::get('/download/{filename}', [MediaController::class, 'download'])->name('download')->where('filename', '.*');
});


// Wood Boards
Route::middleware(['auth'])->group(function () {
    Route::get('wood-boards/board-info', [WoodBoardController::class, 'getBoardInfo'])->name('wood_boards.board_info');
    Route::post('wood-boards/quick-update-stock', [WoodBoardController::class, 'quickUpdateStock'])->name('wood_boards.quick_update_stock');
    Route::post('wood-boards/{woodBoard}/toggle-grain', [WoodBoardController::class, 'toggleGrain'])->name('wood_boards.toggle_grain');
    Route::post('wood-boards/import', [WoodBoardController::class, 'import'])->name('wood_boards.import');
    Route::post('wood-boards/sync-inventory', [WoodBoardController::class, 'syncFromInventory'])->name('wood_boards.sync_inventory');
    Route::resource('wood-boards', WoodBoardController::class)->names('wood_boards');
    Route::post('wood-board-types/batch', [WoodBoardController::class, 'batchUpdate'])->name('wood_board_types.batch_update');
    Route::post('wood-board-types', [WoodBoardController::class, 'storeType'])->name('wood_board_types.store');
    Route::put('wood-board-types/{type}', [WoodBoardController::class, 'updateType'])->name('wood_board_types.update');
    Route::delete('wood-board-types/{type}', [WoodBoardController::class, 'destroyType'])->name('wood_board_types.destroy');
    Route::post('wood-board-price-groups/batch', [WoodBoardController::class, 'batchUpdatePriceGroups'])->name('wood_board_price_groups.batch_update');
    Route::resource('cnc-templates', CncTemplateController::class)->names('cnc_templates');

    // Glass Prices
    Route::post('glass-prices/import', [GlassPriceController::class, 'import'])->name('glass_prices.import');
    Route::resource('glass-prices', GlassPriceController::class)->names('glass_prices');

    // Min-late Prices & Service Combos
    Route::get('minlate-prices/export', [MinLatePriceController::class, 'export'])->name('minlate_prices.export');
    Route::post('minlate-prices/import', [MinLatePriceController::class, 'import'])->name('minlate_prices.import');
    Route::post('minlate-prices/combos/sync-prices', [MinLatePriceController::class, 'syncComboPrices'])->name('minlate_prices.combos.sync_prices');
    Route::post('minlate-prices/combos', [MinLatePriceController::class, 'storeCombo'])->name('minlate_prices.combos.store');
    Route::put('minlate-prices/combos/{combo}', [MinLatePriceController::class, 'updateCombo'])->name('minlate_prices.combos.update');
    Route::delete('minlate-prices/combos/{combo}', [MinLatePriceController::class, 'destroyCombo'])->name('minlate_prices.combos.destroy');
    Route::get('api/order-service-combos', [MinLatePriceController::class, 'getCombosApi'])->name('minlate_prices.combos.api');
    Route::resource('minlate-prices', MinLatePriceController::class)->names('minlate_prices');
});

// QR Code & Measurement API
Route::prefix('qrcode')->name('qrcode.')->group(function () {
    Route::get('/', [QrCodeGeneratorController::class, 'index'])->name('index');
    Route::post('/', [QrCodeGeneratorController::class, 'storeMeasurement'])->name('store');
    Route::match(['get', 'post'], '/measurement', [QrCodeGeneratorController::class, 'storeMeasurement'])->name('measurement');
    Route::match(['get', 'post'], '/measure', [QrCodeGeneratorController::class, 'storeMeasurement'])->name('measure');
    Route::get('/measurements', [QrCodeGeneratorController::class, 'measurementsList'])->name('measurements.list');
    Route::get('/{code}', [QrCodeGeneratorController::class, 'lookupByParam'])->name('lookup.param')->where('code', '.*');
});

// Cho phép thiết bị đo POST trực tiếp về processes/qc để ghi nhận kết quả QC cho tấm
Route::match(['get', 'post'], '/processes/qc/measurement', [QrCodeGeneratorController::class, 'storeMeasurement'])->name('processes.qc.measurement');
Route::post('/processes/qc', [QrCodeGeneratorController::class, 'storeMeasurement'])->name('processes.qc.store_measurement');

// Inventory & Warehouses (KiotViet / MISA Architecture)
Route::middleware(['auth'])->prefix('warehouses')->name('inventory.')->group(function () {
    // 0. Sơ đồ Quy trình Kho (MISA Workflow)
    Route::get('/workflow', [InventoryController::class, 'workflow'])->name('workflow');

    // 1. Dashboard & Materials (Tồn kho & Hàng hóa)
    Route::get('/', [InventoryController::class, 'index'])->name('index');
    Route::post('/materials', [InventoryController::class, 'storeMaterial'])->name('materials.store');
    Route::put('/materials/{material}', [InventoryController::class, 'updateMaterial'])->name('materials.update');
    Route::delete('/materials/{material}', [InventoryController::class, 'destroyMaterial'])->name('materials.destroy');
    Route::get('/materials/{material}/stock-card', [InventoryController::class, 'stockCard'])->name('materials.stock-card');
    Route::get('/export-stock', [InventoryController::class, 'exportStock'])->name('export-stock');
    Route::post('/import-stock', [InventoryController::class, 'importStock'])->name('import-stock');

    Route::get('/orders/{order}/supplies', [InventoryController::class, 'orderSupplies'])->name('orders.supplies');

    // 2. Receipts (Phiếu Nhập kho - PNK)
    Route::get('/receipts', [InventoryController::class, 'receipts'])->name('receipts.index');
    Route::get('/receipts/create', [InventoryController::class, 'createReceipt'])->name('receipts.create');
    Route::post('/receipts', [InventoryController::class, 'storeReceipt'])->name('receipts.store');
    Route::get('/receipts/{receipt}', [InventoryController::class, 'showReceipt'])->name('receipts.show');
    Route::get('/receipts/{receipt}/edit', [InventoryController::class, 'editReceipt'])->name('receipts.edit');
    Route::put('/receipts/{receipt}', [InventoryController::class, 'updateReceipt'])->name('receipts.update');
    Route::get('/receipts/{receipt}/print', [InventoryController::class, 'printReceipt'])->name('receipts.print');
    Route::delete('/receipts/{receipt}', [InventoryController::class, 'destroyReceipt'])->name('receipts.destroy');

    // 3. Issues (Phiếu Xuất kho - PXK)
    Route::get('/issues', [InventoryController::class, 'issues'])->name('issues.index');
    Route::get('/issues/create', [InventoryController::class, 'createIssue'])->name('issues.create');
    Route::post('/issues', [InventoryController::class, 'storeIssue'])->name('issues.store');
    Route::get('/issues/{issue}', [InventoryController::class, 'showIssue'])->name('issues.show');
    Route::get('/issues/{issue}/edit', [InventoryController::class, 'editIssue'])->name('issues.edit');
    Route::put('/issues/{issue}', [InventoryController::class, 'updateIssue'])->name('issues.update');
    Route::get('/issues/{issue}/print', [InventoryController::class, 'printIssue'])->name('issues.print');
    Route::delete('/issues/{issue}', [InventoryController::class, 'destroyIssue'])->name('issues.destroy');

    // 4. Transfers (Phiếu Chuyển kho - PCK)
    Route::get('/transfers', [InventoryController::class, 'transfers'])->name('transfers.index');
    Route::get('/transfers/create', [InventoryController::class, 'createTransfer'])->name('transfers.create');
    Route::post('/transfers', [InventoryController::class, 'storeTransfer'])->name('transfers.store');
    Route::get('/transfers/{transfer}', [InventoryController::class, 'showTransfer'])->name('transfers.show');
    Route::get('/transfers/{transfer}/print', [InventoryController::class, 'printTransfer'])->name('transfers.print');
    Route::delete('/transfers/{transfer}', [InventoryController::class, 'destroyTransfer'])->name('transfers.destroy');
    Route::get('/warehouses/{warehouse}/materials-json', [InventoryController::class, 'getWarehouseMaterialsJson'])->name('warehouses.materials-json');

    // 5. Stocktakes (Kiểm kê kho - PKK & Cân bằng kho)
    Route::get('/stocktakes', [InventoryController::class, 'stocktakes'])->name('stocktakes.index');
    Route::get('/stocktakes/create', [InventoryController::class, 'createStocktake'])->name('stocktakes.create');
    Route::post('/stocktakes', [InventoryController::class, 'storeStocktake'])->name('stocktakes.store');
    Route::get('/stocktakes/{stocktake}', [InventoryController::class, 'showStocktake'])->name('stocktakes.show');
    Route::post('/stocktakes/{stocktake}/balance', [InventoryController::class, 'balanceStocktake'])->name('stocktakes.balance');
    Route::delete('/stocktakes/{stocktake}', [InventoryController::class, 'destroyStocktake'])->name('stocktakes.destroy');

    // 5. Reports (Báo cáo Xuất-Nhập-Tồn & Ma trận kế toán)
    Route::get('/reports', [InventoryController::class, 'reports'])->name('reports.index');
    Route::get('/reports/export', [InventoryController::class, 'exportReport'])->name('reports.export');
    Route::get('/reports/export-matrix', [InventoryController::class, 'exportMatrixReport'])->name('reports.export-matrix');

    // 6. Warehouses List (Danh sách Kho)
    Route::get('/list', [InventoryController::class, 'warehouseList'])->name('warehouses.index');
    Route::post('/list', [InventoryController::class, 'storeWarehouse'])->name('warehouses.store');
    Route::put('/list/{warehouse}', [InventoryController::class, 'updateWarehouse'])->name('warehouses.update');
    Route::delete('/list/{warehouse}', [InventoryController::class, 'destroyWarehouse'])->name('warehouses.destroy');
});

// Alias route for backwards compatibility
Route::get('warehouses-redirect', function() {
    return redirect()->route('inventory.index');
})->name('warehouses.index');

// Suppliers & Payables (Quản lý Nhà cung cấp & Công nợ)
Route::middleware(['auth'])->group(function () {
    Route::get('suppliers/check-code', [SupplierController::class, 'checkCode'])->name('suppliers.check-code');
    Route::get('suppliers/export', [SupplierController::class, 'exportExcel'])->name('suppliers.export');
    Route::get('suppliers/{supplier}/receipts/export', [SupplierController::class, 'exportReceiptsExcel'])->name('suppliers.receipts.export');
    Route::get('suppliers/{supplier}/payments/export', [SupplierController::class, 'exportPaymentsExcel'])->name('suppliers.payments.export');
    Route::post('suppliers/quick-create', [SupplierController::class, 'quickCreate'])->name('suppliers.quick-create');
    Route::post('suppliers/quick-store', [SupplierController::class, 'quickStore'])->name('suppliers.quick-store');
    Route::post('suppliers/{supplier}/payments', [SupplierController::class, 'storePayment'])->name('suppliers.payments.store');
    Route::put('suppliers/{supplier}/payments/{payment}', [SupplierController::class, 'updatePayment'])->name('suppliers.payments.update');
    Route::delete('suppliers/{supplier}/payments/{payment}', [SupplierController::class, 'destroyPayment'])->name('suppliers.payments.destroy');
    Route::resource('suppliers', SupplierController::class)->names('suppliers');
});

// Customers
Route::middleware(['auth'])->group(function () {
    Route::get('customers/check-code', [CustomerController::class, 'checkCode'])->name('customers.check-code');
    Route::get('customers/excel-values', [CustomerController::class, 'excelValues'])->name('customers.excel-values');
    Route::get('customers/export', [CustomerController::class, 'exportExcel'])->name('customers.export');
    Route::get('customers/ledgers/export', [CustomerController::class, 'exportBulkLedgersExcel'])->name('customers.ledgers.export');
    Route::get('customers/import-template', [CustomerController::class, 'downloadImportTemplate'])->name('customers.import-template');
    Route::post('customers/import', [CustomerController::class, 'import'])->name('customers.import');
    Route::post('customers/apply-snapshot-debt', [CustomerController::class, 'applySnapshotDebt'])->name('customers.apply-snapshot-debt');
    Route::post('customers/bulk-apply-monthly-discount', [CustomerController::class, 'bulkApplyMonthlyDiscount'])->name('customers.bulk-apply-monthly-discount');
    Route::get('customers/sync-monthly-discount-preview', [CustomerController::class, 'syncMonthlyDiscountPreview'])->name('customers.sync-monthly-discount.preview');
    Route::post('customers/sync-monthly-discount-apply', [CustomerController::class, 'syncMonthlyDiscountApply'])->name('customers.sync-monthly-discount.apply');
    Route::get('customers/{customer}/ledger/export', [CustomerController::class, 'exportLedgerExcel'])->name('customers.ledger.export');
    Route::get('customers/{customer}/orders/export', [CustomerController::class, 'exportOrdersExcel'])->name('customers.orders.export');
    Route::get('customers/{customer}/payments/export', [CustomerController::class, 'exportPaymentsExcel'])->name('customers.payments.export');
    Route::resource('customers', CustomerController::class)->names('customers');
    Route::post('customers/{customer}/toggle-retail', [CustomerController::class, 'toggleRetail'])->name('customers.toggle-retail');
    Route::post('customers/{customer}/toggle-special', [CustomerController::class, 'toggleSpecial'])->name('customers.toggle-special');
    Route::get('customers/{customer}/overview', [CustomerController::class, 'overview'])->name('customers.overview');
    Route::post('customers/quick-create', [CustomerController::class, 'quickCreate'])->name('customers.quick-create');
    Route::post('customers/{customer}/monthly-discount-policy', [CustomerController::class, 'saveMonthlyDiscountPolicy'])->name('customers.monthly-discount-policy.save');
    Route::post('customers/{customer}/default-discount', [CustomerController::class, 'saveDefaultDiscount'])->name('customers.default-discount.save');
    Route::post('customers/{customer}/apply-monthly-discount', [CustomerController::class, 'applyMonthlyDiscount'])->name('customers.apply-monthly-discount');
    Route::post('customers/{customer}/cancel-monthly-discount', [CustomerController::class, 'cancelMonthlyDiscount'])->name('customers.cancel-monthly-discount');
    Route::post('customers/{customer}/rebuild-debts', [CustomerController::class, 'rebuildDebts'])->name('customers.rebuild-debts');

    // Market Groups (Nhóm thị trường)
    Route::post('market-groups/delegations', [MarketGroupController::class, 'storeDelegation'])->name('market-groups.delegations.store');
    Route::put('market-groups/delegations/{delegation}', [MarketGroupController::class, 'updateDelegation'])->name('market-groups.delegations.update');
    Route::post('market-groups/delegations/{delegation}/toggle', [MarketGroupController::class, 'toggleDelegation'])->name('market-groups.delegations.toggle');
    Route::delete('market-groups/delegations/{delegation}', [MarketGroupController::class, 'destroyDelegation'])->name('market-groups.delegations.destroy');
    Route::resource('market-groups', MarketGroupController::class)->parameters(['market-groups' => 'marketGroup'])->names('market-groups');
    Route::post('market-groups/{marketGroup}/users', [MarketGroupController::class, 'assignUsers'])->name('market-groups.assign-users');
    Route::post('market-groups/{marketGroup}/customers', [MarketGroupController::class, 'assignCustomers'])->name('market-groups.assign-customers');
    Route::delete('market-groups/{marketGroup}/customers/{customer}', [MarketGroupController::class, 'removeCustomer'])->name('market-groups.remove-customer');
    Route::get('market-groups/{marketGroup}/customers-data', [MarketGroupController::class, 'customersData'])->name('market-groups.customers-data');
});

// Orders
Route::middleware(['auth'])->group(function () {
    // Sắp xếp đơn hàng (phải đặt TRƯỚC Route::resource('orders') để không bị dính orders/{order})
    Route::get('orders/sequence', [OrderSequenceController::class, 'index'])->name('orders.sequence');
    Route::get('orders/sequence/export', [OrderSequenceController::class, 'export'])->name('orders.sequence.export');
    Route::get('orders/sequence/{order}/progress', [OrderSequenceController::class, 'orderProgress'])->name('orders.sequence.progress');
    Route::post('orders/sequence/{order}/prioritize', [OrderSequenceController::class, 'prioritize'])->name('orders.sequence.prioritize');
    Route::get('orders/production-plan', function () {
        return redirect()->route('orders.sequence', request()->query());
    })->name('orders.production-plan');
    Route::post('orders/production-plan/{order}/prioritize', [OrderSequenceController::class, 'prioritize'])->name('orders.production-plan.prioritize');

    // Chuyển hướng tương thích cho URL cũ
    Route::get('manufactures/sequence', function () {
        return redirect()->route('orders.sequence', request()->query());
    })->name('manufactures.sequence');
    Route::get('manufactures/sequence/export', function () {
        return redirect()->route('orders.sequence.export', request()->query());
    })->name('manufactures.sequence.export');

    Route::get('orders/export', [OrderController::class, 'exportExcel'])->name('orders.export');
    Route::get('orders/excel-values', [OrderController::class, 'excelValues'])->name('orders.excel-values');
    Route::get('orders/check-code', [OrderController::class, 'checkCode'])->name('orders.check-code');
    Route::match(['POST', 'PUT'], 'orders/preview-live', [OrderController::class, 'previewLive'])->name('orders.preview-live');
    Route::get('orders/bulk-complete/preview', [OrderController::class, 'bulkCompletePreview'])->name('orders.bulk-complete.preview');
    Route::post('orders/bulk-complete', [OrderController::class, 'bulkComplete'])->name('orders.bulk-complete');
    Route::resource('orders', OrderController::class)->names('orders');
    Route::post('orders/bulk-destroy', [OrderController::class, 'bulkDestroy'])->name('orders.bulk-destroy');
    Route::post('orders/bulk-export-data', [OrderController::class, 'bulkExportData'])->name('orders.bulk-export-data');
    Route::get('orders/create/{type}', [OrderController::class, 'createByType'])->name('orders.create.type');
    Route::post('orders/discard-draft', [OrderController::class, 'discardDraft'])->name('orders.discard-draft');
    Route::post('orders/{order}/update-status', [OrderController::class, 'updateStatus'])->name('orders.update-status');
    Route::post('orders/{order}/force-complete', [OrderController::class, 'forceComplete'])->name('orders.force-complete');
    Route::post('orders/{order}/update-type', [OrderController::class, 'updateType'])->name('orders.update-type');
    Route::get('orders/{order}/production-stats', [OrderController::class, 'productionStats'])->name('orders.production-stats');
    Route::get('orders/image/{filename}', [OrderController::class, 'serveImage'])->name('orders.image');
    Route::post('orders/{order}/create-rework', [OrderController::class, 'createReworkOrder'])->name('orders.create-rework');
    Route::post('orders/{order}/create-warranty', [OrderController::class, 'createWarrantyOrder'])->name('orders.create-warranty');
    Route::get('orders/{order}/rework-create', [OrderController::class, 'reworkCreateForm'])->name('orders.rework-create');
    Route::get('orders/{order}/warranty-create', [OrderController::class, 'warrantyCreateForm'])->name('orders.warranty-create');
    Route::get('orders/{order}/reuse-create', [OrderController::class, 'reuseCreateForm'])->name('orders.reuse-create');
    Route::get('orders/{order}/preview', [OrderController::class, 'preview'])->name('orders.preview');
    Route::get('orders/{order}/print-handwritten', [OrderController::class, 'printHandwritten'])->name('orders.print-handwritten');
    Route::get('orders/{order}/print-labels', [OrderController::class, 'printLabels'])->name('orders.print-labels');
    Route::post('orders/{order}/create-additional', [OrderController::class, 'createAdditionalOrder'])->name('orders.create-additional');
    Route::get('orders/{order}/additional-create', [OrderController::class, 'additionalCreateForm'])->name('orders.additional-create');
    Route::post('orders/{order}/confirm-board-return', [OrderController::class, 'confirmBoardReturn'])->name('orders.confirm-board-return');
    
    // Lưu cài đặt cảnh báo deadline vào cache
    Route::post('orders/save-deadline-setting', [OrderController::class, 'saveDeadlineSetting'])->name('orders.save-deadline-setting');

    // Customer Payments
    Route::post('customers/{customer}/payments', [CustomerPaymentController::class, 'store'])->name('customers.payments.store');
    Route::put('customers/{customer}/payments/{payment}', [CustomerPaymentController::class, 'update'])->name('customers.payments.update');
    Route::delete('customers/{customer}/payments/{payment}', [CustomerPaymentController::class, 'destroy'])->name('customers.payments.destroy');

    // Customer History (Lịch sử chỉnh sửa thông tin khách hàng)
    Route::get('customers/{customer}/histories', [CustomerController::class, 'getHistories'])->name('customers.histories');

    // Customer Care Logs (Đi thị trường / Nhật ký chăm sóc)
    Route::get('customers/{customer}/care-logs', [\App\Http\Controllers\CustomerCareLogController::class, 'index'])->name('customers.care-logs.index');
    Route::post('customers/{customer}/care-logs', [\App\Http\Controllers\CustomerCareLogController::class, 'store'])->name('customers.care-logs.store');
    Route::delete('customers/{customer}/care-logs/{careLog}', [\App\Http\Controllers\CustomerCareLogController::class, 'destroy'])->name('customers.care-logs.destroy');
});

// Manufacture Steps / Processes
Route::middleware(['auth'])->prefix('processes')->name('processes.')->group(function () {
    Route::get('/cnc', [ManufactureStepController::class, 'cnc'])->name('cnc');
    Route::get('/cnc-don', [ManufactureStepController::class, 'cncSingle'])->name('cnc-don');
    Route::get('/cnc-doi', [ManufactureStepController::class, 'cncDouble'])->name('cnc-doi');
    Route::get('/cnc/product-status', [ManufactureStepController::class, 'getCncProductStatus'])->name('cnc.product-status');
    Route::post('/cnc/complete', [ManufactureStepController::class, 'completeCnc'])->name('cnc.complete');
    Route::get('/pressing', [ManufactureStepController::class, 'pressing'])->name('pressing');
    Route::post('/pressing/complete', [ManufactureStepController::class, 'completePressing'])->name('pressing.complete');
    Route::get('/plate-export', [ManufactureStepController::class, 'plateExport'])->name('plate-export');
    Route::post('/plate-export/complete', [ManufactureStepController::class, 'completePlateExport'])->name('plate-export.complete');
    Route::get('/daily-inventory-preview', [ManufactureStepController::class, 'dailyInventoryPreview'])->name('daily-inventory.preview');
    Route::post('/daily-inventory-voucher', [ManufactureStepController::class, 'storeDailyInventoryVoucher'])->name('daily-inventory.store');
    Route::get('/pressing/orders', [PressingOrderController::class, 'index'])->name('pressing.orders.index');
    Route::post('/pressing/orders', [PressingOrderController::class, 'store'])->name('pressing.orders.store');
    Route::get('/pressing/orders/{pressingOrder}', [PressingOrderController::class, 'show'])->name('pressing.orders.show');
    Route::get('/pressing/orders/{pressingOrder}/print-labels', [PressingOrderController::class, 'printLabels'])->name('pressing.orders.print-labels');
    Route::delete('/pressing/orders/{pressingOrder}', [PressingOrderController::class, 'destroy'])->name('pressing.orders.destroy');
    Route::get('/edge-banding', [ManufactureStepController::class, 'edgeBanding'])->name('edge-banding');
    Route::get('/edge-banding/product-status', [ManufactureStepController::class, 'getEdgeBandingProductStatus'])->name('edge-banding.product-status');
    Route::post('/edge-banding/complete', [ManufactureStepController::class, 'completeEdgeBanding'])->name('edge-banding.complete');
    Route::get('/finishing', [ManufactureStepController::class, 'finishing'])->name('finishing');
    Route::get('/finishing/product-status', [ManufactureStepController::class, 'getFinishingProductStatus'])->name('finishing.product-status');
    Route::post('/finishing/complete', [ManufactureStepController::class, 'completeFinishing'])->name('finishing.complete');
    Route::get('/qc', [ManufactureStepController::class, 'qc'])->name('qc');
    Route::get('/qc/product-info', [ManufactureStepController::class, 'getProductInfo'])->name('qc.product-info');
    Route::post('/qc/complete', [ManufactureStepController::class, 'completeQc'])->name('qc.complete');
    Route::get('/{step}/orders/{orderId}/plates', [ManufactureStepController::class, 'orderPlates'])
        ->where('step', 'pressing|plate-export|cnc|cnc-don|cnc-doi|edge-banding|finishing|qc')
        ->whereNumber('orderId')
        ->name('step.order-plates');
    Route::get('/packing', [PackingPackageController::class, 'index'])->name('packing');
    Route::post('/packing', [PackingPackageController::class, 'store'])->name('packing.store');
    Route::post('/packing/scan-order', [PackingPackageController::class, 'scanByOrder'])->name('packing.scan-order');
    // Zebra Printer Integration for Packing Labels
    Route::get('/packing/printer/settings', [PackingPackageController::class, 'getPrinterSettings'])->name('packing.printer.settings');
    Route::post('/packing/printer/settings', [PackingPackageController::class, 'savePrinterSettings'])->name('packing.printer.save-settings');
    Route::post('/packing/printer/check', [PackingPackageController::class, 'checkPrinterConnection'])->name('packing.printer.check');
    Route::post('/packing/printer/simple-test', [PackingPackageController::class, 'printSimpleTest'])->name('packing.printer.simple-test');
    Route::post('/packing/printer/exit-diagnostics', [PackingPackageController::class, 'exitDiagnostics'])->name('packing.printer.exit-diagnostics');
    Route::post('/packing/printer/recover-zpl', [PackingPackageController::class, 'recoverZpl'])->name('packing.printer.recover-zpl');
    Route::get('/packing/printer/history', [PackingPackageController::class, 'getPrinterHistory'])->name('packing.printer.history');
    Route::get('/packing/{package}/print-data', [PackingPackageController::class, 'getPackagePrintDataJson'])->name('packing.print-data');
    Route::post('/packing/{package}/print-zebra', [PackingPackageController::class, 'printZebra'])->name('packing.print-zebra');
    Route::get('/packing/{package}', [PackingPackageController::class, 'show'])->name('packing.show');
    Route::get('/packing/{package}/print', [PackingPackageController::class, 'print'])->name('packing.print');
    Route::post('/packing/{package}/items', [PackingPackageController::class, 'storeItem'])->name('packing.items.store');
    Route::delete('/packing/{package}/items/{item}', [PackingPackageController::class, 'destroyItem'])->name('packing.items.destroy');
    Route::post('/packing/{package}/complete', [PackingPackageController::class, 'complete'])->name('packing.complete');
    Route::post('/packing/{package}/reopen', [PackingPackageController::class, 'reopen'])->name('packing.reopen');
    Route::put('/packing/{package}', [PackingPackageController::class, 'update'])->name('packing.update');
    Route::delete('/packing/{package}', [PackingPackageController::class, 'destroy'])->name('packing.destroy');
    Route::get('/dispatch', [DispatchPackageController::class, 'index'])->name('dispatch');
    Route::post('/dispatch/check', [DispatchPackageController::class, 'preview'])->name('dispatch.check');
    Route::post('/dispatch/confirm', [DispatchPackageController::class, 'confirm'])->name('dispatch.confirm');
    Route::post('/dispatch/bulk-confirm', [DispatchPackageController::class, 'bulkConfirm'])->name('dispatch.bulk-confirm');
    Route::get('/delivery', [DeliveryPackageController::class, 'index'])->name('delivery');
    Route::post('/delivery/check', [DeliveryPackageController::class, 'preview'])->name('delivery.check');
    Route::post('/delivery/confirm', [DeliveryPackageController::class, 'confirm'])->name('delivery.confirm');
    Route::post('/delivery/bulk-confirm', [DeliveryPackageController::class, 'bulkConfirm'])->name('delivery.bulk-confirm');

    // QR Devices Configuration & Log Dashboard
    Route::get('/qr-scans', [QrScanController::class, 'index'])->name('qr-scans');
    Route::get('/qr-scans/export-pdf', [QrScanController::class, 'exportPdf'])->name('qr-scans.export-pdf');
    Route::post('/qr-scans/config-commands', [QrScanController::class, 'updateConfigCommands'])->name('qr-scans.update-config-commands');
    Route::post('/qr-scans/config-commands/reset', [QrScanController::class, 'resetConfigCommands'])->name('qr-scans.reset-config-commands');
    Route::post('/qr-scans/devices/{device}', [QrScanController::class, 'updateDevice'])->name('qr-scans.update-device');
    Route::delete('/qr-scans/devices/{device}', [QrScanController::class, 'deleteDevice'])->name('qr-scans.delete-device');

    // Báo cáo mã QR bị rách / mờ / hỏng ngoài xưởng
    Route::get('/qr-reports', [QrDamageReportController::class, 'index'])->name('qr-reports.index');
    Route::get('/qr-reports/lookup', [QrDamageReportController::class, 'lookup'])->name('qr-reports.lookup');
    Route::get('/qr-reports/photo/{filename}', [QrDamageReportController::class, 'servePhoto'])->name('qr-reports.photo')->where('filename', '.*');
    Route::post('/qr-reports', [QrDamageReportController::class, 'store'])->name('qr-reports.store');
    Route::post('/qr-reports/{report}/resolve', [QrDamageReportController::class, 'resolve'])->name('qr-reports.resolve');
    Route::post('/qr-reports/{report}/reopen', [QrDamageReportController::class, 'reopen'])->name('qr-reports.reopen');
    Route::delete('/qr-reports/{report}', [QrDamageReportController::class, 'destroy'])->name('qr-reports.destroy');
});

// Public API Endpoint for physical QR/barcode scanner devices
Route::match(['get', 'post'], '/scan', [QrScanController::class, 'receiveScan'])->name('qr-scans.receive');

// Public API Endpoints for local Zebra Print Agent (Máy tính tại xưởng)
Route::prefix('processes/packing/printer/agent')->group(function () {
    Route::post('/poll', [PackingPackageController::class, 'agentPoll'])->name('processes.packing.printer.agent.poll');
    Route::post('/ack', [PackingPackageController::class, 'agentAck'])->name('processes.packing.printer.agent.ack');
    Route::get('/job/{id}', [PackingPackageController::class, 'getAgentJobStatus'])->name('processes.packing.printer.agent.job');
    Route::get('/status', [PackingPackageController::class, 'getAgentStatus'])->name('processes.packing.printer.agent.status');
    Route::get('/download', [PackingPackageController::class, 'downloadAgentScript'])->name('processes.packing.printer.agent.download');
    Route::get('/download-kill', [PackingPackageController::class, 'downloadKillAgentScript'])->name('processes.packing.printer.agent.download_kill');
});

// DC Stock (Kho tấm dư sau cắt CNC)
use App\Http\Controllers\DcStockController;
Route::middleware(['auth'])->prefix('dc-stocks')->name('dc-stocks.')->group(function () {
    Route::get('/', [DcStockController::class, 'index'])->name('index');
    Route::post('/', [DcStockController::class, 'store'])->name('store');
    Route::post('/batch', [DcStockController::class, 'batchStore'])->name('batch-store');
    Route::post('/normalize-types', [DcStockController::class, 'normalizeTypes'])->name('normalize-types');
    Route::post('/sync-wood-boards', [DcStockController::class, 'syncWoodBoards'])->name('sync-wood-boards');
    Route::post('/import', [DcStockController::class, 'import'])->name('import');
    Route::get('/export', [DcStockController::class, 'export'])->name('export');
    Route::put('/{dcStock}', [DcStockController::class, 'update'])->name('update');
    Route::delete('/{dcStock}', [DcStockController::class, 'destroy'])->name('destroy');
    Route::patch('/{dcStock}/status', [DcStockController::class, 'updateStatus'])->name('update-status');
});

// Báo cáo doanh thu (Revenue Report)
use App\Http\Controllers\RevenueReportController;
Route::middleware(['auth'])->prefix('reports')->name('reports.')->group(function () {
    Route::get('/revenue', [RevenueReportController::class, 'index'])->name('revenue');
    Route::get('/revenue/export', [RevenueReportController::class, 'export'])->name('revenue.export');
    Route::get('/revenue/yearly-summary/export', [RevenueReportController::class, 'exportYearlySummary'])->name('revenue.yearly-summary.export');
    Route::get('/collections', [RevenueReportController::class, 'collections'])->name('collections');
    Route::get('/collections/export', [RevenueReportController::class, 'exportCollections'])->name('collections.export');
    Route::post('/revenue/target', [RevenueReportController::class, 'saveTarget'])->name('revenue.target');
    Route::get('/revenue/get-target', [RevenueReportController::class, 'getTarget'])->name('revenue.get-target');
});

// Kế toán (Thu, Chi tiền - độc lập công nợ khách hàng)
Route::middleware(['auth'])->prefix('accounting')->name('accounting.')->group(function () {
    Route::get('/', [AccountingController::class, 'index'])->name('index');
    Route::get('/excel-values', [AccountingController::class, 'excelValues'])->name('excel-values');
    Route::get('/export', [AccountingController::class, 'export'])->name('export');
    Route::get('/sample', [AccountingController::class, 'downloadSample'])->name('sample');
    Route::post('/import', [AccountingController::class, 'import'])->name('import');
    Route::post('/relink-customers', [AccountingController::class, 'relinkCustomers'])->name('relink-customers');
    Route::post('/', [AccountingController::class, 'store'])->name('store');
    Route::put('/{voucher}', [AccountingController::class, 'update'])->name('update');
    Route::delete('/bulk-destroy', [AccountingController::class, 'bulkDestroy'])->name('bulk-destroy');
    Route::delete('/{voucher}', [AccountingController::class, 'destroy'])->name('destroy');
});

// Hóa đơn điện tử (Viettel V-Invoice)
Route::middleware(['auth'])->prefix('invoices')->name('invoices.')->group(function () {
    Route::get('/', [ElectronicInvoiceController::class, 'index'])->name('index');
    Route::match(['GET', 'POST'], '/prepare', [ElectronicInvoiceController::class, 'prepare'])->name('prepare');
    Route::get('/lookup-tax-code', [ElectronicInvoiceController::class, 'lookupTaxCode'])->name('lookup-tax-code');
    Route::post('/save-customer-tax', [ElectronicInvoiceController::class, 'saveCustomerTax'])->name('save-customer-tax');
    Route::get('/tax-products', [TaxProductController::class, 'index'])->name('tax-products.index');
    Route::post('/tax-products', [TaxProductController::class, 'store'])->name('tax-products.store');
    Route::post('/tax-products/bulk-destroy', [TaxProductController::class, 'bulkDestroy'])->name('tax-products.bulk-destroy');
    Route::post('/tax-products/upsert', [TaxProductController::class, 'upsertAjax'])->name('tax-products.upsert');
    Route::post('/tax-products/import', [TaxProductController::class, 'import'])->name('tax-products.import');
    Route::get('/tax-products/export', [TaxProductController::class, 'export'])->name('tax-products.export');
    Route::put('/tax-products/{taxProduct}', [TaxProductController::class, 'update'])->name('tax-products.update')->whereNumber('taxProduct');
    Route::delete('/tax-products/{taxProduct}', [TaxProductController::class, 'destroy'])->name('tax-products.destroy')->whereNumber('taxProduct');
    Route::post('/preview-draft', [ElectronicInvoiceController::class, 'previewDraft'])->name('preview-draft');
    Route::post('/save-draft', [ElectronicInvoiceController::class, 'saveDraft'])->name('save-draft');
    Route::post('/issue', [ElectronicInvoiceController::class, 'issue'])->name('issue');
    Route::post('/settings', [ElectronicInvoiceController::class, 'saveSettings'])->name('settings');
    Route::post('/templates', [ElectronicInvoiceController::class, 'getTemplates'])->name('templates');
    Route::get('/{invoice}/pdf', [ElectronicInvoiceController::class, 'downloadPdf'])->name('pdf');
    Route::post('/{invoice}/cancel-draft', [ElectronicInvoiceController::class, 'cancelDraft'])->name('cancel-draft');
});

// Quản lý Xe & Nhật ký đổ dầu
use App\Http\Controllers\VehicleController;
Route::middleware(['auth'])->group(function () {
    Route::post('vehicles/expenses/batch', [VehicleController::class, 'storeExpensesBatch'])->name('vehicles.expenses.batch');
    Route::post('vehicles/expenses/import', [VehicleController::class, 'importExpenses'])->name('vehicles.expenses.import');
    Route::get('vehicles/expenses/export', [VehicleController::class, 'exportExpenses'])->name('vehicles.expenses.export');
    Route::get('vehicles/expenses/template', [VehicleController::class, 'downloadExpenseTemplate'])->name('vehicles.expenses.template');
    Route::post('vehicles/expenses/ocr-image', [VehicleController::class, 'ocrExpensesImage'])->name('vehicles.expenses.ocr');
    Route::put('vehicles/expenses/{expense}', [VehicleController::class, 'updateExpense'])->name('vehicles.expenses.update');
    Route::delete('vehicles/expenses/{expense}', [VehicleController::class, 'destroyExpense'])->name('vehicles.expenses.destroy');
    Route::resource('vehicles', VehicleController::class)->names('vehicles');
    Route::post('vehicles/{vehicle}/fuel-logs', [VehicleController::class, 'storeFuelLog'])->name('vehicles.fuel-logs.store');
    Route::put('vehicles/{vehicle}/fuel-logs/{fuelLog}', [VehicleController::class, 'updateFuelLog'])->name('vehicles.fuel-logs.update');
    Route::delete('vehicles/{vehicle}/fuel-logs/{fuelLog}', [VehicleController::class, 'destroyFuelLog'])->name('vehicles.fuel-logs.destroy');
});

// Quản lý Thông báo (Notification Module & API)
use App\Http\Controllers\NotificationController;
Route::middleware(['auth'])->group(function () {
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications', [NotificationController::class, 'store'])->name('notifications.store');
    Route::post('notifications/settings', [NotificationController::class, 'saveSettings'])->name('notifications.settings');
    Route::delete('notifications/{id}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
    
    // API cho Navbar chuông & Polling realtime
    Route::get('api/notifications', [NotificationController::class, 'apiIndex'])->name('api.notifications.index');
    Route::post('api/notifications/{id}/read', [NotificationController::class, 'apiMarkAsRead'])->name('api.notifications.mark-read');
    Route::post('api/notifications/read-all', [NotificationController::class, 'apiMarkAllAsRead'])->name('api.notifications.read-all');
});

// Trợ lý AI Doanh nghiệp Gervin Wood (OpenRouter AI)
use App\Http\Controllers\AiController;
Route::middleware(['auth'])->prefix('ai')->name('ai.')->group(function () {
    Route::get('/', [AiController::class, 'index'])->name('index');
    Route::post('/chat', [AiController::class, 'chat'])->name('chat');
    Route::get('/context', [AiController::class, 'contextApi'])->name('context');
});
Route::middleware(['auth'])->group(function () {
    Route::post('api/ai/chat', [AiController::class, 'chat'])->name('api.ai.chat');
    Route::get('api/ai/context', [AiController::class, 'contextApi'])->name('api.ai.context');
});


// Tiện ích chạy migration trực tiếp từ web (hỗ trợ cập nhật database server)
Route::get('/run-migrate', function () {
    try {
        \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
        $output = \Illuminate\Support\Facades\Artisan::output();
        return response('<pre style="background:#1e1e2e;color:#a6e3a1;padding:20px;border-radius:8px;font-family:monospace;font-size:14px;"><strong>[MIGRATION SUCCESS]</strong><br>' . htmlspecialchars($output ?: 'Database is up to date. No pending migrations.') . '</pre>');
    } catch (\Throwable $e) {
        return response('<pre style="background:#1e1e2e;color:#f38ba8;padding:20px;border-radius:8px;font-family:monospace;font-size:14px;"><strong>[MIGRATION ERROR]</strong><br>' . htmlspecialchars($e->getMessage()) . '</pre>', 500);
    }
});

require __DIR__.'/auth.php';
