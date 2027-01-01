<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // LIKE 'TN09%' can't use a plain index unless the database collation is C.
        // The pattern index serves prefix and exact matches, so it replaces the old one.
        DB::statement('CREATE INDEX visits_lot_plate_pattern_idx ON visits (lot_id, plate varchar_pattern_ops)');
        DB::statement('DROP INDEX IF EXISTS visits_lot_id_plate_index');
    }

    public function down(): void
    {
        DB::statement('CREATE INDEX visits_lot_id_plate_index ON visits (lot_id, plate)');
        DB::statement('DROP INDEX IF EXISTS visits_lot_plate_pattern_idx');
    }
};
