<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Master Program: tambah kode (PRG), wilayah, jenis bantuan, jenis dana, penerima, momen (Poin 8)
        if (Schema::hasTable('programs')) {
            Schema::table('programs', function (Blueprint $table) {
                if (!Schema::hasColumn('programs', 'code')) {
                    $table->string('code', 40)->nullable()->after('id');
                }
                if (!Schema::hasColumn('programs', 'wilayah')) {
                    $table->string('wilayah', 120)->nullable()->after('program_group_id');
                }
                if (!Schema::hasColumn('programs', 'jenis_bantuan')) {
                    $table->string('jenis_bantuan', 120)->nullable()->after('wilayah');
                }
                if (!Schema::hasColumn('programs', 'jenis_dana')) {
                    $table->string('jenis_dana', 120)->nullable()->after('jenis_bantuan');
                }
                if (!Schema::hasColumn('programs', 'penerima')) {
                    $table->string('penerima', 120)->nullable()->after('jenis_dana');
                }
                if (!Schema::hasColumn('programs', 'momen')) {
                    $table->string('momen', 120)->nullable()->after('penerima');
                }
            });
        }

        // 2. Raw Blast: metadata per BROADCAST ID (jenis, tanggal, campaign_id) & izinkan broadcast_id/status kosong (Poin 6)
        if (Schema::hasTable('raw_blast')) {
            Schema::table('raw_blast', function (Blueprint $table) {
                if (!Schema::hasColumn('raw_blast', 'jenis_broadcast')) {
                    $table->string('jenis_broadcast', 30)->nullable()->after('broadcast_id');
                }
                if (!Schema::hasColumn('raw_blast', 'campaign_id')) {
                    $table->unsignedBigInteger('campaign_id')->nullable()->after('jenis_broadcast');
                }
            });
        }

        // 3. Kontrol Blast: catat jumlah baris status kosong / tanpa broadcast_id dari file asli (Poin 6 & 11)
        if (Schema::hasTable('kontrol_blast')) {
            Schema::table('kontrol_blast', function (Blueprint $table) {
                if (!Schema::hasColumn('kontrol_blast', 'jml_status_kosong')) {
                    $table->integer('jml_status_kosong')->default(0)->after('jml_nomor_unik');
                }
                if (!Schema::hasColumn('kontrol_blast', 'jml_tanpa_broadcast_id')) {
                    $table->integer('jml_tanpa_broadcast_id')->default(0)->after('jml_status_kosong');
                }
            });
        }

        // 4. Master Nomor: tracking rotasi tanggal payday & putaran (Bagian D)
        if (Schema::hasTable('master_nomor')) {
            Schema::table('master_nomor', function (Blueprint $table) {
                if (!Schema::hasColumn('master_nomor', 'payday_day')) {
                    $table->unsignedTinyInteger('payday_day')->nullable()->after('wa_aktif');
                }
                if (!Schema::hasColumn('master_nomor', 'payday_round')) {
                    $table->unsignedTinyInteger('payday_round')->default(0)->after('payday_day');
                }
                if (!Schema::hasColumn('master_nomor', 'payday_locked')) {
                    $table->boolean('payday_locked')->default(false)->after('payday_round');
                }
            });
        }

        // 5. Marketing Ads Data: alur progres digital campaign (Poin 18)
        if (Schema::hasTable('marketing_ads_data')) {
            Schema::table('marketing_ads_data', function (Blueprint $table) {
                if (!Schema::hasColumn('marketing_ads_data', 'campaign_stage')) {
                    $table->string('campaign_stage', 40)->default('tayang')->after('status');
                }
            });
        }

        // 6. To Do List: persetujuan (approval) oleh admin (Poin 19)
        if (Schema::hasTable('todo_list')) {
            Schema::table('todo_list', function (Blueprint $table) {
                if (!Schema::hasColumn('todo_list', 'approval_status')) {
                    $table->string('approval_status', 20)->default('pending')->after('status');
                }
                if (!Schema::hasColumn('todo_list', 'approved_by')) {
                    $table->unsignedBigInteger('approved_by')->nullable()->after('approval_status');
                }
                if (!Schema::hasColumn('todo_list', 'approved_at')) {
                    $table->timestamp('approved_at')->nullable()->after('approved_by');
                }
            });
        }

        // 7. Site Settings: link folder Google Drive arsip absensi (Poin 17)
        if (Schema::hasTable('site_settings')) {
            Schema::table('site_settings', function (Blueprint $table) {
                if (!Schema::hasColumn('site_settings', 'attendance_gdrive_url')) {
                    $table->string('attendance_gdrive_url', 500)->nullable();
                }
                if (!Schema::hasColumn('site_settings', 'attendance_late_time')) {
                    $table->string('attendance_late_time', 10)->default('08:00');
                }
            });
        }
    }

    public function down(): void
    {
        // Kolom tambahan dibiarkan aman untuk kompatibilitas mundur.
    }
};
