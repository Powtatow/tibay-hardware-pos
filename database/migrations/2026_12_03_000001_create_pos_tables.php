<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Money columns are centavos; quantity columns are thousandths of the base unit.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('address')->nullable();
            $t->string('phone')->nullable();
            $t->string('receipt_prefix', 4);
            $t->unsignedInteger('next_receipt_no')->default(1);
            $t->timestamps();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->string('role')->default('cashier');
            $t->foreignId('branch_id')->nullable()->constrained();
            $t->boolean('active')->default(true);
        });

        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->timestamps();
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->constrained();
            $t->string('sku')->unique();
            $t->string('barcode')->nullable()->unique();
            $t->string('name');
            $t->string('base_unit');
            $t->unsignedBigInteger('price');
            $t->unsignedBigInteger('cost')->default(0);
            $t->unsignedBigInteger('low_stock_level')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('product_units', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->unsignedBigInteger('factor');
            $t->unsignedBigInteger('price');
            $t->timestamps();
        });

        Schema::create('stocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->bigInteger('quantity')->default(0);
            $t->timestamps();
            $t->unique(['product_id', 'branch_id']);
        });

        Schema::create('sales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->string('receipt_no')->unique();
            $t->unsignedBigInteger('subtotal');
            $t->unsignedBigInteger('discount_amount')->default(0);
            $t->string('discount_reason')->nullable();
            $t->unsignedBigInteger('total');
            $t->string('payment_method');
            $t->unsignedBigInteger('cash_given')->nullable();
            $t->unsignedBigInteger('change')->nullable();
            $t->string('gcash_ref')->nullable();
            $t->string('status')->default('completed');
            $t->string('void_reason')->nullable();
            $t->foreignId('voided_by')->nullable()->constrained('users');
            $t->timestamp('voided_at')->nullable();
            $t->boolean('is_paper')->default(false);
            $t->timestamp('sold_at');
            $t->timestamps();
            $t->index(['branch_id', 'sold_at']);
        });

        Schema::create('sale_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->string('unit_name');
            $t->unsignedBigInteger('factor');
            $t->unsignedBigInteger('quantity');
            $t->unsignedBigInteger('unit_price');
            $t->unsignedBigInteger('line_total');
            $t->timestamps();
        });

        Schema::create('returns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('requested_by')->constrained('users');
            $t->text('reason');
            $t->string('status')->default('waiting');
            $t->foreignId('decided_by')->nullable()->constrained('users');
            $t->text('decision_note')->nullable();
            $t->unsignedBigInteger('refund_amount');
            $t->string('refund_method')->nullable();
            $t->string('gcash_ref')->nullable();
            $t->timestamp('requested_at');
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
        });

        Schema::create('return_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('return_id')->constrained('returns')->cascadeOnDelete();
            $t->foreignId('sale_item_id')->constrained();
            $t->unsignedBigInteger('quantity');
            $t->string('condition');
            $t->unsignedBigInteger('refund_line');
            $t->timestamps();
        });

        Schema::create('transfers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('from_branch_id')->constrained('branches');
            $t->foreignId('to_branch_id')->constrained('branches');
            $t->string('status')->default('in_transit');
            $t->foreignId('created_by')->constrained('users');
            $t->foreignId('received_by')->nullable()->constrained('users');
            $t->foreignId('cancelled_by')->nullable()->constrained('users');
            $t->timestamp('sent_at');
            $t->timestamp('received_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamps();
        });

        Schema::create('transfer_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('transfer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->unsignedBigInteger('quantity');
            $t->timestamps();
        });

        Schema::create('stock_adjustments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('product_id')->constrained();
            $t->bigInteger('change');
            $t->string('reason');
            $t->string('note')->nullable();
            $t->foreignId('user_id')->constrained();
            $t->timestamps();
        });

        Schema::create('stock_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->bigInteger('change');
            $t->bigInteger('balance_after');
            $t->string('reason');
            $t->nullableMorphs('ref');
            $t->string('note')->nullable();
            $t->foreignId('user_id')->constrained();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['branch_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['stock_logs', 'stock_adjustments', 'transfer_items', 'transfers', 'return_items', 'returns', 'sale_items', 'sales', 'stocks', 'product_units', 'products', 'categories'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('branch_id');
            $t->dropColumn(['role', 'active']);
        });
        Schema::dropIfExists('branches');
    }
};
