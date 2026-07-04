<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\TempleManagementController;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\NewsController;
use App\Http\Controllers\Api\PostController;
use App\Http\Controllers\Api\PostCommentController;
use App\Http\Controllers\Api\PostReactionController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\DonationController;

// 1. Completely Public Endpoints (Anyone can access)
Route::post('/register', [AuthController::class, 'register']);
Route::post('/verify-otp', [AuthController::class, 'verifyOtp']);
Route::post('/login', [AuthController::class, 'login']);
Route::get('/news', [NewsController::class, 'getMobileFeed']);
Route::get('/posts', [PostController::class, 'getMobileFeed']);
Route::get('/posts/{post_id}/comments', [PostCommentController::class, 'index']);
Route::get('/notifications', [NotificationController::class, 'getMobileNotifications']);
Route::get('/temples', [TempleManagementController::class, 'getAllTemples']);

use App\Http\Controllers\Api\Admin\SuperAdminController;
use App\Http\Controllers\Api\Admin\TempleAdminController;

// 2. Protected Endpoints (Requires a valid Sanctum Bearer Token and specific Role)
Route::middleware(['auth:sanctum'])->group(function () {
    // Member/User Interactions (Reactions & Comments on Posts)
    Route::post('posts/{post_id}/react', [PostReactionController::class, 'toggleReaction']);
    Route::post('posts/{post_id}/comments', [PostCommentController::class, 'store']);
    Route::delete('post-comments/{id}', [PostCommentController::class, 'destroy']);
    Route::post('register-device-token', [NotificationController::class, 'registerDeviceToken']);
    Route::post('donations', [DonationController::class, 'store']);

    // Super Admin Dashboards
    Route::middleware(['role:super_admin'])->group(function () {
        Route::post('admin/temples', [TempleManagementController::class, 'storeTemple']);
        Route::post('admin/temple-admins', [TempleManagementController::class, 'storeTempleAdmin']);
        Route::put('admin/temple-admins/{id}', [SuperAdminController::class, 'updateTempleAdmin']);
        Route::get('admin/global-overview', [SuperAdminController::class, 'getGlobalOverview']);
        Route::get('admin/temples-list', [SuperAdminController::class, 'getAllTemplesList']);
    });

    // Temple Admin Dashboards (Accessible by Temple Admins and Super Admins)
    Route::middleware(['role:temple_admin,super_admin'])->group(function () {
        Route::get('temple-admin/overview', [TempleAdminController::class, 'getTempleOverview']);
        Route::get('temple-admin/donations', [TempleAdminController::class, 'getTempleDonations']);
        Route::get('temple-admin/report', [TempleAdminController::class, 'getDonationReport']);
        Route::put('temple-admin/donations/{id}/status', [DonationController::class, 'updateStatus']);
        
        // News CRUD
        Route::get('temple-admin/news', [NewsController::class, 'index']);
        Route::post('temple-admin/news', [NewsController::class, 'store']);
        Route::put('temple-admin/news/{id}', [NewsController::class, 'update']);
        Route::delete('temple-admin/news/{id}', [NewsController::class, 'destroy']);

        // Posts CRUD (Social Timeline)
        Route::get('temple-admin/posts', [PostController::class, 'index']);
        Route::post('temple-admin/posts', [PostController::class, 'store']);
        Route::put('temple-admin/posts/{id}', [PostController::class, 'update']);
        Route::delete('temple-admin/posts/{id}', [PostController::class, 'destroy']);

        // Notifications CRUD
        Route::get('temple-admin/notifications', [NotificationController::class, 'index']);
        Route::post('temple-admin/notifications', [NotificationController::class, 'store']);
        Route::delete('temple-admin/notifications/{id}', [NotificationController::class, 'destroy']);
    });
});