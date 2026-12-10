<?php

namespace App\Models;

use App\Enums\EvaluationStatus;
use App\Enums\Grade;
use App\Enums\Jalur;
use App\Enums\ReviewStage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One PYD in one cycle. Who is PP1/PP2 is stored here, so roles are per evaluation:
 * a Head of Department is PYD on their own evaluation and PP1 on their lecturers'.
 */
#[Fillable([
    'cycle_id', 'user_id', 'pp1_id', 'pp2_id', 'grade', 'position', 'jalur', 'teaching_target',
    'impact_path', 'status', 'declared_at', 'submitted_at', 'pp1_submitted_at', 'pp2_submitted_at',
    'published_at', 'published_by', 'legacy_mod', 'legacy_mark', 'legacy_unmapped',
])]
class Evaluation extends Model
{
    protected function casts(): array
    {
        return [
            'status' => EvaluationStatus::class,
            'grade' => Grade::class,
            'jalur' => Jalur::class,
            'teaching_target' => 'decimal:1',
            'declared_at' => 'datetime',
            'submitted_at' => 'datetime',
            'pp1_submitted_at' => 'datetime',
            'pp2_submitted_at' => 'datetime',
            'published_at' => 'datetime',
            'legacy_mark' => 'decimal:2',
            'legacy_unmapped' => 'array',
        ];
    }

    /** @return BelongsTo<Cycle, $this> */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(Cycle::class);
    }

    /** The PYD (pegawai yang dinilai). @return BelongsTo<User, $this> */
    public function pyd(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function pp1(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pp1_id');
    }

    /** @return BelongsTo<User, $this> */
    public function pp2(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pp2_id');
    }

    /** @return BelongsTo<User, $this> */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /** @return HasMany<Record, $this> */
    public function records(): HasMany
    {
        return $this->hasMany(Record::class);
    }

    /** @return HasMany<ComponentReview, $this> */
    public function componentReviews(): HasMany
    {
        return $this->hasMany(ComponentReview::class);
    }

    /** @return HasOne<EvaluationResult, $this> */
    public function result(): HasOne
    {
        return $this->hasOne(EvaluationResult::class);
    }

    /**
     * Which stage this user acts in for this evaluation: 'pyd', pp1, pp2, or null (no relation).
     * HR and admins (User::managesLnpt) are checked separately.
     */
    public function stageFor(User $user): ReviewStage|string|null
    {
        $id = (int) $user->id;

        return match (true) {
            $id === (int) $this->user_id => 'pyd',
            $this->pp1_id !== null && $id === (int) $this->pp1_id => ReviewStage::Pp1,
            $this->pp2_id !== null && $id === (int) $this->pp2_id => ReviewStage::Pp2,
            default => null,
        };
    }

    /** Evaluations where this user is PP1 or PP2. @param  Builder<Evaluation>  $query */
    public function scopeAssignedTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q->where('pp1_id', $user->id)->orWhere('pp2_id', $user->id));
    }

    /**
     * Where this evaluation stands for one of its evaluators (null if they are not PP1/PP2):
     *   draft    the PYD has not submitted yet (evaluators cannot open it)
     *   action   it is this evaluator's turn
     *   waiting  PP2, while PP1 has not submitted
     *   done     this evaluator has submitted (or the evaluation has moved past them)
     */
    public function reviewStateFor(User $user): ?string
    {
        $stage = $this->stageFor($user);

        if (! $stage instanceof ReviewStage) {
            return null;
        }

        return match (true) {
            $this->status === EvaluationStatus::Draft => 'draft',
            $stage === ReviewStage::Pp1 => $this->status === EvaluationStatus::Submitted ? 'action' : 'done',
            $this->status === EvaluationStatus::Submitted => 'waiting',
            $this->status === EvaluationStatus::Pp1Done => 'action',
            default => 'done',
        };
    }

    /**
     * Evaluations a user may open: their own, and those they evaluate. Admins see everything.
     *
     * @param  Builder<Evaluation>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->managesLnpt()) {
            return;
        }

        $query->where(fn (Builder $q) => $q
            ->where('user_id', $user->id)
            ->orWhere('pp1_id', $user->id)
            ->orWhere('pp2_id', $user->id));
    }
}
