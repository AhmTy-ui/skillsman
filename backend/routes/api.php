<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\Admin\AccountAdminController;
use App\Http\Controllers\Api\V1\Admin\SupportController;
use App\Http\Controllers\Api\V1\Admin\VerificationReviewController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BookingController;
use App\Http\Controllers\Api\V1\DirectoryController;
use App\Http\Controllers\Api\V1\MfaController;
use App\Http\Controllers\Api\V1\ProviderProfileController;
use App\Http\Controllers\Api\V1\QuoteController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ServiceRequestController;
use App\Http\Controllers\Api\V1\VerificationController;
use Illuminate\Support\Facades\Route;

/*
| All routes here are served under /api/v1 (see bootstrap/app.php).
| Authorization: `auth:sanctum` + `active` for signed-in routes, `role:` for broad areas,
| policies for every individual record, and `staff.mfa` for all staff tools.
*/

// --- Public -------------------------------------------------------------------------------
Route::post('register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('password/forgot', [AuthController::class, 'forgotPassword'])->middleware('throttle:recovery');
Route::post('password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:recovery');

Route::middleware('throttle:search')->group(function () {
    Route::get('categories', [DirectoryController::class, 'categories']);
    Route::get('lgas', [DirectoryController::class, 'lgas']);
    Route::get('providers', [DirectoryController::class, 'providers']);
    Route::get('providers/{provider}', [DirectoryController::class, 'provider'])->whereUuid('provider');
});

// --- Signed in ----------------------------------------------------------------------------
Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);

    Route::get('me', [AccountController::class, 'show']);
    Route::patch('me', [AccountController::class, 'update']);
    Route::post('me/sessions/revoke-others', [AccountController::class, 'revokeOtherSessions']);
    Route::post('contact-verification/send', [AccountController::class, 'sendVerification'])->middleware('throttle:otp');
    Route::post('contact-verification/confirm', [AccountController::class, 'confirmVerification'])->middleware('throttle:mfa');
    Route::get('notifications', [AccountController::class, 'notifications']);
    Route::post('notifications/read-all', [AccountController::class, 'markNotificationsRead']);

    Route::middleware('throttle:mfa')->prefix('mfa')->group(function () {
        Route::post('setup', [MfaController::class, 'setup']);
        Route::post('confirm', [MfaController::class, 'confirm']);
        Route::post('challenge', [MfaController::class, 'challenge']);
    });

    // Provider onboarding and self-management.
    Route::post('provider-applications', [ProviderProfileController::class, 'store'])->middleware('throttle:mutations');
    Route::middleware('role:provider')->group(function () {
        Route::get('providers/me', [ProviderProfileController::class, 'show']);
        Route::patch('providers/me', [ProviderProfileController::class, 'update']);
        Route::post('providers/me/services', [ProviderProfileController::class, 'storeService']);
        Route::patch('providers/me/services/{service}', [ProviderProfileController::class, 'updateService']);
        Route::delete('providers/me/services/{service}', [ProviderProfileController::class, 'destroyService']);
        Route::put('providers/me/service-areas', [ProviderProfileController::class, 'replaceAreas']);
        Route::put('providers/me/availability', [ProviderProfileController::class, 'replaceAvailability']);

        Route::get('providers/me/verification-submissions', [VerificationController::class, 'index']);
        Route::post('providers/me/verification-submissions', [VerificationController::class, 'store']);
        Route::post('verification-submissions/{submission}/documents', [VerificationController::class, 'upload'])->middleware('throttle:uploads');
        Route::delete('verification-submissions/{submission}/documents/{document}', [VerificationController::class, 'destroyDocument']);
        Route::post('verification-submissions/{submission}/submit', [VerificationController::class, 'submit']);

        Route::get('provider/requests', [ServiceRequestController::class, 'inbox']);
        Route::post('service-requests/{serviceRequest}/decline', [ServiceRequestController::class, 'decline']);
        Route::post('service-requests/{serviceRequest}/quotes', [QuoteController::class, 'store'])->middleware('throttle:mutations');
        Route::post('quotes/{quote}/withdraw', [QuoteController::class, 'withdraw']);
    });

    // Customer requests, quotes and bookings.
    Route::get('service-requests', [ServiceRequestController::class, 'index']);
    Route::post('service-requests', [ServiceRequestController::class, 'store'])->middleware('throttle:mutations');
    Route::get('service-requests/{serviceRequest}', [ServiceRequestController::class, 'show']);
    Route::post('service-requests/{serviceRequest}/cancel', [ServiceRequestController::class, 'cancel']);
    Route::post('quotes/{quote}/accept', [QuoteController::class, 'accept'])->middleware('throttle:mutations');

    Route::get('bookings', [BookingController::class, 'index']);
    Route::get('bookings/{booking}', [BookingController::class, 'show']);
    Route::middleware('throttle:mutations')->group(function () {
        Route::post('bookings/{booking}/transitions', [BookingController::class, 'transition']);
        Route::post('bookings/{booking}/change-requests', [BookingController::class, 'proposeChange']);
        Route::post('change-requests/{changeRequest}/respond', [BookingController::class, 'respondToChange']);
        Route::post('bookings/{booking}/reviews', [BookingController::class, 'review']);
        Route::post('reports', [ReportController::class, 'store']);
    });

    // --- Staff (MFA required) -------------------------------------------------------------
    Route::prefix('admin')->middleware('staff.mfa')->group(function () {
        Route::middleware('role:verifier,admin')->group(function () {
            Route::get('verifications', [VerificationReviewController::class, 'index']);
            Route::get('verifications/{submission}', [VerificationReviewController::class, 'show']);
            Route::post('verifications/{submission}/assign', [VerificationReviewController::class, 'assign']);
            Route::post('verifications/{submission}/decision', [VerificationReviewController::class, 'decide']);
            Route::get('verifications/{submission}/documents/{document}', [VerificationReviewController::class, 'document']);
        });

        Route::middleware('role:support,admin')->group(function () {
            Route::get('bookings/{booking}', [SupportController::class, 'booking']);
            Route::get('disputes', [SupportController::class, 'disputes']);
            Route::post('disputes/{dispute}/assign', [SupportController::class, 'assignDispute']);
            Route::post('disputes/{dispute}/resolve', [SupportController::class, 'resolveDispute']);
            Route::get('reports', [SupportController::class, 'reports']);
            Route::post('reports/{report}/assign', [SupportController::class, 'assignReport']);
            Route::post('reports/{report}/resolve', [SupportController::class, 'resolveReport']);
        });

        Route::middleware('role:admin')->group(function () {
            Route::post('users/{user}/suspend', [AccountAdminController::class, 'suspend']);
            Route::post('users/{user}/reinstate', [AccountAdminController::class, 'reinstate']);
            Route::post('users/{user}/roles', [AccountAdminController::class, 'grantRole']);
            Route::delete('users/{user}/roles/{role}', [AccountAdminController::class, 'revokeRole']);
        });
    });
});
