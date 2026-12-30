<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The admin's business. Owns every branch (lot).
        Schema::create('organisations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 20)->nullable();
            $table->timestamps();
        });

        // One row per branch / parking spot, e.g. a railway station lot.
        Schema::create('lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('address')->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->string('timezone', 64)->default('Asia/Kolkata');
            $table->string('token_prefix', 8)->default('A');
            $table->unsignedSmallInteger('open_ticket_hours')->default(12);
            $table->boolean('auto_print')->default(false);
            $table->string('upi_id')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['organisation_id', 'active']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('organisation_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->foreignId('lot_id')->nullable()->after('organisation_id')->constrained()->nullOnDelete();
            $table->string('phone', 20)->nullable()->unique()->after('email');
            $table->string('role', 20)->default('attendant')->after('phone'); // admin | attendant
            $table->string('pin_hash')->nullable()->after('password');
            $table->boolean('active')->default(true)->after('pin_hash');

            $table->index(['organisation_id', 'role', 'active']);
            $table->index('lot_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lot_id');
            $table->dropConstrainedForeignId('organisation_id');
            $table->dropIndex(['organisation_id', 'role', 'active']);
            $table->dropColumn(['phone', 'role', 'pin_hash', 'active']);
        });
        Schema::dropIfExists('lots');
        Schema::dropIfExists('organisations');
    }
};
