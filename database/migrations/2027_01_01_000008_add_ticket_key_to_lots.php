<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Signs the links in ticket QR codes. Phones get it too, so they can print offline.
        Schema::table('lots', fn (Blueprint $table) => $table->string('ticket_key', 32)->nullable());

        foreach (DB::table('lots')->pluck('id') as $id) {
            DB::table('lots')->where('id', $id)->update(['ticket_key' => bin2hex(random_bytes(16))]);
        }

        Schema::table('lots', fn (Blueprint $table) => $table->string('ticket_key', 32)->nullable(false)->change());
    }

    public function down(): void
    {
        Schema::table('lots', fn (Blueprint $table) => $table->dropColumn('ticket_key'));
    }
};
