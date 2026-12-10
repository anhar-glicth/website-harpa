<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('master_nomor')) {
            return;
        }

        // Samakan kosakata status_nomor ke daftar referensi web: aktif / lama / salah
        DB::table('master_nomor')
            ->where('wa_aktif', false)
            ->where(function ($q) {
                $q->whereNull('status_nomor')
                    ->orWhereIn('status_nomor', ['aktif', 'ACTIVE', 'DEAD', 'INVALID', 'NOT_WA', 'TIDAK_AKTIF', '']);
            })
            ->update(['status_nomor' => 'salah']);

        DB::table('master_nomor')
            ->where('wa_aktif', true)
            ->where('status_nomor', 'ACTIVE')
            ->update(['status_nomor' => 'aktif']);
    }

    public function down(): void
    {
        // Tidak perlu rollback normalisasi kosakata status.
    }
};
