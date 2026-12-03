<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Enums\AdjustmentReason;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockAdjustment extends Model
{
    use BelongsToBranch;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['reason' => AdjustmentReason::class];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
