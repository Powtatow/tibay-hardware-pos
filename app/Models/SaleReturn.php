<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Enums\PaymentMethod;
use App\Enums\ReturnStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SaleReturn extends Model
{
    use BelongsToBranch;

    protected $table = 'returns';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => ReturnStatus::class,
            'refund_method' => PaymentMethod::class,
            'requested_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReturnItem::class, 'return_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
