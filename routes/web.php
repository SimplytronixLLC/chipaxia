<?php

use App\Http\Controllers\Admin\BackgroundWorkerMonitorController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ErpController;
use App\Http\Controllers\Admin\HarvestController;
use App\Http\Controllers\Admin\ImportController as AdminImportController;
use App\Http\Controllers\Admin\MedhorynController;
use App\Http\Controllers\Admin\MedhorynImportController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\PartCandidateController;
use App\Http\Controllers\Admin\PartController as AdminPartController;
use App\Http\Controllers\Admin\QuotationApprovalController;
use App\Http\Controllers\Admin\QuotationEmailController;
use App\Http\Controllers\Admin\QuotationPdfController;
use App\Http\Controllers\Admin\QuotationSyncController;
use App\Http\Controllers\Admin\QuotationTaxController;
use App\Http\Controllers\Admin\ReplacementController as AdminReplacementController;
use App\Http\Controllers\Admin\SalesQuotationController;
use App\Http\Controllers\Admin\SourcingLogController as AdminSourcingLogController;
use App\Http\Controllers\Admin\SourcingRequestController as AdminSourcingRequestController;
use App\Http\Controllers\Admin\StockOfferController;
use App\Http\Controllers\Admin\StockSubmissionController as AdminStockSubmissionController;
use App\Http\Controllers\Admin\SupplierOfferController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ModelController;
use App\Http\Controllers\PartController;
use App\Http\Controllers\ReplacementController;
use App\Http\Controllers\SeoDirectoryController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SourcingRequestController;
use App\Http\Controllers\StockSubmissionController;
use App\Http\Controllers\SurplusController;
use App\Http\Controllers\VendorFinanceController;
use App\Http\Controllers\VendorNetworkController;
use App\Http\Controllers\VendorOrderController;
use App\Http\Controllers\WatchlistController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap.index');
Route::get('/sitemap-static.xml', [SitemapController::class, 'static'])->name('sitemap.static');
Route::get('/sitemap-products-{page}.xml', [SitemapController::class, 'products'])->whereNumber('page')->name('sitemap.products');

Route::get('/directory/{type}', [SeoDirectoryController::class, 'index'])->whereIn('type', ['manufacturers', 'categories'])->name('seo.directory.index');
Route::get('/directory/{type}/{name}', [SeoDirectoryController::class, 'show'])->whereIn('type', ['manufacturers', 'categories'])->name('seo.directory.show');

Route::get('/', [HomeController::class, 'index'])->name('home');

// Homepage part number search
Route::post('/parts/search', [PartController::class, 'search'])->middleware('throttle:10,1,parts-search')->name('parts.search');
Route::get('/parts/{slug}', [PartController::class, 'show'])->name('parts.show');

// Verified sourcing catalog, anonymous OEM surplus & drop-in cross references
Route::get('/catalog', [CatalogController::class, 'index'])->name('catalog.index');
Route::get('/catalog/{part}', [CatalogController::class, 'show'])->name('catalog.show');
Route::get('/replacements', [ReplacementController::class, 'index'])->name('replacements.index');
Route::get('/surplus', [SurplusController::class, 'index'])->name('surplus.index');
Route::get('/surplus/{offer}', [SurplusController::class, 'show'])->name('surplus.show');
Route::get('/model', [ModelController::class, 'index'])->name('model');

Route::get('/contact', [ContactController::class, 'create'])->name('contact.create');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,1,contact')->name('contact.store');

// Public RFQ intake & confirmation
Route::get('/rfq', [SourcingRequestController::class, 'create'])->name('rfq.create');
Route::post('/rfq', [SourcingRequestController::class, 'store'])->middleware('throttle:5,1,rfq-store')->name('rfq.store');
Route::get('/rfq/confirmation/{reference}', [SourcingRequestController::class, 'confirmation'])->middleware('signed')->name('rfq.confirmation');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [WorkspaceController::class, 'index'])->name('dashboard');
    Route::get('requests', [SourcingRequestController::class, 'index'])->name('requests.index');
    Route::get('requests/{sourcingRequest}', [SourcingRequestController::class, 'show'])->name('requests.show');
    Route::post('catalog/{part}/watch', [WatchlistController::class, 'toggle'])->name('catalog.watch');

    // Approved stockists and distributors only (checked in the controller).
    Route::get('my-stock', [StockSubmissionController::class, 'index'])->name('stock.index');
    Route::post('my-stock', [StockSubmissionController::class, 'store'])->middleware('throttle:20,1,stock-store')->name('stock.store');
    Route::post('my-stock/import', [StockSubmissionController::class, 'import'])->middleware('throttle:5,1,stock-import')->name('stock.import');
});

