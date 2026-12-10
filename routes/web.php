<?php

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\ResultSlipController;
use App\Models\Evaluation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// No landing page: guests go to the login page, signed-in users to their home (staff
// dashboard, or the admin panel for HR / admin).
Route::get('/', fn () => Auth::check()
    ? redirect(Auth::user()->homeUrl())
    : redirect()->route('login'))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    // Home: the user's own LNPT for each cycle.
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

    // "LNPT saya": straight to the user's own LNPT in the newest cycle, or home if none.
    Route::get('lnpt-saya', function () {
        $evaluation = Evaluation::query()
            ->where('user_id', Auth::id())
            ->join('cycles', 'cycles.id', '=', 'evaluations.cycle_id')
            ->orderByDesc('cycles.period_start')
            ->select('evaluations.*')
            ->first();

        return $evaluation ? redirect()->route('lnpt.fill', $evaluation) : redirect()->route('dashboard');
    })->name('lnpt.mine');

    // The PYD fills in their LNPT (access checked inside the page).
    Route::livewire('lnpt/{evaluation}', 'pages::lnpt.fill')->name('lnpt.fill');

    // The published result as a printable slip (PYD themselves, HR / admin).
    Route::get('lnpt/{evaluation}/slip', ResultSlipController::class)->name('lnpt.slip');

    // PP1 / PP2: the lecturers they evaluate, and the review page (access checked inside).
    Route::livewire('penilaian', 'pages::review.index')->name('review.index');
    Route::livewire('penilaian/{evaluation}', 'pages::review.show')->name('review.show');

    // Evidence files (private disk), served only to people allowed to see the evaluation.
    Route::get('attachments/{attachment}', AttachmentController::class)->name('attachments.download');

    // 2019 -> TERAS + JALUR gap analysis (admins).
    Route::middleware('can:view-reports')->group(function () {
        Route::livewire('laporan/jurang-2019', 'pages::reports.gap')->name('reports.gap');
        Route::livewire('laporan/jurang-2019/{evaluation}', 'pages::reports.gap-detail')->name('reports.gap.detail');
    });
});

require __DIR__.'/settings.php';
