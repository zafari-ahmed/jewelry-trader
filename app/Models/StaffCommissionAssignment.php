<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffCommissionAssignment extends Model
{
    use Auditable;

    /**
     * How the person is engaged.
     *
     * Employee is the default because California's ABC test presumes it;
     * see the migration that added the column for why this is a record of a
     * decision rather than a decision this system can make.
     */
    public const EMPLOYEE = 'employee';

    public const CONTRACTOR = 'independent_contractor';

    /** @return array<string, string> */
    public static function classifications(): array
    {
        return [
            self::EMPLOYEE => 'Employee (W-2)',
            self::CONTRACTOR => 'Independent contractor (1099-NEC)',
        ];
    }

    /**
     * Employee in PHP as well as in the column default, so a freshly built
     * assignment reports the same classification as a reloaded one. A
     * default that only exists in the database is a default the application
     * cannot see until it asks again.
     */
    protected $attributes = ['worker_classification' => self::EMPLOYEE];

    protected $fillable = [
        'user_id', 'worker_classification', 'classification_basis',
        'commission_plan_id', 'effective_from', 'effective_to',
        'terms_text', 'terms_document_path', 'acknowledged_at',
    ];

    protected $casts = [
        'effective_from' => 'date',
        'effective_to' => 'date',
        'acknowledged_at' => 'datetime',
    ];

    public function isContractor(): bool
    {
        return $this->worker_classification === self::CONTRACTOR;
    }

    /**
     * The form their earnings are reported on.
     *
     * Derived rather than stored, so it can never drift out of step with
     * the classification it is supposed to follow.
     */
    public function taxForm(): string
    {
        return $this->isContractor() ? '1099-NEC' : 'W-2';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(CommissionPlan::class, 'commission_plan_id');
    }

    /** §2751: the agreement is the written terms, not the numbers alone. */
    public function hasWrittenTerms(): bool
    {
        return filled($this->terms_text) || filled($this->terms_document_path);
    }

    public function scopeEffectiveOn(Builder $query, $date): Builder
    {
        return $query->whereDate('effective_from', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date));
    }
}
