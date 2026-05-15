<?php

use App\Http\Controllers\Api\AdminUserController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AuthorController;
use App\Http\Controllers\Api\BookController;
use App\Http\Controllers\Api\BookLoanController;
use App\Http\Controllers\Api\BookReviewController;
use App\Http\Controllers\Api\BookmarkController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\PublisherController;
use App\Http\Controllers\Api\ReadingHistoryController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// ------------------------------------------------------------
// Auth
// ------------------------------------------------------------
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
Route::post('/reset-password', [AuthController::class, 'resetPassword']);
Route::get('/auth/google', [AuthController::class, 'googleRedirect']);
Route::post('/auth/google/callback', [AuthController::class, 'googleCallback']);
Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
    ->middleware('signed')
    ->name('verification.verify');

// ------------------------------------------------------------
// Public dashboard
// ------------------------------------------------------------
Route::get('/dashboard', [DashboardController::class, 'index']);

// ------------------------------------------------------------
// Public books
// ------------------------------------------------------------
Route::prefix('books')->group(function () {
    Route::get('/', [BookController::class, 'index']);
    Route::get('/popular', [BookController::class, 'popular']);
    Route::get('/latest', [BookController::class, 'latest']);
    Route::get('/featured', [BookController::class, 'featured']);
    Route::get('/recommended', [BookController::class, 'recommended']);
    Route::get('/search', [BookController::class, 'search']);
    Route::get('/{id}', [BookController::class, 'show']);
});

// ------------------------------------------------------------
// Public categories, authors, publishers
// ------------------------------------------------------------
Route::prefix('categories')->group(function () {
    Route::get('/', [CategoryController::class, 'index']);
    Route::get('/{id}', [CategoryController::class, 'show']);
    Route::get('/{id}/books', [CategoryController::class, 'books']);
});

Route::prefix('authors')->group(function () {
    Route::get('/', [AuthorController::class, 'index']);
    Route::get('/{id}', [AuthorController::class, 'show']);
    Route::get('/{id}/books', [AuthorController::class, 'books']);
});

Route::prefix('publishers')->group(function () {
    Route::get('/', [PublisherController::class, 'index']);
    Route::get('/{id}', [PublisherController::class, 'show']);
    Route::get('/{id}/books', [PublisherController::class, 'books']);
});

// ------------------------------------------------------------
// Public reviews
// ------------------------------------------------------------
Route::get('/books/{bookId}/reviews', [BookReviewController::class, 'index']);

// ------------------------------------------------------------
// Routes that need login
// ------------------------------------------------------------
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/email/verification-notification', [AuthController::class, 'resendVerification']);

    // Book reviews
    Route::post('/books/{bookId}/reviews', [BookReviewController::class, 'store']);
    Route::put('/books/{bookId}/reviews/{reviewId}', [BookReviewController::class, 'update']);
    Route::delete('/books/{bookId}/reviews/{reviewId}', [BookReviewController::class, 'destroy']);
    Route::get('/users/me/reviews', [BookReviewController::class, 'myReviews']);

    // Bookmarks
    Route::get('/bookmarks', [BookmarkController::class, 'index']);
    Route::post('/bookmarks', [BookmarkController::class, 'toggle']);
    Route::get('/bookmarks/check/{bookId}', [BookmarkController::class, 'check']);
    Route::delete('/bookmarks/{bookId}', [BookmarkController::class, 'destroy']);

    // Loans
    Route::get('/loans', [BookLoanController::class, 'index']);
    Route::get('/loans/{id}', [BookLoanController::class, 'show']);
    Route::post('/loans', [BookLoanController::class, 'store']);
    Route::post('/loans/{id}/return', [BookLoanController::class, 'returnBook']);
    Route::post('/loans/{id}/cancel', [BookLoanController::class, 'cancel']);

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead']);
    Route::delete('/notifications/{id}', [NotificationController::class, 'destroy']);
    Route::delete('/notifications', [NotificationController::class, 'destroyAll']);

    // Profile
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::post('/profile/avatar', [ProfileController::class, 'uploadAvatar']);
    Route::post('/profile/change-password', [ProfileController::class, 'changePassword']);
    Route::get('/profile/loans', [ProfileController::class, 'loanHistory']);
    Route::get('/profile/bookmarks', [ProfileController::class, 'bookmarks']);
    Route::get('/profile/reading-history', [ProfileController::class, 'readingHistory']);
    Route::delete('/profile/account', [ProfileController::class, 'deleteAccount']);

    // Reading history
    Route::prefix('reading-history')->group(function () {
        Route::get('/', [ReadingHistoryController::class, 'index']);
        Route::get('/currently-reading', [ReadingHistoryController::class, 'currentlyReading']);
        Route::get('/{bookId}', [ReadingHistoryController::class, 'show']);
        Route::post('/{bookId}/progress', [ReadingHistoryController::class, 'updateProgress']);
        Route::post('/{bookId}/bookmark-page', [ReadingHistoryController::class, 'togglePageBookmark']);
        Route::delete('/{bookId}', [ReadingHistoryController::class, 'destroy']);
    });
});

// ------------------------------------------------------------
// Admin routes
// ------------------------------------------------------------
Route::middleware(['auth:sanctum', 'admin'])->group(function () {
    Route::get('/admin/dashboard', [DashboardController::class, 'adminDashboard']);

    // Users
    Route::get('/admin/users', [AdminUserController::class, 'index']);
    Route::get('/admin/users/{id}', [AdminUserController::class, 'show']);
    Route::post('/admin/users', [AdminUserController::class, 'store']);
    Route::put('/admin/users/{id}', [AdminUserController::class, 'update']);
    Route::post('/admin/users/{id}/toggle-active', [AdminUserController::class, 'toggleActive']);
    Route::delete('/admin/users/{id}', [AdminUserController::class, 'destroy']);

    // Loans
    Route::get('/admin/loans', [BookLoanController::class, 'adminIndex']);
    Route::post('/admin/loans/{id}/approve', [BookLoanController::class, 'approve']);
    Route::post('/admin/loans/{id}/reject', [BookLoanController::class, 'reject']);
    Route::post('/admin/loans/check-overdue', [BookLoanController::class, 'checkOverdue']);

    // Notifications
    Route::post('/admin/notifications/broadcast', [NotificationController::class, 'broadcast']);

    // Books
    Route::post('/books', [BookController::class, 'store']);
    Route::put('/books/{id}', [BookController::class, 'update']);
    Route::delete('/books/{id}', [BookController::class, 'destroy']);
    Route::get('/books/by-barcode/{barcode}', [BookController::class, 'findByBarcode']);

    // Categories
    Route::post('/categories', [CategoryController::class, 'store']);
    Route::put('/categories/{id}', [CategoryController::class, 'update']);
    Route::delete('/categories/{id}', [CategoryController::class, 'destroy']);

    // Authors
    Route::post('/authors', [AuthorController::class, 'store']);
    Route::put('/authors/{id}', [AuthorController::class, 'update']);
    Route::delete('/authors/{id}', [AuthorController::class, 'destroy']);

    // Publishers
    Route::post('/publishers', [PublisherController::class, 'store']);
    Route::put('/publishers/{id}', [PublisherController::class, 'update']);
    Route::delete('/publishers/{id}', [PublisherController::class, 'destroy']);
});
