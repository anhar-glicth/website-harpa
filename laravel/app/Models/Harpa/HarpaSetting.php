<?php

namespace App\Models\Harpa;

use Illuminate\Database\Eloquent\Model;

class HarpaSetting extends Model
{
    protected $table = 'harpa_settings';

    protected $fillable = [
        'key',
        'value',
        'description',
    ];

    /**
     * Ambil nilai pengaturan dengan nilai default jika belum ada.
     */
    public static function get(string $key, $default = null)
    {
        $setting = static::where('key', $key)->first();
        return $setting ? $setting->value : $default;
    }

    /**
     * Simpan atau perbarui nilai pengaturan.
     */
    public static function set(string $key, $value, ?string $description = null): self
    {
        return static::updateOrCreate(
            ['key' => $key],
            ['value' => (string) $value, 'description' => $description]
        );
    }

    /**
     * Inisialisasi ambang batas bawaan sesuai spesifikasi Harpa Data Engine.
     */
    public static function seedDefaults(): void
    {
        $defaults = [
            'threshold_failed_beruntun'           => ['2', 'Ambang FAILED berturut-turut untuk masuk ARSIP Nomor Bermasalah'],
            'threshold_total_blast_read0'         => ['3', 'Ambang total blast tanpa pernah dibaca (read=0) untuk ARSIP Tidak Pernah Baca'],
            'threshold_blast_sejak_read'          => ['3', 'Ambang pesan setelah pembacaan terakhir untuk ARSIP Berhenti Baca'],
            'payday_start_day'                    => ['1', 'Tanggal awal pengiriman broadcast Payday'],
            'payday_end_day'                      => ['5', 'Tanggal akhir pengiriman broadcast Payday'],
            'masa_uji_jumat'                      => ['4', 'Jumlah Jumat masa uji donatur web baru setelah perkenalan (aturan 30 Nov)'],
            'payday_rotation_map'                 => ['5->1,2->3,3->4,4->5,baru->2', 'Pola rotasi tanggal Payday bulanan (format lama->baru dipisah koma)'],
            'payday_max_rounds'                   => ['5', 'Batas maksimal putaran Payday sebelum berhenti jika belum donasi'],
            'payday_campaign_ids'                 => ['', 'Daftar ID campaign blast Payday bulan ini (dipisah koma, mis: 12,15)'],
            'perkenalan_grace_days'               => ['28', 'Fallback masa tenggang hari (digantikan oleh masa_uji_jumat = 4 Jumat)'],
            'blast_start_date'                    => ['2026-06-12', 'Tanggal data blast paling awal yang sah dalam sistem'],
            'donatur_tak_baca_end_date'           => ['', 'Tanggal akhir periode lacak Donatur Tak Baca (kosong = hari ini)'],
            'threshold_champion_min_freq'        => ['3', 'Minimal frekuensi donasi segmen CHAMPION'],
            'threshold_champion_min_amount'      => ['1000000', 'Minimal total donasi nominal CHAMPION (Rp)'],
            'threshold_days_champion_vs_at_risk' => ['90', 'Batas hari terakhir donasi CHAMPION vs HIGH VALUE AT RISK'],
            'threshold_days_fresh'               => ['30', 'Batas hari donasi pertama/terakhir untuk FRESH'],
            'threshold_days_potential_vs_dormant'=> ['180', 'Batas hari terakhir donasi POTENTIAL vs DORMANT'],
            'window_rfm_months'                  => ['12', 'Jendela periode analisis RFM (bulan)'],
            'rfm_reference_month'                => ['', 'Bulan terakhir acuan hitung RFM format YYYY-MM (kosong = bulan berjalan)'],
            'threshold_aktif_min_freq'           => ['1', 'Minimal frekuensi donasi untuk kategori AKTIF'],
            'threshold_loyal_min_freq'           => ['3', 'Minimal frekuensi donasi untuk kategori LOYAL'],
            'donasi_terakhir_max_bulan'          => ['3', 'Jendela bulan donasi WA terakhir untuk AKTIF Donatur (0 = semua donasi WA success)'],
        ];

        foreach ($defaults as $key => [$val, $desc]) {
            if (!static::where('key', $key)->exists()) {
                static::create([
                    'key'         => $key,
                    'value'       => $val,
                    'description' => $desc,
                ]);
            }
        }
    }
}

