<?php

use App\Http\Controllers\Api\V1\AgentController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CustomerPortalApiController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\LicenseController;
use App\Http\Controllers\Api\V1\OrderAndPaymentController;
use App\Http\Controllers\Api\V1\ShopController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('/login', [AuthController::class, 'login']);
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');

        Route::middleware(['auth:sanctum', 'active'])->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::get('/me', [AuthController::class, 'me']);
        });
    });

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::get('/my-shops', [ShopController::class, 'index']);
        Route::post('/my-shops', [ShopController::class, 'store']);
        Route::get('/my-shops/{shop}', [ShopController::class, 'show']);
        Route::post('/device/revoke', [DeviceController::class, 'revoke']);
    });

    // License & Device API
    Route::get('/license/public-keys', [LicenseController::class, 'publicKeys']);
    Route::post('/license/activate', [LicenseController::class, 'activate'])->middleware('throttle:15,1');
    Route::post('/license/transfer-activate', [LicenseController::class, 'transferActivate'])->middleware('throttle:15,1');
    Route::get('/agent/version', [AgentController::class, 'version']);

    Route::middleware('device.auth')->group(function () {
        Route::post('/license/verify', [LicenseController::class, 'verify']);
        Route::post('/license/deactivate', [LicenseController::class, 'deactivate']);
        Route::post('/device/challenge', [DeviceController::class, 'challenge'])->middleware('throttle:30,1');
        Route::post('/device/verify-challenge', [DeviceController::class, 'verifyChallenge'])->middleware('throttle:30,1');
        Route::post('/device/heartbeat', [DeviceController::class, 'heartbeat']);
        Route::post('/device/refresh-token', [DeviceController::class, 'refreshToken']);

        Route::post('/agent/connect', [AgentController::class, 'connect']);
        Route::post('/agent/heartbeat', [AgentController::class, 'heartbeat']);
        Route::post('/agent/disconnect', [AgentController::class, 'disconnect']);
        Route::get('/agent/cash-orders', [AgentController::class, 'cashOrders']);
        Route::post('/agent/cash-orders/{order}/approve', [AgentController::class, 'approveCashOrder']);
        Route::post('/agent/cash-orders/{order}/reject', [AgentController::class, 'rejectCashOrder']);
        Route::get('/agent/jobs', [AgentController::class, 'jobs']);
        Route::post('/agent/jobs/{job}/accept', [AgentController::class, 'acceptJob']);
        Route::post('/agent/jobs/{job}/status', [AgentController::class, 'updateJobStatus']);
        Route::post('/agent/jobs/{job}/retry', [AgentController::class, 'retryJob']);
        Route::post('/agent/jobs/{job}/confirm-print', [AgentController::class, 'confirmWaitingJob']);
        Route::post('/agent/jobs/{job}/mark-completed', [AgentController::class, 'markJobCompletedManually']);
        Route::post('/agent/jobs/{job}/cancel', [AgentController::class, 'cancelWaitingJob']);
        Route::get('/agent/duplex-jobs', [AgentController::class, 'duplexJobs']);
        Route::post('/agent/duplex-jobs/{duplexJob}/status', [AgentController::class, 'updateDuplexJobStatus']);
        Route::post('/agent/duplex-jobs/{duplexJob}/confirm-reinsertion', [AgentController::class, 'confirmDuplexReinsertion']);
    });

    Route::get('/agent/jobs/{job}/download', [AgentController::class, 'downloadJobDocument'])->name('api.v1.agent.jobs.download');

    // Customer Portal Public & Signed APIs
    Route::get('/shops/{slug}', [CustomerPortalApiController::class, 'shop']);
    Route::get('/shops/{slug}/pricing', [CustomerPortalApiController::class, 'pricing']);
    Route::get('/shops/{slug}/printers', [CustomerPortalApiController::class, 'printers']);
    Route::post('/documents/upload', [CustomerPortalApiController::class, 'uploadDocument'])->middleware('throttle:60,1');
    Route::post('/documents/upload-id-card', [CustomerPortalApiController::class, 'uploadIdCard'])->middleware('throttle:60,1');
    Route::post('/documents/upload-macro-print', [\App\Http\Controllers\Api\V1\MacroPrintController::class, 'upload'])->middleware('throttle:60,1');
    Route::get('/documents/{document}', [CustomerPortalApiController::class, 'showDocument']);
    Route::get('/documents/{document}/preview', [CustomerPortalApiController::class, 'previewDocument'])->name('api.v1.documents.preview');
    Route::post('/orders/calculate', [CustomerPortalApiController::class, 'calculateOrder'])->middleware('throttle:60,1');

    // Orders & Razorpay Payments
    Route::post('/orders', [OrderAndPaymentController::class, 'createOrder'])->middleware('throttle:30,1');
    Route::get('/orders/{orderNumber}', [OrderAndPaymentController::class, 'showOrder'])->middleware('throttle:60,1');
    Route::get('/orders/{orderNumber}/status', [OrderAndPaymentController::class, 'showOrder'])->middleware('throttle:60,1');
    Route::post('/payments/verify', [OrderAndPaymentController::class, 'verifyPayment'])->middleware('throttle:60,1');
    Route::post('/payments/webhook', [OrderAndPaymentController::class, 'webhook']);
    Route::post('/payments/cashfree/webhook', [OrderAndPaymentController::class, 'cashfreeWebhook']);
});
