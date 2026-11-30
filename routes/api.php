<?php

use App\Http\Controllers\Api\V1\AdminWarungController;
use App\Http\Controllers\Api\V1\AdminWarungCustomerSyncController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CurrentWarungController;
use App\Http\Controllers\Api\V1\KategoriMenuController;
use App\Http\Controllers\Api\V1\LaporanController;
use App\Http\Controllers\Api\V1\MenuController;
use App\Http\Controllers\Api\V1\PembelianController;
use App\Http\Controllers\Api\V1\PenjualanController;
use App\Http\Controllers\Api\V1\RegistrationController;
use App\Http\Controllers\Api\V1\S2SCatalogController;
use App\Http\Controllers\Api\V1\SubscriptionBillingController;
use App\Http\Controllers\Api\V1\SubscriptionPlanController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\WarungTemukaAgreementController;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureS2SAuthentication;
use App\Http\Middleware\EnsureValidJsonApiBody;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::post('auth/login', [AuthController::class, 'login'])
        ->middleware([EnsureValidJsonApiBody::class, 'throttle:login'])
        ->name('auth.login');

    Route::post('auth/register', [RegistrationController::class, 'store'])
        ->middleware([EnsureValidJsonApiBody::class, 'throttle:register'])
        ->name('auth.register');

    Route::get('s2s/catalog/search', [S2SCatalogController::class, 'search'])
        ->middleware(EnsureS2SAuthentication::class)
        ->name('s2s.catalog.search');

    Route::get('s2s/catalog/discovery', [S2SCatalogController::class, 'discovery'])
        ->middleware(EnsureS2SAuthentication::class)
        ->name('s2s.catalog.discovery');

    Route::middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureValidJsonApiBody::class])->group(function (): void {
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        Route::prefix('admin/warungs')->name('admin.warungs.')->group(function (): void {
            Route::get('/', [AdminWarungController::class, 'index'])->name('index');
            Route::post('/', [AdminWarungController::class, 'store'])->name('store');
            Route::post('udev-customer-sync/resync-all', [AdminWarungCustomerSyncController::class, 'resyncAll'])->name('udev-customer-sync.resync-all');
            Route::get('{id}', [AdminWarungController::class, 'show'])->where('id', '[1-9][0-9]*')->name('show');
            Route::patch('{id}', [AdminWarungController::class, 'update'])->where('id', '[1-9][0-9]*')->name('update');
            Route::post('{id}/persetujuan', [AdminWarungController::class, 'approve'])->where('id', '[1-9][0-9]*')->name('approve');
            Route::post('{id}/langganan/aktivasi-tiga-hari', [AdminWarungController::class, 'activateForThreeDays'])->where('id', '[1-9][0-9]*')->name('subscription.activate-three-days');
            Route::post('{id}/langganan/perpanjangan', [AdminWarungController::class, 'extendSubscription'])->where('id', '[1-9][0-9]*')->name('subscription.extend');
            Route::post('{id}/udev-customer-sync', [AdminWarungCustomerSyncController::class, 'initiate'])->where('id', '[1-9][0-9]*')->name('udev-customer-sync.initiate');
            Route::get('{id}/udev-customer-sync', [AdminWarungCustomerSyncController::class, 'show'])->where('id', '[1-9][0-9]*')->name('udev-customer-sync.show');
            Route::post('{id}/udev-customer-sync/retry', [AdminWarungCustomerSyncController::class, 'retry'])->where('id', '[1-9][0-9]*')->name('udev-customer-sync.retry');
        });

        Route::get('warung', [CurrentWarungController::class, 'show'])->name('warung.current');
        Route::patch('warung', [CurrentWarungController::class, 'update'])->name('warung.update');
        Route::post('warung/logo', [CurrentWarungController::class, 'storeLogo'])->name('warung.logo.store');
        Route::delete('warung/logo', [CurrentWarungController::class, 'deleteLogo'])->name('warung.logo.delete');
        Route::get('warung/persetujuan-temuka', [WarungTemukaAgreementController::class, 'show'])->name('warung.persetujuan-temuka.show');
        Route::post('warung/persetujuan-temuka', [WarungTemukaAgreementController::class, 'store'])->name('warung.persetujuan-temuka.store');
        Route::post('warung/persetujuan-temuka/cabut', [WarungTemukaAgreementController::class, 'revoke'])->name('warung.persetujuan-temuka.revoke');

        Route::get('subscription-plans', [SubscriptionPlanController::class, 'index'])
            ->middleware('throttle:udev-subscription-plans')
            ->name('subscription-plans.index');
        Route::get('subscription-payment-methods', [SubscriptionBillingController::class, 'paymentMethods'])
            ->middleware('throttle:udev-subscription-billing')
            ->name('subscription-payment-methods.index');
        Route::post('subscription-referrals/validate', [SubscriptionBillingController::class, 'validateReferral'])
            ->middleware('throttle:udev-subscription-billing')
            ->name('subscription-referrals.validate');
        Route::post('subscription-referrals', [SubscriptionBillingController::class, 'attachReferral'])
            ->middleware('throttle:udev-subscription-billing')
            ->name('subscription-referrals.attach');
        Route::post('subscription-invoices/preview', [SubscriptionBillingController::class, 'preview'])
            ->middleware('throttle:udev-subscription-billing')
            ->name('subscription-invoices.preview');
        Route::post('subscription-invoices', [SubscriptionBillingController::class, 'store'])
            ->middleware('throttle:udev-subscription-billing')
            ->name('subscription-invoices.store');
        Route::get('subscription-invoices', [SubscriptionBillingController::class, 'transactions'])
            ->middleware('throttle:udev-subscription-billing')
            ->name('subscription-invoices.index');
        Route::get('subscription-invoices/{invoiceNumber}', [SubscriptionBillingController::class, 'show'])
            ->where('invoiceNumber', '[A-Za-z0-9-]{1,100}')
            ->middleware('throttle:udev-subscription-billing')
            ->name('subscription-invoices.show');
        Route::post('subscription-invoices/{invoiceNumber}/checkout', [SubscriptionBillingController::class, 'checkout'])
            ->where('invoiceNumber', '[A-Za-z0-9-]{1,100}')
            ->middleware('throttle:udev-subscription-billing')
            ->name('subscription-invoices.checkout');
        Route::post('subscription-invoices/{invoiceNumber}/fee-preview', [SubscriptionBillingController::class, 'feePreview'])
            ->where('invoiceNumber', '[A-Za-z0-9-]{1,100}')
            ->middleware('throttle:udev-subscription-billing')
            ->name('subscription-invoices.fee-preview');
        Route::post('subscription/reconcile', [SubscriptionBillingController::class, 'reconcile'])
            ->middleware('throttle:udev-subscription-billing')
            ->name('subscription.reconcile');
        Route::get('subscription/monitoring', [SubscriptionBillingController::class, 'monitoring'])
            ->middleware('throttle:udev-subscription-billing')
            ->name('subscription.monitoring');
        Route::post('subscription/manual-resync', [SubscriptionBillingController::class, 'manualResync'])
            ->middleware('throttle:udev-subscription-billing')
            ->name('subscription.manual-resync');

        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::get('users/{id}', [UserController::class, 'show'])->where('id', '[1-9][0-9]*')->name('users.show');
        Route::patch('users/{id}', [UserController::class, 'update'])->where('id', '[1-9][0-9]*')->name('users.update');

        Route::get('kategori-menus', [KategoriMenuController::class, 'index'])->name('kategori-menus.index');
        Route::post('kategori-menus', [KategoriMenuController::class, 'store'])->name('kategori-menus.store');
        Route::get('kategori-menus/{id}', [KategoriMenuController::class, 'show'])->where('id', '[1-9][0-9]*')->name('kategori-menus.show');
        Route::patch('kategori-menus/{id}', [KategoriMenuController::class, 'update'])->where('id', '[1-9][0-9]*')->name('kategori-menus.update');

        Route::get('menus', [MenuController::class, 'index'])->name('menus.index');
        Route::post('menus', [MenuController::class, 'store'])->name('menus.store');
        Route::get('menus/{id}', [MenuController::class, 'show'])->where('id', '[1-9][0-9]*')->name('menus.show');
        Route::patch('menus/{id}', [MenuController::class, 'update'])->where('id', '[1-9][0-9]*')->name('menus.update');
        Route::post('menus/{id}/gambar', [MenuController::class, 'storeGambar'])->where('id', '[1-9][0-9]*')->name('menus.gambar.store');
        Route::delete('menus/{id}/gambar', [MenuController::class, 'deleteGambar'])->where('id', '[1-9][0-9]*')->name('menus.gambar.delete');

        Route::get('penjualans', [PenjualanController::class, 'index'])->name('penjualans.index');
        Route::post('penjualans', [PenjualanController::class, 'store'])->name('penjualans.store');
        Route::get('penjualans/{id}', [PenjualanController::class, 'show'])->where('id', '[1-9][0-9]*')->name('penjualans.show');
        Route::patch('penjualans/{id}', [PenjualanController::class, 'update'])->where('id', '[1-9][0-9]*')->name('penjualans.update');
        Route::post('penjualans/{id}/pembayaran', [PenjualanController::class, 'pay'])->where('id', '[1-9][0-9]*')->name('penjualans.pay');
        Route::post('penjualans/{id}/pembatalan', [PenjualanController::class, 'cancel'])->where('id', '[1-9][0-9]*')->name('penjualans.cancel');
        Route::post('penjualans/{id}/retur', [PenjualanController::class, 'storeReturn'])->where('id', '[1-9][0-9]*')->name('penjualans.return');

        Route::get('pembelians', [PembelianController::class, 'index'])->name('pembelians.index');
        Route::post('pembelians', [PembelianController::class, 'store'])->name('pembelians.store');
        Route::get('pembelians/{id}', [PembelianController::class, 'show'])->where('id', '[1-9][0-9]*')->name('pembelians.show');
        Route::patch('pembelians/{id}', [PembelianController::class, 'update'])->where('id', '[1-9][0-9]*')->name('pembelians.update');
        Route::post('pembelians/{id}/pembatalan', [PembelianController::class, 'cancel'])->where('id', '[1-9][0-9]*')->name('pembelians.cancel');

        Route::get('laporan/penjualan', [LaporanController::class, 'penjualan'])->name('laporan.penjualan');
        Route::get('laporan/pembelian', [LaporanController::class, 'pembelian'])->name('laporan.pembelian');
        Route::get('laporan/pesanan-belum-lunas', [LaporanController::class, 'pesananBelumLunas'])->name('laporan.pesanan-belum-lunas');
        Route::get('laporan/penjualan-harian', [LaporanController::class, 'penjualanHarian'])->name('laporan.penjualan-harian');
        Route::get('laporan/penjualan-item', [LaporanController::class, 'penjualanItem'])->name('laporan.penjualan-item');
    });
});
