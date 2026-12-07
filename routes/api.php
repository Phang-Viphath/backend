<?php

/*
| These routes are registered twice by RouteServiceProvider:
|   /api/...     (current clients, unchanged)
|   /api/v1/...  (versioned; route names prefixed with "v1.")
| New clients should use /api/v1. A future breaking change goes in a new routes/api_v2.php.
*/

use App\Http\Controllers\WishlistController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\{
    ActivityLogController,
    AuthController,
    RoleController,
    UserController,
    RoomController,
    ProfileController,
    GuestsController,
    ReservationsController,
    ReviewController,
    HistorysController,
    ReportsController,
    PermissionController,
    PermissionRolesController,
    UsersRolesController,
    BakongController,
    TelegramController,
    NotificationController,
    GoogleAuthController,
    ContactController,
    SettingsController,
    CouponController,
    LostAndFoundController,
    GuestServiceRequestController,
    RoomMaintenanceController,
    SeasonalPricingController,
    SystemBackupController,
    PosController,
    ExpenseController
};

// Auth routes
Route::controller(AuthController::class)->group(function () {
    Route::post('register', 'register')->middleware('throttle:register');
    Route::post('login', 'login')->name('login')->middleware('throttle:login');
    Route::post('login/2fa', 'verifyTwoFactor')->middleware('throttle:login');
    Route::post('login/2fa/resend', 'resendTwoFactor')->middleware('throttle:register');
    Route::post('logout', 'logout');
    Route::post('forgot-password', 'forgotPassword')->middleware('throttle:register');
    Route::post('reset-password', 'resetPassword')->middleware('throttle:login');
});

// ---- Public (client website) ----
Route::get('public/rooms', [RoomController::class, 'index']);
Route::get('public/rooms/types', [RoomController::class, 'types']);
Route::get('public/rooms/{room}', [RoomController::class, 'show'])->whereNumber('room');
Route::get('public/rooms/{room}/availability', [RoomController::class, 'availability'])->whereNumber('room');
Route::post('public/rooms/calculate-pricing', [SeasonalPricingController::class, 'calculate']);
Route::get('public/rooms/{room}/reviews', [ReviewController::class, 'roomReviews'])->whereNumber('room');
Route::get('public/settings', [SettingsController::class, 'getPublicSettings']);
Route::get('public/avatar-proxy', [GoogleAuthController::class, 'proxyAvatar']);
Route::post('public/contact', [ContactController::class, 'sendMessage'])->middleware('throttle:register');
Route::post('public/coupons/validate', [CouponController::class, 'validatePublic'])->middleware('throttle:concierge');
Route::get('public/coupons/active', [CouponController::class, 'activePublic']);
Route::post('public/guests', [GuestsController::class, 'store'])->middleware('throttle:register');
Route::get('public/reservations/{id}/invoice-pdf', [ReservationsController::class, 'downloadInvoicePdf']);
Route::post('public/reservations/{id}/send-email-invoice', [ReservationsController::class, 'sendEmailInvoice'])->whereNumber('id')->middleware('throttle:register');
Route::post('public/reservations/track', [ReservationsController::class, 'trackBooking'])->middleware('throttle:concierge');
Route::post('public/reservations/{id}/pre-checkin', [ReservationsController::class, 'preCheckIn'])->whereNumber('id')->middleware('throttle:concierge');
Route::get('public/reservations/{id}/boarding-pass', [ReservationsController::class, 'boardingPass'])->whereNumber('id');
Route::get('public/concierge/room/{roomNumber}', [GuestServiceRequestController::class, 'conciergeRoomInfo']);
Route::get('public/concierge-services', [GuestServiceRequestController::class, 'publicServicesIndex']);
Route::get('public/addon-services', [\App\Http\Controllers\AddonServiceController::class, 'publicIndex']);
Route::get('public/rooms/{id}/ical/{token}.ics', [RoomController::class, 'publicIcalFeed'])->whereNumber('id');
Route::post('public/concierge/room/{roomNumber}/request', [GuestServiceRequestController::class, 'conciergeStoreRequest'])->middleware('throttle:concierge');
Route::post('public/concierge/room/{roomNumber}/feedback', [GuestServiceRequestController::class, 'conciergeStoreFeedback'])->middleware('throttle:concierge');
Route::get('public/concierge/chat/{roomNumber}', [\App\Http\Controllers\ConciergeChatController::class, 'getGuestMessages']);
Route::post('public/concierge/chat', [\App\Http\Controllers\ConciergeChatController::class, 'sendGuestMessage'])->middleware('throttle:concierge');
// In-Room Dining & POS Public Routes
Route::get('public/pos/menu', [PosController::class, 'getMenu']);
Route::get('public/pos/room/{roomNumber}/orders', [PosController::class, 'getRoomOrders']);
Route::post('public/pos/orders', [PosController::class, 'storeOrder'])->middleware('throttle:concierge');
Route::post('public/guests/login', [GuestsController::class, 'loginByEmail'])->middleware('throttle:login');
Route::post('public/guests/forgot-password', [GuestsController::class, 'forgotPassword'])->middleware('throttle:register');
Route::post('public/guests/reset-password', [GuestsController::class, 'resetPassword'])->middleware('throttle:login');
Route::get('/auth/guest/google', [GoogleAuthController::class, 'guestRedirect']);
Route::get('/auth/google/callback', [GoogleAuthController::class, 'guestCallback']);

