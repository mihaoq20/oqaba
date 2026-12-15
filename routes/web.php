<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\RewardController;
use App\Http\Controllers\Admin\RateVersionController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\VendorController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\Seller\CommissionController as SellerCommissionController;
use App\Http\Controllers\Seller\DashboardController as SellerDashboardController;
use App\Http\Controllers\Seller\ProductController as SellerProductController;
use App\Http\Controllers\StoreController;
use Illuminate\Support\Facades\Route;

// ─── Storefront (public) ─────────────────────────────────────────────────────
Route::get('/', [StoreController::class, 'index'])->name('store.index');
Route::get('/products/{slug}', [StoreController::class, 'show'])->name('store.show');

// ─── Role-based dashboard (used by auth controllers via route('dashboard')) ─
Route::get('/dashboard', function (Illuminate\Http\Request $request) {
    $user = $request->user();

    if ($user?->isAdmin()) {
        return redirect()->route('admin.dashboard');
    }

    if ($user && ($user->isSeller() || $user->isPartner())) {
        return redirect()->route('seller.dashboard');
    }

    return redirect()->route('store.index');
})->middleware('auth')->name('dashboard');

// ─── Authenticated user routes ───────────────────────────────────────────────
Route::middleware('auth')->group(function () {
    // Cart
    Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
    Route::post('/cart', [CartController::class, 'store'])->name('cart.store');
    Route::patch('/cart/{itemId}', [CartController::class, 'update'])->name('cart.update');
    Route::delete('/cart/{itemId}', [CartController::class, 'destroy'])->name('cart.destroy');

    // Checkout
    Route::get('/checkout', [CheckoutController::class, 'create'])->name('checkout.create');
    Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');

    // Orders
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{id}', [OrderController::class, 'show'])->name('orders.show');

    // Referral
    Route::get('/referral', [ReferralController::class, 'index'])->name('referral.index');

    // Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// ─── Admin panel ─────────────────────────────────────────────────────────────
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');

    // Products
    Route::resource('products', AdminProductController::class);

    // Categories
    Route::resource('categories', CategoryController::class);

    // Brands
    Route::resource('brands', BrandController::class);

    // Orders
    Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{id}', [AdminOrderController::class, 'show'])->name('orders.show');
    Route::patch('/orders/{id}/status', [AdminOrderController::class, 'updateStatus'])->name('orders.updateStatus');

    // Users
    Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
    Route::get('/users/{id}', [AdminUserController::class, 'show'])->name('users.show');
    Route::patch('/users/{id}/role', [AdminUserController::class, 'updateRole'])->name('users.updateRole');
    Route::delete('/users/{id}', [AdminUserController::class, 'destroy'])->name('users.destroy');

    // Settings
    Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
    Route::patch('/settings', [SettingController::class, 'update'])->name('settings.update');

    // Rewards & referral tree
    Route::get('/rewards', [RewardController::class, 'index'])->name('rewards.index');
    Route::get('/users/{user}/referral-tree', [RewardController::class, 'tree'])->name('rewards.tree');

    // Vendors (multi-vendor onboarding & approvals)
    Route::get('/vendors', [VendorController::class, 'index'])->name('vendors.index');
    Route::patch('/vendors/{id}/approve', [VendorController::class, 'approve'])->name('vendors.approve');
    Route::patch('/vendors/{id}/reject', [VendorController::class, 'reject'])->name('vendors.reject');

    // Withdrawals
    Route::get('/vendors/withdrawals', [VendorController::class, 'withdrawals'])->name('vendors.withdrawals');
    Route::patch('/vendors/withdrawals/{id}/approve', [VendorController::class, 'approveWithdrawal'])->name('vendors.withdrawals.approve');
    Route::patch('/vendors/withdrawals/{id}/reject', [VendorController::class, 'rejectWithdrawal'])->name('vendors.withdrawals.reject');

    // OI-3: versioned financial rate sets (admin).
    Route::get('/rates', [RateVersionController::class, 'index'])->name('rates.index');
    Route::post('/rates', [RateVersionController::class, 'store'])->name('rates.store');
    Route::get('/rates/{version}', [RateVersionController::class, 'show'])->name('rates.show');
    Route::patch('/rates/{version}', [RateVersionController::class, 'update'])->name('rates.update');
    Route::delete('/rates/{version}', [RateVersionController::class, 'destroy'])->name('rates.destroy');

    // OI-11: audit trail browsing (Phase 11) — read-only, filtered, paginated.
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
});

// ─── Seller dashboard ────────────────────────────────────────────────────────
Route::middleware(['auth', 'role:seller'])->prefix('seller')->name('seller.')->group(function () {
    Route::get('/dashboard', [SellerDashboardController::class, 'index'])->name('dashboard');

    // Products (scoped to seller)
    Route::resource('products', SellerProductController::class);

    // Commission & withdrawals
    Route::get('/commission', [SellerCommissionController::class, 'index'])->name('commission.index');
    Route::post('/commission/withdraw', [SellerCommissionController::class, 'storeWithdrawal'])->name('commission.withdraw');
});

require __DIR__.'/auth.php';
