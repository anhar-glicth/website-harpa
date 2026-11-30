<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use App\Models\Harpa\MasterDonatur;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('master_donatur')) {
            MasterDonatur::ensureSystemDonorsExist();
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Don't remove system placeholder records
    }
};
