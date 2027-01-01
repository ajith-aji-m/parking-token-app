<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shifts', fn (Blueprint $table) => $table->index(['lot_id', 'started_at']));
    }

    public function down(): void
    {
        Schema::table('shifts', fn (Blueprint $table) => $table->dropIndex(['lot_id', 'started_at']));
    }
};
