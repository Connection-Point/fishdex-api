<?php

use App\Domain\Identity\Models\User;
use App\Http\Controllers\Billing\PremiumController;
use App\Http\Controllers\Billing\StripeWebhookController;
use App\Http\Controllers\CronController;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Route;

// Vercel Cron (serverless hosting). Bearer CRON_SECRET; 404 otherwise.
Route::get('/internal/cron/daily', [CronController::class, 'daily']);

Route::get('/', fn () => response()->json(['name' => 'FishDex API', 'docs' => '/api/v1/health']));

/*
| Email verification link from the verification email. Opened in a browser, so it
| uses a signed URL instead of a session login.
*/
Route::get('/email/verify/{id}/{hash}', function (string $id, string $hash) {
    $user = User::query()->findOrFail($id);

    abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

    if (! $user->hasVerifiedEmail()) {
        $user->markEmailAsVerified();
        event(new Verified($user));
    }

    return response('<h1>Email verified ✓</h1><p>You can go back to the FishDex app.</p>');
})->middleware(['signed', 'throttle:6,1'])->name('verification.verify');

/*
| FishDex Premium on the web (Stripe). Linked from social media and the website, never from inside
| the Android app: Google Play requires its own billing for purchases made in the app.
*/
Route::post('/stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');

Route::prefix('premium')->name('premium.')->group(function () {
    Route::get('/', [PremiumController::class, 'show'])->name('show');
    Route::post('/login', [PremiumController::class, 'login'])->middleware('throttle:6,1')->name('login');
    Route::middleware('auth:web')->group(function () {
        Route::post('/logout', [PremiumController::class, 'logout'])->name('logout');
        Route::post('/checkout', [PremiumController::class, 'checkout'])->middleware('throttle:10,1')->name('checkout');
        Route::post('/manage', [PremiumController::class, 'manage'])->middleware('throttle:10,1')->name('manage');
        Route::get('/success', [PremiumController::class, 'success'])->name('success');
    });
});
