<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('kiosk_devices', function (Blueprint $table) {
            $table->foreignId('location_id')->nullable()->after('business_id')->constrained('locations')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('kiosk_devices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('location_id');
        });
    }
};
