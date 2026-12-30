<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The core table. UUIDs are made on the phone so offline entries never clash on sync.
        Schema::create('visits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('lot_id')->constrained()->cascadeOnDelete();
            $table->string('plate', 16);          // confirmed text
            $table->string('plate_raw', 32)->nullable(); // what the reader saw
            $table->foreignId('vehicle_type_id')->constrained()->restrictOnDelete();
            $table->string('token_no', 24);
            $table->string('qr_code')->nullable();
            $table->string('device_id', 64)->nullable();
            $table->timestampTz('entry_at');
            $table->foreignId('entry_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('entry_photo_path')->nullable();
            $table->timestampTz('exit_at')->nullable();
            $table->foreignId('exit_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('minutes')->nullable();
            $table->decimal('fee', 10, 2)->nullable();
            $table->string('status', 20)->default('inside'); // inside | exited | closed_no_exit | cancelled
            $table->timestampTz('closed_at')->nullable();
            $table->foreignId('closed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('close_reason', 40)->nullable();
            $table->timestampTz('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['lot_id', 'token_no']);
            $table->index(['lot_id', 'plate']);
            $table->index(['lot_id', 'entry_at']);
            $table->index(['entry_user_id', 'entry_at']);
            $table->index(['exit_user_id', 'exit_at']);
        });

        // Postgres partial index: the live "vehicles inside" view and the open-ticket
        // check only ever read rows with status = inside, so keep that index small.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("CREATE INDEX visits_lot_inside_idx ON visits (lot_id, plate) WHERE status = 'inside'");
            DB::statement('CREATE INDEX visits_lot_status_idx ON visits (lot_id, status)');
        } else {
            Schema::table('visits', fn (Blueprint $table) => $table->index(['lot_id', 'status']));
        }

        // Separate from visits so part payments and refunds work later.
        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('visit_id');
            $table->foreign('visit_id')->references('id')->on('visits')->cascadeOnDelete();
            $table->foreignId('lot_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('method', 16); // cash | upi | online
            $table->string('gateway_ref')->nullable();
            $table->string('ref_no')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampTz('paid_at');
            $table->timestamps();

            $table->index('visit_id');
            $table->index(['lot_id', 'paid_at']);
            $table->index(['user_id', 'paid_at']);
            $table->index('shift_id');
        });

        // Every plate edit, fee change, cancel, or admin change to staff and rates.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('visit_id')->nullable();
            $table->string('subject_type', 40)->nullable();
            $table->string('subject_id', 40)->nullable();
            $table->string('action', 40);
            $table->string('field', 40)->nullable();
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['organisation_id', 'created_at']);
            $table->index('visit_id');
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('visits');
    }
};