Route::middleware('throttle:payment')->group(function () {
    Route::post('public/bakong/khqr', [BakongController::class, 'generateKhqr']);
    Route::post('public/bakong/verify', [BakongController::class, 'verifyPayment']);
    Route::post('public/bakong/verify-transaction', [BakongController::class, 'verifyTransaction']);
});

// Logged-in guest only (guest JWT from public/guests/login or sign up).
Route::middleware('auth:guest')->group(function () {
    Route::get('public/guests/me', [GuestsController::class, 'me']);
    Route::get('public/guests/loyalty', [GuestsController::class, 'myLoyalty']);
    Route::put('public/guests/me', [GuestsController::class, 'updateMe']);
    Route::post('public/guests/me/image', [GuestsController::class, 'uploadMyImage']);
    Route::put('public/guests/me/password', [GuestsController::class, 'changeMyPassword']);
    Route::post('public/guests/logout', [GuestsController::class, 'logoutGuest']);
    Route::get('public/reservations/history', [ReservationsController::class, 'publicHistory']);
    Route::post('public/reservations', [ReservationsController::class, 'storePublic']);
    Route::post('public/reservations/batch', [ReservationsController::class, 'storeBatchPublic']);
    Route::get('public/reviews/mine', [ReviewController::class, 'myReviews']);
    Route::post('public/reservations/{id}/review', [ReviewController::class, 'storeForReservation']);
    Route::get('public/notifications', [NotificationController::class, 'publicIndex']);
    Route::post('public/notifications/mark-all-read', [NotificationController::class, 'publicMarkAllRead']);
    Route::post('public/notifications/{id}/mark-read', [NotificationController::class, 'publicMarkRead'])->whereNumber('id');
    Route::get('public/my-service-requests', [GuestServiceRequestController::class, 'publicIndex']);
    Route::post('public/reservations/{id}/service-requests', [GuestServiceRequestController::class, 'publicStore'])->whereNumber('id');
    Route::get('public/wishlist', [WishlistController::class, 'index']);
    Route::post('public/wishlist/toggle', [WishlistController::class, 'toggle']);
});

// Guest (own reservations only) or admin staff (any reservation).
Route::middleware(['auth:api,guest', 'log.activity'])->group(function () {
    Route::post('public/reservations/{id}/confirm-payment', [ReservationsController::class, 'confirmPayment']);
    Route::post('public/reservations/{id}/cancel', [ReservationsController::class, 'cancelPublic']);
    Route::post('public/reservations/{id}/reschedule', [ReservationsController::class, 'reschedulePublic']);
});

