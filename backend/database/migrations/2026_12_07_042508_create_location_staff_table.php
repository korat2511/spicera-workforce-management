<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('location_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['location_id', 'staff_id']);
        });

        // Backfill from the single location_id column, which a later
        // migration drops — staff already assigned to a location keep
        // that assignment as their first (of possibly many) locations.
        $now = now();
        $rows = DB::table('staff')
            ->whereNotNull('location_id')
            ->get(['id', 'location_id'])
            ->map(fn ($staff): array => [
                'location_id' => $staff->location_id,
                'staff_id' => $staff->id,
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->all();

        if ($rows !== []) {
            DB::table('location_staff')->insert($rows);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('location_staff');
    }
};
