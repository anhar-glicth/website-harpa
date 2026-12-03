<?php

namespace App\Models\Harpa;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class MasterDonatur extends Model
{
    protected $table = 'master_donatur';
    protected $primaryKey = 'donatur_id';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'donatur_id',
        'no_hp',
        'nama_lengkap',
        'nama_panggilan',
        'panggilan',
        'jenis_kelamin',
        'email',
        'kota',
        'provinsi',
        'profil_donatur',
        'tgl_registrasi',
        'sumber_informasi',
        'channel_akuisisi',
        'pic_prospek',
        'kantor_layanan',
        'is_aktif',
        'catatan',
        'tgl_input',
    ];

    protected $casts = [
        'is_aktif'       => 'boolean',
        'tgl_registrasi' => 'date',
        'tgl_input'      => 'datetime',
    ];

    /**
     * Relasi ke nomor-nomor HP milik donatur ini.
     * Satu orang boleh punya beberapa nomor.
     */
    public function nomor(): HasMany
    {
        return $this->hasMany(MasterNomor::class, 'donatur_id', 'donatur_id');
    }

    /**
     * Relasi ke semua transaksi donasi milik orang ini.
     */
    public function transaksi(): HasMany
    {
        return $this->hasMany(TransaksiDonasi::class, 'donatur_id', 'donatur_id');
    }

    /**
     * Transaksi sukses saja.
     */
    public function transaksiSukses(): HasMany
    {
        return $this->hasMany(TransaksiDonasi::class, 'donatur_id', 'donatur_id')
            ->where('status_bayar', 'success');
    }

    /**
     * Relasi ke akun User portal web jika donatur sudah terhubung.
     */
    public function webUser(): HasOne
    {
        return $this->hasOne(\App\Models\User::class, 'donor_id', 'donatur_id');
    }

    /**
     * Scope untuk mengecualikan akun sistem / placeholder khusus (TANPA-NOMOR dan DNR-ERR) dari analisis donatur.
     */
    public function scopeRealDonors($query)
    {
        return $query->whereNotIn('donatur_id', ['TANPA-NOMOR', 'DNR-ERR']);
    }

    /**
     * Generate ID donatur berikutnya berformat DNR + 6 digit (contoh: DNR013115).
     * Berurutan dan tidak pernah dipakai ulang.
     */
    public static function generateNextId(): string
    {
        $lastDonatur = static::where('donatur_id', 'like', 'DNR%')
            ->where('donatur_id', 'not like', 'DNR-%')
            ->orderByRaw("CAST(SUBSTRING(donatur_id, 4) AS UNSIGNED) DESC")
            ->first();

        if ($lastDonatur) {
            $lastNumber = (int) substr($lastDonatur->donatur_id, 3);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }

        return 'DNR' . str_pad((string) $nextNumber, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Pastikan akun sistem / placeholder khusus (seperti TANPA-NOMOR dan DNR-ERR)
     * selalu tersedia di tabel master_donatur agar integritas Foreign Key tetap terjaga.
     */
    public static function ensureSystemDonorsExist(): void
    {
        static::firstOrCreate(
            ['donatur_id' => 'TANPA-NOMOR'],
            [
                'no_hp'          => null,
                'nama_lengkap'   => 'Donatur Tanpa Nomor / Tidak Valid',
                'is_aktif'       => false,
                'tgl_registrasi' => now()->toDateString(),
                'tgl_input'      => now(),
                'catatan'        => 'Placeholder sistem untuk transaksi donasi tanpa nomor HP valid',
            ]
        );

        static::firstOrCreate(
            ['donatur_id' => 'DNR-ERR'],
            [
                'no_hp'          => null,
                'nama_lengkap'   => 'Donatur Belum Teridentifikasi',
                'is_aktif'       => false,
                'tgl_registrasi' => now()->toDateString(),
                'tgl_input'      => now(),
                'catatan'        => 'Placeholder sistem untuk transaksi donasi yang nomornya belum terdaftar di Master Nomor',
            ]
        );
    }

    /**
     * Sumbu 1: Kategori Donatur (LOYAL >= 3x, AKTIF >= 1x)
     */
    public function getKategoriAttribute(): string
    {
        $count = $this->transaksiSukses()->count();
        if ($count >= 3) {
            return 'LOYAL';
        } elseif ($count >= 1) {
            return 'AKTIF';
        }
        return 'BARU';
    }

    /**
     * Sumbu 2: Badge Donatur (PLATINUM >= 10jt, GOLD >= 1jt, SILVER >= 1)
     */
    public function getBadgeAttribute(): string
    {
        $total = (float) $this->transaksiSukses()->sum('nominal');
        if ($total >= 10000000) {
            return 'PLATINUM';
        } elseif ($total >= 1000000) {
            return 'GOLD';
        } elseif ($total > 0) {
            return 'SILVER';
        }
        return 'NONE';
    }
}

