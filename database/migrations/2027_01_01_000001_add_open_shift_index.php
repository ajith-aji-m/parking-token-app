<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Finding an attendant's open shift only ever reads rows that haven't ended.
        DB::statement('CREATE INDEX shifts_open_user_idx ON shifts (user_id) WHERE ended_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS shifts_open_user_idx');
    }
};