Route::middleware(['auth', 'verified', 'admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('notifications', [NotificationController::class, 'index'])->middleware('throttle:30,1,admin-notices')->name('notifications.index');
        Route::post('notifications/preferences', [NotificationController::class, 'update'])->middleware('throttle:10,1,admin-notice-settings');
        Route::post('notifications/read', [NotificationController::class, 'read'])->middleware('throttle:10,1,admin-notice-read');
        Route::get('erp/notifications', [ErpController::class, 'notifications'])->middleware('throttle:30,1,erp-notifications')->name('erp.notifications');
        Route::get('erp', [ErpController::class, 'index'])->middleware('throttle:10,1,erp-health')->name('erp.index');

        Route::post('erp/runs/{run}/approve-contact', [ErpController::class, 'approveContact'])->whereNumber('run')->middleware('throttle:5,1,erp-approval')->name('erp.approve-contact');

        Route::post('erp/runs/{run}/resolve-stalled', [ErpController::class, 'resolveStalled'])->whereNumber('run')->middleware('throttle:5,1,erp-stalled');
        Route::post('erp/mappings/{mapping}/recover-contact', [ErpController::class, 'recoverMissingContact'])->whereNumber('mapping')->middleware('throttle:5,1,erp-recover-contact');
        Route::post('erp/mappings/{mapping}/recover', [ErpController::class, 'recoverMapping'])->whereNumber('mapping')->middleware('throttle:5,1,erp-recover')->name('erp.recover-mapping');
        Route::post('erp/rfqs/{rfq}/link-existing', [ErpController::class, 'linkExisting'])->whereNumber('rfq')->middleware('throttle:5,1,erp-link')->name('erp.link-existing');
        Route::post('erp/rfqs/{rfq}/correct-identity', [ErpController::class, 'correctIdentity'])->whereNumber('rfq')->middleware('throttle:5,1,erp-identity')->name('erp.correct-identity');
        Route::get('erp/rfqs/{rfq}/compare', [ErpController::class, 'compareCustomer'])->whereNumber('rfq')->middleware('throttle:5,1,erp-compare')->name('erp.compare');
        Route::post('erp/rfqs/{rfq}/queue-missing', [ErpController::class, 'queueMissing'])->whereNumber('rfq')->middleware('throttle:5,1,erp-recovery')->name('erp.queue-missing');
        Route::post('erp/runs/{run}/retry', [ErpController::class, 'retrySkipped'])->whereNumber('run')->middleware('throttle:5,1,erp-retry')->name('erp.retry');

        Route::get('parts-lookup', [AdminPartController::class, 'lookup'])->name('parts.lookup');
        Route::get('parts/{part}/details', [AdminPartController::class, 'details'])->name('parts.details');
        Route::resource('parts', AdminPartController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('replacements', AdminReplacementController::class)->only(['index', 'store', 'destroy']);
        Route::resource('rfqs', AdminSourcingRequestController::class)->only(['index', 'update']);
        Route::get('supplier-offers', [SupplierOfferController::class, 'index'])->middleware('throttle:60,1,supplier-offer-read')->name('supplier-offers.index');
        Route::post('supplier-offers', [SupplierOfferController::class, 'store'])->middleware('throttle:30,1,supplier-offer-write')->name('supplier-offers.store');
        Route::post('supplier-offers/{offer}/reconcile', [SupplierOfferController::class, 'reconcile'])->whereNumber('offer')->middleware('throttle:10,1,supplier-offer-reconcile')->name('supplier-offers.reconcile');
        Route::get('quotations', [SalesQuotationController::class, 'index'])->name('quotations.index');
        Route::post('quotations/{quotation}/email', [QuotationEmailController::class, 'send'])->whereNumber('quotation')->middleware('throttle:5,1')->name('quotations.email');
        Route::post('quotations/{quotation}/approve', [QuotationApprovalController::class, 'approve'])->whereNumber('quotation')->middleware('throttle:10,1')->name('quotations.approve');
        Route::post('quotations/{quotation}/approval-reconcile', [QuotationApprovalController::class, 'reconcile'])->whereNumber('quotation')->middleware('throttle:10,1')->name('quotations.approval-reconcile');
        Route::post('quotations/{quotation}/pdf', [QuotationPdfController::class, 'generate'])->whereNumber('quotation')->middleware('throttle:5,1')->name('quotations.pdf.generate');
        Route::get('quotations/{quotation}/pdf', [QuotationPdfController::class, 'show'])->whereNumber('quotation')->middleware('throttle:30,1')->name('quotations.pdf.show');
        Route::post('quotations/{quotation}/sync', [QuotationSyncController::class, 'store'])->whereNumber('quotation')->middleware('throttle:10,1,quotation-sync')->name('quotations.sync');
        Route::post('quotations/{quotation}/reconcile', [QuotationSyncController::class, 'reconcile'])->whereNumber('quotation')->middleware('throttle:10,1,quotation-reconcile')->name('quotations.reconcile');
        Route::post('quotations/{quotation}/tax', [QuotationTaxController::class, 'update'])->whereNumber('quotation')->middleware('throttle:10,1,quotation-tax')->name('quotations.tax');
        Route::post('quotations', [SalesQuotationController::class, 'store'])->middleware('throttle:10,1,quotation-draft')->name('quotations.store');

        Route::resource('users', AdminUserController::class)->only(['index', 'update']);
        Route::post('submissions/bulk', [AdminStockSubmissionController::class, 'bulk'])->middleware('throttle:10,1,stock-bulk')->name('submissions.bulk');
        Route::resource('submissions', AdminStockSubmissionController::class)->only(['index', 'update']);

        Route::get('candidates', [PartCandidateController::class, 'index'])->name('candidates.index');
        Route::patch('candidates', [PartCandidateController::class, 'update'])->name('candidates.update');

        Route::post('candidates/{candidate}/specs', [PartCandidateController::class, 'specs'])->name('candidates.specs');

        Route::post('candidates/{candidate}/datasheet', [PartCandidateController::class, 'datasheet'])->name('candidates.datasheet');

        Route::post('candidates/accept', [PartCandidateController::class, 'accept'])->name('candidates.accept');
        Route::post('candidates/digikey', [PartCandidateController::class, 'digikey'])->name('candidates.digikey');

        Route::get('harvest', [HarvestController::class, 'index'])->name('harvest.index');
        Route::post('harvest', [HarvestController::class, 'store'])->name('harvest.store');
        Route::post('harvest/run', [HarvestController::class, 'run'])->name('harvest.run');
        Route::patch('harvest/{search}', [HarvestController::class, 'update'])->name('harvest.update');
        Route::delete('harvest/{search}', [HarvestController::class, 'destroy'])->name('harvest.destroy');

        Route::post('imports', [AdminImportController::class, 'store'])->name('imports.store');
        Route::post('sourcing-logs', [AdminSourcingLogController::class, 'store'])->name('sourcing-logs.store');

        Route::get('/surplus', [StockOfferController::class, 'index'])->name('surplus.index');
        Route::post('/surplus', [StockOfferController::class, 'store'])->name('surplus.store');
        Route::put('/surplus/{stockOffer}', [StockOfferController::class, 'update'])->name('surplus.update');
        Route::delete('/surplus/{stockOffer}', [StockOfferController::class, 'destroy'])->name('surplus.destroy');
    });

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/vendor', [VendorNetworkController::class, 'index'])->name('vendor.index');
    Route::post('/vendor/requirements/{invitation}/offer', [VendorNetworkController::class, 'respond'])->whereNumber('invitation')->middleware('throttle:20,1');
});
Route::middleware(['auth', 'verified', 'admin'])->group(function () {
    Route::get('/admin/vendor-network', [VendorNetworkController::class, 'adminIndex'])->name('admin.vendor-network');
    Route::get('/admin/vendor-network/recommend', [VendorNetworkController::class, 'recommend'])->middleware('throttle:20,1');
    Route::post('/admin/vendor-network/link', [VendorNetworkController::class, 'linkSupplier'])->middleware('throttle:10,1');
    Route::post('/admin/vendor-network/offers/{offer}/accept', [VendorNetworkController::class, 'accept'])->whereNumber('offer')->middleware('throttle:10,1');
    Route::post('/admin/vendor-network/invite', [VendorNetworkController::class, 'invite'])->middleware('throttle:10,1');
});
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/vendor/orders', [VendorOrderController::class, 'index']);
    Route::post('/vendor/orders/{order}/update', [VendorOrderController::class, 'update'])->whereNumber('order')->middleware('throttle:20,1');
});
Route::middleware(['auth', 'verified', 'admin'])->group(function () {
    Route::get('/admin/vendor-orders', [VendorOrderController::class, 'adminIndex']);
    Route::post('/admin/vendor-orders', [VendorOrderController::class, 'issue'])->middleware('throttle:10,1');
});
Route::middleware(['auth', 'verified'])->get('/vendor/finance', [VendorFinanceController::class, 'index']);
Route::middleware(['auth', 'verified', 'admin'])->group(function () {
    Route::get('/admin/vendor-finance', [VendorFinanceController::class, 'index']);
    Route::post('/admin/vendor-finance', [VendorFinanceController::class, 'record'])->middleware('throttle:10,1');
});
require __DIR__.'/support.php';

