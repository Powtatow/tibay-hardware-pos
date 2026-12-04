<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\ReturnStatus;
use App\Enums\SaleStatus;
use App\Exceptions\SaleRuleViolation;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashShift;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Drawer counts. expected = opening count + cash sales - cash refunds - approved cash outs + cash ins.
 * A closed shift is locked; its difference can never be changed or cleared (owner can only add notes).
 */
class CashShiftService
{
    public function openShiftOf(User $user, ?Branch $branch = null): ?CashShift
    {
        return CashShift::withoutGlobalScopes()
            ->where('user_id', $user->id)->where('status', 'open')
            ->when($branch, fn ($q) => $q->where('branch_id', $branch->id))
            ->first();
    }

    public function open(User $user, Branch $branch, int $openingCount, ?CarbonImmutable $at = null): CashShift
    {
        return DB::transaction(function () use ($user, $branch, $openingCount, $at) {
            User::whereKey($user->id)->lockForUpdate()->first(); // one open shift per person, even with two clicks
            if ($this->openShiftOf($user)) {
                throw new SaleRuleViolation('You already have an open shift.');
            }

            return CashShift::withoutGlobalScopes()->create([
                'branch_id' => $branch->id, 'user_id' => $user->id, 'opened_at' => $at ?? now(),
                'expected_pondo' => (int) $branch->pondo, 'opening_count' => $openingCount, 'status' => 'open',
            ]);
        });
    }

    public function expected(CashShift $shift): int
    {
        $sales = (int) Sale::withoutGlobalScopes()->where('cash_shift_id', $shift->id)
            ->where('payment_method', PaymentMethod::Cash)->where('status', SaleStatus::Completed)->sum('total');
        $refunds = (int) SaleReturn::withoutGlobalScopes()->where('cash_shift_id', $shift->id)
            ->where('refund_method', PaymentMethod::Cash)->where('status', ReturnStatus::Approved)->sum('refund_amount');
        $moves = CashMovement::withoutGlobalScopes()->where('cash_shift_id', $shift->id)->where('status', 'approved')
            ->selectRaw("sum(case when type = 'in' then amount else -amount end) as net")->value('net');

        return (int) $shift->opening_count + $sales - $refunds + (int) $moves;
    }

    public function close(CashShift $shift, User $by, int $counted, ?CarbonImmutable $at = null): CashShift
    {
        if ($shift->user_id !== $by->id) {
            throw new SaleRuleViolation('Only the cashier of this shift can close it.');
        }

        return DB::transaction(function () use ($shift, $counted, $at) {
            $shift = $this->lockOpen($shift);
            $expected = $this->expected($shift);
            $shift->update([
                'status' => 'closed', 'closed_at' => $at ?? now(), 'counted' => $counted,
                'expected' => $expected, 'difference' => $counted - $expected,
            ]);

            return $shift;
        });
    }

    public function cashIn(CashShift $shift, User $by, int $amount, string $reason): CashMovement
    {
        return $this->move($shift, $by, 'in', $amount, $reason, null, null, 'approved');
    }

    public function requestCashOut(CashShift $shift, User $by, int $amount, string $reason, string $paidTo, UploadedFile $photo): CashMovement
    {
        $path = $photo->store('cash-outs', 'local'); // private disk: served only through an authorized route

        return $this->move($shift, $by, 'out', $amount, $reason, trim($paidTo), $path, 'waiting');
    }

    public function decideCashOut(CashMovement $out, User $by, bool $approve, ?string $note = null): CashMovement
    {
        if (! $by->managesBranch($out->branch_id)) {
            throw new SaleRuleViolation('Only a manager of this branch or the owner can decide cash outs.');
        }
        if ($out->user_id === $by->id) {
            throw new SaleRuleViolation('Someone else must approve your own cash out.');
        }
        if (! $approve && trim((string) $note) === '') {
            throw new SaleRuleViolation('Type why the cash out is rejected.');
        }

        return DB::transaction(function () use ($out, $by, $approve, $note) {
            $out = CashMovement::withoutGlobalScopes()->lockForUpdate()->findOrFail($out->id);
            if ($out->status !== 'waiting') {
                throw new SaleRuleViolation('This cash out was already decided.');
            }
            if (! CashShift::withoutGlobalScopes()->findOrFail($out->cash_shift_id)->isOpen()) {
                throw new SaleRuleViolation('That shift is already closed, so this cash out can only be rejected.');
            }
            $out->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);

            return $out;
        });
    }

    /** Found / not found in the GCash app. Set once; cashiers never check their own. */
    public function checkGcash(Sale|SaleReturn $row, User $by, bool $found): void
    {
        if (! $by->managesBranch($row->branch_id)) {
            throw new SaleRuleViolation('Only a manager of this branch or the owner can check GCash payments.');
        }

        DB::transaction(function () use ($row, $by, $found) {
            /** @var Model $locked */
            $locked = $row::withoutGlobalScopes()->lockForUpdate()->findOrFail($row->id);
            if ($locked->gcash_check !== 'unchecked') {
                throw new SaleRuleViolation('This payment was already checked.');
            }
            $locked->update(['gcash_check' => $found ? 'found' : 'not_found', 'gcash_checked_by' => $by->id, 'gcash_checked_at' => now()]);
        });
    }

    private function move(CashShift $shift, User $by, string $type, int $amount, string $reason, ?string $paidTo, ?string $photo, string $status): CashMovement
    {
        if ($shift->user_id !== $by->id) {
            throw new SaleRuleViolation('Only the cashier of this shift can record cash in or out.');
        }
        if ($amount <= 0 || trim($reason) === '') {
            throw new SaleRuleViolation('Enter an amount and a reason.');
        }

        return DB::transaction(function () use ($shift, $by, $type, $amount, $reason, $paidTo, $photo, $status) {
            $shift = $this->lockOpen($shift);

            return CashMovement::withoutGlobalScopes()->create([
                'cash_shift_id' => $shift->id, 'branch_id' => $shift->branch_id, 'type' => $type, 'amount' => $amount,
                'reason' => trim($reason), 'paid_to' => $paidTo, 'photo_path' => $photo, 'status' => $status, 'user_id' => $by->id,
            ]);
        });
    }

    private function lockOpen(CashShift $shift): CashShift
    {
        $shift = CashShift::withoutGlobalScopes()->lockForUpdate()->findOrFail($shift->id);
        if (! $shift->isOpen()) {
            throw new SaleRuleViolation('This shift is already closed.');
        }

        return $shift;
    }
}
