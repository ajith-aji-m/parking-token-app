<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The database itself refuses a second open shift, whatever two phones send at once.
        DB::statement('DROP INDEX IF EXISTS shifts_open_user_idx');
        DB::statement('CREATE UNIQUE INDEX shifts_open_user_idx ON shifts (user_id) WHERE ended_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS shifts_open_user_idx');
        DB::statement('CREATE INDEX shifts_open_user_idx ON shifts (user_id) WHERE ended_at IS NULL');
    }
};
