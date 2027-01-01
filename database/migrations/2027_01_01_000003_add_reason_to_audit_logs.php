<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', fn (Blueprint $table) => $table->string('reason', 200)->nullable());
        // Admins type a reason in their own words, so 40 characters is too short.
        Schema::table('visits', fn (Blueprint $table) => $table->string('close_reason', 200)->nullable()->change());
    }

    public function down(): void
    {
        // close_reason stays at 200: shrinking it would cut saved reasons.
        Schema::table('audit_logs', fn (Blueprint $table) => $table->dropColumn('reason'));
    }
};