require __DIR__.'/settings.php';

require __DIR__.'/mobile-admin.php';

Route::middleware(['auth', 'verified', 'admin'])->get('/admin/medhoryn', [MedhorynController::class, 'index'])->name('admin.medhoryn');

Route::middleware(['auth', 'verified', 'admin', 'throttle:5,1'])->post('/admin/medhoryn/import/preview', [MedhorynImportController::class, 'preview'])->name('admin.medhoryn.import.preview');

Route::middleware(['auth', 'verified', 'admin', 'throttle:5,1'])->post('/admin/medhoryn/import/confirm', [MedhorynImportController::class, 'confirm'])->name('admin.medhoryn.import.confirm');

Route::middleware(['auth', 'verified', 'admin', 'throttle:30,1'])->get('/admin/background-workers/status', [BackgroundWorkerMonitorController::class, 'index'])->name('admin.background-workers.status');

Route::middleware(['auth', 'verified', 'admin', 'throttle:30,1'])->get('/admin/medhoryn/requirements/review', [\App\Http\Controllers\Admin\MedhorynRequirementReviewController::class, 'index']);
Route::middleware(['auth', 'verified', 'admin', 'throttle:5,1'])->post('/admin/medhoryn/requirements/review', [\App\Http\Controllers\Admin\MedhorynRequirementReviewController::class, 'decide']);

