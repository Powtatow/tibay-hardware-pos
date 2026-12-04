<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Drawer counts per cashier shift. Money in centavos. Differences are never edited or cleared.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $t) {
            $t->unsignedBigInteger('pondo')->default(200000);
        });

        Schema::create('cash_shifts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->timestamp('opened_at');
            $t->unsignedBigInteger('expected_pondo');
            $t->unsignedBigInteger('opening_count');
            $t->timestamp('closed_at')->nullable();
            $t->unsignedBigInteger('counted')->nullable();
            $t->bigInteger('expected')->nullable();
            $t->bigInteger('difference')->nullable();
            $t->string('status')->default('open');
            $t->timestamps();
            $t->index(['branch_id', 'opened_at']);
            $t->index(['user_id', 'status']);
        });

        Schema::create('cash_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cash_shift_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->string('type'); // in | out
            $t->unsignedBigInteger('amount');
            $t->string('reason');
            $t->string('paid_to')->nullable();
            $t->string('photo_path')->nullable();
            $t->string('status'); // waiting | approved | rejected
            $t->foreignId('user_id')->constrained();
            $t->foreignId('decided_by')->nullable()->constrained('users');
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note')->nullable();
            $t->timestamps();
        });

        Schema::create('cash_shift_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cash_shift_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->text('note');
            $t->timestamps();
        });

        Schema::table('sales', function (Blueprint $t) {
            $t->foreignId('cash_shift_id')->nullable()->constrained();
            $t->string('gcash_check')->nullable(); // null for cash; unchecked | found | not_found
            $t->foreignId('gcash_checked_by')->nullable()->constrained('users');
            $t->timestamp('gcash_checked_at')->nullable();
        });

        Schema::table('returns', function (Blueprint $t) {
            $t->foreignId('cash_shift_id')->nullable()->constrained();
            $t->string('gcash_check')->nullable();
            $t->foreignId('gcash_checked_by')->nullable()->constrained('users');
            $t->timestamp('gcash_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['returns', 'sales'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropConstrainedForeignId('cash_shift_id');
                $t->dropConstrainedForeignId('gcash_checked_by');
                $t->dropColumn(['gcash_check', 'gcash_checked_at']);
            });
        }
        Schema::dropIfExists('cash_shift_notes');
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('cash_shifts');
        Schema::table('branches', fn (Blueprint $t) => $t->dropColumn('pondo'));
    }
};
