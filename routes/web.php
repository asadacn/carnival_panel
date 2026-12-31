<?php

use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientCommentController;
use App\Http\Controllers\ClientWalletController;
use App\Http\Controllers\CardSellerController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\HotspotZoneController;
use App\Http\Controllers\SmsController;
use App\Http\Controllers\HotspotClientController;
use App\Http\Controllers\DueBillController;
use App\Http\Controllers\DueBillPaymentController;
use App\Http\Controllers\OfficeExpenseController;
use App\Models\CardSeller;
use App\Models\Client;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use App\Http\Livewire\TicketManager;
use App\Http\Livewire\TechnicianManager;
/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    // Public landing page. The DB reads are optional: if they fail the page
    // still renders with its built-in copy.
    $packages = collect();
    $areas = collect();
    try {
        $packages = \App\Models\Package::isp(config('app.isp_code', 'carnival'))
            ->where('price', '>', 0)
            ->orderBy('price')
            ->get(['title', 'price', 'descriptoin']);
        $areas = \App\Models\Area::orderBy('area')->pluck('area')
            ->map(fn ($a) => trim((string) $a))
            ->filter()
            ->unique()
            ->take(30)
            ->values();
    } catch (\Throwable $e) {
        report($e);
    }

    return view('welcome', compact('packages', 'areas'));
});


// Service worker of the installable panel (PWA). A static script for everyone: no session, no cookies.
Route::get('/sw.js', App\Http\Controllers\ServiceWorkerController::class)->name('pwa.sw')->withoutMiddleware('web');

Auth::routes(['register' => false]);

// Client portal: clients see their own bills with a code sent to their phone. Nothing to do with panel users.
Route::prefix('portal')->name('portal.')->group(function () {
    Route::get('login', [App\Http\Controllers\ClientPortalController::class, 'login'])->name('login');
    Route::post('login', [App\Http\Controllers\ClientPortalController::class, 'sendCode'])->middleware('throttle:20,1,portal-send')->name('code');
    Route::post('login/verify', [App\Http\Controllers\ClientPortalController::class, 'verify'])->middleware('throttle:20,1,portal-verify')->name('verify');
    Route::post('logout', [App\Http\Controllers\ClientPortalController::class, 'logout'])->name('logout');
    Route::middleware('client.portal')->group(function () {
        Route::get('/', [App\Http\Controllers\ClientPortalController::class, 'home'])->name('home');
        Route::post('complain', [App\Http\Controllers\ClientPortalController::class, 'complain'])->middleware('throttle:10,1,portal-complain')->name('complain');
        Route::post('check', [App\Http\Controllers\ClientPortalController::class, 'check'])->middleware('throttle:10,1,portal-check')->name('check');
        Route::post('paid', [App\Http\Controllers\ClientPortalController::class, 'paid'])->middleware('throttle:10,1,portal-paid')->name('paid');
        Route::post('location', [App\Http\Controllers\ClientPortalController::class, 'location'])->middleware('throttle:10,1,portal-location')->name('location');
        Route::get('rate/{ticket}', [App\Http\Controllers\ClientPortalController::class, 'rate'])->whereNumber('ticket')->name('rate');
    });
});

// Stars for a closed ticket: the link in the SMS, no sign-in
Route::get('r/{token}', [App\Http\Controllers\TicketRatingController::class, 'show'])->where('token', '[A-Za-z0-9]{10}')->middleware('throttle:30,1,rating')->name('rating.show');
Route::post('r/{token}', [App\Http\Controllers\TicketRatingController::class, 'store'])->where('token', '[A-Za-z0-9]{10}')->middleware('throttle:30,1,rating')->name('rating.store');