Route::middleware(['auth', 'verified', 'admin', 'throttle:10,1'])->patch('/admin/medhoryn/requirements/review/{id}', [\App\Http\Controllers\Admin\MedhorynRequirementReviewController::class, 'correct'])->whereNumber('id');

Route::middleware(['auth', 'verified', 'admin', 'throttle:10,1'])->get('/admin/medhoryn/attachments/{id}/source', [\App\Http\Controllers\Admin\MedhorynRequirementReviewController::class, 'source'])->whereNumber('id');

Route::middleware(['auth', 'verified', 'admin', 'throttle:30,1'])->get('/admin/medhoryn/replies/review', [\App\Http\Controllers\Admin\MedhorynReplyReviewController::class, 'index']);
Route::middleware(['auth', 'verified', 'admin', 'throttle:10,1'])->post('/admin/medhoryn/replies/review/{id}', [\App\Http\Controllers\Admin\MedhorynReplyReviewController::class, 'decide'])->whereNumber('id');

Route::middleware(['auth', 'verified', 'admin', 'throttle:30,1'])->get('/admin/medhoryn/rfq-review', [\App\Http\Controllers\Admin\MedhorynRfqController::class, 'index']);
Route::middleware(['auth', 'verified', 'admin', 'throttle:10,1'])->post('/admin/medhoryn/rfq-review/{id}/approve', [\App\Http\Controllers\Admin\MedhorynRfqController::class, 'approve'])->whereNumber('id');
Route::middleware(['auth', 'verified', 'admin', 'throttle:10,1'])->post('/admin/medhoryn/rfq-review/{id}/reject', [\App\Http\Controllers\Admin\MedhorynRfqController::class, 'reject'])->whereNumber('id');
Route::middleware(['auth','verified','admin','throttle:30,1'])->get('/admin/medhoryn/commercial', [\App\Http\Controllers\Admin\MedhorynCommercialController::class,'index']);
Route::middleware(['auth','verified','admin','throttle:10,1'])->post('/admin/medhoryn/commercial/{id}', [\App\Http\Controllers\Admin\MedhorynCommercialController::class,'decide'])->whereNumber('id');
