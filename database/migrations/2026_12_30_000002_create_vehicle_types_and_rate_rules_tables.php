<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lot_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40); // Bike, Car, Auto, Heavy
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['lot_id', 'name']);
        });

        // Old rules are kept; a visit uses the rule valid at its time in.
        Schema::create('rate_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lot_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_type_id')->constrained()->cascadeOnDelete();
            $table->string('rule_type', 16)->default('hourly'); // hourly | per_day
            $table->unsignedInteger('first_minutes')->default(60);
            $table->decimal('first_fee', 10, 2)->default(0);
            $table->decimal('per_hour_fee', 10, 2)->default(0);
            $table->decimal('daily_cap', 10, 2)->nullable();
            $table->decimal('day_fee', 10, 2)->nullable();
            $table->unsignedSmallInteger('grace_minutes')->default(0);
            $table->timestampTz('valid_from');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['lot_id', 'vehicle_type_id', 'valid_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_rules');
        Schema::dropIfExists('vehicle_types');
    }
};
