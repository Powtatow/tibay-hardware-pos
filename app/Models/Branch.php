<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends Model
{
    protected $guarded = [];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class);
    }

    /** Call inside a transaction: locks this branch row and takes the next receipt number. */
    public function takeReceiptNo(): string
    {
        $row = static::query()->lockForUpdate()->findOrFail($this->id);
        $no = $row->next_receipt_no;
        $row->update(['next_receipt_no' => $no + 1]);

        return $row->receipt_prefix.'-'.str_pad((string) $no, 6, '0', STR_PAD_LEFT);
    }
}
