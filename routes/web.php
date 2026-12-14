<?php

use App\Filament\Pages\Demo;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\ResultSlipController;
use App\Support\DemoDataset;
use App\Support\SimulatedTraffic;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// No landing page: guests go to the login page, signed-in users to their home (staff
// dashboard, or the admin panel for HR / admin).
Route::get('/', fn () => Auth::check()
    ? redirect(Auth::user()->homeUrl())
    : redirect()->route('login'))->name('home');

Route::get('/simulation/cursors/{screen}', function (string $screen, SimulatedTraffic $traffic) {
    abort_unless(app()->isLocal(), 404);

    return response()->json($traffic->cursors($screen), 200, ['Cache-Control' => 'no-store']);
})->where('screen', '[a-z.]+')->name('simulation.cursors');

// Simulate: switch demo mode on or off (sidebar button). Local admins only.
Route::post('/simulation/demo-mode', function (SimulatedTraffic $traffic, DemoDataset $dataset) {
    abort_unless(Demo::canAccess(), 403);
    $traffic->toggleData($dataset);

    return back();
})->middleware('auth')->name('simulation.demo-mode');

// Terms and Privacy are on hold until the rest is finished (views kept in resources/views/legal).

Route::get('/robots.txt', function () {
    $sitemap = rtrim(config('app.url'), '/').route('sitemap', absolute: false);

    return response(implode("\n", [
        'User-agent: *',
        'Disallow: /admin',
        'Disallow: /attachments',
        'Disallow: /dashboard',
        'Disallow: /lnpt',
        'Disallow: /penilaian',
        'Disallow: /settings',
        'Disallow: /simulation',
        'Disallow: /reset-password',
        '',
        'Sitemap: '.$sitemap,
        '',
    ]), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
})->name('robots');

Route::get('/sitemap.xml', fn () => response()->view(
    'sitemap',
    ['baseUrl' => rtrim(config('app.url'), '/')],
    200,
    ['Content-Type' => 'application/xml; charset=UTF-8'],
))->name('sitemap');

Route::middleware(['auth', 'verified'])->group(function () {
    // Home: the user's own LNPT for each cycle.
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

    // "LNPT saya": the user's own LNPT in the newest cycle, or a page saying HR hasn't opened it.
    Route::livewire('lnpt-saya', 'pages::lnpt.mine')->name('lnpt.mine');

    // The PYD fills in their LNPT (access checked inside the page).
    Route::livewire('lnpt/{evaluation}', 'pages::lnpt.fill')->name('lnpt.fill');

    // The published result as a printable slip (PYD themselves, HR / admin).
    Route::get('lnpt/{evaluation}/slip', ResultSlipController::class)->name('lnpt.slip');

    // PP1 / PP2: the lecturers they evaluate, and the review page (access checked inside).
    Route::livewire('penilaian', 'pages::review.index')->name('review.index');
    Route::livewire('penilaian/{evaluation}', 'pages::review.show')->name('review.show');

    // Evidence files (private disk), served only to people allowed to see the evaluation.
    Route::get('attachments/{attachment}', AttachmentController::class)->name('attachments.download');
});

require __DIR__.'/settings.php';