// role.access checks every route below against config/roles.php
Route::middleware(['auth', 'role.access'])->group(function () {
// My profile (every signed-in user)
Route::get('profile', [App\Http\Controllers\ProfileController::class, 'show'])->name('profile.show');
Route::put('profile', [App\Http\Controllers\ProfileController::class, 'update'])->name('profile.update');
Route::put('profile/password', [App\Http\Controllers\ProfileController::class, 'password'])->name('profile.password');

// Panel users & roles (admin only, see config/roles.php)
Route::get('users', [App\Http\Controllers\UserController::class, 'index'])->name('users.index');
Route::get('users/roles', [App\Http\Controllers\RoleController::class, 'index'])->name('users.roles.index');
Route::post('users/roles', [App\Http\Controllers\RoleController::class, 'store'])->name('users.roles.store');
Route::put('users/roles/{role}', [App\Http\Controllers\RoleController::class, 'update'])->name('users.roles.update');
Route::post('users/roles/{role}/reset', [App\Http\Controllers\RoleController::class, 'reset'])->name('users.roles.reset');
Route::delete('users/roles/{role}', [App\Http\Controllers\RoleController::class, 'destroy'])->name('users.roles.destroy');
Route::post('users', [App\Http\Controllers\UserController::class, 'store'])->name('users.store');
Route::put('users/{user}', [App\Http\Controllers\UserController::class, 'update'])->whereNumber('user')->name('users.update');
Route::post('users/{user}/password', [App\Http\Controllers\UserController::class, 'password'])->whereNumber('user')->name('users.password');
Route::post('users/{user}/toggle', [App\Http\Controllers\UserController::class, 'toggle'])->whereNumber('user')->name('users.toggle');

// AJAX endpoints for client data (protected with auth)
Route::get('ajax/clients/{clientId}/bills', [App\Http\Controllers\DueBillController::class, 'getBillsForClient'])->name('ajax.client.bills');
// Navbar quick client search
Route::get('ajax/clients-quick-search', [ClientController::class, 'quickSearch'])->name('clients.quick-search');

// ISP Statistics API
Route::get('clients/stats/isp', [ClientController::class, 'getIspStatistics'])->name('clients.isp.stats');

// Closed Clients Cable Return Management (must be before resource)
Route::get('clients/map', [App\Http\Controllers\ClientMapController::class, 'index'])->name('clients.map');
Route::get('clients/map/missing', [App\Http\Controllers\ClientMapController::class, 'missing'])->name('clients.map.missing');
Route::get('clients/map/boxes/{id}', [App\Http\Controllers\ClientMapController::class, 'box'])->whereNumber('id')->name('clients.map.box');
Route::prefix('network-points')->name('network-points.')->group(function () {
    Route::post('/', [App\Http\Controllers\NetworkPointController::class, 'store'])->name('store');
    Route::post('{id}', [App\Http\Controllers\NetworkPointController::class, 'update'])->whereNumber('id')->name('update');
    Route::post('{id}/move', [App\Http\Controllers\NetworkPointController::class, 'move'])->whereNumber('id')->name('move');
    Route::post('{id}/clients', [App\Http\Controllers\NetworkPointController::class, 'connect'])->whereNumber('id')->name('connect');
    Route::delete('{id}', [App\Http\Controllers\NetworkPointController::class, 'destroy'])->whereNumber('id')->name('destroy');
});
Route::post('clients/{clientId}/location', [App\Http\Controllers\ClientMapController::class, 'save'])->whereNumber('clientId')->name('clients.location');
Route::get('clients/closed', [ClientController::class, 'closed'])->name('clients.closed');
Route::post('clients/closed/bulk', [ClientController::class, 'bulkClosedAction'])->name('clients.closed.bulk');
Route::resource('clients', ClientController::class);
//Clients Import Export
Route::get('client/export/', [ClientController::class, 'export'])->name('clients.export');
Route::post('client/import/', [ClientController::class, 'import'])->name('clients.import');
Route::get('client/import/create', [ClientController::class, 'create_import'])->name('clients.import.create');
Route::post('client/erase/', [ClientController::class, 'erase'])->name('clients.erase')->middleware('password.confirm');

// Get client package price
Route::get('clients/{clientId}/package-price', [ClientController::class, 'getPackagePrice'])->name('clients.package-price');
Route::get('clients/{clientId}/due-summary', [ClientController::class, 'getClientDueSummary'])->name('clients.due-summary');
Route::post('clients/bulk-bill-info', [ClientController::class, 'getBulkBillInfo'])->name('clients.bulk-bill-info');

// Closed Clients Cable Return Management AJAX endpoints
Route::post('clients/{clientId}/close', [ClientController::class, 'addToClosedList'])->name('clients.addToClosedList');
Route::post('clients/{clientId}/unclose', [ClientController::class, 'removeFromClosedList'])->name('clients.removeFromClosedList');
Route::post('clients/{clientId}/cable-return', [ClientController::class, 'updateCableReturn'])->name('clients.updateCableReturn');
Route::post('clients/{clientId}/onu-return', [ClientController::class, 'updateOnuReturn'])->name('clients.updateOnuReturn');
Route::get('clients/{clientId}/details', [ClientController::class, 'getClientDetails'])->name('clients.details');
Route::get('clients/{clientId}/sms-logs', [ClientController::class, 'smsLogs'])->name('clients.sms-logs');
Route::get('clients/{clientId}/billing', [ClientController::class, 'billingPanel'])->name('clients.billing');

// Client Comments (social-media style)
Route::get('clients/{clientId}/comments', [ClientCommentController::class, 'index'])->name('clients.comments.index');
Route::post('clients/{clientId}/comments', [ClientCommentController::class, 'store'])->name('clients.comments.store');
Route::delete('client-comments/{commentId}', [ClientCommentController::class, 'destroy'])->name('clients.comments.destroy');

//Hotspot Import Export
Route::get('hotspot/export/', [HotspotZoneController::class, 'export'])->name('hotspots.export');
Route::post('hotspot/import/', [HotspotZoneController::class, 'import'])->name('hotspots.import');
Route::get('hotspot/import/create', [HotspotZoneController::class, 'create_import'])->name('hotspots.import.create');
Route::post('hotspot/erase/', [HotspotZoneController::class, 'erase'])->name('hotspots.erase')->middleware('password.confirm');

Route::resource('packages', App\Http\Controllers\PackageController::class);
Route::resource('investments', App\Http\Controllers\InvestmentController::class);

// Daily Office Expense Management
Route::get('office-expenses/report', [OfficeExpenseController::class, 'report'])->name('office-expenses.report');
Route::get('office-expenses/export', [OfficeExpenseController::class, 'export'])->name('office-expenses.export');
Route::get('office-expenses/{officeExpense}/receipt', [OfficeExpenseController::class, 'downloadReceipt'])->name('office-expenses.receipt');
Route::resource('office-expenses', OfficeExpenseController::class);

Route::get('/dashboard', [App\Http\Controllers\HomeController::class, 'index'])->name('dashboard');

// AI: questions about the business numbers (dashboard), churn tracker, reminder SMS tone
Route::post('/dashboard/ask', [App\Http\Controllers\AiInsightsController::class, 'ask'])->name('dashboard.ask');
Route::get('/reports/churn', [App\Http\Controllers\ChurnController::class, 'index'])->name('reports.churn');
Route::get('/billing/reminder-tone', [App\Http\Controllers\ReminderToneController::class, 'edit'])->name('reminder-tone.edit');
Route::post('/billing/reminder-tone', [App\Http\Controllers\ReminderToneController::class, 'update'])->name('reminder-tone.update');
Route::post('/billing/reminder-tone/ai', [App\Http\Controllers\ReminderToneController::class, 'generate'])->name('reminder-tone.generate');

Route::resource('hotspotZones', App\Http\Controllers\HotspotZoneController::class);

Route::get('cardSellers/export/', [App\Http\Controllers\CardSellerController::class, 'export'])->name('cardseller.export');
Route::get('cardSellers/template/', [App\Http\Controllers\CardSellerController::class, 'template'])->name('cardseller.template');
Route::get('cardSellers/sms/create', [App\Http\Controllers\CardSellerController::class, 'create_sms'])->name('cardseller.sms.create');
Route::post('cardSellers/sms', [App\Http\Controllers\CardSellerController::class, 'send_sms'])->name('cardseller.sms');
Route::post('cardSellers/{cardSeller}/sms', [App\Http\Controllers\CardSellerController::class, 'send_single_sms'])->name('cardseller.single_sms');
Route::post('cardSellers/import/', [App\Http\Controllers\CardSellerController::class, 'import'])->name('cardseller.import');
Route::get('cardSellers/import/create', [App\Http\Controllers\CardSellerController::class, 'create_import'])->name('cardseller.import.create');

Route::resource('areas', App\Http\Controllers\AreaController::class);

Route::resource('collectors', App\Http\Controllers\CollectorController::class);

Route::resource('sMSTEMPALTES', App\Http\Controllers\SMS_TEMPALTEController::class);

Route::post('solo_sms',[SmsController::class,"send_sms"])->name('solo_sms');
Route::post('bulk_sms',[SmsController::class,"bulk_sms"])->name('bulk_sms');
Route::get('bulk_sms/preview',[SmsController::class,"preview_bulk_contacts"])->name('bulk_sms.preview');
Route::post('bulk_sms/campaigns',[SmsController::class,"bulk_campaign_start"])->name('bulk_sms.start');
Route::get('bulk_sms/campaigns/unfinished',[SmsController::class,"bulk_campaign_unfinished"])->name('bulk_sms.unfinished');
Route::get('bulk_sms/campaigns/{campaign}',[SmsController::class,"bulk_campaign_show"])->name('bulk_sms.campaign');
Route::post('bulk_sms/campaigns/{campaign}/batch',[SmsController::class,"bulk_campaign_batch"])->name('bulk_sms.batch');
Route::post('bulk_sms/campaigns/{campaign}/retry',[SmsController::class,"bulk_campaign_retry"])->name('bulk_sms.retry');
Route::post('bulk_sms/campaigns/{campaign}/cancel',[SmsController::class,"bulk_campaign_cancel"])->name('bulk_sms.cancel');
Route::post('sms/test',[SmsController::class,"sms_test"])->name('sms.test');
Route::get('sms/balance',[SmsController::class,"sms_balance_json"])->name('sms.balance');
Route::get('create_bulk_sms',[SmsController::class,"create_bulk_sms"])->name('create_bulk_sms');
Route::get('reg_bulk_sms',[SmsController::class,"reg_bulk_sms"])->name('reg_bulk_sms');
Route::get('sms/log',[SmsController::class,"sms_log"])->name('sms_log');

Route::post('bulk-voice-campaign', [App\Http\Controllers\SmsController::class, 'bulk_voice_campaign'])->name('bulk_voice_campaign');
Route::get('bulk-voice-campaign/{campaignId}/status', [App\Http\Controllers\SmsController::class, 'get_voice_campaign_status'])->name('bulk_voice_campaign.status');
Route::post('voice/broadcasts', [App\Http\Controllers\SmsController::class, 'voice_broadcast_store'])->name('voice.broadcasts.store');
Route::delete('voice/broadcasts/{id}', [App\Http\Controllers\SmsController::class, 'voice_broadcast_destroy'])->name('voice.broadcasts.destroy');

Route::resource('cardSellers', App\Http\Controllers\CardSellerController::class);

Route::resource('hotspotClients', App\Http\Controllers\HotspotClientController::class);
Route::post('hotspotClients/{id}/send-sms', [HotspotClientController::class, 'sendSmsReminder'])->name('hotspotClients.sendSms');
Route::post('hotspotClients/{id}/activate', [HotspotClientController::class, 'activatePackage'])->name('hotspotClients.activate');
Route::post('hotspotClients/{id}/extend', [HotspotClientController::class, 'extend'])->name('hotspotClients.extend');
Route::post('hotspotClients/{id}/reset-connection', [HotspotClientController::class, 'resetConnection'])->name('hotspotClients.resetConnection');
Route::get('hotspot', [App\Http\Controllers\HotspotHubController::class, 'index'])->name('hotspot.hub');
Route::get('hotspot/report', [App\Http\Controllers\HotspotReportController::class, 'index'])->name('hotspot.report');
Route::get('hotspot/report/csv', [App\Http\Controllers\HotspotReportController::class, 'csv'])->name('hotspot.report.csv');
Route::get('hotspot/settings', [App\Http\Controllers\HotspotSettingsController::class, 'index'])->name('hotspot.settings');
Route::post('hotspot/settings/prices', [App\Http\Controllers\HotspotSettingsController::class, 'savePrices'])->name('hotspot.settings.prices');
Route::post('hotspot/settings/sms', [App\Http\Controllers\HotspotSettingsController::class, 'saveSms'])->name('hotspot.settings.sms');
Route::post('hotspot/settings/alerts', [App\Http\Controllers\HotspotSettingsController::class, 'saveAlerts'])->name('hotspot.settings.alerts');
Route::post('hotspot/settings/test-sms', [App\Http\Controllers\HotspotSettingsController::class, 'testSms'])->name('hotspot.settings.testSms');
Route::post('hotspot/settings/test-alert', [App\Http\Controllers\HotspotSettingsController::class, 'testAlert'])->name('hotspot.settings.testAlert');
Route::post('hotspot/settings/run', [App\Http\Controllers\HotspotSettingsController::class, 'runNow'])->name('hotspot.settings.run');
Route::get('hotspot-payments',[App\Http\Controllers\HotspotPaymentController::class, 'index'])->name('hotspotPayments.index');
Route::delete('hotspot-payments/{id}', [App\Http\Controllers\HotspotPaymentController::class, 'destroy'])->name('hotspotPayments.destroy');

// MikroTik auto block (hotspot clients)
Route::get('mikrotik', [App\Http\Controllers\MikrotikController::class, 'index'])->name('mikrotik.index');
Route::post('mikrotik/settings', [App\Http\Controllers\MikrotikController::class, 'saveSettings'])->name('mikrotik.settings');
Route::post('mikrotik/token', [App\Http\Controllers\MikrotikController::class, 'regenerateToken'])->name('mikrotik.token');
Route::post('mikrotik/link', [App\Http\Controllers\MikrotikController::class, 'link'])->name('mikrotik.link');
Route::post('mikrotik/unlink', [App\Http\Controllers\MikrotikController::class, 'unlink'])->name('mikrotik.unlink');
Route::post('mikrotik/block-unknown', [App\Http\Controllers\MikrotikController::class, 'blockUnknown'])->name('mikrotik.blockUnknown');
Route::post('mikrotik/allow', [App\Http\Controllers\MikrotikController::class, 'allow'])->name('mikrotik.allow');
Route::post('mikrotik/disallow', [App\Http\Controllers\MikrotikController::class, 'disallow'])->name('mikrotik.disallow');
Route::get('mikrotik/dashboard', [App\Http\Controllers\MikrotikDashboardController::class, 'index'])->name('mikrotik.dashboard');
Route::get('mikrotik/dashboard/data', [App\Http\Controllers\MikrotikDashboardController::class, 'data'])->name('mikrotik.dashboard.data');
Route::post('mikrotik/backups', [App\Http\Controllers\MikrotikDashboardController::class, 'backupNow'])->name('mikrotik.backups.now');
Route::get('mikrotik/backups/{name}', [App\Http\Controllers\MikrotikDashboardController::class, 'download'])->name('mikrotik.backups.download');
Route::get('mikrotik/live',[App\Http\Controllers\MikrotikController::class, 'live'])->name('mikrotik.live');
Route::post('mikrotik/api', [App\Http\Controllers\MikrotikController::class, 'saveApi'])->name('mikrotik.api');

Route::get('/tickets/ratings', [App\Http\Controllers\TicketRatingController::class, 'report'])->name('tickets.ratings');
Route::get('/tickets/analytics', [App\Http\Controllers\TicketAnalyticsController::class, 'index'])->name('tickets.analytics');
Route::resource('complain-types', App\Http\Controllers\ComplainTypeController::class);

Route::get('/tickets', TicketManager::class)->name('tickets.live');
Route::post('/tickets/send-telegram', [App\Http\Controllers\TicketController::class, 'sendTelegramToGroup'])->name('tickets.send-telegram');

Route::get('/technicians', TechnicianManager::class)->name('technicians');
// technician accounts: the tickets assigned to them, on their phone
Route::get('/my-tickets', App\Http\Livewire\TechTickets::class)->name('tech.tickets');

// Team chat: office group, one-to-one, and one thread per ticket (App\Services\TeamChat)
Route::get('chat', [App\Http\Controllers\ChatController::class, 'index'])->name('chat.index');
Route::get('chat/feed', [App\Http\Controllers\ChatController::class, 'feed'])->name('chat.feed');
Route::get('chat/unread', [App\Http\Controllers\ChatController::class, 'unread'])->name('chat.unread');
Route::get('chat/ticket/{ticketId}', [App\Http\Controllers\ChatController::class, 'ticket'])->whereNumber('ticketId')->name('chat.ticket');
Route::get('chat/with/{userId}', [App\Http\Controllers\ChatController::class, 'direct'])->whereNumber('userId')->name('chat.direct');
Route::get('chat/{conversationId}/messages', [App\Http\Controllers\ChatController::class, 'older'])->whereNumber('conversationId')->name('chat.older');
Route::post('chat/{conversationId}/messages', [App\Http\Controllers\ChatController::class, 'send'])->whereNumber('conversationId')->middleware('throttle:60,1')->name('chat.send');
Route::delete('chat/messages/{messageId}', [App\Http\Controllers\ChatController::class, 'destroy'])->whereNumber('messageId')->name('chat.destroy');
Route::prefix('chat/messages/{messageId}')->where(['messageId' => '[0-9]+'])->middleware('throttle:60,1')->group(function () {
    Route::post('react', [App\Http\Controllers\ChatToolController::class, 'react'])->name('chat.react');
    Route::post('pin', [App\Http\Controllers\ChatToolController::class, 'pin'])->name('chat.pin');
    Route::post('edit', [App\Http\Controllers\ChatToolController::class, 'edit'])->name('chat.edit');
    Route::post('forward', [App\Http\Controllers\ChatToolController::class, 'forward'])->name('chat.forward');
    Route::get('readers', [App\Http\Controllers\ChatToolController::class, 'readers'])->name('chat.readers');
    Route::post('text', [App\Http\Controllers\ChatToolController::class, 'text'])->name('chat.text');
    Route::post('task', [App\Http\Controllers\ChatToolController::class, 'task'])->name('chat.task');
});
Route::get('chat/tasks', [App\Http\Controllers\ChatToolController::class, 'tasks'])->name('chat.tasks');
Route::post('chat/tasks/{taskId}/done', [App\Http\Controllers\ChatToolController::class, 'done'])->whereNumber('taskId')->name('chat.tasks.done');
Route::delete('chat/tasks/{taskId}', [App\Http\Controllers\ChatToolController::class, 'drop'])->whereNumber('taskId')->name('chat.tasks.drop');
Route::get('chat/search', [App\Http\Controllers\ChatToolController::class, 'search'])->middleware('throttle:60,1')->name('chat.search');
Route::get('chat/{conversationId}/photos', [App\Http\Controllers\ChatToolController::class, 'photos'])->whereNumber('conversationId')->name('chat.photos');
Route::post('chat/push', [App\Http\Controllers\ChatController::class, 'subscribe'])->middleware('throttle:20,1')->name('chat.push.store');
Route::delete('chat/push', [App\Http\Controllers\ChatController::class, 'unsubscribe'])->name('chat.push.destroy');
Route::get('chat/files/{messageId}', [App\Http\Controllers\ChatController::class, 'file'])->whereNumber('messageId')->name('chat.file');

// Employees & salary
Route::post('employees/{employee}/toggle-status', [App\Http\Controllers\EmployeeController::class, 'toggleStatus'])->name('employees.toggle-status');
Route::resource('employees', App\Http\Controllers\EmployeeController::class);
Route::get('salaries', [App\Http\Controllers\SalaryController::class, 'index'])->name('salaries.index');
Route::post('salaries/generate', [App\Http\Controllers\SalaryController::class, 'generate'])->name('salaries.generate');
Route::get('salaries/report', [App\Http\Controllers\SalaryController::class, 'report'])->name('salaries.report');
Route::get('salaries/export', [App\Http\Controllers\SalaryController::class, 'export'])->name('salaries.export');
Route::put('salaries/{slip}', [App\Http\Controllers\SalaryController::class, 'adjust'])->whereNumber('slip')->name('salaries.adjust');
Route::delete('salaries/{slip}', [App\Http\Controllers\SalaryController::class, 'destroy'])->whereNumber('slip')->name('salaries.destroy');
Route::post('salaries/{slip}/pay', [App\Http\Controllers\SalaryController::class, 'pay'])->whereNumber('slip')->name('salaries.pay');
Route::get('salaries/{slip}/payslip', [App\Http\Controllers\SalaryController::class, 'payslip'])->whereNumber('slip')->name('salaries.payslip');
Route::delete('salary-payments/{payment}', [App\Http\Controllers\SalaryController::class, 'destroyPayment'])->name('salary-payments.destroy');
Route::get('salary-advances', [App\Http\Controllers\SalaryAdvanceController::class, 'index'])->name('salary-advances.index');
Route::post('salary-advances', [App\Http\Controllers\SalaryAdvanceController::class, 'store'])->name('salary-advances.store');
Route::delete('salary-advances/{advance}', [App\Http\Controllers\SalaryAdvanceController::class, 'destroy'])->name('salary-advances.destroy');

// Due Bills Management
Route::get('due-bills/report', [App\Http\Controllers\DueBillController::class, 'report'])->name('due-bills.report');
Route::get('due-bills/report/export', [App\Http\Controllers\DueBillController::class, 'reportExport'])->name('due-bills.report.export');
Route::get('due-bills/report/print', [App\Http\Controllers\DueBillController::class, 'reportPrint'])->name('due-bills.report.print');
// Call list: who to ask for unpaid bills today, and what they said
Route::get('my-collection', [App\Http\Controllers\MyCollectionController::class, 'index'])->name('collection.mine');
Route::post('my-collection/{clientId}/pay', [App\Http\Controllers\MyCollectionController::class, 'pay'])->whereNumber('clientId')->name('collection.pay');
Route::post('my-collection/{clientId}/visit', [App\Http\Controllers\MyCollectionController::class, 'visit'])->whereNumber('clientId')->name('collection.visit');
Route::post('my-collection/{clientId}/location', [App\Http\Controllers\MyCollectionController::class, 'location'])->whereNumber('clientId')->name('collection.location');
Route::get('field-collection', [App\Http\Controllers\FieldCollectionController::class, 'index'])->name('field-collection.index');
Route::get('field-collection/clients', [App\Http\Controllers\FieldCollectionController::class, 'clientsPage'])->name('field-collection.clients');
Route::post('field-collection/clients', [App\Http\Controllers\FieldCollectionController::class, 'assign'])->name('field-collection.assign');
Route::post('field-collection/receive/{user}', [App\Http\Controllers\FieldCollectionController::class, 'receive'])->whereNumber('user')->name('field-collection.receive');
Route::delete('field-collection/handover/{id}', [App\Http\Controllers\FieldCollectionController::class, 'undo'])->whereNumber('id')->name('field-collection.undo');
Route::get('payment-claims', [App\Http\Controllers\PaymentClaimController::class, 'index'])->name('payment-claims.index');
Route::post('payment-claims/{id}/approve', [App\Http\Controllers\PaymentClaimController::class, 'approve'])->whereNumber('id')->name('payment-claims.approve');
Route::post('payment-claims/{id}/reject', [App\Http\Controllers\PaymentClaimController::class, 'reject'])->whereNumber('id')->name('payment-claims.reject');
Route::get('due-bills/call-list', [App\Http\Controllers\BillCallListController::class, 'index'])->name('due-bills.call-list');
Route::post('due-bills/call-list/{clientId}', [App\Http\Controllers\BillCallListController::class, 'store'])->whereNumber('clientId')->name('due-bills.call-list.store');
// Monthly bills for many clients at once (declared before the resource so "generate" is not read as a bill id)
Route::get('due-bills/generate', [App\Http\Controllers\DueBillController::class, 'generate'])->name('due-bills.generate');
Route::get('due-bills/generate/preview', [App\Http\Controllers\DueBillController::class, 'generatePreview'])->name('due-bills.generate.preview');
Route::post('due-bills/generate', [App\Http\Controllers\DueBillController::class, 'generateRun'])->name('due-bills.generate.run');
// "Collect payment" dialog (bills list + bill page)
Route::get('due-bills/{id}/collect', [App\Http\Controllers\DueBillController::class, 'collectInfo'])->whereNumber('id')->name('due-bills.collect-info');
Route::post('due-bills/{id}/collect', [App\Http\Controllers\DueBillController::class, 'collect'])->whereNumber('id')->name('due-bills.collect');
// Clients list "Pay" button: which bill the Collect dialog should open for this client
Route::get('clients/{clientId}/collect-bill', [App\Http\Controllers\DueBillController::class, 'clientCollectBill'])->whereNumber('clientId')->name('due-bills.client-collect-bill');
Route::get('due-bills/{id}/invoice', [App\Http\Controllers\DueBillController::class, 'invoice'])->name('due-bills.invoice');
Route::post('due-bills/{id}/mark-paid', [App\Http\Controllers\DueBillController::class, 'markAsPaid'])->name('due-bills.mark-paid');
Route::post('due-bills/{id}/send-reminder', [App\Http\Controllers\DueBillController::class, 'sendReminder'])->name('due-bills.send-reminder');
Route::post('due-bills/send-bulk-reminders', [App\Http\Controllers\DueBillController::class, 'sendBulkReminders'])->name('due-bills.send-bulk-reminders');
Route::post('due-bills/send-telegram', [App\Http\Controllers\DueBillController::class, 'sendTelegramNotification'])->name('due-bills.send-telegram');
Route::post('due-bills/{id}/share-invoice', [App\Http\Controllers\DueBillController::class, 'shareInvoice'])->name('due-bills.share-invoice');
Route::get('due-bills/{id}/invoice-pdf', [App\Http\Controllers\DueBillController::class, 'invoicePdf'])->name('due-bills.invoice-pdf');
Route::resource('due-bills', App\Http\Controllers\DueBillController::class);
Route::get('clients/{id}/due-bills', [App\Http\Controllers\DueBillController::class, 'clientBills'])->name('clients.due-bills');
Route::get('clients/{id}/bills-statement-pdf', [App\Http\Controllers\DueBillController::class, 'billStatementPdf'])->name('clients.bills-statement-pdf');

// Due Bill Payments Management
Route::get('due-bill-payments/report', [App\Http\Controllers\DueBillPaymentController::class, 'report'])->name('due-bill-payments.report');
Route::get('due-bill-payments/{id}/invoice', [App\Http\Controllers\DueBillPaymentController::class, 'invoice'])->name('due-bill-payments.invoice');
Route::resource('due-bill-payments', App\Http\Controllers\DueBillPaymentController::class);
Route::get('clients/{id}/payment-history', [App\Http\Controllers\DueBillPaymentController::class, 'clientPaymentHistory'])->name('clients.payment-history');
Route::get('clients/{id}/payments-statement-pdf', [App\Http\Controllers\DueBillPaymentController::class, 'paymentStatementPdf'])->name('clients.payments-statement-pdf');

// Client Wallet: advance (অগ্রিম) & security deposit (জামানত)
Route::get('client-wallet', [ClientWalletController::class, 'index'])->name('client-wallet.index');
Route::get('client-wallet/{id}/receipt', [ClientWalletController::class, 'receipt'])->name('client-wallet.receipt');
Route::post('client-wallet/{id}/void', [ClientWalletController::class, 'void'])->name('client-wallet.void');
Route::get('clients/{clientId}/wallet', [ClientWalletController::class, 'snapshot'])->name('client-wallet.snapshot');
Route::post('clients/{clientId}/wallet/receive', [ClientWalletController::class, 'receive'])->name('client-wallet.receive');
Route::post('clients/{clientId}/wallet/refund', [ClientWalletController::class, 'refund'])->name('client-wallet.refund');
Route::post('clients/{clientId}/wallet/settle-deposit', [ClientWalletController::class, 'settleDeposit'])->name('client-wallet.settle');
Route::post('clients/{clientId}/wallet/apply-advance', [ClientWalletController::class, 'applyAdvance'])->name('client-wallet.apply');

// Inventory: ISP supplies stock (used on tickets from the ticket screen)
Route::get('inventory', [App\Http\Controllers\InventoryController::class, 'index'])->name('inventory.index');
Route::post('inventory', [App\Http\Controllers\InventoryController::class, 'store'])->name('inventory.store');
Route::get('inventory/{item}', [App\Http\Controllers\InventoryController::class, 'show'])->whereNumber('item')->name('inventory.show');
Route::put('inventory/{item}', [App\Http\Controllers\InventoryController::class, 'update'])->whereNumber('item')->name('inventory.update');
Route::post('inventory/{item}/stock-in', [App\Http\Controllers\InventoryController::class, 'stockIn'])->whereNumber('item')->name('inventory.stock-in');
Route::post('inventory/{item}/adjust', [App\Http\Controllers\InventoryController::class, 'adjust'])->whereNumber('item')->name('inventory.adjust');
Route::post('inventory/{item}/toggle', [App\Http\Controllers\InventoryController::class, 'toggle'])->whereNumber('item')->name('inventory.toggle');

// A pending client (new connection) gets the customer ID the ISP gave
Route::post('clients/{clientId}/customer-id', [ClientController::class, 'setCustomerId'])->whereNumber('clientId')->name('clients.customer-id');

// Scheduled tasks (Settings): what runs on its own and how to switch the scheduler on
Route::get('settings/scheduled-tasks', [App\Http\Controllers\ScheduledTaskController::class, 'index'])->name('scheduled-tasks.index');
Route::post('settings/scheduled-tasks/script', [App\Http\Controllers\ScheduledTaskController::class, 'script'])->name('scheduled-tasks.script');
Route::post('settings/scheduled-tasks/bill-reminders', [App\Http\Controllers\ScheduledTaskController::class, 'billReminders'])->name('scheduled-tasks.bill-reminders');

// Expiry alerts (Settings): automatic SMS to ISP clients before / on / after their expiry date
Route::get('settings/notices', [App\Http\Controllers\NoticeController::class, 'index'])->name('notices.index');
Route::post('settings/notices', [App\Http\Controllers\NoticeController::class, 'update'])->name('notices.update');
Route::post('settings/notices/test', [App\Http\Controllers\NoticeController::class, 'test'])->name('notices.test');
Route::get('settings/expiry-alerts', [App\Http\Controllers\ExpiryAlertController::class, 'index'])->name('expiry-alerts.index');
Route::post('settings/expiry-alerts', [App\Http\Controllers\ExpiryAlertController::class, 'update'])->name('expiry-alerts.update');
Route::post('settings/expiry-alerts/test', [App\Http\Controllers\ExpiryAlertController::class, 'test'])->name('expiry-alerts.test');
Route::post('settings/expiry-alerts/run', [App\Http\Controllers\ExpiryAlertController::class, 'run'])->name('expiry-alerts.run');

// Profit and loss: asks for the password again, like the commission box on the dashboard
Route::get('reports/profit', [App\Http\Controllers\ProfitReportController::class, 'index'])->middleware('password.confirm')->name('reports.profit');

// Cash closing (Office): count the cash box against the cash entries of the day
Route::get('cash-closing', [App\Http\Controllers\CashClosingController::class, 'index'])->name('cash-closing.index');
Route::post('cash-closing', [App\Http\Controllers\CashClosingController::class, 'store'])->name('cash-closing.store');
Route::post('cash-closing/start', [App\Http\Controllers\CashClosingController::class, 'start'])->name('cash-closing.start');
Route::delete('cash-closing/{closing}', [App\Http\Controllers\CashClosingController::class, 'destroy'])->whereNumber('closing')->name('cash-closing.destroy');

// Activity log (Settings): who changed what. Admins only, see config/roles.php
Route::get('settings/activity-log', [App\Http\Controllers\ActivityLogController::class, 'index'])->name('activity-log.index');

// Database backup (Settings): list, make one now, download. Admins only, see config/roles.php
Route::get('settings/database-backup', [App\Http\Controllers\DatabaseBackupController::class, 'index'])->name('db-backups.index');
Route::post('settings/database-backup', [App\Http\Controllers\DatabaseBackupController::class, 'store'])->name('db-backups.store');
Route::get('settings/database-backup/{name}', [App\Http\Controllers\DatabaseBackupController::class, 'download'])->where('name', 'backup-[0-9_-]+\.sql\.gz')->name('db-backups.download');

// ISP Settings Management
Route::get('isp-settings', [App\Http\Controllers\IspSettingController::class, 'index'])->name('isp-settings.index');
Route::post('isp-settings', [App\Http\Controllers\IspSettingController::class, 'store'])->name('isp-settings.store');
Route::post('isp-settings/{id}', [App\Http\Controllers\IspSettingController::class, 'update'])->name('isp-settings.update');
Route::post('isp-settings/{id}/default', [App\Http\Controllers\IspSettingController::class, 'setDefault'])->name('isp-settings.default');
Route::delete('isp-settings/{id}', [App\Http\Controllers\IspSettingController::class, 'destroy'])->name('isp-settings.destroy');

Route::post('/api/check-master-password', [HomeController::class, 'checkMasterPassword'])->middleware('throttle:5,1')->name('dashboard.commission');

Route::post('/locale', function (Request $request) {
    $locale = $request->input('locale', 'en');
    $supported = ['en', 'bn'];

    if (!in_array($locale, $supported)) {
        $locale = 'en';
    }

    session(['locale' => $locale]);

    if (Auth::check()) {
        Auth::user()->update(['locale' => $locale]);
    }

    return redirect()->back();
})->name('locale.switch');
});

