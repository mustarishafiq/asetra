<?php

use App\Http\Controllers as C;
use Illuminate\Support\Facades\Route;

Route::post('language/{to}', [C\AccountController::class, 'language'])->whereIn('to', ['en', 'ms'])->name('language');

Route::middleware('guest')->group(function () {
    Route::get('login', [C\AuthController::class, 'login'])->name('login');
    Route::post('login', [C\AuthController::class, 'enter'])->middleware('throttle:login');
    Route::get('login/code', [C\TwoStepController::class, 'ask'])->name('login.code');
    Route::post('login/code', [C\TwoStepController::class, 'enter'])->middleware('throttle:30,1');
    Route::get('signup', [C\AuthController::class, 'signup'])->name('signup');
    Route::post('signup', [C\AuthController::class, 'join'])->middleware('throttle:signup');
    Route::get('password', [C\AuthController::class, 'forgot'])->name('password.request');
    Route::post('password', [C\AuthController::class, 'sendReset'])->middleware('throttle:login')->name('password.email');
    Route::get('password/{token}', [C\AuthController::class, 'reset'])->name('password.reset');
    Route::post('password/new', [C\AuthController::class, 'saveReset'])->middleware('throttle:login')->name('password.save');
});
Route::get('invite/{token}', [C\AuthController::class, 'invite'])->middleware('throttle:30,1')->name('invite');
Route::post('invite/{token}', [C\AuthController::class, 'accept'])->middleware('throttle:30,1');

