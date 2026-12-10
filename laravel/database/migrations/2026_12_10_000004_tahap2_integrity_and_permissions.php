<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Users: pisahkan akun login vs record donatur impor, serta izin upload/download per pengguna
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (!Schema::hasColumn('users', 'can_login')) {
                    $table->boolean('can_login')->default(true)->after('role');
                }
                if (!Schema::hasColumn('users', 'can_upload_donors')) {
                    $table->boolean('can_upload_donors')->nullable()->after('can_login');
                }
                if (!Schema::hasColumn('users', 'can_download_donors')) {
                    $table->boolean('can_download_donors')->nullable()->after('can_upload_donors');
                }
            });

            // Nonaktifkan kemampuan login untuk akun donatur dummy hasil impor Harpa sebelumnya
            DB::table('users')
                ->where('role', 'user')
                ->where(function ($q) {
                    $q->where('email', 'like', 'donor_%@donor.harpa.id')
                        ->orWhere('email', 'like', '%@donor.local')
                        ->orWhere('source_info', 'like', 'Sistem Data Harpa%');
                })
                ->update(['can_login' => false]);

            // Hapus entri penanda sistem TANPA-NOMOR & DNR-ERR yang sempat tercatat sebagai donatur di tabel users
            $systemUserIds = DB::table('users')
                ->where('role', 'user')
                ->where(function ($q) {
                    $q->where('email', 'like', 'donor_tanpa-nomor%@donor.harpa.id')
                        ->orWhere('email', 'like', 'donor_dnr-err%@donor.harpa.id')
                        ->orWhereIn('name', ['TANPA-NOMOR', 'DNR-ERR']);
                    if (Schema::hasColumn('users', 'donor_id')) {
                        $q->orWhereIn('donor_id', ['TANPA-NOMOR', 'DNR-ERR']);
                    }
                })
                ->pluck('id')
                ->all();

            if (!empty($systemUserIds)) {
                if (Schema::hasTable('donations') && Schema::hasColumn('donations', 'user_id')) {
                    DB::table('donations')->whereIn('user_id', $systemUserIds)->update(['user_id' => null]);
                }
                DB::table('users')->whereIn('id', $systemUserIds)->delete();
            }
        }

        // 2. Campaigns: flag campaign internal (tersembunyi dari publik, tetap tampil di Papan Kerja)
        if (Schema::hasTable('campaigns')) {
            Schema::table('campaigns', function (Blueprint $table) {
                if (!Schema::hasColumn('campaigns', 'is_internal')) {
                    $table->boolean('is_internal')->default(false)->after('status');
                }
            });
        }

        // 3. Donations: tandai transaksi hasil impor Harpa agar tidak masuk antrean Verifikasi Donasi
        //    dan izinkan campaign_id nullable agar transaksi belum dipetakan tidak dipaksa ke Bantu Zhulfan
        if (Schema::hasTable('donations')) {
            Schema::table('donations', function (Blueprint $table) {
                if (!Schema::hasColumn('donations', 'is_imported')) {
                    $table->boolean('is_imported')->default(false)->after('payment_status');
                }
            });

            try {
                Schema::table('donations', function (Blueprint $table) {
                    $table->unsignedBigInteger('campaign_id')->nullable()->change();
                });
            } catch (\Throwable $e) {
                // Abaikan jika driver DB (mis. SQLite lama) tidak mendukung alter FK langsung
            }

            if (Schema::hasColumn('donations', 'notes')) {
                DB::table('donations')
                    ->where('notes', 'like', 'Impor Data Harpa%')
                    ->update(['is_imported' => true]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('donations') && Schema::hasColumn('donations', 'is_imported')) {
            Schema::table('donations', function (Blueprint $table) {
                $table->dropColumn('is_imported');
            });
        }

        if (Schema::hasTable('campaigns') && Schema::hasColumn('campaigns', 'is_internal')) {
            Schema::table('campaigns', function (Blueprint $table) {
                $table->dropColumn('is_internal');
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                $cols = array_filter(
                    ['can_login', 'can_upload_donors', 'can_download_donors'],
                    fn ($col) => Schema::hasColumn('users', $col)
                );
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
