<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per attendant login, for duty hours in the activity report.
        Schema::create('attendant_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lot_id')->constrained()->cascadeOnDelete();
            $table->string('device_id', 64)->nullable();
            $table->timestampTz('login_at');
            $table->timestampTz('logout_at')->nullable();
            $table->timestamps();

            $table->index(['lot_id', 'user_id', 'login_at']);
        });

        // Shift cash check: expected cash = sum of Cash payments in the shift.
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lot_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('started_at');
            $table->timestampTz('ended_at')->nullable();
            $table->decimal('cash_expected', 10, 2)->default(0);
            $table->decimal('cash_handed_over', 10, 2)->nullable();
            $table->decimal('upi_total', 10, 2)->default(0);
            $table->decimal('difference', 10, 2)->nullable();
            $table->foreignId('checked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('checked_at')->nullable();
            $table->timestamps();

            $table->index(['lot_id', 'user_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('attendant_sessions');
    }
};
