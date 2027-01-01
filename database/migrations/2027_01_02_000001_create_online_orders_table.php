<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per Razorpay order, so a payment can only count for the ticket it was made for.
        Schema::create('online_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('visit_id')->index()->constrained()->cascadeOnDelete();
            $table->string('gateway_order_id')->unique();
            $table->decimal('amount', 10, 2);
            $table->timestampTz('paid_at')->nullable();
            $table->timestamps();
        });

        // The browser and the webhook both report a payment; it must be saved once.
        Schema::table('payments', fn (Blueprint $table) => $table->unique('gateway_ref'));
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropUnique(['gateway_ref']));
        Schema::dropIfExists('online_orders');
    }
};
