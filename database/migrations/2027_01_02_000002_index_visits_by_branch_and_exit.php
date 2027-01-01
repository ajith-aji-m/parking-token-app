<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The gate's first screen asks for a branch's last exits. */
    public function up(): void
    {
        Schema::table('visits', fn (Blueprint $table) => $table->index(['lot_id', 'exit_at']));
    }

    public function down(): void
    {
        Schema::table('visits', fn (Blueprint $table) => $table->dropIndex(['lot_id', 'exit_at']));
    }
};