// Protected admin API routes (every create/update/delete is written to the audit log)
Route::middleware(['auth:api', 'log.activity'])->group(function () {
    Route::apiResource('role', RoleController::class)->middleware('permission:Role.View');
    Route::apiResource('permissions', PermissionController::class)->middleware('permission:Permission.View');
    Route::apiResource('users', UserController::class)->middleware('permission:User.View');
    Route::middleware('permission:Housekeeping.View,Rooms.View,Reservations.View')->group(function () {
        Route::put('rooms/{id}/status', [RoomController::class, 'updateStatus'])->whereNumber('id');
        Route::put('rooms/{id}/housekeeping', [RoomController::class, 'updateHousekeeping'])->whereNumber('id');
        Route::put('rooms/{id}/inspect', [RoomController::class, 'inspectRoom'])->whereNumber('id');
        Route::get('housekeeping/staff', [RoomController::class, 'housekeepingStaff']);
        Route::apiResource('lost-and-found', LostAndFoundController::class);
    });
    Route::apiResource('maintenances', RoomMaintenanceController::class)->middleware('permission:Maintenance.View,Housekeeping.View,Rooms.View');
    Route::post('maintenances/{id}/resolve', [RoomMaintenanceController::class, 'resolve'])->whereNumber('id')->middleware('permission:Maintenance.View,Housekeeping.View,Rooms.View');
    Route::middleware('permission:Housekeeping.View,Reservations.View,Rooms.View')->group(function () {
        Route::get('service-requests', [GuestServiceRequestController::class, 'adminIndex']);
        Route::put('service-requests/{id}/status', [GuestServiceRequestController::class, 'updateStatus'])->whereNumber('id');
        Route::delete('service-requests/{id}', [GuestServiceRequestController::class, 'destroy'])->whereNumber('id');

        Route::get('concierge-services', [GuestServiceRequestController::class, 'adminServicesIndex']);
        Route::post('concierge-services', [GuestServiceRequestController::class, 'storeService']);
        Route::put('concierge-services/{id}', [GuestServiceRequestController::class, 'updateService'])->whereNumber('id');
        Route::delete('concierge-services/{id}', [GuestServiceRequestController::class, 'deleteService'])->whereNumber('id');

        Route::get('addon-services', [\App\Http\Controllers\AddonServiceController::class, 'index']);
        Route::post('addon-services', [\App\Http\Controllers\AddonServiceController::class, 'store']);
        Route::put('addon-services/{id}', [\App\Http\Controllers\AddonServiceController::class, 'update'])->whereNumber('id');
        Route::delete('addon-services/{id}', [\App\Http\Controllers\AddonServiceController::class, 'destroy'])->whereNumber('id');
    });
    
    // In-Stay Guest Live Chat (Reception Desk)
    Route::middleware('permission:Reservations.View,Rooms.View')->group(function () {
        Route::get('concierge-chats', [\App\Http\Controllers\ConciergeChatController::class, 'getAdminChatThreads']);
        Route::get('concierge-chats/{roomNumber}', [\App\Http\Controllers\ConciergeChatController::class, 'getAdminThreadMessages']);
        Route::post('concierge-chats/{roomNumber}/reply', [\App\Http\Controllers\ConciergeChatController::class, 'sendAdminReply']);
    });

    // Rooms: read access for Rooms/Reservations/Housekeeping/Maintenance/Dashboard; write access strictly Rooms.View
    Route::get('rooms', [RoomController::class, 'index'])->middleware('permission:Rooms.View,Reservations.View,Housekeeping.View,Maintenance.View,Dashboard.View');
    Route::get('rooms/{room}', [RoomController::class, 'show'])->whereNumber('room')->middleware('permission:Rooms.View,Reservations.View,Housekeeping.View,Maintenance.View');
    Route::get('rooms/{id}/qr-token', [RoomController::class, 'qrToken'])->whereNumber('id')->middleware('permission:Rooms.View,Reservations.View');
    Route::get('rooms/{id}/ical-settings', [RoomController::class, 'icalSettings'])->whereNumber('id')->middleware('permission:Rooms.View,Reservations.View');
    Route::post('rooms/{id}/ical-sync', [RoomController::class, 'syncIcal'])->whereNumber('id')->middleware('permission:Rooms.View,Reservations.View');
    Route::middleware('permission:Rooms.View')->group(function () {
        Route::post('rooms', [RoomController::class, 'store']);
        Route::put('rooms/{room}', [RoomController::class, 'update'])->whereNumber('room');
        Route::patch('rooms/{room}', [RoomController::class, 'update'])->whereNumber('room');
        Route::delete('rooms/{room}', [RoomController::class, 'destroy'])->whereNumber('room');
    });

    Route::middleware('permission:Rooms.View,Reservations.View')->group(function () {
        Route::apiResource('seasonal-pricings', SeasonalPricingController::class);
        Route::patch('seasonal-pricings/{id}/toggle', [SeasonalPricingController::class, 'toggleActive'])->whereNumber('id');
    });

    Route::middleware('permission:Guests.View,Reservations.View')->group(function () {
        Route::apiResource('guests', GuestsController::class);
        Route::get('guests/{id}/loyalty', [GuestsController::class, 'guestLoyalty'])->whereNumber('id');
        Route::post('guests/{id}/verify-kyc', [GuestsController::class, 'verifyKyc'])->whereNumber('id');
        Route::get('guests/{id}/registration-card', [GuestsController::class, 'registrationCard'])->whereNumber('id');
    });

    Route::middleware('permission:Reservations.View')->group(function () {
        Route::post('reservations/walk-in', [ReservationsController::class, 'walkIn']);
        Route::post('reservations/batch', [ReservationsController::class, 'storeBatchAdmin']);
        Route::post('reservations/group/{bookingGroupId}/quick-status', [ReservationsController::class, 'quickStatusGroup']);
        Route::apiResource('reservations', ReservationsController::class);
        Route::post('reservations/{id}/add-ons', [ReservationsController::class, 'addExtraService'])->whereNumber('id');
        Route::post('reservations/{id}/quick-status', [ReservationsController::class, 'quickStatus'])->whereNumber('id');
        Route::get('reservations/{id}/unpaid-pos', [ReservationsController::class, 'unpaidPosOrders'])->whereNumber('id');
        Route::post('reservations/{id}/mark-pos-paid', [ReservationsController::class, 'markPosPaid'])->whereNumber('id');
        Route::post('reservations/{id}/collect-balance', [ReservationsController::class, 'collectBalance'])->whereNumber('id');
        Route::post('reservations/{id}/transfer-room', [ReservationsController::class, 'transferRoom'])->whereNumber('id');
        Route::post('reservations/scan-checkin', [ReservationsController::class, 'scanCheckIn']);
        Route::get('reservations/{id}/boarding-pass', [ReservationsController::class, 'boardingPass'])->whereNumber('id');
        Route::post('reservations/{id}/send-email-invoice', [ReservationsController::class, 'sendEmailInvoice'])->whereNumber('id');
        
        // Front Desk Shift Management & Handover
        Route::get('shifts/current', [\App\Http\Controllers\FrontDeskShiftController::class, 'current']);
        Route::post('shifts/start', [\App\Http\Controllers\FrontDeskShiftController::class, 'start']);
        Route::get('shifts/{id}/summary', [\App\Http\Controllers\FrontDeskShiftController::class, 'summary'])->whereNumber('id');
        Route::post('shifts/{id}/close', [\App\Http\Controllers\FrontDeskShiftController::class, 'close'])->whereNumber('id');
        Route::get('shifts', [\App\Http\Controllers\FrontDeskShiftController::class, 'index']);
    });
    
    Route::apiResource('historys', HistorysController::class)->middleware('permission:Historys.View,Reservations.View');
    Route::middleware('permission:Rooms.View,Reservations.View')->group(function () {
        Route::get('reviews', [ReviewController::class, 'index']);
        Route::put('reviews/{id}/reply', [ReviewController::class, 'reply'])->whereNumber('id');
        Route::delete('reviews/{id}', [ReviewController::class, 'destroy']);
    });
    Route::get('activity_logs', [ActivityLogController::class, 'index'])->middleware('permission:Activity_Logs.View');
    Route::get('activity-logs', [ActivityLogController::class, 'index'])->middleware('permission:Activity_Logs.View');
    Route::apiResource('coupons', CouponController::class)->middleware('permission:Coupons.View');
    Route::get('permission_roles', [PermissionRolesController::class, 'index'])->middleware('permission:Permission_Roles.View');
    Route::post('permission_roles', [PermissionRolesController::class, 'store'])->middleware('permission:Permission_Roles.View');
    Route::put('permission_roles/{roleId}/{permissionId}', [PermissionRolesController::class, 'update'])->middleware('permission:Permission_Roles.View');
    Route::delete('permission_roles/{roleId}/{permissionId}', [PermissionRolesController::class, 'destroy'])->middleware('permission:Permission_Roles.View');
    Route::get('users_roles', [UsersRolesController::class, 'index'])->middleware('permission:Users_Roles.View');
    Route::post('users_roles', [UsersRolesController::class, 'store'])->middleware('permission:Users_Roles.View');
    Route::put('users_roles/{userId}/{roleId}', [UsersRolesController::class, 'update'])->middleware('permission:Users_Roles.View');
    Route::delete('users_roles/{userId}/{roleId}', [UsersRolesController::class, 'destroy'])->middleware('permission:Users_Roles.View');
    Route::post('users/{id}/profile/image', [UserController::class, 'uploadProfileImage'])->middleware('permission:User.View');
    Route::delete('users/{id}/profile/image', [UserController::class, 'removeProfileImage'])->middleware('permission:User.View');
    Route::get('reports', [ReportsController::class, 'index'])->middleware('permission:Reports.View');
    Route::apiResource('expenses', ExpenseController::class)->middleware('permission:Reports.View');
    Route::get('reports/occupancy-forecast', [ReportsController::class, 'occupancyForecast'])->middleware('permission:Reports.View,Dashboard.View');
    Route::get('reports/night-audit', [ReportsController::class, 'nightAudit'])->middleware('permission:Reports.View,Reservations.View');
    Route::post('reports/night-audit/close', [ReportsController::class, 'closeNightAudit'])->middleware('permission:Reports.View,Reservations.View');
    Route::post('reports/night-audit/send-telegram', [ReportsController::class, 'sendNightAuditTelegram'])->middleware('permission:Reports.View,Reservations.View');
    Route::get('reports/night-audit/history', [ReportsController::class, 'nightAuditHistory'])->middleware('permission:Reports.View,Reservations.View');
    Route::post('reports/night-audit/run-scheduler', [ReportsController::class, 'runAutomatedNightAudit'])->middleware('permission:Reports.View,Settings.View');
    Route::get('reports/night-audit/scheduler-info', [ReportsController::class, 'schedulerInfo'])->middleware('permission:Reports.View,Settings.View');
    Route::get('/user', [ProfileController::class, 'getProfile']);
    Route::put('/profile', [ProfileController::class, 'updateProfile']);
    Route::post('/profile/image', [ProfileController::class, 'uploadImage']);
    Route::delete('/profile/image', [ProfileController::class, 'removeImage']);
    Route::put('/profile/password', [ProfileController::class, 'changePassword']);
    Route::post('/profile/2fa/toggle', [ProfileController::class, 'toggleTwoFactor']);
    Route::post('/profile/verify-email', [ProfileController::class, 'verifyEmailNow']);
    Route::get('/telegram/updates', [TelegramController::class, 'getUpdates']);
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead']);
    Route::post('/notifications/{id}/mark-read', [NotificationController::class, 'markRead']);
    Route::get('/settings', [SettingsController::class, 'index']);
    Route::post('/settings', [SettingsController::class, 'update'])->middleware('permission:Settings.View');
    Route::post('/settings/integrations', [SettingsController::class, 'updateIntegrations'])->middleware('permission:Settings.View');
    Route::post('/settings/upload-image', [SettingsController::class, 'uploadCmsImage'])->middleware('permission:Settings.View');
    Route::post('/settings/test-telegram', [SettingsController::class, 'testTelegram'])->middleware('permission:Settings.View');

    // Website CMS CRUD (Gallery & Amenities)
    Route::middleware('permission:Settings.View')->group(function () {
        Route::get('/cms', [\App\Http\Controllers\CmsController::class, 'index']);
        Route::post('/cms/galleries', [\App\Http\Controllers\CmsController::class, 'storeGallery']);
        Route::put('/cms/galleries/{id}', [\App\Http\Controllers\CmsController::class, 'updateGallery'])->whereNumber('id');
        Route::delete('/cms/galleries/{id}', [\App\Http\Controllers\CmsController::class, 'destroyGallery'])->whereNumber('id');
        Route::post('/cms/amenities', [\App\Http\Controllers\CmsController::class, 'storeAmenity']);
        Route::put('/cms/amenities/{id}', [\App\Http\Controllers\CmsController::class, 'updateAmenity'])->whereNumber('id');
        Route::delete('/cms/amenities/{id}', [\App\Http\Controllers\CmsController::class, 'destroyAmenity'])->whereNumber('id');

        // Integrations CRUD (Telegram, Bakong, Wi-Fi)
        Route::get('/integrations', [\App\Http\Controllers\IntegrationController::class, 'index']);
        Route::post('/integrations', [\App\Http\Controllers\IntegrationController::class, 'update']);
        Route::put('/integrations/telegram', [\App\Http\Controllers\IntegrationController::class, 'updateTelegram']);
        Route::post('/integrations/telegram/test', [\App\Http\Controllers\IntegrationController::class, 'testTelegram']);
        Route::put('/integrations/bakong', [\App\Http\Controllers\IntegrationController::class, 'updateBakong']);
        Route::put('/integrations/wifi', [\App\Http\Controllers\IntegrationController::class, 'updateWifi']);
    });

    // System Health & Database Backup
    Route::get('/system/health', [SystemBackupController::class, 'health'])->middleware('permission:Settings.View');

    // Hotel POS Terminal & Kitchen Orders
    Route::middleware('permission:Kitchen.View,Reservations.View')->group(function () {
        Route::get('pos/menu', [PosController::class, 'getMenu']);
        Route::get('pos/orders', [PosController::class, 'getAdminOrders']);
        Route::post('pos/orders', [PosController::class, 'storeOrder']);
        Route::put('pos/orders/{id}/status', [PosController::class, 'updateOrderStatus']);
        Route::post('pos/items', [PosController::class, 'storeMenuItem']);
        Route::put('pos/items/{id}', [PosController::class, 'updateMenuItem'])->whereNumber('id');
        Route::delete('pos/items/{id}', [PosController::class, 'deleteMenuItem'])->whereNumber('id');
        Route::patch('pos/items/{id}/toggle', [PosController::class, 'toggleItemAvailability'])->whereNumber('id');
        Route::post('pos/categories', [PosController::class, 'storeCategory']);
        Route::put('pos/categories/{id}', [PosController::class, 'updateCategory'])->whereNumber('id');
        Route::delete('pos/categories/{id}', [PosController::class, 'deleteCategory'])->whereNumber('id');
    });
    Route::middleware('permission:Settings.View')->group(function () {
        Route::get('/system/backups', [SystemBackupController::class, 'listBackups']);
        Route::post('/system/backups', [SystemBackupController::class, 'createBackup']);
        Route::get('/system/backups/{filename}/download', [SystemBackupController::class, 'downloadBackup']);
        Route::delete('/system/backups/{filename}', [SystemBackupController::class, 'deleteBackup']);
    });
});
