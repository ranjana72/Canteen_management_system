<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;

use App\Http\Controllers\UserController;
use App\Http\Controllers\MenuItemController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\KitchenController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\NotificationController;
use App\Models\MenuItem;

Route::get('/', function () {
    return view('landing', [
        'previewItems' => MenuItem::where('is_available', true)->where('stock', '>', 0)->latest()->take(3)->get(),
    ]);
})->name('landing');

Route::view('/about', 'pages.about')->name('about');
Route::view('/contact', 'pages.contact')->name('contact');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('login.post');
    Route::get('/register', [RegisterController::class, 'showRegistrationForm'])->name('register');
    Route::post('/register', [RegisterController::class, 'register'])
        ->middleware('throttle:10,1')
        ->name('register.post');

    // Password reset (uses password_resets table configured in config/auth.php)
    Route::get('/forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])
        ->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])
        ->middleware('throttle:6,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [ResetPasswordController::class, 'showResetForm'])
        ->name('password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'reset'])
        ->middleware('throttle:6,1')
        ->name('password.update');
});

Route::post('/logout', [LoginController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {

    Route::get('/dashboard', function () {
        switch (auth()->user()->role) {
            case 'admin':
                return redirect()->route('admin.dashboard');
            case 'kitchen':
                return redirect()->route('kitchen.dashboard');
            default:
                return redirect()->route('student.dashboard');
        }
    })->name('dashboard');

    Route::get('/today-menu', [MenuItemController::class, 'today'])->name('menu.today');

    Route::get('/notifications/active', [NotificationController::class, 'active'])
        ->name('notifications.active');

    /*
    |--------------------------------------------------------------------------
    | STUDENT
    |--------------------------------------------------------------------------
    */
    Route::prefix('student')
        ->name('student.')
        ->middleware('role:student')
        ->group(function () {

            Route::get('/dashboard', [StudentController::class, 'dashboard'])
                ->name('dashboard');

            Route::get('/menu', [MenuItemController::class, 'index'])
                ->name('menu.index');

            Route::resource('orders', OrderController::class)
                ->only(['index', 'create', 'show']);

            Route::post('/orders', [OrderController::class, 'store'])
                ->middleware('throttle:10,1')
                ->name('orders.store');

            // Student self-service edit/cancel — pending orders only
            Route::get('/orders/{order}/edit', [OrderController::class, 'edit'])
                ->name('orders.edit');

            Route::put('/orders/{order}', [OrderController::class, 'studentUpdate'])
                ->middleware('throttle:20,1')
                ->name('orders.update');

            Route::patch('/orders/{order}/cancel', [OrderController::class, 'cancel'])
                ->middleware('throttle:10,1')
                ->name('orders.cancel');

            Route::resource('payments', PaymentController::class)
                ->only(['index', 'create', 'show']);

            Route::post('/payments', [PaymentController::class, 'store'])
                ->middleware('throttle:10,1')
                ->name('payments.store');

            Route::get('/orders/{order}/feedback', [FeedbackController::class, 'create'])
                ->name('orders.feedback.create');

            Route::post('/orders/{order}/feedback', [FeedbackController::class, 'store'])
                ->middleware('throttle:10,1')
                ->name('orders.feedback.store');

            Route::get('/feedback', [FeedbackController::class, 'studentIndex'])
                ->name('feedback.index');

            Route::get('/ratings', [FeedbackController::class, 'studentRatings'])
                ->name('ratings.index');

            Route::get('/notifications', [NotificationController::class, 'studentIndex'])
                ->name('notifications.index');

        });

    /*
    |--------------------------------------------------------------------------
    | KITCHEN
    |--------------------------------------------------------------------------
    */
    Route::prefix('kitchen')
        ->name('kitchen.')
        ->middleware('role:kitchen')
        ->group(function () {

            Route::get('/dashboard', [KitchenController::class, 'dashboard'])
                ->name('dashboard');

            Route::get('/orders', [KitchenController::class, 'orders'])
                ->name('orders.index');

            Route::patch('/orders/{order}/confirm', [KitchenController::class, 'confirm'])
                ->middleware('throttle:60,1')
                ->name('confirm');

            Route::patch('/orders/{order}/ready', [KitchenController::class, 'markReady'])
                ->middleware('throttle:60,1')
                ->name('ready');

            Route::patch('/orders/{order}/delivered', [KitchenController::class, 'markDelivered'])
                ->middleware('throttle:60,1')
                ->name('delivered');

            Route::patch('/menu-items/{menuItem}/toggle-stock', [MenuItemController::class, 'toggleStock'])
                ->name('menu-items.toggle-stock');

            Route::resource('menu-items', MenuItemController::class)->except(['show']);

            Route::get('/payments', [KitchenController::class, 'payments'])
                ->name('payments.index');

            Route::get('/payments/{payment}', [KitchenController::class, 'showPayment'])
                ->name('payments.show');

            // Kitchen confirms cash / QR payments (paid or failed)
            Route::patch('/payments/{payment}/status', [PaymentController::class, 'updateStatus'])
                ->middleware('throttle:60,1')
                ->name('payments.updateStatus');

            Route::get('/feedback', [FeedbackController::class, 'index'])
                ->name('feedback.index');

            Route::get('/ratings', [FeedbackController::class, 'ratings'])
                ->name('ratings.index');

            Route::get('/reports/daily', [ReportController::class, 'daily'])
                ->name('reports.daily');

            Route::get('/reports/sales', [ReportController::class, 'sales'])
                ->name('reports.sales');

            Route::get('/reports/items', [ReportController::class, 'items'])
                ->name('reports.items');

            Route::get('/notifications', [NotificationController::class, 'index'])
                ->name('notifications.index');

            Route::get('/notifications/data', [NotificationController::class, 'data'])
                ->name('notifications.data');

            Route::post('/notifications', [NotificationController::class, 'store'])
                ->middleware('throttle:30,1')
                ->name('notifications.store');

            Route::put('/notifications/{notification}', [NotificationController::class, 'update'])
                ->middleware('throttle:30,1')
                ->name('notifications.update');

            Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])
                ->middleware('throttle:30,1')
                ->name('notifications.destroy');

        });

    /*
    |--------------------------------------------------------------------------
    | ADMIN
    |--------------------------------------------------------------------------
    */
    Route::prefix('admin')
        ->name('admin.')
        ->middleware('role:admin')
        ->group(function () {

            Route::view('/dashboard', 'admin.dashboard')
                ->name('dashboard');

            Route::resource('users', UserController::class);

            Route::resource('orders', OrderController::class)
                ->only(['index', 'show', 'update']);

            Route::resource('payments', PaymentController::class)
                ->only(['index', 'show', 'edit', 'update', 'destroy']);

            Route::patch('/payments/{payment}/mark-paid', [PaymentController::class, 'update'])
                ->middleware('throttle:60,1')
                ->name('payments.markPaid');

            Route::get('/notifications', [NotificationController::class, 'index'])
                ->name('notifications.index');

            Route::get('/notifications/data', [NotificationController::class, 'data'])
                ->name('notifications.data');

            Route::post('/notifications', [NotificationController::class, 'store'])
                ->middleware('throttle:30,1')
                ->name('notifications.store');

            Route::put('/notifications/{notification}', [NotificationController::class, 'update'])
                ->middleware('throttle:30,1')
                ->name('notifications.update');

            Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])
                ->middleware('throttle:30,1')
                ->name('notifications.destroy');

        });

});