Route::middleware(['auth', 'tenant'])->group(function () {
    Route::post('logout', [C\AuthController::class, 'leave'])->name('logout');
    Route::get('/', C\HomeController::class)->name('home');
    Route::get('q/{code}', [C\AssetController::class, 'scan'])->name('scan');
    Route::get('scan', [C\AssetController::class, 'scanner'])->name('scanner');
    Route::get('more', [C\HomeController::class, 'more'])->name('more');

    Route::get('account', [C\AccountController::class, 'show'])->name('account');
    Route::post('account', [C\AccountController::class, 'save']);
    Route::post('account/password', [C\AccountController::class, 'password'])->middleware('throttle:10,1')->name('account.password');
    Route::post('account/theme', [C\AccountController::class, 'theme'])->name('account.theme');
    Route::get('account/two-step', [C\TwoStepController::class, 'show'])->name('two');
    Route::post('account/two-step', [C\TwoStepController::class, 'on'])->middleware('throttle:10,1');
    Route::post('account/two-step/codes', [C\TwoStepController::class, 'codes'])->middleware('throttle:10,1')->name('two.codes');
    Route::post('account/two-step/off', [C\TwoStepController::class, 'off'])->middleware('throttle:10,1')->name('two.off');
    Route::get('logo/{team}', [C\SettingController::class, 'logo'])->name('logo');

    // Semua orang: minta, ambil alat tulis, ikut permohonan sendiri.
    Route::get('request', [C\AskController::class, 'create'])->name('request');
    Route::post('request/device/{asset}', [C\AskController::class, 'device'])->name('request.device');
    Route::post('request/licence/{licence}', [C\AskController::class, 'licence'])->name('request.licence');
    Route::get('approvals', [C\AskController::class, 'index'])->name('approvals');
    Route::post('approvals/all', [C\AskController::class, 'all'])->name('approvals.all');
    Route::get('approvals/{ask}', [C\AskController::class, 'show'])->name('approvals.show');
    Route::post('approvals/{ask}/yes', [C\AskController::class, 'yes'])->name('approvals.yes');
    Route::post('approvals/{ask}/no', [C\AskController::class, 'no'])->name('approvals.no');
    Route::post('approvals/{ask}/cancel', [C\AskController::class, 'cancel'])->name('approvals.cancel');
    Route::post('approvals/{ask}/nudge', [C\AskController::class, 'nudge'])->name('approvals.nudge');
    Route::get('stationery', [C\StockController::class, 'index'])->name('stationery');
    Route::get('stationery/branches', [C\StockController::class, 'branches'])->name('stationery.branches');
    Route::get('stationery/take', [C\StockController::class, 'basket'])->name('stationery.take');
    Route::post('stationery/take', [C\StockController::class, 'take']);
    Route::get('suppliers/pick', [C\SupplierController::class, 'pick'])->name('suppliers.pick');
    Route::middleware('can:reports')->group(function () {
        Route::get('reports', [C\ReportController::class, 'index'])->name('reports');
        Route::get('reports/export', [C\ReportController::class, 'export'])->name('reports.export');
    });
    Route::get('people/pick', [C\PeopleController::class, 'pick'])->name('people.pick');
    Route::get('people/{user}', [C\PeopleController::class, 'show'])->whereNumber('user')->name('people.show');

    Route::match(['get', 'post'], 'pay/go/{code}', [C\PayController::class, 'go'])->name('pay.go');
    Route::match(['get', 'post'], 'pay/demo/{code}', [C\PayController::class, 'demo'])->name('pay.demo');
    Route::middleware('can:stock')->group(function () {
        Route::get('stationery/export', [C\StockController::class, 'exporting'])->name('stationery.export');
        Route::get('stationery/export/file', [C\StockController::class, 'export'])->name('stationery.export.file');
        Route::get('stationery/buy', [C\StockController::class, 'buy'])->name('stationery.buy');
        Route::post('stationery/buy', [C\StockController::class, 'bought']);
        Route::get('stationery/{item}', [C\StockController::class, 'show'])->whereNumber('item')->name('stationery.show');
        Route::post('stationery/{item}/receive', [C\StockController::class, 'receive'])->name('stationery.receive');
        Route::post('stationery/{item}/count', [C\StockController::class, 'count'])->name('stationery.count');
        Route::post('stationery/{item}/move', [C\StockController::class, 'move'])->name('stationery.move');
    });

    Route::middleware('can:admin')->group(function () {
        Route::get('add', [C\AssetController::class, 'create'])->name('add');
        Route::get('assets', [C\AssetController::class, 'index'])->name('assets');
        Route::post('assets', [C\AssetController::class, 'store']);
        Route::get('assets/labels', [C\AssetController::class, 'labels'])->name('assets.labels');
        Route::get('assets/export', [C\AssetController::class, 'export'])->name('assets.export');
        Route::get('assets/{asset}', [C\AssetController::class, 'show'])->name('assets.show');
        Route::get('assets/{asset}/edit', [C\AssetController::class, 'edit'])->name('assets.edit');
        Route::post('assets/{asset}', [C\AssetController::class, 'update'])->name('assets.update');
        Route::get('assets/{asset}/give', [C\AssetController::class, 'give'])->name('assets.give');
        Route::get('assets/{asset}/back', [C\AssetController::class, 'returning'])->name('assets.back');
        Route::post('assets/{asset}/back', [C\AssetController::class, 'back']);
        Route::post('assets/{asset}/extend', [C\AssetController::class, 'extend'])->name('assets.extend');
        Route::post('assets/{asset}/retire', [C\AssetController::class, 'retire'])->name('assets.retire');
        Route::get('assets/{asset}/fault', [C\RepairController::class, 'create'])->name('assets.fault');
        Route::post('assets/{asset}/fault', [C\RepairController::class, 'store']);

        Route::get('licences', [C\LicenceController::class, 'index'])->name('licences');
        Route::post('licences', [C\LicenceController::class, 'store']);
        Route::get('licences/export', [C\LicenceController::class, 'exporting'])->name('licences.export');
        Route::get('licences/export/file', [C\LicenceController::class, 'export'])->name('licences.export.file');
        Route::get('licences/{licence}', [C\LicenceController::class, 'show'])->name('licences.show');
        Route::get('licences/{licence}/edit', [C\LicenceController::class, 'edit'])->name('licences.edit');
        Route::post('licences/{licence}', [C\LicenceController::class, 'update'])->name('licences.update');
        Route::post('licences/{licence}/key', [C\LicenceController::class, 'key'])->middleware('throttle:key')->name('licences.key');
        Route::post('licences/{licence}/seats/{user}', [C\LicenceController::class, 'free'])->name('licences.free');
        Route::get('licences/{licence}/renew', [C\LicenceController::class, 'renewing'])->name('licences.renew');
        Route::post('licences/{licence}/renew', [C\LicenceController::class, 'renew']);
        Route::post('licences/{licence}/delete', [C\LicenceController::class, 'destroy'])->name('licences.delete');

        Route::post('stationery', [C\StockController::class, 'store'])->name('stationery.store');
        Route::get('stationery/{item}/edit', [C\StockController::class, 'edit'])->name('stationery.edit');
        Route::post('stationery/{item}', [C\StockController::class, 'update'])->whereNumber('item')->name('stationery.update');

        Route::get('loans', [C\AssetController::class, 'loans'])->name('loans');
        Route::get('loans/export', [C\AssetController::class, 'loansExport'])->name('loans.export');
        Route::post('loans/{asset}/nudge', [C\AssetController::class, 'nudge'])->name('loans.nudge');
        Route::get('people', [C\PeopleController::class, 'index'])->name('people');
        Route::get('repairs', [C\RepairController::class, 'index'])->name('repairs');
        Route::get('repairs/export', [C\RepairController::class, 'export'])->name('repairs.export');
        Route::get('repairs/{repair}', [C\RepairController::class, 'show'])->name('repairs.show');
        Route::post('repairs/{repair}', [C\RepairController::class, 'update'])->name('repairs.update');
        Route::get('suppliers', [C\SupplierController::class, 'index'])->name('suppliers');
        Route::post('suppliers', [C\SupplierController::class, 'store']);
        Route::get('suppliers/new', [C\SupplierController::class, 'create'])->name('suppliers.new');
        Route::get('suppliers/export', [C\SupplierController::class, 'export'])->name('suppliers.export');
        Route::get('suppliers/{supplier}', [C\SupplierController::class, 'show'])->whereNumber('supplier')->name('suppliers.show');
        Route::get('suppliers/{supplier}/edit', [C\SupplierController::class, 'edit'])->name('suppliers.edit');
        Route::post('suppliers/{supplier}', [C\SupplierController::class, 'update'])->whereNumber('supplier')->name('suppliers.update');
        Route::post('suppliers/{supplier}/delete', [C\SupplierController::class, 'destroy'])->name('suppliers.delete');
        Route::get('audit', [C\AuditController::class, 'index'])->name('audit');
        Route::post('audit', [C\AuditController::class, 'start']);
        Route::post('audit/find', [C\AuditController::class, 'find'])->name('audit.find');
        Route::post('audit/close', [C\AuditController::class, 'close'])->name('audit.close');
        Route::get('audit/places', [C\AuditController::class, 'places'])->name('audit.places');
        Route::get('audit/{audit}/missing', [C\AuditController::class, 'missing'])->name('audit.missing');

        Route::get('settings', [C\SettingController::class, 'rules'])->name('settings');
        Route::post('settings/rules/{kind}', [C\SettingController::class, 'saveRule'])->name('settings.rule');
        Route::get('settings/staff', [C\SettingController::class, 'staff'])->name('settings.staff');
        Route::get('settings/staff/new', [C\SettingController::class, 'newStaff'])->name('settings.staff.new');
        Route::post('settings/staff', [C\SettingController::class, 'addStaff']);
        Route::get('settings/staff/{user}', [C\SettingController::class, 'editStaff'])->name('settings.staff.edit');
        Route::post('settings/staff/{user}', [C\SettingController::class, 'saveStaff']);
        Route::post('settings/staff/{user}/invite', [C\SettingController::class, 'invite'])->name('settings.staff.invite');
        Route::post('settings/staff/{user}/off', [C\SettingController::class, 'off'])->name('settings.staff.off');
        Route::get('settings/locations', [C\SettingController::class, 'locations'])->name('settings.locations');
        Route::get('settings/locations/new', [C\SettingController::class, 'newLocation'])->name('settings.locations.new');
        Route::post('settings/locations', [C\SettingController::class, 'addLocation']);
        Route::get('settings/locations/{location}', [C\SettingController::class, 'editLocation'])->name('settings.locations.edit');
        Route::post('settings/locations/{location}', [C\SettingController::class, 'saveLocation']);
        Route::post('settings/locations/{location}/delete', [C\SettingController::class, 'dropLocation'])->name('settings.locations.delete');
        Route::get('settings/brand', [C\SettingController::class, 'brand'])->name('settings.brand');
        Route::post('settings/brand', [C\SettingController::class, 'saveBrand']);
        Route::get('import/{what}', [C\ImportController::class, 'show'])->whereIn('what', ['assets', 'staff'])->name('import');
        Route::get('import/{what}/sample', [C\ImportController::class, 'sample'])->whereIn('what', ['assets', 'staff'])->name('import.sample');
        Route::post('import/{what}', [C\ImportController::class, 'save'])->whereIn('what', ['assets', 'staff']);

        Route::get('billing', [C\BillingController::class, 'index'])->name('billing');
        Route::get('billing/plan', [C\BillingController::class, 'plans'])->name('billing.plan');
        Route::post('billing/plan', [C\BillingController::class, 'choose']);
        Route::post('billing/pay', [C\PayController::class, 'start'])->middleware('throttle:20,1')->name('billing.pay');
        Route::post('billing/{bill}/pay', [C\PayController::class, 'start'])->middleware('throttle:20,1')->name('billing.pay.bill');
        Route::get('billing/{bill}', [C\BillingController::class, 'show'])->name('billing.show');
    });

    Route::middleware('can:operator')->prefix('owner')->name('owner.')->group(function () {
        Route::get('/', [C\OwnerController::class, 'home'])->name('home');
        Route::get('customers', [C\OwnerController::class, 'customers'])->name('customers');
        Route::get('customers/new', [C\OwnerController::class, 'create'])->name('customers.new');
        Route::post('customers', [C\OwnerController::class, 'store'])->name('customers.store');
        Route::get('customers/{team}', [C\OwnerController::class, 'show'])->name('customers.show');
        Route::post('customers/{team}/plan', [C\OwnerController::class, 'plan'])->name('customers.plan');
        Route::post('customers/{team}/extend', [C\OwnerController::class, 'extend'])->name('customers.extend');
        Route::post('customers/{team}/block', [C\OwnerController::class, 'block'])->name('customers.block');
        Route::get('plans', [C\OwnerController::class, 'plans'])->name('plans');
        Route::get('plans/{plan}', [C\OwnerController::class, 'editPlan'])->name('plans.edit');
        Route::post('plans/{plan}', [C\OwnerController::class, 'savePlan']);
        Route::get('invoices', [C\OwnerController::class, 'invoices'])->name('invoices');
        Route::get('payments', [C\PayController::class, 'manage'])->name('pay');
        Route::post('payments', [C\PayController::class, 'connect'])->middleware('throttle:20,1');
        Route::post('payments/ways', [C\PayController::class, 'ways'])->name('pay.ways');
        Route::post('payments/off', [C\PayController::class, 'disconnect'])->name('pay.off');
        Route::post('payments/try', [C\PayController::class, 'try'])->middleware('throttle:20,1')->name('pay.try');
        Route::get('payments/{pay}', [C\PayController::class, 'trouble'])->name('pay.trouble');
        Route::post('payments/{pay}', [C\PayController::class, 'solve']);
        Route::get('invoices/{bill}', [C\OwnerController::class, 'invoice'])->name('invoices.show');
        Route::post('invoices/{bill}/paid', [C\OwnerController::class, 'paid'])->name('invoices.paid');
        Route::post('invoices/{bill}/nudge', [C\OwnerController::class, 'nudge'])->name('invoices.nudge');
    });
});
