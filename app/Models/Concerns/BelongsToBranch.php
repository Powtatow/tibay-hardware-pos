<?php

namespace App\Models\Concerns;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rows belong to one branch. Managers and cashiers only ever see their own branch;
 * the owner sees all (and can narrow with forBranch()).
 */
trait BelongsToBranch
{
    protected static function bootBelongsToBranch(): void
    {
        static::addGlobalScope('branch', function (Builder $query) {
            $user = auth()->user();
            if ($user && ! $user->isOwner()) {
                $query->where($query->qualifyColumn('branch_id'), $user->branch_id);
            }
        });
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function scopeForBranch(Builder $query, ?int $branchId): Builder
    {
        return $branchId ? $query->where($query->qualifyColumn('branch_id'), $branchId) : $query;
    }
}
