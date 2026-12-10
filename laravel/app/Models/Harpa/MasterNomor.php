<?php

namespace App\Models\Harpa;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MasterNomor extends Model
{
    protected $table = 'master_nomor';
    protected $primaryKey = 'no_hp';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'no_hp',
        'donatur_id',
        'status_nomor',
        'wa_aktif',
        'tgl_catat',
        'catatan',
    ];

    protected $casts = [
        'wa_aktif'  => 'boolean',
        'tgl_catat' => 'date',
    ];

    /**
     * Relasi ke master orang / pemilik nomor.
     */
    public function donatur(): BelongsTo
    {
        return $this->belongsTo(MasterDonatur::class, 'donatur_id', 'donatur_id');
    }

    /**
     * Relasi ke riwayat blast yang pernah dikirim ke nomor ini.
     */
    public function blastHistory(): HasMany
    {
        return $this->hasMany(RawBlast::class, 'receiver_number', 'no_hp');
    }

    /**
     * Scope nomor yang WA-nya masih aktif (bukan nomor mati hasil WBS).
     */
    public function scopeWaAktif($query)
    {
        return $query->where('wa_aktif', true);
    }

    /**
     * Fungsi normalisasi nomor HP sesuai aturan Harpa:
     * - Buang semua karakter selain angka
     * - Awalan 0 diganti 62
     * - Awalan 8 diberi 62
     * - Nomor valid bila diawali 628 dan panjangnya 11–14 digit.
     */
    public static function normalize(?string $rawNumber): array
    {
        $trimmed = trim((string) ($rawNumber ?? ''));

        // 0. Tangani format ilmiah Excel (contoh: 6.28123456789E+12 atau 6,28789E+12):
        //    - Pulihkan otomatis jika seluruh digit signifikan masih utuh (tidak terpotong Excel).
        //    - Tetap tolak jika digit belakang sudah terpotong/hilang (misal 6.28E+12 atau 6.28789E+12).
        $sciError = false;
        if (strpbrk($trimmed, 'eE') !== false) {
            if (preg_match('/^\+?\s*([0-9]+)(?:[.,]([0-9]+))?[eE]([+-]?[0-9]+)$/', $trimmed, $sci)) {
                $intPart           = $sci[1];
                $fracPart          = $sci[2] ?? '';
                $exp               = (int) $sci[3];
                $padZeros          = $exp - strlen($fracPart);
                $significantDigits = strlen(ltrim($intPart . $fracPart, '0'));

                if ($exp >= 0 && $exp <= 18 && $padZeros >= 0 && $padZeros <= 2 && $significantDigits >= 9) {
                    $trimmed = ltrim($intPart . $fracPart . str_repeat('0', $padZeros), '0');
                } else {
                    $sciError = true;
                }
            } elseif (preg_match('/[0-9]+[.,]?[0-9]*[eE][+-]?[0-9]+/i', $trimmed)) {
                $sciError = true;
            }
        }

        if ($sciError) {
            return [
                'is_valid' => false,
                'number'   => null,
                'error'    => 'Format nomor rusak akibat format ilmiah Excel (E+). Silakan ubah tipe kolom nomor ke Text pada Excel sebelum mengekspor.',
            ];
        }

        // 1. Bersihkan karakter selain angka
        $clean = preg_replace('/[^0-9]/', '', $trimmed);

        if (empty($clean)) {
            return [
                'is_valid' => false,
                'number'   => null,
                'error'    => 'Nomor kosong',
            ];
        }

        // 2. Koreksi awalan (termasuk 620... -> 62...)
        if (str_starts_with($clean, '620')) {
            $clean = preg_replace('/^620+/', '62', $clean);
        } elseif (str_starts_with($clean, '0')) {
            $clean = '62' . substr($clean, 1);
        } elseif (str_starts_with($clean, '8')) {
            $clean = '62' . $clean;
        }

        // 3. Validasi awalan 628 dan panjang 11-14 digit
        $len = strlen($clean);
        $isValid = (str_starts_with($clean, '628') && $len >= 11 && $len <= 14);

        return [
            'is_valid' => $isValid,
            'number'   => $clean,
            'error'    => $isValid ? null : ($len < 11 || $len > 14 ? 'Panjang digit di luar 11-14' : 'Bukan nomor 628'),
        ];
    }
}

