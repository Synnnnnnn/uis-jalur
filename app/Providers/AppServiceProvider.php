<?php

namespace App\Providers;

use App\Enums\EvaluationStatus;
use App\Enums\ReviewStage;
use App\Models\Evaluation;
use App\Models\User;
use App\Scoring\ScoringEngine;
use Carbon\CarbonImmutable;
use Filament\Actions\CreateAction;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The engine is pure PHP; give it the rubric lookups from config/lnpt.php.
        $this->app->singleton(ScoringEngine::class, fn (): ScoringEngine => new ScoringEngine(config('lnpt')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->defineLnptGates();
    }

    /**
     * Who may do what with an evaluation. Defined as gates (not an EvaluationPolicy) on purpose:
     * Filament uses a model policy automatically when one exists, and these rules are for the
     * lecturer/evaluator pages, not for the admin panel.
     */
    protected function defineLnptGates(): void
    {
        // Open the evaluation: the PYD always; PP1/PP2 once it has been submitted; HR and admins.
        Gate::define('view-evaluation', function (User $user, Evaluation $evaluation): bool {
            $stage = $evaluation->stageFor($user);

            return $user->managesLnpt()
                || $stage === 'pyd'
                || ($stage !== null && $evaluation->status !== EvaluationStatus::Draft);
        });

        // The result slip: only once published, and only for the PYD themselves or HR / admin.
        Gate::define('view-result-slip', fn (User $user, Evaluation $evaluation): bool => $evaluation->status === EvaluationStatus::Published
            && $evaluation->result()->exists()
            && ($user->managesLnpt() || $evaluation->stageFor($user) === 'pyd'));

        // Review as PP1/PP2: only on your turn (PP2 after PP1 has submitted), only inside your
        // stage's window, and only until you submit (as in the prototype's /api/review).
        Gate::define('review-evaluation', function (User $user, Evaluation $evaluation): bool {
            $stage = $evaluation->stageFor($user);

            return $stage instanceof ReviewStage
                && $evaluation->reviewStateFor($user) === 'action'
                && $evaluation->cycle->windowIsOpen($stage->value);
        });

        // Change records: only the PYD, only while it is a draft, only inside the PYD window.
        Gate::define('fill-evaluation', fn (User $user, Evaluation $evaluation): bool => $evaluation->stageFor($user) === 'pyd'
            && $evaluation->status === EvaluationStatus::Draft
            && $evaluation->cycle->windowIsOpen('pyd'));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // One label for every "add" button in the admin panel, always the last header action.
        CreateAction::configureUsing(fn (CreateAction $action) => $action->label('Create new'));

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
