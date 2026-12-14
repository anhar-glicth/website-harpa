<?php

namespace App\Services\Harpa;

use App\Models\Campaign;
use App\Models\Donation;
use App\Models\DonorBadge;
use App\Models\PaymentVia;
use App\Models\User;
use App\Models\Harpa\HarpaSetting;
use App\Models\Harpa\KontrolBlast;
use App\Models\Harpa\KontrolTarik;
use App\Models\Harpa\MasterDonatur;
use App\Models\Harpa\MasterNomor;
use App\Models\Harpa\RawBlast;
use App\Models\Harpa\RawCekWa;
use App\Models\Harpa\RawFhIm;
use App\Models\Harpa\RawWa;
use App\Models\Harpa\RefCampaignAlias;
use App\Models\Harpa\RefPerkenalanTerkirim;
use App\Models\Harpa\TransaksiDonasi;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class HarpaDataEngineService
{
    /**
     * Pastikan migrasi normalisasi relasi (donor_id, payment_via_id, dll.) sudah terpasang
     * meski kode baru dideploy sebelum /admin/system-migrate dijalankan manual di server live.
     */
    public function ensureNormalizedSchema(): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;

        if (
            !Schema::hasColumn('users', 'donor_id') ||
            !Schema::hasColumn('transaksi_donasi', 'payment_via_id') ||
            !Schema::hasColumn('donations', 'donor_channel_id') ||
            !Schema::hasColumn('donations', 'pic_user_id') ||
            !Schema::hasColumn('marketing_ads_data', 'program_id')
        ) {
            try {
                Artisan::call('migrate', ['--force' => true]);
            } catch (\Throwable $e) {
                Log::warning('Auto-migrate schema check: ' . $e->getMessage());
            }
        }
    }

    public function isRealDonaturId(?string $donaturId): bool
    {
        return !empty($donaturId) && !in_array($donaturId, ['TANPA-NOMOR', 'DNR-ERR'], true);
    }

    /**
     * Resolusi ID master payment_via dari teks metode/channel pembayaran Harpa.
     */
    public function resolvePaymentViaId(?string $rawVia, ?iterable $paymentVias = null): ?int
    {
        $needle = strtolower(trim((string) $rawVia));
        if ($needle === '' || $needle === '-' || $needle === 'transfer bank') {
            return null;
        }

        $items = $paymentVias ?? PaymentVia::all(['id', 'name', 'provider']);
        foreach ($items as $pv) {
            if (strtolower(trim((string) $pv->name)) === $needle) {
                return (int) $pv->id;
            }
        }

        $cleanNeedle = trim((string) preg_replace('/^(transfer|bank|via|pembayaran)\s+/i', '', $needle));
        if ($cleanNeedle !== '') {
            foreach ($items as $pv) {
                $pvName = strtolower(trim((string) $pv->name));
                $cleanPv = trim((string) preg_replace('/^(bank)\s+/i', '', $pvName));
                if ($cleanPv === $cleanNeedle || str_contains($pvName, $cleanNeedle) || ($cleanPv !== '' && str_contains($cleanNeedle, $cleanPv))) {
                    return (int) $pv->id;
                }
            }
        }

        return null;
    }

    /**
     * Membaca isi file (CSV / XLSX) menjadi array baris [headers, dataRows].
     */
    public function readFile(string $filePath, ?string $extension = null): array
    {
        $ext = strtolower($extension ?: pathinfo($filePath, PATHINFO_EXTENSION));

        if (in_array($ext, ['xlsx', 'xls'])) {
            $xlsxClass = 'Shuchkin\\SimpleXLSX';
            if (!class_exists($xlsxClass)) {
                $supportFile = app_path('Support/SimpleXLSX.php');
                $vendorFile = base_path('vendor/shuchkin/simplexlsx/src/SimpleXLSX.php');
                if (file_exists($supportFile)) {
                    require_once $supportFile;
                } elseif (file_exists($vendorFile)) {
                    require_once $vendorFile;
                }
            }

            if (!class_exists($xlsxClass)) {
                throw new \Exception('Komponen pembaca Excel (SimpleXLSX) tidak ditemukan di server.');
            }

            $xlsx = $xlsxClass::parse($filePath);
            if (!$xlsx) {
                throw new \Exception('Gagal membaca file Excel: ' . ($xlsxClass::parseError() ?: 'Format file tidak valid atau rusak.'));
            }

            $rows = $xlsx->rows();
            if (!empty($rows)) {
                $headers = array_shift($rows);
                return [
                    'headers' => array_map('trim', (array) $headers),
                    'rows'    => $rows,
                ];
            }

            return [
                'headers' => [],
                'rows'    => [],
            ];
        }

        // Fallback pembacaan CSV/TSV/TXT dengan deteksi delimiter otomatis
        $handle = fopen($filePath, 'r');
        if (!$handle) {
            throw new \Exception("Gagal membuka file: {$filePath}");
        }

        // Hapus BOM jika ada
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        // Deteksi delimiter: koma, titik koma, atau tab
        $firstLine = fgets($handle);
        rewind($handle);
        if ($bom === "\xEF\xBB\xBF") {
            fread($handle, 3);
        }

        $delimiters = [',', ';', "\t", '|'];
        $bestDelim = ',';
        $maxCount = 0;
        foreach ($delimiters as $d) {
            $count = substr_count($firstLine, $d);
            if ($count > $maxCount) {
                $maxCount = $count;
                $bestDelim = $d;
            }
        }

        $headers = fgetcsv($handle, 0, $bestDelim);
        $rows = [];
        while (($row = fgetcsv($handle, 0, $bestDelim)) !== false) {
            if (!empty(array_filter($row, fn($v) => trim((string)$v) !== ''))) {
                $rows[] = $row;
            }
        }
        fclose($handle);

        return [
            'headers' => array_map('trim', (array) ($headers ?: [])),
            'rows'    => $rows,
        ];
    }

    /**
     * Parsing tanggal seragam dari format web ("Sep 05, 2026 - 06:08") atau ISO ("2026-09-05 06:08").
     */
    public function parseDateString(?string $dateStr): ?Carbon
    {
        if (empty(trim((string)$dateStr))) {
            return null;
        }

        $str = trim((string)$dateStr);
        // Hapus pemisah strip jam dengan spasi di kedua sisi, contoh "Sep 05, 2026 - 06:08" -> "Sep 05, 2026 06:08"
        // (Jangan merusak tanda hubung tanggal ISO seperti "2026-09-05")
        $strClean = preg_replace('/\s+-\s+/', ' ', $str);

        $formats = [
            'M d, Y H:i',
            'M d, Y H:i:s',
            'Y-m-d H:i:s',
            'Y-m-d H:i',
            'Y-m-d',
            'd/m/Y H:i:s',
            'd/m/Y H:i',
            'd/m/Y',
            'd-m-Y H:i',
            'd-m-Y',
        ];

        foreach ($formats as $fmt) {
            try {
                $dt = Carbon::createFromFormat($fmt, $strClean);
                if ($dt !== false) {
                    return $dt;
                }
            } catch (\Throwable $e) {
                // Lanjut coba format berikutnya
            }
        }

        try {
            return Carbon::parse($strClean);
        } catch (\Throwable $e) {
            return null;
        }
    }


    /**
     * Normalisasi judul campaign untuk pencocokan alias (abaikan beda huruf besar-kecil & spasi berlebih).
     */
    public function normalizeCampaignTitle(?string $title): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/', ' ', (string) ($title ?? ''))));
    }

    /**
     * Helper normalisasi nomor HP yang mengembalikan string nomor bersih atau null jika tidak valid.
     */
    public function normalizePhoneNumber(?string $rawNumber): ?string
    {
        $norm = MasterNomor::normalize($rawNumber);
        return ($norm['is_valid'] && !empty($norm['number'])) ? $norm['number'] : null;
    }

    /**
     * Parsing nominal donasi secara akurat (menangani format "Rp50.000", "50.000", "50.000,00", "50,000.00", dll).
     * Mencegah bug "Rp50.000" terbaca menjadi 50.
     */
    public function parseAmountString($raw): float
    {
        if (is_int($raw) || is_float($raw)) {
            return max(0.0, (float) $raw);
        }

        $str = trim((string) ($raw ?? ''));
        if ($str === '') {
            return 0.0;
        }

        // Buang simbol mata uang, spasi, strip penutup (misal "Rp 50.000,-"), sisakan digit, titik, koma
        $clean = preg_replace('/[^0-9.,]/', '', $str);
        $clean = trim((string) $clean, '.,');
        if ($clean === '') {
            return 0.0;
        }

        $hasDot = str_contains($clean, '.');
        $hasComma = str_contains($clean, ',');

        if ($hasDot && $hasComma) {
            // Pemisah terakhir adalah desimal, yang satunya pemisah ribuan
            $lastDot = strrpos($clean, '.');
            $lastComma = strrpos($clean, ',');
            if ($lastComma > $lastDot) {
                // Format Indonesia: 1.250.000,50
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
            } else {
                // Format Inggris: 1,250,000.50
                $clean = str_replace(',', '', $clean);
            }
        } elseif ($hasDot) {
            // Jika pola ribuan (50.000 atau 1.250.000), buang semua titik
            if (preg_match('/^\d{1,3}(\.\d{3})+$/', $clean)) {
                $clean = str_replace('.', '', $clean);
            } elseif (substr_count($clean, '.') > 1) {
                $clean = str_replace('.', '', $clean);
            }
        } elseif ($hasComma) {
            // Jika pola ribuan (50,000 atau 1,250,000), buang koma; jika 1 koma desimal (50000,50), ubah ke titik
            if (preg_match('/^\d{1,3}(,\d{3})+$/', $clean)) {
                $clean = str_replace(',', '', $clean);
            } elseif (substr_count($clean, ',') > 1) {
                $clean = str_replace(',', '', $clean);
            } else {
                $clean = str_replace(',', '.', $clean);
            }
        }

        return is_numeric($clean) ? max(0.0, (float) $clean) : 0.0;
    }

    /**
     * Validasi kecocokan header file terhadap 9 kolom template donasi Harpa.
     * Kolom wajib yang tidak ditemukan memicu early stop (COLUMN_MISMATCH);
     * kolom opsional yang absen atau kolom tambahan asing dicatat sebagai warning non-blocking.
     */
    protected function validateDonationHeaders(array $headers): array
    {
        $headerMap = [];
        $rawHeaders = [];
        foreach ($headers as $idx => $name) {
            $cleanName = trim((string) $name);
            if ($cleanName !== '') {
                $rawHeaders[] = $cleanName;
            }
            $key = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', str_replace(' ', '_', $cleanName)));
            if ($key !== '' && !isset($headerMap[$key])) {
                $headerMap[$key] = $idx;
            }
        }

        if (empty($rawHeaders)) {
            return [
                'is_valid'         => false,
                'message'          => 'Header kolom tidak ditemukan atau file kosong. Gunakan template 9 kolom standar: invoice_id, tanggal, campaign, nama, no_hp, nominal, kode_unik, status, via_bayar.',
                'missing_required' => ['invoice_id', 'tanggal', 'campaign', 'nama', 'no_hp', 'nominal', 'status'],
                'detected_headers' => [],
            ];
        }

        $spec = [
            'invoice_id' => ['required' => true,  'template_col' => true,  'aliases' => ['invoice_id', 'invoice', 'id_transaksi', 'transaksi_id']],
            'tanggal'    => ['required' => true,  'template_col' => true,  'aliases' => ['date__time', 'date_time', 'datetime', 'date', 'tanggal', 'waktu', 'created_at']],
            'campaign'   => ['required' => true,  'template_col' => true,  'aliases' => ['campaign', 'judul_campaign', 'program', 'judul_program']],
            'nama'       => ['required' => true,  'template_col' => true,  'aliases' => ['name', 'nama', 'nama_lengkap', 'donatur']],
            'no_hp'      => ['required' => true,  'template_col' => true,  'aliases' => ['phone', 'no_hp', 'telepon', 'whatsapp']],
            'nominal'    => ['required' => true,  'template_col' => true,  'aliases' => ['amount', 'nominal', 'donasi']],
            'kode_unik'  => ['required' => false, 'template_col' => true,  'aliases' => ['unique_code', 'kode_unik']],
            'status'     => ['required' => true,  'template_col' => true,  'aliases' => ['status', 'payment_status']],
            'via_bayar'  => ['required' => false, 'template_col' => true,  'aliases' => ['via_bayar', 'payment_method', 'bank']],
            'tools'      => ['required' => false, 'template_col' => false, 'aliases' => ['tools', 'tool', 'channel_konversi', 'konversi']],
            'email'      => ['required' => false, 'template_col' => false, 'aliases' => ['email', 'donor_email', 'surel']],
        ];

        $cols = [];
        $missingRequired = [];
        $missingOptional = [];
        $recognizedKeys = [];

        foreach ($spec as $field => $def) {
            $matchedIdx = -1;
            foreach ($def['aliases'] as $alias) {
                $recognizedKeys[$alias] = true;
                if ($matchedIdx === -1 && isset($headerMap[$alias])) {
                    $matchedIdx = $headerMap[$alias];
                }
            }
            $cols[$field] = $matchedIdx;

            if ($matchedIdx === -1) {
                if ($def['required']) {
                    $missingRequired[] = $field;
                } elseif ($def['template_col']) {
                    $missingOptional[] = $field;
                }
            }
        }

        if (!empty($missingRequired)) {
            $preview = implode(', ', array_slice($rawHeaders, 0, 12)) . (count($rawHeaders) > 12 ? ', ...' : '');
            return [
                'is_valid'         => false,
                'message'          => 'Struktur kolom tidak sesuai template donasi. Kolom wajib tidak ditemukan: ' . implode(', ', $missingRequired) . ". Kolom yang terbaca di file: [{$preview}]. Silakan sesuaikan header dengan Template CSV.",
                'missing_required' => $missingRequired,
                'detected_headers' => $rawHeaders,
            ];
        }

        $unknownHeaders = [];
        foreach ($rawHeaders as $rawName) {
            $key = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', str_replace(' ', '_', $rawName)));
            if ($key !== '' && !isset($recognizedKeys[$key])) {
                $unknownHeaders[] = $rawName;
            }
        }

        $warnings = [];
        if (!empty($missingOptional)) {
            $warnings[] = 'Kolom opsional template tidak ada (' . implode(', ', $missingOptional) . ', diisi nilai default).';
        }
        if (!empty($unknownHeaders)) {
            $extraPreview = implode(', ', array_slice($unknownHeaders, 0, 8)) . (count($unknownHeaders) > 8 ? ', ...' : '');
            $warnings[] = "Kolom di luar template diabaikan ({$extraPreview}).";
        }

        return [
            'is_valid' => true,
            'cols'     => $cols,
            'warnings' => $warnings,
        ];
    }

    /**
     * Parsing & validasi awal baris donasi sebelum commit langsung atau dipecah ke chunk AJAX.
     */
    protected function parseAndValidateDonationRows(
        string $filePath,
        string $source,
        string $periode,
        bool $commitDirectly,
        ?string $extension = null
    ): array {
        $source = strtoupper(trim($source));
        $fileData = $this->readFile($filePath, $extension);
        $headers = $fileData['headers'];
        $rows = $fileData['rows'];
        unset($fileData);

        $headerCheck = $this->validateDonationHeaders($headers);
        if (!$headerCheck['is_valid']) {
            return [
                'early_stop' => [
                    'status'           => 'COLUMN_MISMATCH',
                    'message'          => $headerCheck['message'],
                    'missing_required' => $headerCheck['missing_required'] ?? [],
                    'detected_headers' => $headerCheck['detected_headers'] ?? [],
                ],
            ];
        }

        MasterDonatur::ensureSystemDonorsExist();

        if (!$commitDirectly && $source !== 'WA') {
            $existingKontrol = KontrolTarik::where('sumber', $source)
                ->where('periode', $periode)
                ->first();

            if ($existingKontrol) {
                return [
                    'early_stop' => [
                        'status'  => 'STOP',
                        'message' => "Periode {$periode} untuk sumber {$source} sudah pernah ditarik pada {$existingKontrol->tgl_tarik}. Impor dibatalkan untuk mencegah tumpang tindih.",
                        'kontrol' => $existingKontrol,
                    ],
                ];
            }
        }

        // Preload referensi ke memori agar tidak terjadi N+1 query per baris (mencegah 504 timeout)
        $existingTxRefs = TransaksiDonasi::where('sumber_data', $source)
            ->whereNotNull('ref_asal')
            ->pluck('ref_asal')
            ->flip()
            ->all();

        $existingRawRefs = $source === 'WA'
            ? RawWa::pluck('transaksi_id')->flip()->all()
            : RawFhIm::where('sumber', $source)->pluck('invoice_id')->flip()->all();

        $aliasMap = [];
        foreach (RefCampaignAlias::select('teks_asli', 'campaign_id')->get() as $aliasRow) {
            $normAlias = $this->normalizeCampaignTitle($aliasRow->teks_asli);
            if ($normAlias !== '' && !isset($aliasMap[$normAlias])) {
                $aliasMap[$normAlias] = $aliasRow->campaign_id;
            }
        }
        $allCampaigns = Campaign::select('id', 'title', 'status')->get();
        $validCampaignIds = array_flip($allCampaigns->pluck('id')->all());
        $existingNomorMap = MasterNomor::pluck('donatur_id', 'no_hp')->all();
        $validDonaturIds = array_flip(MasterDonatur::pluck('donatur_id')->all());

        $batchTarik = strtolower($source) . '-' . $periode . '-' . date('YmdHis');
        $parsedRows = [];
        $unregisteredNumbers = [];
        $unregisteredFirstDates = [];
        $unmappedCampaigns = [];
        $duplicateInvoices = [];
        $dateErrors = [];
        $periodMismatches = [];
        $invalidPhoneSamples = [];
        $unusualNominals = [];
        $invalidStatuses = [];
        $tanpaNomorCount = 0;
        $tanpaNomorNominal = 0.0;
        $successCount = 0;
        $successNominal = 0.0;
        $waitingCount = 0;
        $waitingNominal = 0.0;
        $firstId = null;
        $lastId = null;

        $cols = $headerCheck['cols'];
        $invCol = $cols['invoice_id'];
        $phoneCol = $cols['no_hp'];
        $dateCol = $cols['tanggal'];
        $campCol = $cols['campaign'];
        $nameCol = $cols['nama'];
        $amountCol = $cols['nominal'];
        $uniqueCol = $cols['kode_unik'];
        $statusCol = $cols['status'];
        $viaCol = $cols['via_bayar'];
        $toolsCol = $cols['tools'] ?? -1;
        $emailCol = $cols['email'];

        foreach ($rows as $rowIndex => $r) {
            $invId = trim((string)($r[$invCol] ?? ''));
            if ($invId === '') {
                continue;
            }

            if (!$firstId) $firstId = $invId;
            $lastId = $invId;

            // Cek duplikasi ID transaksi (untuk semua sumber: FH, IM, WA + duplikasi internal file)
            if (isset($existingTxRefs[$invId]) || isset($existingRawRefs[$invId])) {
                $duplicateInvoices[] = $invId;
                continue;
            }
            $existingTxRefs[$invId] = true;

            $rawPhone = (string)($r[$phoneCol] ?? '');
            $normPhone = MasterNomor::normalize($rawPhone);
            $cleanPhone = $normPhone['number'];
            $isPhoneValid = $normPhone['is_valid'];

            if (!$isPhoneValid) {
                $tanpaNomorCount++;
                if (count($invalidPhoneSamples) < 25) {
                    $invalidPhoneSamples[] = [
                        'row'   => $rowIndex + 2,
                        'invId' => $invId,
                        'raw'   => $rawPhone ?: '(kosong)',
                    ];
                }
            }

            $rawDate = $r[$dateCol] ?? '';
            $parsedDate = $this->parseDateString($rawDate);
            if (!$parsedDate) {
                $dateErrors[] = [
                    'row'   => $rowIndex + 2,
                    'raw'   => $rawDate,
                    'invId' => $invId,
                ];
            } elseif ($parsedDate->format('Y-m') !== $periode) {
                $periodMismatches[] = [
                    'row'   => $rowIndex + 2,
                    'date'  => $parsedDate->toDateString(),
                    'invId' => $invId,
                ];
            }

            $rawCampaign = trim((string)($r[$campCol] ?? ''));
            $normCampaign = $this->normalizeCampaignTitle($rawCampaign);
            $resolvedCampaignId = $normCampaign !== '' ? ($aliasMap[$normCampaign] ?? null) : null;

            if (!$resolvedCampaignId && $rawCampaign !== '') {
                foreach ($allCampaigns as $camp) {
                    $normCampTitle = $this->normalizeCampaignTitle($camp->title);
                    if ($normCampTitle !== '' && ($normCampTitle === $normCampaign || str_contains($normCampTitle, $normCampaign))) {
                        $resolvedCampaignId = $camp->id;
                        break;
                    }
                }
                if (!$resolvedCampaignId && !in_array($rawCampaign, $unmappedCampaigns, true)) {
                    $unmappedCampaigns[] = $rawCampaign;
                }
            }

            $donaturId = null;
            $rawName = trim((string)($r[$nameCol] ?? 'Donatur')) ?: 'Donatur';
            if ($isPhoneValid) {
                if (isset($existingNomorMap[$cleanPhone])) {
                    $donaturId = $existingNomorMap[$cleanPhone];
                } else {
                    if (!isset($unregisteredNumbers[$cleanPhone])) {
                        $unregisteredNumbers[$cleanPhone] = $rawName;
                    }
                    if ($parsedDate) {
                        $txDateStr = $parsedDate->toDateString();
                        if (!isset($unregisteredFirstDates[$cleanPhone]) || $txDateStr < $unregisteredFirstDates[$cleanPhone]) {
                            $unregisteredFirstDates[$cleanPhone] = $txDateStr;
                        }
                    }
                }
            } else {
                $donaturId = 'TANPA-NOMOR';
            }

            $rawAmount = $r[$amountCol] ?? 0;
            $rawUnique = $uniqueCol >= 0 ? ($r[$uniqueCol] ?? 0) : 0;
            $amount = $this->parseAmountString($rawAmount);
            $uniqueCode = (int) preg_replace('/[^0-9]/', '', (string)$rawUnique);
            $total = $amount + $uniqueCode;

            if ($amount < 1000 || $amount > 500000000) {
                if (count($unusualNominals) < 25) {
                    $unusualNominals[] = [
                        'row'    => $rowIndex + 2,
                        'invId'  => $invId,
                        'raw'    => (string) $rawAmount,
                        'parsed' => $amount,
                    ];
                }
            }

            $rawStatusOriginal = trim((string)($r[$statusCol] ?? ''));
            $rawStatus = strtolower($rawStatusOriginal);
            $knownStatusTokens = ['success', 'paid', 'settlement', 'lunas', 'sukses', 'berhasil', 'complete', 'completed', 'wait', 'waiting', 'pend', 'pending', 'unpaid', 'expired', 'fail', 'failed', 'cancel', 'canceled'];
            $isKnownStatus = ($rawStatus === '');
            if (!$isKnownStatus) {
                foreach ($knownStatusTokens as $tok) {
                    if (str_contains($rawStatus, $tok)) {
                        $isKnownStatus = true;
                        break;
                    }
                }
            }
            if (!$isKnownStatus && count($invalidStatuses) < 25) {
                $invalidStatuses[] = [
                    'row'   => $rowIndex + 2,
                    'invId' => $invId,
                    'raw'   => $rawStatusOriginal,
                ];
            }

            $statusBayar = (str_contains($rawStatus, 'wait') || str_contains($rawStatus, 'pend') || str_contains($rawStatus, 'unpaid')) ? 'waiting' : 'success';

            if ($statusBayar === 'waiting') {
                $waitingCount++;
                $waitingNominal += $amount;
            } else {
                $successCount++;
                $successNominal += $amount;
            }
            if (!$isPhoneValid) {
                $tanpaNomorNominal += $amount;
            }

            $rawTools = $toolsCol >= 0 ? strtolower(trim((string)($r[$toolsCol] ?? ''))) : '';
            if ($source === 'WA') {
                $channelKonversi = str_contains($rawTools, 'organik') ? 'organik' : 'everpro';
            } else {
                $channelKonversi = str_contains($rawTools, 'everpro') ? 'everpro' : 'organik';
            }

            $rawEmail = $emailCol >= 0 ? ($r[$emailCol] ?? null) : null;

            $parsedRows[] = [
                'ref_asal'            => $invId,
                'no_hp_clean'         => $cleanPhone,
                'is_phone_valid'      => $isPhoneValid,
                'donatur_id'          => $donaturId,
                'nama'                => $rawName,
                'email'               => $rawEmail ? trim((string)$rawEmail) : null,
                'campaign_title_raw'  => $rawCampaign,
                'campaign_id'         => $resolvedCampaignId,
                'tanggal'             => $parsedDate ? $parsedDate->toDateString() : null,
                'jam'                 => $parsedDate ? $parsedDate->toTimeString() : null,
                'nominal'             => $amount,
                'kode_unik'           => $uniqueCode,
                'total'               => $total,
                'status_bayar'        => $statusBayar,
                'channel_donasi'      => $source === 'WA' ? 'wa' : ($source === 'IM' ? 'web_im' : 'web_fh'),
                'channel_konversi'    => $channelKonversi,
                'via_bayar'           => $viaCol >= 0 ? ($r[$viaCol] ?? null) : null,
                'raw_json'            => $commitDirectly ? json_encode($r) : null,
            ];
        }
        unset($rows, $existingTxRefs, $existingRawRefs);

        $warnings = $headerCheck['warnings'] ?? [];
        if (!empty($periodMismatches)) {
            $warnings[] = count($periodMismatches) . " baris memiliki tanggal transaksi di luar periode {$periode}.";
        }

        return [
            'source'                   => $source,
            'periode'                  => $periode,
            'batch_tarik'              => $batchTarik,
            'first_id'                 => $firstId,
            'last_id'                  => $lastId,
            'parsed_rows'              => $parsedRows,
            'unregistered_numbers'     => $unregisteredNumbers,
            'unregistered_first_dates' => $unregisteredFirstDates,
            'unmapped_campaigns'       => $unmappedCampaigns,
            'duplicate_invoices'       => $duplicateInvoices,
            'date_errors'              => $dateErrors,
            'period_mismatches'        => $periodMismatches,
            'invalid_phone_samples'    => $invalidPhoneSamples,
            'unusual_nominals'         => $unusualNominals,
            'invalid_statuses'         => $invalidStatuses,
            'tanpa_nomor_count'        => $tanpaNomorCount,
            'tanpa_nomor_nominal'      => $tanpaNomorNominal,
            'success_count'            => $successCount,
            'success_nominal'          => $successNominal,
            'waiting_count'            => $waitingCount,
            'waiting_nominal'          => $waitingNominal,
            'column_warnings'          => $warnings,
            'all_campaigns'        => $allCampaigns,
            'valid_campaign_ids'   => $validCampaignIds,
            'existing_nomor_map'   => $existingNomorMap,
            'valid_donatur_ids'    => $validDonaturIds,
        ];
    }

    /**
     * Daftarkan donatur & nomor HP baru secara batch 500 baris per query.
     */
    protected function registerNewDonorsBatch(
        array $unregisteredNumbers,
        array &$existingNomorMap,
        array &$validDonaturIds,
        string $todayStr,
        string $nowStr,
        array $firstDatesByPhone = []
    ): void {
        if (empty($unregisteredNumbers)) {
            return;
        }

        // Cek nomor yang sebelumnya sudah pernah ditandai mati di hasil WBS Pro (raw_cek_wa)
        $deadPhonesMap = [];
        foreach (array_chunk(array_keys($unregisteredNumbers), 500) as $phoneChunk) {
            foreach (RawCekWa::where('is_wa_aktif', false)->whereIn('no_hp', $phoneChunk)->pluck('no_hp') as $deadPhone) {
                $deadPhonesMap[$deadPhone] = true;
            }
        }

        $lastDonatur = MasterDonatur::where('donatur_id', 'like', 'DNR%')
            ->where('donatur_id', 'not like', 'DNR-%')
            ->orderByRaw("CAST(SUBSTRING(donatur_id, 4) AS UNSIGNED) DESC")
            ->first();
        $nextDnrNum = $lastDonatur ? ((int) substr($lastDonatur->donatur_id, 3) + 1) : 1;

        $donaturInserts = [];
        $nomorInserts = [];

        foreach ($unregisteredNumbers as $phone => $name) {
            $nextDnr = 'DNR' . str_pad((string) $nextDnrNum++, 6, '0', STR_PAD_LEFT);
            $tglRegistrasi = $firstDatesByPhone[$phone] ?? $todayStr;
            $isDeadWbs = isset($deadPhonesMap[$phone]);

            $donaturInserts[] = [
                'donatur_id'     => $nextDnr,
                'no_hp'          => $phone,
                'nama_lengkap'   => $name,
                'is_aktif'       => true,
                'tgl_registrasi' => $tglRegistrasi,
                'tgl_input'      => $nowStr,
                'created_at'     => $nowStr,
                'updated_at'     => $nowStr,
            ];

            $nomorInserts[] = [
                'no_hp'        => $phone,
                'donatur_id'   => $nextDnr,
                'status_nomor' => $isDeadWbs ? 'salah' : 'aktif',
                'wa_aktif'     => !$isDeadWbs,
                'tgl_catat'    => $tglRegistrasi,
                'created_at'   => $nowStr,
                'updated_at'   => $nowStr,
            ];

            $existingNomorMap[$phone] = $nextDnr;
            $validDonaturIds[$nextDnr] = true;

            if (count($donaturInserts) >= 500) {
                MasterDonatur::insert($donaturInserts);
                MasterNomor::insert($nomorInserts);
                $donaturInserts = [];
                $nomorInserts = [];
            }
        }

        if (!empty($donaturInserts)) {
            MasterDonatur::insert($donaturInserts);
            MasterNomor::insert($nomorInserts);
        }
    }

    /**
     * Simpan satu slice baris donasi (Raw, TransaksiDonasi, serta sync Users & Donations).
     */
    protected function commitDonationSlice(
        array &$sliceRows,
        string $source,
        string $batchTarik,
        array $validCampaignIds,
        array $existingNomorMap,
        array $validDonaturIds,
        $allCampaigns,
        int &$nextTxNum,
        string $nowStr,
        string $todayStr,
        string $timeStr
    ): void {
        $this->ensureNormalizedSchema();
        $hasTxPayViaCol = Schema::hasColumn('transaksi_donasi', 'payment_via_id');
        $txPrefix = $source . '-';
        $rawInserts = [];
        $transaksiInserts = [];
        $webSyncRows = [];
        $paymentVias = PaymentVia::all(['id', 'name', 'provider']);

        foreach ($sliceRows as $idx => $p) {
            if ($source === 'WA') {
                $rawInserts[] = [
                    'transaksi_id' => $p['ref_asal'],
                    'data_json'    => $p['raw_json'],
                    'batch_tarik'  => $batchTarik,
                    'tgl_tempel'   => $nowStr,
                    'created_at'   => $nowStr,
                    'updated_at'   => $nowStr,
                ];
            } else {
                $rawInserts[] = [
                    'sumber'      => $source,
                    'invoice_id'  => $p['ref_asal'],
                    'data_json'   => $p['raw_json'],
                    'batch_tarik' => $batchTarik,
                    'tgl_tempel'  => $nowStr,
                    'created_at'  => $nowStr,
                    'updated_at'  => $nowStr,
                ];
            }

            $finalDonaturId = $p['donatur_id'];
            if (!$finalDonaturId || $finalDonaturId === 'PENDING') {
                $finalDonaturId = ($p['no_hp_clean'] && isset($existingNomorMap[$p['no_hp_clean']]))
                    ? $existingNomorMap[$p['no_hp_clean']]
                    : ($p['is_phone_valid'] ? 'DNR-ERR' : 'TANPA-NOMOR');
            }

            if (!isset($validDonaturIds[$finalDonaturId])) {
                $finalDonaturId = $p['is_phone_valid'] ? 'DNR-ERR' : 'TANPA-NOMOR';
            }

            $campaignId = ($p['campaign_id'] && isset($validCampaignIds[$p['campaign_id']])) ? $p['campaign_id'] : null;
            $donasiId = !empty($p['donasi_id'])
                ? $p['donasi_id']
                : ($txPrefix . str_pad((string) $nextTxNum++, 6, '0', STR_PAD_LEFT));
            $txDate = $p['tanggal'] ?: $todayStr;
            $txTime = $p['jam'] ?: $timeStr;
            $paymentViaId = $this->resolvePaymentViaId($p['via_bayar'] ?? null, $paymentVias);

            $txRow = [
                'donasi_id'          => $donasiId,
                'donatur_id'         => $finalDonaturId,
                'no_hp_input'        => $p['no_hp_clean'],
                'campaign_id'        => $campaignId,
                'campaign_title_raw' => $p['campaign_title_raw'],
                'tanggal'            => $txDate,
                'jam'                => $txTime,
                'nominal'            => $p['nominal'],
                'kode_unik'          => $p['kode_unik'],
                'total'              => $p['total'],
                'via_bayar'          => $p['via_bayar'],
                'status_bayar'       => $p['status_bayar'],
                'channel_donasi'     => $p['channel_donasi'],
                'channel_konversi'   => $p['channel_konversi'],
                'sumber_data'        => $source,
                'ref_asal'           => $p['ref_asal'],
                'batch_tarik'        => $batchTarik,
                'tgl_input'          => $nowStr,
                'created_at'         => $nowStr,
                'updated_at'         => $nowStr,
            ];
            if ($hasTxPayViaCol) {
                $txRow['payment_via_id'] = $paymentViaId;
            }
            $transaksiInserts[] = $txRow;

            $webSyncRows[] = [
                'name'           => $p['nama'],
                'phone'          => (string)($p['no_hp_clean'] ?? ''),
                'email'          => $p['email'],
                'campaign_id'    => $campaignId,
                'amount'         => (float)$p['nominal'],
                'tanggal'        => $txDate,
                'jam'            => $txTime,
                'via_bayar'      => $p['via_bayar'] ?: 'Transfer Bank',
                'payment_via_id' => $paymentViaId,
                'status_bayar'   => $p['status_bayar'] ?: 'success',
                'source'         => $source,
                'donasi_id'      => $donasiId,
                'donatur_id'     => $finalDonaturId,
            ];

            unset($sliceRows[$idx]);

            if (count($transaksiInserts) >= 500) {
                if ($source === 'WA') {
                    RawWa::insert($rawInserts);
                } else {
                    RawFhIm::insert($rawInserts);
                }
                TransaksiDonasi::insert($transaksiInserts);
                $rawInserts = [];
                $transaksiInserts = [];
            }
        }

        if (!empty($transaksiInserts)) {
            if ($source === 'WA') {
                RawWa::insert($rawInserts);
            } else {
                RawFhIm::insert($rawInserts);
            }
            TransaksiDonasi::insert($transaksiInserts);
        }
        unset($rawInserts, $transaksiInserts, $webSyncRows);
        // Impor donasi tidak lagi membuat akun login donatur atau otomatis menempelkan campaign di tabel donations.
        // Sinkronisasi ke List Donatur dilakukan secara sadar oleh Super Admin via tombol POST Sinkronkan Data Harpa.
    }

    /**
     * Format hasil STOP/SIAP ringkas untuk disimpan di session Papan Kerja.
     */
    protected function buildStopResponse(array $parsed, bool $isReady): array
    {
        return [
            'status'               => $isReady ? 'SIAP' : 'STOP',
            'sumber'               => $parsed['source'],
            'periode'              => $parsed['periode'],
            'total_rows'           => count($parsed['parsed_rows']),
            'first_id'             => $parsed['first_id'],
            'last_id'              => $parsed['last_id'],
            'duplicate_invoices'   => array_slice($parsed['duplicate_invoices'], 0, 100),
            'duplicate_count'      => count($parsed['duplicate_invoices']),
            'date_errors'          => array_slice($parsed['date_errors'], 0, 100),
            'date_errors_count'    => count($parsed['date_errors']),
            'unmapped_campaigns'   => $parsed['unmapped_campaigns'],
            'unregistered_numbers'  => $parsed['unregistered_numbers'],
            'tanpa_nomor_count'     => $parsed['tanpa_nomor_count'],
            'tanpa_nomor_nominal'   => $parsed['tanpa_nomor_nominal'] ?? 0,
            'success_count'         => $parsed['success_count'] ?? 0,
            'success_nominal'       => $parsed['success_nominal'] ?? 0,
            'waiting_count'         => $parsed['waiting_count'] ?? 0,
            'waiting_nominal'       => $parsed['waiting_nominal'] ?? 0,
            'period_mismatch_count' => count($parsed['period_mismatches'] ?? []),
            'column_warnings'       => $parsed['column_warnings'] ?? [],
        ];
    }

    public function processDonationImport(
        string $filePath,
        string $source, // 'FH', 'IM', 'WA'
        string $periode, // YYYY-MM
        string $userName,
        bool $commitDirectly = false,
        ?string $extension = null
    ): array {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');
        DB::disableQueryLog();

        $parsed = $this->parseAndValidateDonationRows($filePath, $source, $periode, $commitDirectly, $extension);
        if (isset($parsed['early_stop'])) {
            return $parsed['early_stop'];
        }

        $source = $parsed['source'];
        $totalParsed = count($parsed['parsed_rows']);
        $hasDateErrors = !empty($parsed['date_errors']);
        $isReady = (!$hasDateErrors && empty($parsed['unmapped_campaigns']) && empty($parsed['unregistered_numbers']));

        if ($commitDirectly && !$hasDateErrors) {
            DB::beginTransaction();
            try {
                $now = now();
                $nowStr = $now->toDateTimeString();
                $todayStr = $now->toDateString();
                $timeStr = $now->toTimeString();

                MasterDonatur::ensureSystemDonorsExist();
                $validDonaturIds = $parsed['valid_donatur_ids'];
                $validDonaturIds['TANPA-NOMOR'] = true;
                $validDonaturIds['DNR-ERR'] = true;
                $existingNomorMap = $parsed['existing_nomor_map'];

                $this->registerNewDonorsBatch($parsed['unregistered_numbers'], $existingNomorMap, $validDonaturIds, $todayStr, $nowStr, $parsed['unregistered_first_dates'] ?? []);

                $txPrefix = $source . '-';
                $lastTx = TransaksiDonasi::where('donasi_id', 'like', $txPrefix . '%')
                    ->orderByRaw("CAST(SUBSTRING(donasi_id, " . (strlen($txPrefix) + 1) . ") AS UNSIGNED) DESC")
                    ->first();
                $nextTxNum = $lastTx ? ((int) substr($lastTx->donasi_id, strlen($txPrefix)) + 1) : 1;

                $this->commitDonationSlice(
                    $parsed['parsed_rows'],
                    $source,
                    $parsed['batch_tarik'],
                    $parsed['valid_campaign_ids'],
                    $existingNomorMap,
                    $validDonaturIds,
                    $parsed['all_campaigns'],
                    $nextTxNum,
                    $nowStr,
                    $todayStr,
                    $timeStr
                );

                KontrolTarik::updateOrCreate(
                    ['sumber' => $source, 'periode' => $periode],
                    [
                        'tgl_tarik'    => $nowStr,
                        'jml_baris'    => $source === 'WA'
                            ? TransaksiDonasi::where('sumber_data', 'WA')->where('tanggal', 'like', "{$periode}%")->count()
                            : $totalParsed,
                        'id_pertama'   => $parsed['first_id'],
                        'id_terakhir'  => $parsed['last_id'],
                        'ditarik_oleh' => $userName,
                        'catatan'      => "Impor {$source} batch {$parsed['batch_tarik']} sukses.",
                    ]
                );

                DB::commit();

                return [
                    'status'            => 'SUCCESS',
                    'message'           => "Berhasil mengimpor {$totalParsed} transaksi {$source} periode {$periode}.",
                    'warning'           => !empty($parsed['column_warnings']) ? ('Peringatan struktur kolom: ' . implode(' ', $parsed['column_warnings'])) : null,
                    'batch_tarik'       => $parsed['batch_tarik'],
                    'total_rows'        => $totalParsed,
                    'tanpa_nomor_count' => $parsed['tanpa_nomor_count'],
                    'new_donors_count'  => count($parsed['unregistered_numbers']),
                ];
            } catch (\Throwable $e) {
                DB::rollBack();
                Log::error("Gagal commit impor donasi {$source}: " . $e->getMessage());
                return [
                    'status'  => 'ERROR',
                    'message' => 'Gagal menyimpan transaksi ke database: ' . $e->getMessage(),
                ];
            }
        }

        return $this->buildStopResponse($parsed, $isReady);
    }

    /**
     * Tahap 1 Impor Bertahap (AJAX Chunked - 100% Dry Run tanpa tulis DB):
     * Parsing file, siapkan layar periksa, dan pecah ke chunk 2.000 baris di folder sementara.
     */
    public function prepareDonationImportChunks(
        string $filePath,
        string $source,
        string $periode,
        string $userName,
        bool $commitDirectly,
        ?string $extension = null,
        int $chunkSize = 2000
    ): array {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');
        DB::disableQueryLog();

        $this->cleanupStaleImportDirs();

        $parsed = $this->parseAndValidateDonationRows($filePath, $source, $periode, true, $extension);
        if (isset($parsed['early_stop'])) {
            return $parsed['early_stop'];
        }

        $source = $parsed['source'];
        $totalParsed = count($parsed['parsed_rows']);
        $dupCount = count($parsed['duplicate_invoices']);
        $hasDateErrors = !empty($parsed['date_errors']);
        $isReady = (!$hasDateErrors && empty($parsed['unmapped_campaigns']) && empty($parsed['unregistered_numbers']));

        $validDonaturIds = $parsed['valid_donatur_ids'];
        $validDonaturIds['TANPA-NOMOR'] = true;
        $validDonaturIds['DNR-ERR'] = true;
        $existingNomorMap = $parsed['existing_nomor_map'];
        $validCampaignIds = $parsed['valid_campaign_ids'];

        $txPrefix = $source . '-';
        $lastTx = TransaksiDonasi::where('donasi_id', 'like', $txPrefix . '%')
            ->orderByRaw("CAST(SUBSTRING(donasi_id, " . (strlen($txPrefix) + 1) . ") AS UNSIGNED) DESC")
            ->first();
        $nextTxNum = $lastTx ? ((int) substr($lastTx->donasi_id, strlen($txPrefix)) + 1) : 1;

        foreach ($parsed['parsed_rows'] as &$p) {
            if ($p['is_phone_valid'] && !$p['donatur_id']) {
                $p['donatur_id'] = isset($existingNomorMap[$p['no_hp_clean']])
                    ? $existingNomorMap[$p['no_hp_clean']]
                    : 'PENDING';
            } elseif (!$p['donatur_id']) {
                $p['donatur_id'] = $p['is_phone_valid'] ? 'DNR-ERR' : 'TANPA-NOMOR';
            }
            $p['campaign_id'] = ($p['campaign_id'] && isset($validCampaignIds[$p['campaign_id']])) ? $p['campaign_id'] : null;
            $p['donasi_id'] = $txPrefix . str_pad((string) $nextTxNum++, 6, '0', STR_PAD_LEFT);
        }
        unset($p);

        $token = (string) Str::uuid();
        $dir = storage_path("app/harpa_imports/{$token}");
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $chunks = $totalParsed > 0 ? array_chunk($parsed['parsed_rows'], $chunkSize) : [];
        $totalChunks = count($chunks);
        foreach ($chunks as $idx => $chunkRows) {
            file_put_contents("{$dir}/chunk_{$idx}.json", json_encode($chunkRows));
            unset($chunks[$idx]);
        }
        unset($parsed['parsed_rows'], $chunks);

        $stopSummary = $this->buildStopResponse(array_merge($parsed, ['parsed_rows' => array_fill(0, $totalParsed, true)]), $isReady);

        $meta = [
            'source'                   => $source,
            'periode'                  => $periode,
            'user_name'                => $userName,
            'commit_directly'          => $commitDirectly,
            'batch_tarik'              => $parsed['batch_tarik'],
            'first_id'                 => $parsed['first_id'],
            'last_id'                  => $parsed['last_id'],
            'total_rows'               => $totalParsed,
            'total_chunks'             => $totalChunks,
            'duplicate_count'          => $dupCount,
            'tanpa_nomor_count'        => $parsed['tanpa_nomor_count'],
            'tanpa_nomor_nominal'      => $parsed['tanpa_nomor_nominal'] ?? 0,
            'new_donors_count'         => count($parsed['unregistered_numbers']),
            'unregistered_numbers'     => $parsed['unregistered_numbers'],
            'unregistered_first_dates' => $parsed['unregistered_first_dates'] ?? [],
            'donors_registered'        => false,
            'valid_campaign_ids'       => $validCampaignIds,
            'existing_nomor_map'       => $existingNomorMap,
            'valid_donatur_ids'        => $validDonaturIds,
            'column_warnings'          => $parsed['column_warnings'] ?? [],
            'stop_summary'             => $stopSummary,
        ];
        file_put_contents("{$dir}/meta.json", json_encode($meta));

        return [
            'status'                   => 'PREVIEW',
            'token'                    => $token,
            'source'                   => $source,
            'periode'                  => $periode,
            'commit_directly'          => $commitDirectly,
            'total_rows'               => $totalParsed,
            'total_chunks'             => $totalChunks,
            'has_date_errors'          => $hasDateErrors,
            'is_ready'                 => $isReady,
            'success_count'            => $parsed['success_count'] ?? 0,
            'success_nominal'          => $parsed['success_nominal'] ?? 0,
            'waiting_count'            => $parsed['waiting_count'] ?? 0,
            'waiting_nominal'          => $parsed['waiting_nominal'] ?? 0,
            'tanpa_nomor_count'        => $parsed['tanpa_nomor_count'],
            'tanpa_nomor_nominal'      => $parsed['tanpa_nomor_nominal'] ?? 0,
            'duplicate_count'          => $dupCount,
            'duplicate_samples'        => array_slice($parsed['duplicate_invoices'], 0, 15),
            'new_donors_count'         => count($parsed['unregistered_numbers']),
            'unmapped_campaigns_count' => count($parsed['unmapped_campaigns']),
            'unmapped_campaigns'       => array_slice($parsed['unmapped_campaigns'], 0, 15),
            'date_errors_count'        => count($parsed['date_errors']),
            'date_errors_samples'      => array_slice($parsed['date_errors'], 0, 10),
            'period_mismatch_count'    => count($parsed['period_mismatches']),
            'period_mismatch_samples'  => array_slice($parsed['period_mismatches'], 0, 10),
            'invalid_phone_count'      => count($parsed['invalid_phone_samples']),
            'invalid_phone_samples'    => array_slice($parsed['invalid_phone_samples'], 0, 10),
            'unusual_nominal_count'    => count($parsed['unusual_nominals']),
            'unusual_nominal_samples'  => array_slice($parsed['unusual_nominals'], 0, 10),
            'invalid_status_count'     => count($parsed['invalid_statuses']),
            'invalid_status_samples'   => array_slice($parsed['invalid_statuses'], 0, 10),
            'column_warnings'          => $parsed['column_warnings'] ?? [],
        ];
    }

    public function getDonationPreviewStopSummary(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9\-]{36}$/i', $token)) {
            return null;
        }
        $dir = storage_path("app/harpa_imports/{$token}");
        $metaPath = "{$dir}/meta.json";
        if (!file_exists($metaPath)) {
            return null;
        }
        $meta = json_decode(file_get_contents($metaPath), true);
        $stopSummary = $meta['stop_summary'] ?? null;
        $this->deleteDirectory($dir);

        return $stopSummary;
    }

    public function cancelDonationImportPreview(string $token): bool
    {
        if (!preg_match('/^[a-f0-9\-]{36}$/i', $token)) {
            return false;
        }
        $dir = storage_path("app/harpa_imports/{$token}");
        if (is_dir($dir)) {
            $this->deleteDirectory($dir);
            return true;
        }
        return false;
    }

    /**
     * Tahap 2 Impor Bertahap (AJAX Chunked): Simpan 1 chunk (maks 2.000 baris) per request HTTP setelah konfirmasi.
     */
    public function commitDonationChunk(string $token, int $chunkIndex): array
    {
        @set_time_limit(180);
        @ini_set('memory_limit', '512M');
        DB::disableQueryLog();

        if (!preg_match('/^[a-f0-9\-]{36}$/i', $token)) {
            throw new \InvalidArgumentException('Token impor tidak valid.');
        }

        $dir = storage_path("app/harpa_imports/{$token}");
        $metaPath = "{$dir}/meta.json";
        $chunkPath = "{$dir}/chunk_{$chunkIndex}.json";

        if (!file_exists($metaPath) || !file_exists($chunkPath)) {
            throw new \RuntimeException("Sesi chunk impor tidak ditemukan atau sudah kedaluwarsa.");
        }

        $meta = json_decode(file_get_contents($metaPath), true);
        $chunkRows = json_decode(file_get_contents($chunkPath), true) ?: [];
        $allCampaigns = Campaign::select('id', 'title', 'status')->get();

        DB::beginTransaction();
        try {
            $now = now();
            $nowStr = $now->toDateTimeString();
            $todayStr = $now->toDateString();
            $timeStr = $now->toTimeString();
            $dummyTxNum = 1;

            $existingNomorMap = $meta['existing_nomor_map'] ?? [];
            $validDonaturIds = $meta['valid_donatur_ids'] ?? [];
            $validDonaturIds['TANPA-NOMOR'] = true;
            $validDonaturIds['DNR-ERR'] = true;

            if (empty($meta['donors_registered']) && !empty($meta['unregistered_numbers'])) {
                MasterDonatur::ensureSystemDonorsExist();
                $this->registerNewDonorsBatch(
                    $meta['unregistered_numbers'],
                    $existingNomorMap,
                    $validDonaturIds,
                    $todayStr,
                    $nowStr,
                    $meta['unregistered_first_dates'] ?? []
                );
                $meta['existing_nomor_map'] = $existingNomorMap;
                $meta['valid_donatur_ids'] = $validDonaturIds;
                $meta['donors_registered'] = true;
                file_put_contents($metaPath, json_encode($meta));
            }

            $this->commitDonationSlice(
                $chunkRows,
                $meta['source'],
                $meta['batch_tarik'],
                $meta['valid_campaign_ids'] ?? [],
                $existingNomorMap,
                $validDonaturIds,
                $allCampaigns,
                $dummyTxNum,
                $nowStr,
                $todayStr,
                $timeStr
            );

            $isLast = ($chunkIndex >= ((int)$meta['total_chunks'] - 1));
            if ($isLast) {
                $recordedRows = strtoupper((string)$meta['source']) === 'WA'
                    ? TransaksiDonasi::where('sumber_data', 'WA')->where('tanggal', 'like', "{$meta['periode']}%")->count()
                    : (int)$meta['total_rows'];

                KontrolTarik::updateOrCreate(
                    ['sumber' => $meta['source'], 'periode' => $meta['periode']],
                    [
                        'tgl_tarik'    => $nowStr,
                        'jml_baris'    => $recordedRows,
                        'id_pertama'   => $meta['first_id'],
                        'id_terakhir'  => $meta['last_id'],
                        'ditarik_oleh' => $meta['user_name'],
                        'catatan'      => "Impor {$meta['source']} batch {$meta['batch_tarik']} sukses ({$meta['total_chunks']} batch).",
                    ]
                );
            }

            DB::commit();

            if ($isLast) {
                $this->deleteDirectory($dir);
                $dupMsg = !empty($meta['duplicate_count']) ? " ({$meta['duplicate_count']} duplikat dilewati)." : ".";
                $colWarnings = $meta['column_warnings'] ?? [];
                return [
                    'status'       => 'ALL_DONE',
                    'chunk_index'  => $chunkIndex,
                    'total_chunks' => (int)$meta['total_chunks'],
                    'total_rows'   => (int)$meta['total_rows'],
                    'message'      => "Berhasil mengimpor {$meta['total_rows']} transaksi {$meta['source']} periode {$meta['periode']}{$dupMsg}",
                    'warning'      => !empty($colWarnings) ? ('Peringatan struktur kolom: ' . implode(' ', $colWarnings)) : null,
                ];
            }

            @unlink($chunkPath);

            return [
                'status'       => 'CHUNK_DONE',
                'chunk_index'  => $chunkIndex,
                'total_chunks' => (int)$meta['total_chunks'],
                'total_rows'   => (int)$meta['total_rows'],
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Hapus transaksi sinkron Harpa (transaksi_donasi + raw_fh_im/raw_wa) berdasarkan daftar donasi_id.
     */
    public function purgeSyncedHarpaByDonasiIds(array $donasiIds): int
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('strval', $donasiIds))));
        if (empty($cleanIds)) {
            return 0;
        }

        $txRows = DB::table('transaksi_donasi')
            ->select('donasi_id', 'sumber_data', 'ref_asal')
            ->whereIn('donasi_id', $cleanIds)
            ->get();

        if ($txRows->isEmpty()) {
            return 0;
        }

        $refsBySource = [];
        foreach ($txRows as $tx) {
            if (!empty($tx->ref_asal) && !empty($tx->sumber_data)) {
                $refsBySource[strtoupper($tx->sumber_data)][] = $tx->ref_asal;
            }
        }

        foreach ($refsBySource as $src => $refs) {
            $uniqueRefs = array_values(array_unique($refs));
            if ($src === 'WA') {
                DB::table('raw_wa')->whereIn('transaksi_id', $uniqueRefs)->delete();
            } else {
                DB::table('raw_fh_im')->where('sumber', $src)->whereIn('invoice_id', $uniqueRefs)->delete();
            }
        }

        return DB::table('transaksi_donasi')
            ->whereIn('donasi_id', $txRows->pluck('donasi_id')->all())
            ->delete();
    }

    /**
     * Hapus bertahap 1 batch tarikan impor (KontrolTarik) per N baris agar bebas timeout 504.
     */
    public function deleteDonationImportBatchChunk(int $kontrolId, int $limit = 2000): array
    {
        @set_time_limit(180);
        @ini_set('memory_limit', '512M');
        DB::disableQueryLog();

        $kt = KontrolTarik::find($kontrolId);
        if (!$kt) {
            return [
                'status'         => 'ALL_DONE',
                'done'           => true,
                'deleted_now'    => 0,
                'remaining_rows' => 0,
                'message'        => 'Riwayat batch tidak ditemukan atau sudah terhapus.',
            ];
        }

        $source = strtoupper(trim((string) $kt->sumber));
        $periode = trim((string) $kt->periode);
        $prefix = strtolower($source) . '-' . $periode . '-%';

        DB::beginTransaction();
        try {
            $deletedNow = 0;
            $deletedDonors = 0;

            $txRows = DB::table('transaksi_donasi')
                ->select('donasi_id', 'ref_asal', 'donatur_id')
                ->where('sumber_data', $source)
                ->where('batch_tarik', 'like', $prefix)
                ->limit($limit)
                ->get();

            if ($txRows->isNotEmpty()) {
                $donasiIds = $txRows->pluck('donasi_id')->all();
                $refs = $txRows->pluck('ref_asal')->filter()->values()->all();
                $candidateDonaturIds = $txRows->pluck('donatur_id')
                    ->filter(fn($id) => $this->isRealDonaturId($id))
                    ->unique()
                    ->values()
                    ->all();

                DB::table('donations')->whereIn('transaction_id', $donasiIds)->delete();

                if (!empty($refs)) {
                    if ($source === 'WA') {
                        DB::table('raw_wa')
                            ->where('batch_tarik', 'like', $prefix)
                            ->whereIn('transaksi_id', $refs)
                            ->delete();
                    } else {
                        DB::table('raw_fh_im')
                            ->where('sumber', $source)
                            ->where('batch_tarik', 'like', $prefix)
                            ->whereIn('invoice_id', $refs)
                            ->delete();
                    }
                }

                $deletedNow = DB::table('transaksi_donasi')
                    ->whereIn('donasi_id', $donasiIds)
                    ->delete();

                // Hapus donatur & akun non-login yang hanya terbentuk dari batch ini (tidak punya transaksi lain)
                if (!empty($candidateDonaturIds)) {
                    $stillHasTx = DB::table('transaksi_donasi')
                        ->whereIn('donatur_id', $candidateDonaturIds)
                        ->distinct()
                        ->pluck('donatur_id')
                        ->flip()
                        ->all();

                    $orphanIds = array_values(array_filter(
                        $candidateDonaturIds,
                        fn($did) => !isset($stillHasTx[$did])
                    ));

                    if (!empty($orphanIds)) {
                        $hasDonorIdCol = Schema::hasColumn('users', 'donor_id');
                        $hasCanLoginCol = Schema::hasColumn('users', 'can_login');

                        if ($hasDonorIdCol) {
                            $userDelQuery = DB::table('users')
                                ->where('role', 'user')
                                ->whereIn('donor_id', $orphanIds)
                                ->whereNotExists(function ($q) {
                                    $q->select(DB::raw(1))
                                        ->from('donations')
                                        ->whereColumn('donations.user_id', 'users.id');
                                });
                            if ($hasCanLoginCol) {
                                $userDelQuery->where(function ($q) {
                                    $q->where('can_login', false)
                                        ->orWhere('email', 'like', 'donor_%@donor.harpa.id');
                                });
                            } else {
                                $userDelQuery->where('email', 'like', 'donor_%@donor.harpa.id');
                            }
                            $userDelQuery->delete();
                        }

                        DB::table('master_nomor')->whereIn('donatur_id', $orphanIds)->delete();
                        $deletedDonors = DB::table('master_donatur')->whereIn('donatur_id', $orphanIds)->delete();
                    }
                }
            } else {
                // Bersihkan sisa baris raw jika ada setelah transaksi_donasi habis
                if ($source === 'WA') {
                    $rawIds = DB::table('raw_wa')->where('batch_tarik', 'like', $prefix)->limit($limit)->pluck('id')->all();
                    if (!empty($rawIds)) {
                        $deletedNow = DB::table('raw_wa')->whereIn('id', $rawIds)->delete();
                    }
                } else {
                    $rawIds = DB::table('raw_fh_im')
                        ->where('sumber', $source)
                        ->where('batch_tarik', 'like', $prefix)
                        ->limit($limit)
                        ->pluck('id')
                        ->all();
                    if (!empty($rawIds)) {
                        $deletedNow = DB::table('raw_fh_im')->whereIn('id', $rawIds)->delete();
                    }
                }
            }

            $remainingTx = DB::table('transaksi_donasi')
                ->where('sumber_data', $source)
                ->where('batch_tarik', 'like', $prefix)
                ->count();
            $remainingRaw = ($source === 'WA')
                ? DB::table('raw_wa')->where('batch_tarik', 'like', $prefix)->count()
                : DB::table('raw_fh_im')->where('sumber', $source)->where('batch_tarik', 'like', $prefix)->count();

            $remaining = max($remainingTx, $remainingRaw);
            $done = ($remaining === 0);

            if ($done) {
                KontrolTarik::where('id', $kontrolId)->delete();
            }

            DB::commit();

            return [
                'status'         => $done ? 'ALL_DONE' : 'CONTINUE',
                'done'           => $done,
                'deleted_now'    => $deletedNow,
                'deleted_donors' => $deletedDonors,
                'remaining_rows' => $remaining,
                'source'         => $source,
                'periode'        => $periode,
                'message'        => $done
                    ? "Batch impor {$source} periode {$periode} beserta donatur & akun yang hanya terbentuk dari batch ini berhasil dihapus bersih."
                    : "Menghapus batch {$source} ({$periode}), tersisa " . number_format($remaining) . " baris...",
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    protected function cleanupStaleImportDirs(): void
    {
        $base = storage_path('app/harpa_imports');
        if (!is_dir($base)) {
            return;
        }
        $cutoff = time() - 86400;
        foreach (glob($base . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (@filemtime($dir) < $cutoff) {
                $this->deleteDirectory($dir);
            }
        }
    }

    protected function deleteDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    /**
     * ALUR B: Masuk data blast Everpro & diagnosa integritas.
     */
    public function processBlastImport(
        string $filePath,
        string $batchLabel, // perkenalan-YYYY-MM-DD, jumat-YYYY-MM-DD, payday-YYYY-MM-DD
        string $userName,
        ?string $extension = null,
        bool $dryRun = false,
        bool $convertUtcToWita = true,
        array $perBroadcastMeta = []
    ): array {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $fileData = $this->readFile($filePath, $extension);
        $headers = $fileData['headers'];
        $rows = $fileData['rows'];

        $headerMap = [];
        foreach ($headers as $idx => $name) {
            $key = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', str_replace(' ', '_', $name)));
            $headerMap[$key] = $idx;
        }

        $numCol = $headerMap['receiver_number'] ?? $headerMap['receiver'] ?? $headerMap['no_hp'] ?? 0;
        $bcCol = $headerMap['broadcast_id'] ?? $headerMap['broadcast'] ?? $headerMap['id_broadcast'] ?? 1;
        $msgCol = $headerMap['message_id'] ?? $headerMap['id_pesan'] ?? 2;
        $stCol = $headerMap['status'] ?? $headerMap['delivery_status'] ?? 3;
        $tsCol = $headerMap['timestamp'] ?? $headerMap['time'] ?? $headerMap['waktu'] ?? 4;

        $broadcastIdsInFile = [];
        foreach ($rows as $r) {
            $bid = trim((string)($r[$bcCol] ?? ''));
            if ($bid !== '') {
                $broadcastIdsInFile[$bid] = true;
            }
        }

        $existingBlastKeys = [];
        foreach (array_chunk(array_keys($broadcastIdsInFile), 200) as $bidChunk) {
            foreach (RawBlast::select('receiver_number', 'broadcast_id')->whereIn('broadcast_id', $bidChunk)->get() as $eb) {
                $existingBlastKeys[$eb->receiver_number . '|' . $eb->broadcast_id] = true;
            }
        }

        $hasJenisCol = Schema::hasColumn('raw_blast', 'jenis_broadcast');
        $hasCampCol = Schema::hasColumn('raw_blast', 'campaign_id');
        $hasEmptyCol = Schema::hasColumn('kontrol_blast', 'jml_status_kosong');
        $hasNoBcCol = Schema::hasColumn('kontrol_blast', 'jml_tanpa_broadcast_id');

        $importedCount = 0;
        $duplicateCount = 0;
        $noBroadcastIdCount = 0;
        $emptyStatusCount = 0;
        $invalidNumbersCount = 0;
        $statusCounts = ['READ' => 0, 'DELIVERED' => 0, 'SUCCESS' => 0, 'FAILED' => 0, 'LAINNYA' => 0, 'KOSONG' => 0];
        $uniqueNumbers = [];
        $broadcastGroups = [];
        $now = now('Asia/Makassar');
        $blastInserts = [];
        $perkenalanUpserts = [];

        foreach ($rows as $r) {
            $rawNumber = (string)($r[$numCol] ?? '');
            $broadcastId = trim((string)($r[$bcCol] ?? ''));
            $messageId = $r[$msgCol] ?? null;
            $rawStatus = trim((string)($r[$stCol] ?? ''));
            $rawTimestamp = $r[$tsCol] ?? null;

            $normPhone = MasterNomor::normalize($rawNumber);
            $cleanNumber = $normPhone['number'] ?: preg_replace('/[^0-9]/', '', $rawNumber);

            if (empty($cleanNumber) || !str_starts_with($cleanNumber, '62')) {
                $invalidNumbersCount++;
            }

            if (empty($cleanNumber)) {
                continue;
            }

            if ($broadcastId === '') {
                $noBroadcastIdCount++;
                $emptyStatusCount++;
                $statusCounts['KOSONG']++;
                if (!$dryRun) {
                    $rowInsert = [
                        'receiver_number' => $cleanNumber,
                        'broadcast_id'    => 'TANPA-BC-' . substr(md5($cleanNumber . '|' . json_encode($r)), 0, 10),
                        'message_id'      => $messageId,
                        'status'          => '',
                        'timestamp_blast' => $now,
                        'batch_tarik'     => $batchLabel,
                        'raw_json'        => json_encode($r),
                        'created_at'      => $now,
                        'updated_at'      => $now,
                    ];
                    $blastInserts[] = $rowInsert;
                }
                continue;
            }

            $compositeKey = $cleanNumber . '|' . $broadcastId;
            if (isset($existingBlastKeys[$compositeKey])) {
                $duplicateCount++;
                continue;
            }
            $existingBlastKeys[$compositeKey] = true;

            if ($rawStatus === '') {
                $statusNorm = '';
                $emptyStatusCount++;
                $statusCounts['KOSONG']++;
            } else {
                $statusNorm = RawBlast::normalizeStatus($rawStatus);
                $statusCounts[$statusNorm] = ($statusCounts[$statusNorm] ?? 0) + 1;
            }

            $uniqueNumbers[$cleanNumber] = true;

            $dt = null;
            if (!empty(trim((string) $rawTimestamp))) {
                $tsText = trim((string) $rawTimestamp);
                try {
                    if ($convertUtcToWita) {
                        $dt = Carbon::parse($tsText, 'UTC')->setTimezone('Asia/Makassar');
                    } else {
                        $dt = $this->parseDateString($tsText);
                    }
                } catch (\Throwable $e) {
                    $dt = $this->parseDateString($tsText);
                }
            }
            $dt = $dt ?: $now;

            $bcMeta = $perBroadcastMeta[$broadcastId] ?? [];
            $rowJenis = $bcMeta['jenis'] ?? explode('-', $batchLabel)[0];
            $rowDate = $bcMeta['tanggal'] ?? $dt->toDateString();
            $rowBatchLabel = !empty($bcMeta['jenis']) ? ($rowJenis . '-' . $rowDate) : $batchLabel;
            $rowCampaignId = !empty($bcMeta['campaign_id']) ? (int) $bcMeta['campaign_id'] : null;

            if (!isset($broadcastGroups[$broadcastId])) {
                $broadcastGroups[$broadcastId] = [
                    'broadcast_id' => $broadcastId,
                    'count'        => 0,
                    'first_date'   => $dt->toDateString(),
                    'jenis'        => $rowJenis,
                ];
            }
            $broadcastGroups[$broadcastId]['count']++;

            if (!$dryRun) {
                $rowInsert = [
                    'receiver_number' => $cleanNumber,
                    'broadcast_id'    => $broadcastId,
                    'message_id'      => $messageId,
                    'status'          => $statusNorm,
                    'timestamp_blast' => $dt->format('Y-m-d H:i:s'),
                    'batch_tarik'     => $rowBatchLabel,
                    'raw_json'        => json_encode($r),
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ];
                if ($hasJenisCol) {
                    $rowInsert['jenis_broadcast'] = $rowJenis;
                }
                if ($hasCampCol) {
                    $rowInsert['campaign_id'] = $rowCampaignId;
                }
                $blastInserts[] = $rowInsert;

                if ($rowJenis === 'perkenalan' && $statusNorm !== 'FAILED' && $statusNorm !== '') {
                    $perkenalanUpserts[$cleanNumber] = [
                        'no_hp'        => $cleanNumber,
                        'tgl_dikirim'  => $dt->toDateString(),
                        'broadcast_id' => $broadcastId,
                        'catatan'      => "Dikenalkan lewat {$rowBatchLabel}",
                        'created_at'   => $now,
                        'updated_at'   => $now,
                    ];
                }
            }

            $importedCount++;
        }

        if ($dryRun) {
            return [
                'status'                => 'PREVIEW',
                'batch_label'           => $batchLabel,
                'total_rows'            => count($rows),
                'will_import'           => $importedCount,
                'duplicate_count'       => $duplicateCount,
                'no_broadcast_id_count' => $noBroadcastIdCount,
                'empty_status_count'    => $emptyStatusCount,
                'invalid_numbers_count' => $invalidNumbersCount,
                'unique_numbers'        => count($uniqueNumbers),
                'status_breakdown'      => $statusCounts,
                'broadcast_groups'      => array_values($broadcastGroups),
            ];
        }

        DB::beginTransaction();
        try {
            foreach (array_chunk($blastInserts, 500) as $chunk) {
                RawBlast::insert($chunk);
            }

            if (!empty($perkenalanUpserts)) {
                foreach (array_chunk(array_values($perkenalanUpserts), 500) as $chunk) {
                    RefPerkenalanTerkirim::upsert($chunk, ['no_hp'], ['tgl_dikirim', 'broadcast_id', 'catatan', 'updated_at']);
                }
            }

            $kontrolData = [
                'tgl_blast'        => now('Asia/Makassar')->toDateString(),
                'tgl_tarik'        => now('Asia/Makassar'),
                'batch_label'      => $batchLabel,
                'jml_baris_export' => $importedCount + $noBroadcastIdCount,
                'jml_nomor_unik'   => count($uniqueNumbers),
                'ditarik_oleh'     => $userName,
                'catatan'          => "Impor {$importedCount} pesan, {$noBroadcastIdCount} tanpa BROADCAST ID, {$duplicateCount} duplikat ditolak.",
            ];
            if ($hasEmptyCol) {
                $kontrolData['jml_status_kosong'] = $emptyStatusCount;
            }
            if ($hasNoBcCol) {
                $kontrolData['jml_tanpa_broadcast_id'] = $noBroadcastIdCount;
            }
            KontrolBlast::create($kontrolData);

            DB::commit();

            return [
                'status'                => 'SUCCESS',
                'message'               => "Berhasil mengimpor {$importedCount} pesan blast (tanpa BROADCAST ID/status kosong: {$emptyStatusCount}, duplikat ditolak: {$duplicateCount}).",
                'batch_label'           => $batchLabel,
                'total_rows'            => count($rows),
                'imported_count'        => $importedCount,
                'duplicate_count'       => $duplicateCount,
                'no_broadcast_id_count' => $noBroadcastIdCount,
                'empty_status_count'    => $emptyStatusCount,
                'unique_numbers'        => count($uniqueNumbers),
                'status_breakdown'      => $statusCounts,
                'diagnosa'              => $this->getDiagnosaBlast(),
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error("Gagal impor blast: " . $e->getMessage());
            return [
                'status'  => 'ERROR',
                'message' => 'Terjadi kendala saat menyimpan data ekspor Everpro.',
            ];
        }
    }

    /**
     * 6 Pemeriksa Wajib Diagnosa Integritas Riwayat Blast (Sheet DIAGNOSA).
     */
    public function getDiagnosaBlast(): array
    {
        $totalRaw = RawBlast::count();
        $totalExportLogs = (int) KontrolBlast::sum('jml_baris_export');
        $uniqueNumbers = RawBlast::distinct('receiver_number')->count('receiver_number');
        $maxUniqueFromLogs = (int) KontrolBlast::max('jml_nomor_unik');

        $read = RawBlast::where('status', 'READ')->count();
        $delivered = RawBlast::where('status', 'DELIVERED')->count();
        $success = RawBlast::where('status', 'SUCCESS')->count();
        $failed = RawBlast::where('status', 'FAILED')->count();
        $lainnya = RawBlast::where('status', 'LAINNYA')->count();
        $emptyStatusRaw = RawBlast::where(function ($q) {
            $q->whereNull('status')->orWhere('status', '');
        })->count();
        $emptyStatusLogged = Schema::hasColumn('kontrol_blast', 'jml_status_kosong')
            ? (int) KontrolBlast::sum('jml_status_kosong')
            : 0;
        $emptyStatusCount = max($emptyStatusRaw, $emptyStatusLogged);

        $non62Count = RawBlast::where('receiver_number', 'not like', '62%')->count();
        $statusKnownSum = $read + $delivered + $success + $failed + $lainnya + $emptyStatusRaw;

        return [
            'check_1_total_match' => [
                'name'    => 'Total baris riwayat = Total baris di log ekspor',
                'passed'  => $totalRaw === $totalExportLogs || $totalExportLogs === 0,
                'value'   => "{$totalRaw} vs {$totalExportLogs}",
            ],
            'check_2_unique_numbers' => [
                'name'    => 'Nomor unik riwayat >= nomor unik terbesar di log unggahan',
                'passed'  => ($totalRaw === 0 && $maxUniqueFromLogs === 0) || ($uniqueNumbers > 0 && $uniqueNumbers >= $maxUniqueFromLogs),
                'value'   => "{$uniqueNumbers} unik (pembanding log: {$maxUniqueFromLogs})",
            ],
            'check_3_status_sum' => [
                'name'    => 'READ + DELIVERED + SUCCESS + FAILED + Kosong = Total pesan',
                'passed'  => $statusKnownSum === $totalRaw,
                'value'   => "R:{$read}, D:{$delivered}, S:{$success}, F:{$failed}, Kosong:{$emptyStatusRaw}",
            ],
            'check_4_no_lainnya' => [
                'name'    => 'Status LAINNYA wajib = 0 (Everpro tidak menambah status baru)',
                'passed'  => $lainnya === 0,
                'value'   => "{$lainnya} status lainnya",
            ],
            'check_5_prefix_62' => [
                'name'    => 'Nomor tidak diawali 62 wajib = 0',
                'passed'  => $non62Count === 0,
                'value'   => "{$non62Count} nomor non-62",
            ],
            'check_6_empty_status' => [
                'name'    => 'Baris status kosong / tanpa BROADCAST ID dari file asli',
                'passed'  => true,
                'value'   => "{$emptyStatusCount} baris",
            ],
        ];
    }

    /**
     * ALUR E: Cek nomor WhatsApp (WBS Pro) & nomor mati (mendukung layar periksa 2 langkah).
     */
    public function processWbsDeadNumbersImport(
        string $filePath,
        ?string $batchLabel,
        string $userName,
        ?string $extension = null,
        bool $dryRun = false
    ): array {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');
        DB::disableQueryLog();

        $fileData = $this->readFile($filePath, $extension);
        $headers = $fileData['headers'];
        $rows = $fileData['rows'];
        unset($fileData);

        $headerMap = [];
        foreach ($headers as $idx => $name) {
            $key = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', str_replace(' ', '_', $name)));
            $headerMap[$key] = $idx;
        }

        $numCol = $headerMap['phone'] ?? $headerMap['no_hp'] ?? $headerMap['nomor'] ?? $headerMap['whatsapp'] ?? 0;
        $statusCol = $headerMap['status'] ?? $headerMap['wa_status'] ?? $headerMap['status_wa'] ?? 1;

        $knownPhonesMap = MasterNomor::pluck('no_hp')->flip()->all();
        $deadNumbersMarked = 0;
        $knownDeadCount = 0;
        $unknownDeadCount = 0;
        $invalidCount = 0;
        $activeCount = 0;
        $batchLabel = $batchLabel ?: ('wbs-' . date('YmdHis'));
        $now = now('Asia/Makassar');
        $nowStr = $now->toDateTimeString();
        $todayStr = $now->toDateString();
        $catatan = "Hasil WBS Pro via {$batchLabel} (diunggah oleh {$userName})";

        $cekWaInserts = [];
        $deadPhones = [];

        foreach ($rows as $r) {
            $rawNumber = (string)($r[$numCol] ?? '');
            $rawStatus = strtolower(trim((string)($r[$statusCol] ?? '')));

            $normPhone = MasterNomor::normalize($rawNumber);
            $cleanNumber = $normPhone['number'] ?: preg_replace('/[^0-9]/', '', $rawNumber);

            if (empty($cleanNumber) || !$normPhone['is_valid']) {
                $invalidCount++;
                continue;
            }

            $isDead = (
                str_contains($rawStatus, 'mati') ||
                str_contains($rawStatus, 'inact') ||
                str_contains($rawStatus, 'invalid') ||
                str_contains($rawStatus, 'bukan') ||
                str_contains($rawStatus, 'not') ||
                str_contains($rawStatus, 'fail') ||
                $rawStatus === '0' ||
                $rawStatus === 'false'
            );

            if (!$isDead) {
                $activeCount++;
                continue;
            }

            $deadNumbersMarked++;
            if (isset($knownPhonesMap[$cleanNumber])) {
                $knownDeadCount++;
            } else {
                $unknownDeadCount++;
            }

            if (!$dryRun) {
                $cekWaInserts[] = [
                    'no_hp'       => $cleanNumber,
                    'is_wa_aktif' => false,
                    'tgl_cek'     => $todayStr,
                    'catatan'     => $catatan,
                    'batch_tarik' => $batchLabel,
                    'created_at'  => $nowStr,
                    'updated_at'  => $nowStr,
                ];
                $deadPhones[$cleanNumber] = true;
            }
        }

        if ($dryRun) {
            return [
                'status'             => 'PREVIEW',
                'batch_label'        => $batchLabel,
                'total_rows'         => count($rows),
                'dead_total'         => $deadNumbersMarked,
                'known_dead_count'   => $knownDeadCount,
                'unknown_dead_count' => $unknownDeadCount,
                'active_count'       => $activeCount,
                'invalid_count'      => $invalidCount,
            ];
        }

        DB::beginTransaction();
        try {
            foreach (array_chunk($cekWaInserts, 500) as $chunk) {
                RawCekWa::insert($chunk);
            }
            foreach (array_chunk(array_keys($deadPhones), 500) as $phoneChunk) {
                MasterNomor::whereIn('no_hp', $phoneChunk)->update([
                    'wa_aktif'     => false,
                    'status_nomor' => 'salah',
                ]);
            }

            DB::commit();

            return [
                'status'              => 'SUCCESS',
                'message'             => "Berhasil menyimpan {$deadNumbersMarked} nomor mati ({$knownDeadCount} langsung menonaktifkan nomor dikenal di master_nomor, {$unknownDeadCount} belum dikenal dicatat di raw_cek_wa dan otomatis berlaku jika masuk nanti; {$invalidCount} format tidak valid dilewati).",
                'dead_numbers_marked' => $deadNumbersMarked,
                'known_dead_count'    => $knownDeadCount,
                'unknown_dead_count'  => $unknownDeadCount,
                'invalid_count'       => $invalidCount,
                'batch_label'         => $batchLabel,
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error("Gagal proses WBS Pro: " . $e->getMessage());
            return [
                'status'  => 'ERROR',
                'message' => 'Terjadi kendala saat menyimpan hasil WBS Pro.',
            ];
        }
    }

    /**
     * ALUR C: Rekap per nomor & waterfall keputusan (pusat sistem).
     */

    /**
     * Menghitung metrik blast, donasi, dan keputusan waterfall untuk satu nomor HP.
     */
    public function computeWaterfallForNumber(string $rawPhone): array
    {
        $norm = MasterNomor::normalize($rawPhone);
        $phone = $norm['number'] ?: preg_replace('/[^0-9]/', '', (string)$rawPhone);

        // Ambil ambang batas dari pengaturan dinamis
        $thFailedBeruntun = (int) HarpaSetting::get('threshold_failed_beruntun', 2);
        $thRead0 = (int) HarpaSetting::get('threshold_total_blast_read0', 3);
        $thBlastSejakRead = (int) HarpaSetting::get('threshold_blast_sejak_read', 3);
        $maxBulanDonasi = (int) HarpaSetting::get('donasi_terakhir_max_bulan', 3);

        // 1. Cek Validitas Format Nomor (Langkah 1 Waterfall)
        if (!$norm['is_valid']) {
            return [
                'no_hp'            => $rawPhone,
                'donatur_id'       => 'TANPA-NOMOR',
                'nama'             => 'Nomor Tidak Valid',
                'segmen'           => 'ARSIP Nomor Tidak Valid',
                'jadwal'           => 'BERHENTI',
                'alasan'           => 'Format nomor tidak diawali 628 atau panjang digit di luar 11–14 digit.',
                'total_blast'      => 0,
                'read'             => 0,
                'delivered'        => 0,
                'success'          => 0,
                'failed'           => 0,
                'failed_beruntun'  => 0,
                'blast_sejak_read' => 0,
                'read_terakhir'    => null,
                'pernah_donasi'    => false,
                'total_donasi'     => 0,
                'wa_aktif'         => false,
            ];
        }

        // Cek data nomor di master_nomor
        $masterNomor = MasterNomor::with('donatur')->find($phone);
        $donatur = $masterNomor?->donatur;
        $donaturId = $donatur?->donatur_id;
        $nama = $donatur?->nama_lengkap ?: 'Nomor ' . $phone;
        $waAktif = $masterNomor ? (bool)$masterNomor->wa_aktif : !RawCekWa::where('no_hp', $phone)->exists();

        // 2. Metrik Riwayat Blast
        $blasts = RawBlast::where('receiver_number', $phone)
            ->orderBy('timestamp_blast', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        $totalBlast = $blasts->count();
        $readCount = $blasts->where('status', 'READ')->count();
        $deliveredCount = $blasts->where('status', 'DELIVERED')->count();
        $successCount = $blasts->where('status', 'SUCCESS')->count();
        $failedCount = $blasts->where('status', 'FAILED')->count();

        $blastPertama = $blasts->last()?->timestamp_blast;
        $blastTerakhir = $blasts->first()?->timestamp_blast;

        $lastReadRecord = $blasts->firstWhere('status', 'READ');
        $readTerakhir = $lastReadRecord?->timestamp_blast;

        if ($readTerakhir) {
            $blastSejakRead = $blasts->filter(fn($b) => $b->timestamp_blast > $readTerakhir)->count();
        } else {
            $blastSejakRead = $totalBlast;
        }

        // Hitung failed_beruntun di ujung riwayat
        $failedBeruntun = 0;
        foreach ($blasts as $b) {
            if ($b->status === 'FAILED') {
                $failedBeruntun++;
            } else {
                break; // Stop di non-FAILED pertama dari ujung riwayat
            }
        }

        // 3. Metrik Donasi (AKTIF Donatur hanya dihitung dari donasi WA success, bukan FH/IM)
        $donasiQuery = TransaksiDonasi::where('status_bayar', 'success')
            ->where(function ($q) {
                $q->where('sumber_data', 'WA')
                    ->orWhere('channel_donasi', 'wa');
            })
            ->where(function($q) use ($phone, $donaturId) {
                if ($donaturId) {
                    $q->where('donatur_id', $donaturId)->orWhere('no_hp_input', $phone);
                } else {
                    $q->where('no_hp_input', $phone);
                }
            });

        if ($maxBulanDonasi > 0) {
            // Sejak tanggal 1, N bulan sebelum bulan berjalan (aturan jalur blast 30 Nov)
            $cutoffDate = now()->startOfMonth()->subMonths($maxBulanDonasi)->toDateString();
            $donasiQuery->where('tanggal', '>=', $cutoffDate);
        }

        $donasiList = $donasiQuery->orderBy('tanggal', 'desc')->get();
        $totalDonasi = (float) $donasiList->sum('nominal');
        $donasiCount = $donasiList->count();
        $pernahDonasi = ($donasiCount > 0);
        $tglDonasiTerakhir = $donasiList->first()?->tanggal;

        // 4. WATERFALL KEPUTUSAN (Aturan pertama yang cocok yang dipakai)
        if ($totalBlast === 0) {
            $segmen = 'BELUM PERNAH DI-BLAST';
            $jadwal = 'MENUNGGU PERKENALAN';
            $alasan = 'Nomor belum pernah dikirimi blast (tidak dihitung PANTAU).';
        } else {
            $segmen = 'PANTAU Data Belum Cukup';
            $jadwal = 'BLAST JUMAT (PANTAU)';
            $alasan = "Riwayat blast ({$totalBlast}x) belum mencukupi untuk keputusan segmen tetap.";
        }

        if ($pernahDonasi) {
            // Langkah 2: Pernah Donasi WA dalam jendela aktif -> AKTIF Donatur
            $segmen = 'AKTIF Donatur';
            if ($failedBeruntun >= $thFailedBeruntun) {
                $jadwal = 'BLAST JUMAT – CEK NOMOR';
                $alasan = "Donasi WA aktif total Rp " . number_format($totalDonasi, 0, ',', '.') . " ({$donasiCount}x), namun gagal terkirim {$failedBeruntun}x berturut-turut di ujung riwayat. Perlu verifikasi nomor.";
            } else {
                $jadwal = 'BLAST JUMAT';
                $alasan = "Donasi WA aktif total Rp " . number_format($totalDonasi, 0, ',', '.') . " ({$donasiCount}x transaksi).";
            }
        } elseif ($failedBeruntun >= $thFailedBeruntun) {
            // Langkah 3: failed_beruntun >= 2 -> ARSIP Nomor Bermasalah
            $segmen = 'ARSIP Nomor Bermasalah';
            $jadwal = 'BERHENTI';
            $alasan = "Gagal terkirim {$failedBeruntun}x berturut-turut di ujung riwayat blast.";
        } elseif ($totalBlast >= $thRead0 && $readCount === 0) {
            // Langkah 4: total_blast >= 3 dan read == 0 -> ARSIP Tidak Pernah Baca
            $segmen = 'ARSIP Tidak Pernah Baca';
            $jadwal = 'BERHENTI';
            $alasan = "Sudah {$totalBlast}x dikirimi blast, belum pernah dibuka sama sekali.";
        } elseif ($blastSejakRead >= $thBlastSejakRead) {
            // Langkah 5: blast_sejak_read >= 3 -> ARSIP Berhenti Baca
            $segmen = 'ARSIP Berhenti Baca';
            $jadwal = 'BERHENTI';
            $lastReadStr = $readTerakhir ? $readTerakhir->format('d M Y') : 'sebelumnya';
            $alasan = "{$blastSejakRead}x blast tidak dibuka sejak terakhir dibaca pada {$lastReadStr}.";
        } elseif ($readCount > 0) {
            // Langkah 6: read > 0 -> AKTIF Pembaca
            $segmen = 'AKTIF Pembaca';
            $jadwal = 'BLAST PAYDAY (TGL 1-5)';
            $alasan = "Pernah membaca pesan blast ({$readCount}x dibaca).";
        }

        if (!$waAktif) {
            $jadwal = 'BERHENTI';
            $alasan .= " [NOMOR MATI: Tercatat tidak aktif di WhatsApp hasil WBS Pro]";
        }

        return [
            'no_hp'               => $phone,
            'donatur_id'          => $donaturId ?: 'PROSPEK',
            'nama'                => $nama,
            'segmen'              => $segmen,
            'jadwal'              => $jadwal,
            'alasan'              => $alasan,
            'total_blast'         => $totalBlast,
            'read'                => $readCount,
            'delivered'           => $deliveredCount,
            'success'             => $successCount,
            'failed'              => $failedCount,
            'blast_pertama'       => $blastPertama,
            'blast_terakhir'      => $blastTerakhir,
            'read_terakhir'       => $readTerakhir,
            'blast_sejak_read'    => $blastSejakRead,
            'failed_beruntun'     => $failedBeruntun,
            'pernah_donasi'       => $pernahDonasi,
            'total_donasi'        => $totalDonasi,
            'donasi_count'        => $donasiCount,
            'tgl_donasi_terakhir' => $tglDonasiTerakhir,
            'wa_aktif'            => $waAktif,
        ];
    }

    /**
     * Menghitung segmen untuk seluruh nomor unik di sistem.
     */
    public function getRekapSegments(?string $filterSegmen = null, ?string $search = null): array
    {
        // Ambil semua nomor unik dari master_nomor dan raw_blast
        $nomorBlast = RawBlast::distinct('receiver_number')->pluck('receiver_number');
        $nomorMaster = MasterNomor::pluck('no_hp');
        $allPhones = $nomorBlast->merge($nomorMaster)->unique()->values();

        if ($search) {
            $searchClean = preg_replace('/[^0-9]/', '', $search);
            $allPhones = $allPhones->filter(fn($p) => str_contains($p, $searchClean ?: $search));
        }

        $results = [];
        foreach ($allPhones as $phone) {
            $calc = $this->computeWaterfallForNumber($phone);
            if (!$filterSegmen || $calc['segmen'] === $filterSegmen) {
                $results[] = $calc;
            }
        }

        return $results;
    }

    /**
     * ALUR D: Daftar kirim untuk tim CRM.
     */

    /**
     * Hitung jumlah hari Jumat yang sudah berlalu sejak tanggal tertentu hingga tanggal acuan.
     */
    public function countFridaysSince(Carbon $startDate, ?Carbon $refDate = null): int
    {
        $ref = ($refDate ?: now())->copy()->startOfDay();
        $cursor = $startDate->copy()->startOfDay()->addDay();
        if ($cursor->gt($ref)) {
            return 0;
        }
        $count = 0;
        while ($cursor->lte($ref)) {
            if ($cursor->isFriday()) {
                $count++;
            }
            $cursor->addDay();
        }
        return $count;
    }

    /**
     * Parse pola rotasi tanggal payday dari Pengaturan Ambang (contoh: "5->1,2->3,3->4,4->5,baru->2").
     */
    public function parsePaydayRotationMap(): array
    {
        $raw = (string) HarpaSetting::get('payday_rotation_map', '5->1,2->3,3->4,4->5,baru->2');
        $map = [];
        foreach (explode(',', $raw) as $pair) {
            $parts = preg_split('/->|=>|:/', trim($pair));
            if (count($parts) === 2) {
                $from = strtolower(trim($parts[0]));
                $to = (int) trim($parts[1]);
                if ($to >= 1 && $to <= 5) {
                    $map[$from] = $to;
                }
            }
        }
        return $map ?: ['5' => 1, '2' => 3, '3' => 4, '4' => 5, 'baru' => 2];
    }

    /**
     * Parse daftar campaign_id blast payday dari Pengaturan Ambang.
     */
    public function getPaydayCampaignIds(): array
    {
        $raw = trim((string) HarpaSetting::get('payday_campaign_ids', ''));
        if ($raw === '') {
            return [];
        }
        return array_values(array_filter(array_map('intval', preg_split('/[\s,;]+/', $raw))));
    }

    /**
     * Cek apakah ada pemeriksa wajib DIAGNOSA yang gagal (mengunci Daftar Kirim).
     */
    public function isDiagnosaLocked(): bool
    {
        $diag = $this->getDiagnosaBlast();
        foreach (['check_1_total_match', 'check_2_unique_numbers', 'check_3_status_sum', 'check_4_no_lainnya', 'check_5_prefix_62'] as $k) {
            if (isset($diag[$k]) && empty($diag[$k]['passed'])) {
                return true;
            }
        }
        return false;
    }

    /**
     * 1. KIRIM_JUMAT (Aturan 30 Nov):
     *    AKTIF Donatur (kecuali donatur payday terkunci) + kelompok masa uji (4 Jumat) + PANTAU, nomor wa_aktif = 1.
     */
    public function getKirimJumatList(): array
    {
        $paydayCampaignIds = $this->getPaydayCampaignIds();
        $aktif = $this->getRekapSegments('AKTIF Donatur');
        $pantau = $this->getRekapSegments('PANTAU Data Belum Cukup');
        $masaUji = $this->getKirimJumatBaruList();

        $byPhone = [];
        foreach (array_merge($aktif, $pantau) as $item) {
            if ($item['wa_aktif'] !== true) {
                continue;
            }
            // Donatur payday yang hanya berdonasi ke kampanye blast payday tetap di jalur Payday, tidak naik ke Jumat
            if ($item['segmen'] === 'AKTIF Donatur' && !empty($paydayCampaignIds) && $this->isLockedPaydayDonor($item['no_hp'], $item['donatur_id'], $paydayCampaignIds)) {
                continue;
            }
            $byPhone[$item['no_hp']] = $item;
        }

        // Gabungkan kelompok masa uji 4 Jumat ke Daftar Jumat (tanpa duplikasi nomor)
        foreach ($masaUji as $u) {
            $phone = $u['no_hp'];
            if (!isset($byPhone[$phone])) {
                $byPhone[$phone] = [
                    'no_hp'               => $phone,
                    'donatur_id'          => $u['donatur_id'],
                    'nama'                => $u['nama_lengkap'],
                    'segmen'              => 'MASA UJI (4 JUMAT)',
                    'jadwal'              => 'BLAST JUMAT (MASA UJI)',
                    'alasan'              => $u['catatan'],
                    'total_donasi'        => 0,
                    'read_terakhir'       => null,
                    'wa_aktif'            => true,
                    'sumber'              => $u['sumber'] ?? '',
                    'bulan_donasi'        => $u['bulan_donasi'] ?? '',
                ];
            }
        }

        return array_values($byPhone);
    }

    /**
     * Cek apakah donatur termasuk "donatur payday" (donasinya ke kampanye blast payday dan belum donasi ke Jumat setelahnya).
     */
    protected function isLockedPaydayDonor(string $phone, ?string $donaturId, array $paydayCampaignIds): bool
    {
        if (empty($paydayCampaignIds)) {
            return false;
        }

        $txQuery = TransaksiDonasi::where('status_bayar', 'success')
            ->where(function ($q) {
                $q->where('sumber_data', 'WA')->orWhere('channel_donasi', 'wa');
            })
            ->where(function ($q) use ($phone, $donaturId) {
                if ($donaturId && $this->isRealDonaturId($donaturId)) {
                    $q->where('donatur_id', $donaturId)->orWhere('no_hp_input', $phone);
                } else {
                    $q->where('no_hp_input', $phone);
                }
            })
            ->orderBy('tanggal', 'desc')
            ->get(['campaign_id', 'tanggal']);

        if ($txQuery->isEmpty()) {
            return false;
        }

        $latest = $txQuery->first();
        return $latest->campaign_id && in_array((int) $latest->campaign_id, $paydayCampaignIds, true);
    }

    /**
     * 2. KIRIM_PAYDAY (Aturan 30 Nov):
     *    AKTIF Pembaca (tidak sedang masa uji 4 Jumat, belum melewati 5 putaran) + donatur payday terkunci.
     *    Dibagi per tanggal 1-5; di luar tanggal 1-5 tidak ada daftar payday kecuali tanggal 1-5 dipilih.
     */
    public function getKirimPaydayList(?string $batchDate = null, ?int $paydayDayFilter = null): array
    {
        $startDay = (int) HarpaSetting::get('payday_start_day', 1);
        $endDay = (int) HarpaSetting::get('payday_end_day', 5);
        $maxRounds = (int) HarpaSetting::get('payday_max_rounds', 5);
        $masaUjiJumat = (int) HarpaSetting::get('masa_uji_jumat', 4);
        $rotationMap = $this->parsePaydayRotationMap();
        $paydayCampaignIds = $this->getPaydayCampaignIds();

        $activeDay = $paydayDayFilter;
        if ($activeDay === null && $batchDate) {
            try {
                $dayNum = (int) Carbon::parse($batchDate)->day;
                if ($dayNum < $startDay || $dayNum > $endDay) {
                    // Di luar tanggal 1-5 tidak ada daftar payday
                    return [];
                }
                $activeDay = $dayNum;
            } catch (\Throwable $e) {
                $activeDay = null;
            }
        }

        // Nomor yang masih dalam masa uji 4 Jumat tidak boleh ikut Payday
        $inGracePhones = [];
        foreach (RefPerkenalanTerkirim::all(['no_hp', 'tgl_dikirim']) as $intro) {
            if ($intro->tgl_dikirim && $this->countFridaysSince(Carbon::parse($intro->tgl_dikirim)) < $masaUjiJumat) {
                $inGracePhones[$intro->no_hp] = true;
            }
        }

        $pembaca = $this->getRekapSegments('AKTIF Pembaca');
        $aktif = !empty($paydayCampaignIds) ? $this->getRekapSegments('AKTIF Donatur') : [];

        // Preload master_nomor (untuk payday_day/payday_round) & transaksi terakhir (untuk sumber & bulan_donasi)
        $candidates = [];
        foreach ($pembaca as $item) {
            if ($item['wa_aktif'] === true && !isset($inGracePhones[$item['no_hp']])) {
                $candidates[$item['no_hp']] = $item;
            }
        }
        foreach ($aktif as $item) {
            if ($item['wa_aktif'] === true && $this->isLockedPaydayDonor($item['no_hp'], $item['donatur_id'], $paydayCampaignIds)) {
                $item['is_payday_donor'] = true;
                $candidates[$item['no_hp']] = $item;
            }
        }

        if (empty($candidates)) {
            return [];
        }

        $phones = array_keys($candidates);
        $masterMap = MasterNomor::whereIn('no_hp', $phones)->get()->keyBy('no_hp');
        $latestTxByPhone = [];
        foreach (TransaksiDonasi::whereIn('no_hp_input', $phones)
            ->orderBy('tanggal', 'desc')
            ->get(['no_hp_input', 'sumber_data', 'tanggal']) as $tx) {
            if (!isset($latestTxByPhone[$tx->no_hp_input])) {
                $latestTxByPhone[$tx->no_hp_input] = $tx;
            }
        }

        $results = [];
        foreach ($candidates as $phone => $item) {
            $master = $masterMap->get($phone);
            $round = (int) ($master?->payday_round ?? 0);
            $isPaydayDonor = !empty($item['is_payday_donor']) || (bool) ($master?->payday_locked ?? false);

            // Pembaca yang belum donasi berhenti setelah N putaran (bawaan 5 putaran)
            if (!$isPaydayDonor && $round >= $maxRounds) {
                continue;
            }

            // Tentukan tanggal kirim (1-5): donatur payday dikunci; pembaca dirotasi sesuai pola bulanan
            $prevDay = $master?->payday_day ? (int) $master->payday_day : null;
            if ($isPaydayDonor && $prevDay >= $startDay && $prevDay <= $endDay) {
                $assignedDay = $prevDay;
            } elseif ($prevDay && isset($rotationMap[(string) $prevDay])) {
                $assignedDay = (int) $rotationMap[(string) $prevDay];
            } else {
                $assignedDay = (int) ($rotationMap['baru'] ?? ((crc32($phone) % max(1, ($endDay - $startDay + 1))) + $startDay));
            }
            $assignedDay = max($startDay, min($endDay, $assignedDay));

            if ($activeDay !== null && $assignedDay !== $activeDay) {
                continue;
            }

            $lastTx = $latestTxByPhone[$phone] ?? null;
            $item['tanggal_kirim'] = $assignedDay;
            $item['sumber'] = $lastTx?->sumber_data ?: 'EVERPRO';
            $item['bulan_donasi'] = $lastTx?->tanggal ? Carbon::parse($lastTx->tanggal)->format('Y-m') : ($item['tgl_donasi_terakhir'] ? Carbon::parse($item['tgl_donasi_terakhir'])->format('Y-m') : '-');
            $item['jadwal'] = "BLAST PAYDAY (TGL {$assignedDay})";

            $results[] = $item;
        }

        return $results;
    }

    /**
     * 3. KIRIM_PERKENALAN: Donatur web baru yang belum pernah di-blast.
     */
    public function getKirimPerkenalanList(?string $bulan = null, ?string $sumber = null): array
    {
        // Nomor yang sudah ada di raw_blast atau sudah pernah dikenalkan
        $everBlasted = RawBlast::distinct('receiver_number')->pluck('receiver_number')->all();
        $everIntroduced = RefPerkenalanTerkirim::pluck('no_hp')->all();
        $deadNumbers = RawCekWa::pluck('no_hp')->all();
        $excludedPhones = array_flip(array_merge($everBlasted, $everIntroduced, $deadNumbers));

        // Transaksi donasi sukses dari web (FH atau IM), bukan WA
        $query = TransaksiDonasi::where('status_bayar', 'success')
            ->whereIn('channel_donasi', ['web_fh', 'web_im'])
            ->with(['donatur', 'campaign']);

        if ($bulan) {
            $query->where('tanggal', 'like', "{$bulan}%");
        }
        if ($sumber && in_array(strtoupper($sumber), ['FH', 'IM'])) {
            $query->where('sumber_data', strtoupper($sumber));
        }

        $donations = $query->orderBy('total', 'desc')->get();

        // Agregasi per nomor HP
        $grouped = [];
        foreach ($donations as $tx) {
            $norm = MasterNomor::normalize($tx->no_hp_input);
            $phone = $norm['number'];

            if (!$norm['is_valid'] || isset($excludedPhones[$phone])) {
                continue;
            }

            if (!isset($grouped[$phone])) {
                $grouped[$phone] = [
                    'no_hp'               => $phone,
                    'donatur_id'          => $tx->donatur_id,
                    'nama_lengkap'        => $tx->donatur?->nama_lengkap ?: 'Donatur Web',
                    'total_donasi'        => 0,
                    'frekuensi'           => 0,
                    'tgl_donasi_terakhir' => $tx->tanggal->toDateString(),
                    'bulan_donasi'        => $tx->tanggal->format('Y-m'),
                    'sumber'              => $tx->sumber_data,
                    'program_terakhir'    => $tx->campaign?->title ?: ($tx->campaign_title_raw ?: '-'),
                    'catatan_crm'         => '',
                ];
            }

            $grouped[$phone]['total_donasi'] += (float)$tx->total;
            $grouped[$phone]['frekuensi']++;
            if ($tx->tanggal->toDateString() > $grouped[$phone]['tgl_donasi_terakhir']) {
                $grouped[$phone]['tgl_donasi_terakhir'] = $tx->tanggal->toDateString();
            }
        }

        // Urutkan dari total donasi terbesar
        uasort($grouped, fn($a, $b) => $b['total_donasi'] <=> $a['total_donasi']);

        return array_values($grouped);
    }

    /**
     * 4. KIRIM_JUMAT_BARU: Nomor yang sedang dalam masa uji 4 Jumat setelah perkenalan (aturan 30 Nov).
     */
    public function getKirimJumatBaruList(): array
    {
        $masaUjiJumat = (int) HarpaSetting::get('masa_uji_jumat', 4);
        $introduced = RefPerkenalanTerkirim::orderBy('tgl_dikirim', 'desc')->get();
        $aktifPhones = array_flip(array_column($this->getRekapSegments('AKTIF Donatur'), 'no_hp'));

        $results = [];
        foreach ($introduced as $intro) {
            $phone = $intro->no_hp;
            if (isset($aktifPhones[$phone]) || !$intro->tgl_dikirim) {
                continue;
            }

            $fridaysPassed = $this->countFridaysSince(Carbon::parse($intro->tgl_dikirim));
            if ($fridaysPassed >= $masaUjiJumat) {
                continue;
            }

            $master = MasterNomor::with('donatur')->find($phone);
            if ($master && !$master->wa_aktif) {
                continue;
            }

            $lastTx = TransaksiDonasi::where('no_hp_input', $phone)->orderBy('tanggal', 'desc')->first(['sumber_data', 'tanggal']);
            $sisaJumat = max(1, $masaUjiJumat - $fridaysPassed);
            $results[] = [
                'no_hp'          => $phone,
                'donatur_id'     => $master?->donatur_id ?: 'DNR-BARU',
                'nama_lengkap'   => $master?->donatur?->nama_lengkap ?: 'Donatur Baru',
                'tgl_dikenalkan' => $intro->tgl_dikirim,
                'sisa_hari_baru' => $sisaJumat,
                'sumber'         => $lastTx?->sumber_data ?: 'WEB',
                'bulan_donasi'   => $lastTx?->tanggal ? Carbon::parse($lastTx->tanggal)->format('Y-m') : '-',
                'catatan'        => "Masa uji {$fridaysPassed}/{$masaUjiJumat} Jumat (sisa {$sisaJumat} Jumat)",
                'catatan_crm'    => '',
            ];
        }

        return $results;
    }

    /**
     * 5. ALERT NOMOR DONATUR MATI: Donatur yang nomornya tercatat mati untuk ditindaklanjuti CRM meminta nomor baru.
     */
    public function getAlertNomorMatiList(): array
    {
        $deadMaster = MasterNomor::where('wa_aktif', false)
            ->with(['donatur' => function($q) {
                $q->with('transaksiSukses');
            }])
            ->get();

        $results = [];
        foreach ($deadMaster as $item) {
            $donatur = $item->donatur;
            if (!$donatur) continue;

            $totalDonasi = $donatur->transaksiSukses->sum('nominal');
            $donasiTerakhir = $donatur->transaksiSukses->sortByDesc('tanggal')->first()?->tanggal;

            $results[] = [
                'no_hp_lama'       => $item->no_hp,
                'donatur_id'       => $donatur->donatur_id,
                'nama_lengkap'     => $donatur->nama_lengkap,
                'total_donasi'     => $totalDonasi,
                'donasi_terakhir'  => $donasiTerakhir ? $donasiTerakhir->toDateString() : '-',
                'pic_crm'          => $donatur->pic_prospek ?: 'Staff CRM',
                'catatan'          => 'Nomor terdeteksi mati via WBS Pro. Hubungi donatur via email / media alternatif untuk pembaharuan nomor.',
            ];
        }

        return $results;
    }

    /**
     * ALUR F: Analitik donatur & RFM Harpa.
     */

    /**
     * Laporan Hitung Donatur: Evaluasi setiap donatur pada 3 sumbu terpisah.
     */
    public function getLaporanHitungDonatur(): array
    {
        $donaturs = MasterDonatur::realDonors()->with(['transaksiSukses', 'nomor'])->get();
        $activeBadges = DonorBadge::activeOrdered();

        $thAktifFreq = (int) HarpaSetting::get('threshold_aktif_min_freq', 1);
        $thLoyalFreq = (int) HarpaSetting::get('threshold_loyal_min_freq', 3);
        $thChampFreq = (int) HarpaSetting::get('threshold_champion_min_freq', 3);
        $thChampAmount = (float) HarpaSetting::get('threshold_champion_min_amount', 1000000);
        $thChampDays = (int) HarpaSetting::get('threshold_days_champion_vs_at_risk', 90);
        $thFreshDays = (int) HarpaSetting::get('threshold_days_fresh', 30);
        $thPotentialDays = (int) HarpaSetting::get('threshold_days_potential_vs_dormant', 180);
        $windowMonths = (int) HarpaSetting::get('window_rfm_months', 12);
        $refMonthRaw = trim((string) HarpaSetting::get('rfm_reference_month', ''));

        $refDate = Carbon::now()->endOfDay();
        if (preg_match('/^\d{4}-\d{2}$/', $refMonthRaw)) {
            try {
                $refDate = Carbon::createFromFormat('Y-m', $refMonthRaw)->endOfMonth()->endOfDay();
            } catch (\Throwable $e) {
                $refDate = Carbon::now()->endOfDay();
            }
        }
        $windowStart = $windowMonths > 0 ? $refDate->copy()->subMonths($windowMonths)->startOfDay() : null;

        $results = [];
        foreach ($donaturs as $d) {
            $transaksiAll = $d->transaksiSukses->filter(fn($tx) => Carbon::parse($tx->tanggal)->lte($refDate));
            $frekuensi = $transaksiAll->count();
            $totalDonasi = (float) $transaksiAll->sum('nominal');

            $rfmTx = $windowStart
                ? $transaksiAll->filter(fn($tx) => Carbon::parse($tx->tanggal)->gte($windowStart))
                : $transaksiAll;
            $rfmFreq = $rfmTx->count();
            $rfmTotal = (float) $rfmTx->sum('nominal');

            $latestTx = $transaksiAll->sortByDesc('tanggal')->first();
            $firstTx = $transaksiAll->sortBy('tanggal')->first();

            // Pastikan arah diffInDays selalu positif untuk tanggal masa lalu (kompatibel Carbon 3)
            $daysSinceLast = $latestTx
                ? (int) max(0, Carbon::parse($latestTx->tanggal)->startOfDay()->diffInDays($refDate->copy()->startOfDay(), false))
                : 9999;
            $daysSinceFirst = $firstTx
                ? (int) max(0, Carbon::parse($firstTx->tanggal)->startOfDay()->diffInDays($refDate->copy()->startOfDay(), false))
                : 9999;

            // 1. Sumbu Kategori (frekuensi donasi, baca dari Pengaturan Ambang)
            $kategori = ($frekuensi >= $thLoyalFreq)
                ? 'LOYAL'
                : (($frekuensi >= $thAktifFreq) ? 'AKTIF' : 'BARU');

            // 2. Sumbu Badge (baca satu sumber dari Master Badge Penghargaan)
            if ($totalDonasi > 0 && $activeBadges->isNotEmpty()) {
                $resolvedBadge = DonorBadge::resolveForStats($totalDonasi, $frekuensi, $activeBadges);
                $badge = strtoupper((string) ($resolvedBadge?->name ?: 'NONE'));
            } elseif ($totalDonasi >= 10000000) {
                $badge = 'PLATINUM';
            } elseif ($totalDonasi >= 2000000) {
                $badge = 'GOLD';
            } elseif ($totalDonasi > 0) {
                $badge = 'SILVER';
            } else {
                $badge = 'NONE';
            }

            // 3. Sumbu Segmen RFM (mengikuti jendela RFM & ambang di Pengaturan Ambang)
            if ($frekuensi == 0) {
                $segmenRfm = 'PROSPEK';
            } elseif ($rfmFreq >= $thChampFreq && $rfmTotal >= $thChampAmount) {
                $segmenRfm = ($daysSinceLast <= $thChampDays) ? 'CHAMPION' : 'HIGH VALUE AT RISK';
            } elseif ($rfmFreq >= $thLoyalFreq || ($rfmFreq >= 2 && $daysSinceLast <= $thChampDays)) {
                $segmenRfm = 'LOYAL';
            } elseif ($daysSinceFirst <= $thFreshDays) {
                $segmenRfm = 'FRESH';
            } elseif ($daysSinceLast <= $thPotentialDays) {
                $segmenRfm = 'POTENTIAL';
            } else {
                $segmenRfm = 'DORMANT';
            }

            $results[] = [
                'donatur_id'       => $d->donatur_id,
                'nama_lengkap'     => $d->nama_lengkap,
                'no_hp'            => $d->no_hp,
                'kategori'         => $kategori,
                'badge'            => $badge,
                'segmen_rfm'       => $segmenRfm,
                'frekuensi'        => $frekuensi,
                'total_donasi'     => $totalDonasi,
                'donasi_terakhir'  => $latestTx ? $latestTx->tanggal->toDateString() : '-',
                'days_since_last'  => $daysSinceLast < 9999 ? $daysSinceLast : '-',
            ];
        }

        return $results;
    }

    /**
     * Laporan Kohort Retensi Donatur per Bulan Donasi Pertama (dihitung per donatur unik, bukan per transaksi).
     */
    public function getLaporanKohort(): array
    {
        $donaturs = MasterDonatur::realDonors()->with('transaksiSukses')->get();
        $cohortGroups = [];

        foreach ($donaturs as $d) {
            $transaksi = $d->transaksiSukses->sortBy('tanggal');
            if ($transaksi->isEmpty()) continue;

            $firstDate = Carbon::parse($transaksi->first()->tanggal);
            $firstMonth = $firstDate->format('Y-m');
            if (!isset($cohortGroups[$firstMonth])) {
                $cohortGroups[$firstMonth] = [
                    'cohort_size' => 0,
                    'months'      => [],
                ];
            }
            $cohortGroups[$firstMonth]['cohort_size']++;

            // Hitung setiap donatur maksimal 1x per offset bulan (M+0 selalu <= 100%)
            $seenMonthOffsets = [];
            foreach ($transaksi as $tx) {
                $txDate = Carbon::parse($tx->tanggal);
                $diffMonths = (($txDate->year - $firstDate->year) * 12) + ($txDate->month - $firstDate->month);
                if ($diffMonths < 0) {
                    continue;
                }
                if (!isset($seenMonthOffsets[$diffMonths])) {
                    $seenMonthOffsets[$diffMonths] = true;
                    $cohortGroups[$firstMonth]['months'][$diffMonths] = ($cohortGroups[$firstMonth]['months'][$diffMonths] ?? 0) + 1;
                }
            }
        }

        krsort($cohortGroups);
        return array_slice($cohortGroups, 0, 12, true);
    }

    /**
     * Laporan Donatur Tak Baca (Donasi dalam periode, pernah dikirimi blast, tapi tidak pernah membaca blast Everpro).
     */
    public function getLaporanDonaturTakBaca(?string $startDate = null, ?string $endDate = null): array
    {
        $blastStartDate = (string) HarpaSetting::get('blast_start_date', '2026-06-12');
        $startDate = $startDate ?: $blastStartDate;
        if ($startDate < $blastStartDate) {
            $startDate = $blastStartDate;
        }
        $endDate = $endDate ?: now()->toDateString();

        // Cari transaksi dalam rentang tanggal
        $txList = TransaksiDonasi::where('status_bayar', 'success')
            ->whereBetween('tanggal', [$startDate, $endDate])
            ->with(['donatur', 'donatur.nomor'])
            ->get();

        $donaturIds = $txList->pluck('donatur_id')->unique();
        $results = [];

        foreach ($donaturIds as $did) {
            $d = MasterDonatur::realDonors()->with(['transaksiSukses', 'nomor'])->find($did);
            if (!$d) continue;

            $phones = $d->nomor->pluck('no_hp')->all();
            if ($d->no_hp) $phones[] = $d->no_hp;
            $phones = array_values(array_unique(array_filter($phones)));
            if (empty($phones)) continue;

            // Hanya sertakan donatur yang benar-benar pernah dikirimi blast dalam periode lacak
            $blastQuery = RawBlast::whereIn('receiver_number', $phones)
                ->whereBetween('timestamp_blast', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
            $totalBlast = (clone $blastQuery)->count();
            if ($totalBlast === 0) {
                continue;
            }

            // Cek apakah pernah baca blast
            $readCount = (clone $blastQuery)
                ->where('status', 'READ')
                ->count();

            if ($readCount === 0) {
                $firstDonasi = $d->transaksiSukses->sortBy('tanggal')->first()?->tanggal;
                $firstDonasiStr = $firstDonasi ? Carbon::parse($firstDonasi)->toDateString() : $startDate;
                $lastDonasi = $d->transaksiSukses->sortByDesc('tanggal')->first()?->tanggal;

                $results[] = [
                    'donatur_id'       => $d->donatur_id,
                    'nama_lengkap'     => $d->nama_lengkap,
                    'no_hp'            => $d->no_hp,
                    'total_donasi'     => $d->transaksiSukses->sum('nominal'),
                    'frekuensi'        => $d->transaksiSukses->count(),
                    'donasi_terakhir'  => $lastDonasi ? Carbon::parse($lastDonasi)->toDateString() : '-',
                    'total_blast'      => $totalBlast,
                    'read_blast'       => 0,
                    'catatan'          => "Berdonasi sejak {$firstDonasiStr}, dikirimi {$totalBlast}x blast, belum pernah membuka pesan.",
                ];
            }
        }

        return $results;
    }

    /**
     * Sinkronisasi data donasi dari tabel donations (website live) ke Harpa Data Engine.
     */
    public function syncFromWebDonations(): int
    {
        $this->ensureNormalizedSchema();
        $hasDonorIdCol = Schema::hasColumn('users', 'donor_id');
        $hasTxPayViaCol = Schema::hasColumn('transaksi_donasi', 'payment_via_id');

        $webDonations = \App\Models\Donation::with('user')
            ->whereIn('payment_status', ['Success', 'success', 'verified', 'paid'])
            ->get();
        $paymentVias = PaymentVia::all(['id', 'name', 'provider']);

        $synced = 0;
        foreach ($webDonations as $d) {
            $invId = $d->transaction_id ?: ('WEB-' . $d->id);
            if (TransaksiDonasi::where('donasi_id', $invId)->exists()) {
                continue;
            }

            $rawPhone = (string) ($d->donor_phone ?: ($d->user?->phone ?: ''));
            $norm = $rawPhone !== '' ? MasterNomor::normalize($rawPhone) : ['number' => null];
            $cleanPhone = $norm['number'] ?? null;

            $donorName = $d->donor_name ?: ($d->user?->name ?: 'Hamba Allah');

            $donatur = null;
            if ($d->user && !empty($d->user->donor_id) && $this->isRealDonaturId($d->user->donor_id)) {
                $donatur = MasterDonatur::find($d->user->donor_id);
            }
            if (!$donatur && $cleanPhone) {
                $masterNomor = MasterNomor::find($cleanPhone);
                if ($masterNomor && $masterNomor->donatur_id) {
                    $donatur = MasterDonatur::find($masterNomor->donatur_id);
                }
            }

            if (!$donatur) {
                $newId = MasterDonatur::generateNextId();

                $donatur = MasterDonatur::create([
                    'donatur_id'       => $newId,
                    'no_hp'            => $cleanPhone ?: null,
                    'nama_lengkap'     => $donorName,
                    'email'            => $d->donor_email ?: ($d->user?->email ?? null),
                    'tgl_registrasi'   => $d->created_at ? $d->created_at->toDateString() : now()->toDateString(),
                    'sumber_informasi' => $d->source ?: 'Website Donasi',
                    'pic_prospek'      => $d->pic ?: 'Staff CRM',
                    'is_aktif'         => true,
                ]);

                if ($cleanPhone) {
                    MasterNomor::firstOrCreate(
                        ['no_hp' => $cleanPhone],
                        [
                            'donatur_id'   => $newId,
                            'status_nomor' => 'aktif',
                            'wa_aktif'     => true,
                            'tgl_catat'    => now()->toDateString(),
                        ]
                    );
                }
            }

            if ($hasDonorIdCol && $d->user && empty($d->user->donor_id) && $this->isRealDonaturId($donatur->donatur_id)) {
                $d->user->update(['donor_id' => $donatur->donatur_id]);
            }

            $viaText = $d->bank ?: ($d->payment_method ?: 'TRANSFER');
            $paymentViaId = $d->payment_via_id ?: $this->resolvePaymentViaId($viaText, $paymentVias);

            $txData = [
                'donasi_id'          => $invId,
                'donatur_id'         => $donatur->donatur_id,
                'no_hp_input'        => $cleanPhone,
                'campaign_id'        => $d->campaign_id,
                'campaign_title_raw' => $d->campaign?->title ?: 'Kampanye Harpa',
                'tanggal'            => $d->created_at ? $d->created_at->toDateString() : now()->toDateString(),
                'jam'                => $d->created_at ? $d->created_at->toTimeString() : '00:00:00',
                'nominal'            => (float)$d->amount,
                'kode_unik'          => 0,
                'total'              => (float)$d->amount,
                'via_bayar'          => $viaText,
                'status_bayar'       => 'success',
                'sumber_data'        => $d->source ?: 'WEB',
            ];
            if ($hasTxPayViaCol) {
                $txData['payment_via_id'] = $paymentViaId;
            }
            TransaksiDonasi::create($txData);

            $synced++;
        }

        return $synced;
    }

    /**
     * Laporan Minta Nomor Baru (Donatur bernilai tinggi yang nomor WA-nya mati/tidak valid).
     * Sesuai sheet MINTA_NOMOR_BARU di HARPA_ANALITIK.
     */
    public function getLaporanMintaNomorBaru(?float $minDonasi = null, ?string $search = null): array
    {
        $deadNumbers = MasterNomor::where('wa_aktif', false)
            ->orWhereIn('status_nomor', ['salah', 'DEAD', 'INVALID', 'NOT_WA', 'TIDAK_AKTIF'])
            ->with(['donatur' => function($q) {
                $q->with('transaksiSukses');
            }])
            ->get();

        $rows = [];
        $totalTakTerjangkau = 0;
        $totalRecovered = 0;

        foreach ($deadNumbers as $item) {
            $donatur = $item->donatur;
            if (!$donatur) continue;

            $transaksi = $donatur->transaksiSukses;
            $totalDonasi = (float) $transaksi->sum('nominal');
            $frekuensi = $transaksi->count();

            if ($minDonasi !== null && $totalDonasi < $minDonasi) {
                continue;
            }

            if ($search) {
                $s = strtolower($search);
                if (
                    strpos(strtolower($donatur->nama_lengkap), $s) === false &&
                    strpos(strtolower($donatur->donatur_id), $s) === false &&
                    strpos((string)$item->no_hp, $s) === false
                ) {
                    continue;
                }
            }

            $donasiTerakhir = $transaksi->sortByDesc('tanggal')->first()?->tanggal;
            $hasRecovered = !empty($donatur->no_hp) && $donatur->no_hp !== $item->no_hp;

            if ($hasRecovered) {
                $totalRecovered++;
            } else {
                $totalTakTerjangkau += $totalDonasi;
            }

            $rows[] = [
                'no_hp_lama'       => $item->no_hp,
                'donatur_id'       => $donatur->donatur_id,
                'nama_lengkap'     => $donatur->nama_lengkap,
                'total_donasi'     => $totalDonasi,
                'frekuensi'        => $frekuensi,
                'donasi_terakhir'  => $donasiTerakhir ? Carbon::parse($donasiTerakhir)->toDateString() : '-',
                'nomor_baru'       => $hasRecovered ? $donatur->no_hp : '',
                'pic_crm'          => $donatur->pic_prospek ?: 'Staff CRM',
                'status_wa'        => $item->status_nomor ?: 'DEAD',
                'catatan'          => $item->catatan ?: 'Nomor mati hasil validasi WBS Pro',
                'is_recovered'     => $hasRecovered,
            ];
        }

        usort($rows, function ($a, $b) {
            return $b['total_donasi'] <=> $a['total_donasi'];
        });

        return [
            'items'                => $rows,
            'total_tak_terjangkau' => $totalTakTerjangkau,
            'total_donatur'        => count($rows),
            'total_recovered'      => $totalRecovered,
        ];
    }

    /**
     * Laporan Tracking Bulanan (12 Bulan Jan-Des per donatur).
     * Sesuai sheet tracking_bulanan di HARPA_ANALITIK.
     */
    public function getLaporanTrackingBulanan(?int $year = null, ?string $search = null): array
    {
        $year = $year ?: (int) date('Y');

        $isSqlite = DB::connection()->getDriverName() === 'sqlite';
        $yearExpr = $isSqlite ? "DISTINCT STRFTIME('%Y', tanggal) as yr" : "DISTINCT YEAR(tanggal) as yr";

        $availableYears = TransaksiDonasi::selectRaw($yearExpr)
            ->whereNotNull('tanggal')
            ->pluck('yr')
            ->map(fn($y) => (int)$y)
            ->filter(fn($y) => $y > 2000)
            ->sortDesc()
            ->values()
            ->all();

        if (empty($availableYears)) {
            $availableYears = [$year, $year - 1];
        }

        $activeBadges = DonorBadge::activeOrdered();
        $thAktifFreq = (int) HarpaSetting::get('threshold_aktif_min_freq', 1);
        $thLoyalFreq = (int) HarpaSetting::get('threshold_loyal_min_freq', 3);

        $donaturs = MasterDonatur::realDonors()->with(['transaksiSukses' => function($q) use ($year) {
            $q->whereYear('tanggal', $year);
        }])->get();

        $rows = [];
        $monthlyTotals = array_fill(1, 12, 0.0);
        $grandTotal = 0.0;
        $activeDonors = 0;

        foreach ($donaturs as $d) {
            $txYear = $d->transaksiSukses;
            if ($txYear->isEmpty()) {
                continue;
            }

            if ($search) {
                $s = strtolower($search);
                if (
                    strpos(strtolower($d->nama_lengkap), $s) === false &&
                    strpos(strtolower($d->donatur_id), $s) === false
                ) {
                    continue;
                }
            }

            $monthly = array_fill(1, 12, 0.0);
            foreach ($txYear as $tx) {
                $m = (int) Carbon::parse($tx->tanggal)->format('n');
                $monthly[$m] += (float) $tx->nominal;
                $monthlyTotals[$m] += (float) $tx->nominal;
            }

            $totalYear = array_sum($monthly);
            $freqYear = $txYear->count();
            $avgYear = $freqYear > 0 ? ($totalYear / $freqYear) : 0;
            $grandTotal += $totalYear;
            $activeDonors++;

            $kategori = ($freqYear >= $thLoyalFreq)
                ? 'LOYAL'
                : (($freqYear >= $thAktifFreq) ? 'AKTIF' : 'BARU');
            if ($totalYear > 0 && $activeBadges->isNotEmpty()) {
                $resolvedBadge = DonorBadge::resolveForStats($totalYear, $freqYear, $activeBadges);
                $badge = strtoupper((string) ($resolvedBadge?->name ?: 'NONE'));
            } elseif ($totalYear >= 10000000) {
                $badge = 'PLATINUM';
            } elseif ($totalYear >= 2000000) {
                $badge = 'GOLD';
            } elseif ($totalYear > 0) {
                $badge = 'SILVER';
            } else {
                $badge = 'NONE';
            }

            $rows[] = [
                'donatur_id'   => $d->donatur_id,
                'nama_lengkap' => $d->nama_lengkap,
                'monthly'      => $monthly,
                'total'        => $totalYear,
                'frekuensi'    => $freqYear,
                'rata_rata'    => $avgYear,
                'kategori'     => $kategori,
                'badge'        => $badge,
            ];
        }

        usort($rows, function ($a, $b) {
            return $b['total'] <=> $a['total'];
        });

        $bestMonth = 1;
        $maxMonthVal = 0.0;
        foreach ($monthlyTotals as $m => $val) {
            if ($val > $maxMonthVal) {
                $maxMonthVal = $val;
                $bestMonth = $m;
            }
        }

        return [
            'year'            => $year,
            'available_years' => $availableYears,
            'items'           => $rows,
            'monthly_totals'  => $monthlyTotals,
            'grand_total'     => $grandTotal,
            'active_donors'   => $activeDonors,
            'best_month'      => $bestMonth,
            'best_month_val'  => $maxMonthVal,
        ];
    }

    /**
     * Laporan Tracking Jumat Mingguan (J1-J5 disandingkan dengan evaluasi blast Everpro).
     * Sesuai sheet tracking_jumat di HARPA_ANALITIK.
     */
    public function getLaporanTrackingJumat(?int $year = null, ?int $month = null, ?string $search = null): array
    {
        $year = $year ?: (int) date('Y');
        $month = $month ?: (int) date('m');

        $fridays = [];
        $dt = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $daysInMonth = $dt->daysInMonth;

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $cur = Carbon::createFromDate($year, $month, $day);
            if ($cur->isFriday()) {
                $fridays[] = $day;
            }
        }

        // Kelompokkan setiap tanggal ke hari Jumat terdekat; bulan dengan 4 Jumat tidak memiliki J5
        $fridayCount = count($fridays);
        $ranges = [];
        for ($i = 0; $i < $fridayCount; $i++) {
            $prevMid = $i === 0 ? 1 : (int) floor(($fridays[$i - 1] + $fridays[$i]) / 2) + 1;
            $nextMid = $i === $fridayCount - 1 ? $daysInMonth : (int) floor(($fridays[$i] + $fridays[$i + 1]) / 2);
            $ranges[$i + 1] = ['start' => $prevMid, 'end' => $nextMid];
        }

        $donaturs = MasterDonatur::realDonors()->with(['transaksiSukses' => function($q) use ($year, $month) {
            $q->whereYear('tanggal', $year)->whereMonth('tanggal', $month);
        }, 'nomor'])->get();

        $rows = [];
        $jumatTotals = [1 => 0.0, 2 => 0.0, 3 => 0.0, 4 => 0.0, 5 => 0.0];
        $grandTotalMonth = 0.0;
        $grandTotalEverpro = 0.0;
        $grandTotalOrganik = 0.0;
        $totalBlastAll = 0;
        $totalReadAll = 0;

        $startDateStr = Carbon::createFromDate($year, $month, 1)->toDateString();
        $endDateStr = Carbon::createFromDate($year, $month, $daysInMonth)->toDateString();

        foreach ($donaturs as $d) {
            $txMonth = $d->transaksiSukses;
            if ($txMonth->isEmpty()) {
                continue;
            }

            if ($search) {
                $s = strtolower($search);
                if (
                    strpos(strtolower($d->nama_lengkap), $s) === false &&
                    strpos(strtolower($d->donatur_id), $s) === false
                ) {
                    continue;
                }
            }

            $jNominal = [1 => 0.0, 2 => 0.0, 3 => 0.0, 4 => 0.0, 5 => 0.0];
            $everproNominal = 0.0;
            $organikNominal = 0.0;
            foreach ($txMonth as $tx) {
                $day = (int) Carbon::parse($tx->tanggal)->format('j');
                $matchedJ = $fridayCount;
                $bestDist = 999;
                foreach ($fridays as $fIdx => $fDay) {
                    $dist = abs($day - $fDay);
                    if ($dist < $bestDist) {
                        $bestDist = $dist;
                        $matchedJ = $fIdx + 1;
                    }
                }
                $amt = (float) $tx->nominal;
                $jNominal[$matchedJ] += $amt;
                $jumatTotals[$matchedJ] += $amt;
                $conv = strtolower((string) ($tx->channel_konversi ?? ''));
                if ($conv === 'everpro' || str_contains($conv, 'blast')) {
                    $everproNominal += $amt;
                } else {
                    $organikNominal += $amt;
                }
            }

            $totalBulan = array_sum($jNominal);
            $grandTotalMonth += $totalBulan;
            $grandTotalEverpro += $everproNominal;
            $grandTotalOrganik += $organikNominal;

            $phones = $d->nomor->pluck('no_hp')->all();
            if ($d->no_hp) $phones[] = $d->no_hp;
            $phones = array_unique(array_filter($phones));

            $blastList = RawBlast::whereIn('receiver_number', $phones)
                ->whereBetween('timestamp_blast', [$startDateStr . ' 00:00:00', $endDateStr . ' 23:59:59'])
                ->get();

            $jmlBlast = $blastList->count();
            $jmlRead = $blastList->where('status', 'READ')->count();
            $statusTerakhir = $blastList->sortByDesc('timestamp_blast')->first()?->status ?: '-';

            $totalBlastAll += $jmlBlast;
            $totalReadAll += $jmlRead;

            $rows[] = [
                'donatur_id'      => $d->donatur_id,
                'nama_lengkap'    => $d->nama_lengkap,
                'j1'              => $jNominal[1],
                'j2'              => $jNominal[2],
                'j3'              => $jNominal[3],
                'j4'              => $jNominal[4],
                'j5'              => $jNominal[5],
                'total_bulan'     => $totalBulan,
                'everpro_total'   => $everproNominal,
                'organik_total'   => $organikNominal,
                'jml_blast'       => $jmlBlast,
                'jml_read'        => $jmlRead,
                'status_terakhir' => $statusTerakhir,
                'catatan_crm'     => $d->catatan ?: '-',
            ];
        }

        usort($rows, function ($a, $b) {
            return $b['total_bulan'] <=> $a['total_bulan'];
        });

        $bestJ = 1;
        $maxJVal = 0.0;
        foreach ($jumatTotals as $j => $val) {
            if ($val > $maxJVal) {
                $maxJVal = $val;
                $bestJ = $j;
            }
        }

        $readRate = $totalBlastAll > 0 ? round(($totalReadAll / $totalBlastAll) * 100, 1) : 0;

        return [
            'year'                => $year,
            'month'               => $month,
            'fridays'             => $fridays,
            'ranges'              => $ranges,
            'items'               => $rows,
            'jumat_totals'        => $jumatTotals,
            'grand_total'         => $grandTotalMonth,
            'grand_total_everpro' => $grandTotalEverpro,
            'grand_total_organik' => $grandTotalOrganik,
            'best_jumat'          => $bestJ,
            'best_jumat_val'   => $maxJVal,
            'total_blast'      => $totalBlastAll,
            'total_read'       => $totalReadAll,
            'read_rate'        => $readRate,
        ];
    }

    /**
     * Sinkronisasi batch donatur & transaksi ke tabel users & donations tanpa N+1 query atau bcrypt per baris.
     */
    public function syncHarpaBatchToWeb(array $rows, $allCampaigns): array
    {
        if (empty($rows)) {
            return [
                'synced_donors'     => 0,
                'added_donors'      => 0,
                'updated_donors'    => 0,
                'skipped_donors'    => 0,
                'synced_donations'  => 0,
                'skipped_donations' => 0,
            ];
        }

        $this->ensureNormalizedSchema();
        $hasDonorIdCol = Schema::hasColumn('users', 'donor_id');
        $hasCanLoginCol = Schema::hasColumn('users', 'can_login');
        $hasDonPayViaCol = Schema::hasColumn('donations', 'payment_via_id');
        $hasIsImportedCol = Schema::hasColumn('donations', 'is_imported');

        DB::disableQueryLog();
        $now = now();
        $nowStr = $now->toDateTimeString();

        $paymentVias = PaymentVia::all(['id', 'name', 'provider']);

        // Preload semua record donatur di tabel users (role = user)
        $usersByPhone = [];
        $usersByEmail = [];
        $usersByDonorId = [];
        $userSelectCols = $hasDonorIdCol ? ['id', 'name', 'phone', 'email', 'donor_id'] : ['id', 'name', 'phone', 'email'];
        foreach (DB::table('users')->select($userSelectCols)->where('role', 'user')->get() as $u) {
            if ($hasDonorIdCol && !empty($u->donor_id)) {
                $usersByDonorId[$u->donor_id] = $u;
            }
            if (!empty($u->phone)) {
                $usersByPhone[$u->phone] = $u;
                if (str_starts_with($u->phone, '62')) {
                    $usersByPhone['0' . substr($u->phone, 2)] = $u;
                } elseif (str_starts_with($u->phone, '0')) {
                    $usersByPhone['62' . substr($u->phone, 1)] = $u;
                }
            }
            if (!empty($u->email)) {
                $usersByEmail[strtolower($u->email)] = $u;
            }
        }

        $takenEmails = [];
        foreach (DB::table('users')->whereNotNull('email')->pluck('email') as $em) {
            $takenEmails[strtolower($em)] = true;
        }

        $placeholderHash = bcrypt(Str::random(32));
        $addedDonorsCount = 0;
        $updatedUserIds = [];
        $skippedUserIds = [];
        $skippedSystemCount = 0;
        $insertedDonationsCount = 0;
        $skippedDonationsCount = 0;

        foreach (array_chunk($rows, 2000) as $syncChunk) {
            $pendingNewUsers = [];
            $pendingUserUpdates = [];
            $preparedRows = [];

            foreach ($syncChunk as $row) {
                $donaturId = $row['donatur_id'] ?? null;

                // Jangan pernah menjadikan penanda sistem TANPA-NOMOR atau DNR-ERR sebagai donatur di List Donatur
                if (in_array(strtoupper(trim((string) $donaturId)), ['TANPA-NOMOR', 'DNR-ERR'], true)) {
                    $skippedSystemCount++;
                    continue;
                }

                $rawPhone = (string)($row['phone'] ?? '');
                $cleanPhone = null;
                if ($rawPhone !== '') {
                    $norm = MasterNomor::normalize($rawPhone);
                    $cleanPhone = $norm['number'];
                    if (!$cleanPhone && preg_match('/^[0-9]+$/', $rawPhone)) {
                        $cleanPhone = $rawPhone;
                        if (str_starts_with($cleanPhone, '620')) {
                            $cleanPhone = preg_replace('/^620+/', '62', $cleanPhone);
                        } elseif (str_starts_with($cleanPhone, '0')) {
                            $cleanPhone = '62' . substr($cleanPhone, 1);
                        } elseif (str_starts_with($cleanPhone, '8')) {
                            $cleanPhone = '62' . $cleanPhone;
                        }
                    }
                }

                $rawEmail = $row['email'] ?? null;
                $cleanEmail = !empty($rawEmail) && filter_var(trim((string)$rawEmail), FILTER_VALIDATE_EMAIL)
                    ? strtolower(trim((string)$rawEmail))
                    : null;

                // Lewati jika tidak punya identitas nomor HP/email/DNR valid
                if (!$cleanPhone && !$cleanEmail && !$this->isRealDonaturId($donaturId)) {
                    $skippedSystemCount++;
                    continue;
                }

                $rawName = (string)($row['name'] ?? 'Donatur');
                $cleanName = !empty($rawName) && !in_array(strtoupper(trim($rawName)), ['TOTAL', 'NO', 'NAMA', 'DONATUR', 'TANPA-NOMOR', 'DNR-ERR'])
                    ? trim($rawName)
                    : 'Donatur';

                $user = null;
                if ($this->isRealDonaturId($donaturId) && isset($usersByDonorId[$donaturId])) {
                    $user = $usersByDonorId[$donaturId];
                } elseif ($cleanPhone && isset($usersByPhone[$cleanPhone])) {
                    $user = $usersByPhone[$cleanPhone];
                } elseif ($cleanPhone && str_starts_with($cleanPhone, '62') && isset($usersByPhone['0' . substr($cleanPhone, 2)])) {
                    $user = $usersByPhone['0' . substr($cleanPhone, 2)];
                } elseif ($cleanEmail && isset($usersByEmail[$cleanEmail])) {
                    $user = $usersByEmail[$cleanEmail];
                }

                $pendingEmail = null;
                $resolvedName = $cleanName;
                if ($user) {
                    // Jangan menimpa data yang sudah diisi/diubah tim di List Donatur; hanya lengkapi field yang kosong
                    $updates = [];
                    if ((empty($user->name) || $user->name === 'Donatur') && $cleanName !== 'Donatur') {
                        $user->name = $cleanName;
                        $updates['name'] = $cleanName;
                    }
                    if (empty($user->phone) && $cleanPhone) {
                        $user->phone = $cleanPhone;
                        $updates['phone'] = $cleanPhone;
                    }
                    if (empty($user->email) && $cleanEmail && !isset($takenEmails[$cleanEmail])) {
                        $user->email = $cleanEmail;
                        $updates['email'] = $cleanEmail;
                        $takenEmails[$cleanEmail] = true;
                        $usersByEmail[$cleanEmail] = $user;
                    }
                    if ($hasDonorIdCol && empty($user->donor_id) && $this->isRealDonaturId($donaturId)) {
                        $user->donor_id = $donaturId;
                        $updates['donor_id'] = $donaturId;
                        $usersByDonorId[$donaturId] = $user;
                    }
                    if (!empty($updates)) {
                        $updates['updated_at'] = $nowStr;
                        $pendingUserUpdates[$user->id] = array_merge($pendingUserUpdates[$user->id] ?? [], $updates);
                        $updatedUserIds[$user->id] = true;
                    } else {
                        $skippedUserIds[$user->id] = true;
                    }
                    $resolvedName = $user->name;
                } else {
                    $pendingKey = $cleanPhone ?: ($cleanEmail ?: 'dnr:' . $donaturId);
                    if (!isset($pendingNewUsers[$pendingKey])) {
                        $safeEmail = $cleanEmail;
                        if (!$safeEmail || isset($takenEmails[$safeEmail])) {
                            $baseSeed = $cleanPhone ?: ($donaturId ? strtolower($donaturId) : Str::random(8));
                            $safeEmail = 'donor_' . $baseSeed . '@donor.harpa.id';
                            while (isset($takenEmails[$safeEmail])) {
                                $safeEmail = 'donor_' . $baseSeed . '_' . rand(100, 999) . '@donor.harpa.id';
                            }
                        }
                        $takenEmails[$safeEmail] = true;

                        $createdAt = !empty($row['tanggal']) ? ($row['tanggal'] . ' 00:00:00') : $nowStr;

                        $newUserPayload = [
                            'name'        => $cleanName,
                            'phone'       => $cleanPhone ?: null,
                            'email'       => $safeEmail,
                            'password'    => $placeholderHash,
                            'role'        => 'user',
                            'segment'     => 'Recent Donors',
                            'source_info' => 'Sistem Data Harpa (' . ($row['source'] ?? 'HARPA') . ')',
                            'created_at'  => $createdAt,
                            'updated_at'  => $nowStr,
                        ];
                        if ($hasCanLoginCol) {
                            // Bukan akun login: tidak bisa dipakai login dan tidak tampil di Kelola Pengguna staf
                            $newUserPayload['can_login'] = false;
                        }
                        if ($hasDonorIdCol) {
                            $newUserPayload['donor_id'] = $this->isRealDonaturId($donaturId) ? $donaturId : null;
                        }
                        $pendingNewUsers[$pendingKey] = $newUserPayload;
                    }
                    $pendingEmail = $pendingNewUsers[$pendingKey]['email'];
                    $resolvedName = $pendingNewUsers[$pendingKey]['name'];
                }

                $preparedRows[] = [
                    'amount'         => (float)($row['amount'] ?? 0),
                    'donasi_id'      => $row['donasi_id'] ?? null,
                    'campaign_id'    => $row['campaign_id'] ?? null,
                    'tanggal'        => $row['tanggal'] ?? null,
                    'jam'            => $row['jam'] ?? null,
                    'status_bayar'   => $row['status_bayar'] ?? 'success',
                    'via_bayar'      => $row['via_bayar'] ?: 'Transfer Bank',
                    'payment_via_id' => $row['payment_via_id'] ?? $this->resolvePaymentViaId($row['via_bayar'] ?? null, $paymentVias),
                    'source'         => $row['source'] ?? 'HARPA',
                    'donatur_id'     => $donaturId,
                    'user_id'        => $user?->id,
                    'pending_email'  => $pendingEmail,
                    'donor_name'     => $resolvedName,
                    'clean_phone'    => $cleanPhone,
                    'clean_email'    => $cleanEmail,
                ];
            }

            DB::beginTransaction();
            try {
                foreach ($pendingUserUpdates as $uid => $uData) {
                    DB::table('users')->where('id', $uid)->update($uData);
                }

                $newUserIdsByEmail = [];
                if (!empty($pendingNewUsers)) {
                    $newUserValues = array_values($pendingNewUsers);
                    $addedDonorsCount += count($newUserValues);
                    foreach (array_chunk($newUserValues, 500) as $chunk) {
                        DB::table('users')->insert($chunk);
                    }
                    $insertedEmails = array_column($newUserValues, 'email');
                    foreach (array_chunk($insertedEmails, 500) as $emailChunk) {
                        foreach (DB::table('users')->select($userSelectCols)->whereIn('email', $emailChunk)->get() as $nu) {
                            $emLower = strtolower($nu->email);
                            $newUserIdsByEmail[$emLower] = $nu->id;
                            $usersByEmail[$emLower] = $nu;
                            if ($hasDonorIdCol && !empty($nu->donor_id)) {
                                $usersByDonorId[$nu->donor_id] = $nu;
                            }
                            if (!empty($nu->phone)) {
                                $usersByPhone[$nu->phone] = $nu;
                                if (str_starts_with($nu->phone, '62')) {
                                    $usersByPhone['0' . substr($nu->phone, 2)] = $nu;
                                }
                            }
                        }
                    }
                }
                unset($pendingNewUsers, $pendingUserUpdates);

                // Batch insert donations (tanpa fallback ke Bantu Zhulfan; tandai is_imported = true)
                $allDonasiIds = array_values(array_filter(array_column($preparedRows, 'donasi_id')));
                $existingDonationTxIds = [];
                foreach (array_chunk($allDonasiIds, 500) as $idChunk) {
                    foreach (DB::table('donations')->whereIn('transaction_id', $idChunk)->pluck('transaction_id') as $tid) {
                        $existingDonationTxIds[$tid] = true;
                    }
                }

                $donationInserts = [];
                foreach ($preparedRows as $item) {
                    $amount = $item['amount'];
                    $donasiId = $item['donasi_id'];
                    if ($amount <= 0 || !$donasiId || isset($existingDonationTxIds[$donasiId])) {
                        if ($donasiId && isset($existingDonationTxIds[$donasiId])) {
                            $skippedDonationsCount++;
                        }
                        continue;
                    }
                    $existingDonationTxIds[$donasiId] = true;

                    $userId = $item['user_id'] ?? ($item['pending_email'] ? ($newUserIdsByEmail[strtolower($item['pending_email'])] ?? null) : null);
                    // Jangan pernah menempelkan campaign default (Bantu Zhulfan); biarkan null bila belum dipetakan di Papan Kerja
                    $targetCampaignId = $item['campaign_id'] ?: null;
                    $donationDateStr = !empty($item['tanggal'])
                        ? ($item['tanggal'] . ' ' . ($item['jam'] ?: '00:00:00'))
                        : $nowStr;

                    $statusRaw = strtolower((string)$item['status_bayar']);
                    $paymentStatus = in_array($statusRaw, ['waiting', 'pending', '0', 'menunggu']) ? 'Pending' : 'Success';
                    $donaturId = $item['donatur_id'];
                    $source = $item['source'];

                    $donRow = [
                        'campaign_id'    => $targetCampaignId,
                        'user_id'        => $userId,
                        'donor_name'     => $item['donor_name'],
                        'donor_phone'    => $item['clean_phone'],
                        'donor_email'    => $item['clean_email'],
                        'amount'         => $amount,
                        'payment_status' => $paymentStatus,
                        'payment_method' => $item['via_bayar'],
                        'bank'           => $item['via_bayar'],
                        'donation_date'  => $donationDateStr,
                        'transaction_id' => $donasiId,
                        'notes'          => "Impor Data Harpa ({$source})" . ($donaturId ? " [{$donaturId}]" : ""),
                        'created_at'     => $nowStr,
                        'updated_at'     => $nowStr,
                    ];
                    if ($hasIsImportedCol) {
                        $donRow['is_imported'] = true;
                    }
                    if ($hasDonPayViaCol) {
                        $donRow['payment_via_id'] = $item['payment_via_id'];
                    }
                    $donationInserts[] = $donRow;
                    $insertedDonationsCount++;

                    if (count($donationInserts) >= 500) {
                        DB::table('donations')->insert($donationInserts);
                        $donationInserts = [];
                    }
                }

                if (!empty($donationInserts)) {
                    DB::table('donations')->insert($donationInserts);
                }
                unset($donationInserts, $existingDonationTxIds, $allDonasiIds);

                DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                throw $e;
            }
            unset($preparedRows, $newUserIdsByEmail);
        }

        // Pastikan user yang ter-update tidak ikut terhitung di skipped
        foreach (array_keys($updatedUserIds) as $uid) {
            unset($skippedUserIds[$uid]);
        }

        return [
            'synced_donors'     => $addedDonorsCount + count($updatedUserIds),
            'added_donors'      => $addedDonorsCount,
            'updated_donors'    => count($updatedUserIds),
            'skipped_donors'    => count($skippedUserIds) + $skippedSystemCount,
            'synced_donations'  => $insertedDonationsCount,
            'skipped_donations' => $skippedDonationsCount,
        ];
    }

    /**
     * Hubungkan dan sinkronkan donatur & transaksi dari Sistem Data Harpa ke tabel User (List Donatur) & Donation.
     */
    public function syncHarpaRecordToWeb(
        string $name,
        ?string $phone,
        ?string $email = null,
        ?int $campaignId = null,
        float $amount = 0,
        ?string $tanggal = null,
        ?string $jam = null,
        ?string $viaBayar = null,
        ?string $statusBayar = 'success',
        string $source = 'HARPA',
        ?string $donasiId = null,
        ?string $donaturId = null,
        ?int $paymentViaId = null
    ): array {
        $this->ensureNormalizedSchema();
        $hasDonorIdCol = Schema::hasColumn('users', 'donor_id');
        $hasCanLoginCol = Schema::hasColumn('users', 'can_login');
        $hasIsImportedCol = Schema::hasColumn('donations', 'is_imported');

        if (in_array(strtoupper(trim((string) $donaturId)), ['TANPA-NOMOR', 'DNR-ERR'], true)) {
            return ['user' => null, 'donation' => null];
        }

        // 1. Bersihkan & Normalisasi Nomor HP
        $cleanPhone = null;
        if (!empty($phone)) {
            $norm = MasterNomor::normalize($phone);
            $cleanPhone = $norm['number'];
            if (!$cleanPhone && preg_match('/^[0-9]+$/', $phone)) {
                $cleanPhone = $phone;
                if (str_starts_with($cleanPhone, '0')) {
                    $cleanPhone = '62' . substr($cleanPhone, 1);
                } elseif (str_starts_with($cleanPhone, '8')) {
                    $cleanPhone = '62' . $cleanPhone;
                }
            }
        }

        $cleanEmail = !empty($email) && filter_var(trim($email), FILTER_VALIDATE_EMAIL) ? strtolower(trim($email)) : null;

        // 2. Cari existing User (role = user)
        $user = null;
        if ($cleanPhone) {
            $user = User::where('role', 'user')
                ->where(function($q) use ($cleanPhone) {
                    $q->where('phone', $cleanPhone)
                      ->orWhere('phone', '0' . substr($cleanPhone, 2));
                })->first();
        }

        if (!$user && $cleanEmail) {
            $user = User::where('email', $cleanEmail)->first();
        }

        $cleanName = !empty($name) && !in_array(strtoupper(trim($name)), ['TOTAL', 'NO', 'NAMA', 'DONATUR']) ? trim($name) : 'Donatur';

        // Jika belum ada user, buat user baru untuk List Donatur
        if (!$user) {
            $safeEmail = $cleanEmail;
            if (!$safeEmail) {
                $baseSeed = $cleanPhone ?: ($donaturId ? strtolower($donaturId) : Str::random(8));
                $safeEmail = 'donor_' . $baseSeed . '@donor.harpa.id';
                if (User::where('email', $safeEmail)->exists()) {
                    $safeEmail = 'donor_' . $baseSeed . '_' . rand(100, 999) . '@donor.harpa.id';
                }
            }

            $newUserAttrs = [
                'name'        => $cleanName,
                'phone'       => $cleanPhone ?: null,
                'email'       => $safeEmail,
                'password'    => bcrypt(Str::random(16)),
                'role'        => 'user',
                'segment'     => 'Recent Donors',
                'source_info' => 'Sistem Data Harpa (' . $source . ')',
                'created_at'  => $tanggal ? Carbon::parse($tanggal) : now(),
            ];
            if ($hasCanLoginCol) {
                $newUserAttrs['can_login'] = false;
            }
            if ($hasDonorIdCol) {
                $newUserAttrs['donor_id'] = $this->isRealDonaturId($donaturId) ? $donaturId : null;
            }
            $user = User::create($newUserAttrs);
        } else {
            // Update nama jika sebelumnya 'Donatur' atau kosong
            if ((empty($user->name) || $user->name === 'Donatur') && $cleanName !== 'Donatur') {
                $user->name = $cleanName;
            }
            if (empty($user->phone) && $cleanPhone) {
                $user->phone = $cleanPhone;
            }
            if (empty($user->email) && $cleanEmail) {
                $user->email = $cleanEmail;
            }
            if ($hasDonorIdCol && empty($user->donor_id) && $this->isRealDonaturId($donaturId)) {
                $user->donor_id = $donaturId;
            }
            $user->save();
        }

        // 3. Simpan / Sinkronkan ke tabel donations (agar List Donatur memiliki total transaksi & latestDonation)
        $donation = null;
        if ($amount > 0 && $donasiId) {
            // Jangan fallback ke campaign pertama (Bantu Zhulfan); biarkan null jika belum dipetakan
            $targetCampaignId = $campaignId ?: null;

            $donationDateTime = now();
            if ($tanggal) {
                try {
                    $donationDateTime = Carbon::parse($tanggal . ' ' . ($jam ?: '00:00:00'));
                } catch (\Throwable $e) {
                    $donationDateTime = now();
                }
            }

            $paymentStatus = in_array(strtolower((string)$statusBayar), ['waiting', 'pending', '0', 'menunggu']) ? 'Pending' : 'Success';
            $resolvedPaymentViaId = $paymentViaId ?: $this->resolvePaymentViaId($viaBayar);

            $donAttrs = [
                'user_id'        => $user->id,
                'payment_via_id' => $resolvedPaymentViaId,
                'donor_name'     => $user->name,
                'donor_phone'    => $cleanPhone,
                'donor_email'    => $cleanEmail,
                'campaign_id'    => $targetCampaignId,
                'amount'         => $amount,
                'payment_status' => $paymentStatus,
                'payment_method' => $viaBayar ?: 'Transfer Bank',
                'bank'           => $viaBayar,
                'donation_date'  => $donationDateTime,
                'notes'          => "Impor Data Harpa ({$source})" . ($donaturId ? " [{$donaturId}]" : ""),
            ];
            if ($hasIsImportedCol) {
                $donAttrs['is_imported'] = true;
            }
            $donation = Donation::updateOrCreate(
                ['transaction_id' => $donasiId],
                $donAttrs
            );
        }

        return [
            'user'     => $user,
            'donation' => $donation,
        ];
    }

    /**
     * Format baris transaksi_donasi + master_donatur atau orphan master_donatur menjadi slice syncHarpaBatchToWeb.
     */
    protected function buildHarpaTxSyncRows($txRows): array
    {
        $hasTxPayViaCol = Schema::hasColumn('transaksi_donasi', 'payment_via_id');
        $rows = [];
        foreach ($txRows as $tx) {
            $rows[] = [
                'name'           => $tx->nama_lengkap ?: 'Donatur',
                'phone'          => (string) ($tx->no_hp_input ?: ($tx->donatur_phone ?? '')),
                'email'          => $tx->donatur_email ?? null,
                'campaign_id'    => $tx->campaign_id ? (int) $tx->campaign_id : null,
                'amount'         => (float) $tx->nominal,
                'tanggal'        => $tx->tanggal ? substr((string) $tx->tanggal, 0, 10) : null,
                'jam'            => $tx->jam ?? null,
                'via_bayar'      => $tx->via_bayar ?: 'Transfer Bank',
                'payment_via_id' => ($hasTxPayViaCol && !empty($tx->payment_via_id)) ? (int) $tx->payment_via_id : null,
                'status_bayar'   => $tx->status_bayar ?: 'success',
                'source'         => $tx->sumber_data ?: 'HARPA',
                'donasi_id'      => $tx->donasi_id,
                'donatur_id'     => $tx->donatur_id,
            ];
        }
        return $rows;
    }

    /**
     * Sinkronisasi bertahap per chunk (AJAX-friendly agar bebas 504 timeout meski puluhan ribu baris).
     */
    public function syncHarpaWebChunk(string $stage = 'tx', int $offset = 0, int $limit = 1500): array
    {
        @set_time_limit(180);
        @ini_set('memory_limit', '512M');
        $this->ensureNormalizedSchema();

        $allCampaigns = Campaign::select('id', 'status')->get();
        $totalTx = DB::table('transaksi_donasi')
            ->whereNotIn('donatur_id', ['TANPA-NOMOR', 'DNR-ERR'])
            ->count();
        $totalOrphans = DB::table('master_donatur')
            ->whereNotIn('donatur_id', ['TANPA-NOMOR', 'DNR-ERR'])
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('transaksi_donasi')
                    ->whereColumn('transaksi_donasi.donatur_id', 'master_donatur.donatur_id');
            })
            ->count();

        $hasTxPayViaCol = Schema::hasColumn('transaksi_donasi', 'payment_via_id');
        $txSelect = [
            'transaksi_donasi.donasi_id',
            'transaksi_donasi.donatur_id',
            'transaksi_donasi.no_hp_input',
            'transaksi_donasi.campaign_id',
            'transaksi_donasi.nominal',
            'transaksi_donasi.tanggal',
            'transaksi_donasi.jam',
            'transaksi_donasi.via_bayar',
            'transaksi_donasi.status_bayar',
            'transaksi_donasi.sumber_data',
            'master_donatur.nama_lengkap',
            'master_donatur.no_hp as donatur_phone',
            'master_donatur.email as donatur_email',
        ];
        if ($hasTxPayViaCol) {
            $txSelect[] = 'transaksi_donasi.payment_via_id';
        }

        if ($stage === 'tx') {
            $txSlice = DB::table('transaksi_donasi')
                ->leftJoin('master_donatur', 'transaksi_donasi.donatur_id', '=', 'master_donatur.donatur_id')
                ->whereNotIn('transaksi_donasi.donatur_id', ['TANPA-NOMOR', 'DNR-ERR'])
                ->select($txSelect)
                ->orderBy('transaksi_donasi.donasi_id')
                ->offset($offset)
                ->limit($limit)
                ->get();

            $syncRes = [
                'synced_donors'     => 0,
                'added_donors'      => 0,
                'updated_donors'    => 0,
                'skipped_donors'    => 0,
                'synced_donations'  => 0,
                'skipped_donations' => 0,
            ];
            if ($txSlice->isNotEmpty()) {
                $syncRes = $this->syncHarpaBatchToWeb($this->buildHarpaTxSyncRows($txSlice), $allCampaigns);
            }

            $processed = $txSlice->count();
            $nextOffset = $offset + $processed;
            $hasMoreTx = ($nextOffset < $totalTx && $processed > 0);
            $nextStage = $hasMoreTx ? 'tx' : ($totalOrphans > 0 ? 'donors' : 'done');
            $isDone = ($nextStage === 'done');

            return [
                'status'            => $isDone ? 'ALL_DONE' : 'CHUNK_DONE',
                'done'              => $isDone,
                'stage'             => $nextStage,
                'next_offset'       => $hasMoreTx ? $nextOffset : 0,
                'processed_now'     => $processed,
                'total_tx'          => $totalTx,
                'total_orphans'     => $totalOrphans,
                'synced_donors'     => $syncRes['synced_donors'],
                'added_donors'      => $syncRes['added_donors'],
                'updated_donors'    => $syncRes['updated_donors'],
                'skipped_donors'    => $syncRes['skipped_donors'],
                'synced_donations'  => $syncRes['synced_donations'],
                'skipped_donations' => $syncRes['skipped_donations'],
            ];
        }

        // stage === 'donors' (master_donatur real tanpa transaksi_donasi)
        $dnrSlice = DB::table('master_donatur')
            ->whereNotIn('donatur_id', ['TANPA-NOMOR', 'DNR-ERR'])
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('transaksi_donasi')
                    ->whereColumn('transaksi_donasi.donatur_id', 'master_donatur.donatur_id');
            })
            ->select(['donatur_id', 'nama_lengkap', 'no_hp', 'email', 'tgl_registrasi', 'sumber_informasi'])
            ->orderBy('donatur_id')
            ->offset($offset)
            ->limit($limit)
            ->get();

        $rows = [];
        foreach ($dnrSlice as $dnr) {
            $rows[] = [
                'name'           => $dnr->nama_lengkap ?: 'Donatur',
                'phone'          => (string) ($dnr->no_hp ?? ''),
                'email'          => $dnr->email,
                'campaign_id'    => null,
                'amount'         => 0,
                'tanggal'        => $dnr->tgl_registrasi ? substr((string) $dnr->tgl_registrasi, 0, 10) : null,
                'jam'            => null,
                'via_bayar'      => null,
                'payment_via_id' => null,
                'status_bayar'   => 'success',
                'source'         => $dnr->sumber_informasi ?: 'HARPA',
                'donasi_id'      => null,
                'donatur_id'     => $dnr->donatur_id,
            ];
        }

        $syncRes = !empty($rows)
            ? $this->syncHarpaBatchToWeb($rows, $allCampaigns)
            : [
                'synced_donors'     => 0,
                'added_donors'      => 0,
                'updated_donors'    => 0,
                'skipped_donors'    => 0,
                'synced_donations'  => 0,
                'skipped_donations' => 0,
            ];

        $processed = $dnrSlice->count();
        $nextOffset = $offset + $processed;
        $isDone = ($nextOffset >= $totalOrphans || $processed === 0);

        return [
            'status'            => $isDone ? 'ALL_DONE' : 'CHUNK_DONE',
            'done'              => $isDone,
            'stage'             => $isDone ? 'done' : 'donors',
            'next_offset'       => $nextOffset,
            'processed_now'     => $processed,
            'total_tx'          => $totalTx,
            'total_orphans'     => $totalOrphans,
            'synced_donors'     => $syncRes['synced_donors'],
            'added_donors'      => $syncRes['added_donors'],
            'updated_donors'    => $syncRes['updated_donors'],
            'skipped_donors'    => $syncRes['skipped_donors'],
            'synced_donations'  => $syncRes['synced_donations'],
            'skipped_donations' => $syncRes['skipped_donations'],
        ];
    }

    /**
     * Tarik dan sinkronkan SEMUA donatur dan transaksi dari Sistem Data Harpa ke tabel User (List Donatur) & Donation
     * secara batch dalam transaksi DB (cepat tanpa N+1 query / bcrypt per baris).
     */
    public function syncAllHarpaToWeb(): array
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');
        DB::disableQueryLog();
        $this->ensureNormalizedSchema();

        $allCampaigns = Campaign::select('id', 'status')->get();
        $totalSyncedDonors = 0;
        $totalSyncedDonations = 0;
        $hasTxPayViaCol = Schema::hasColumn('transaksi_donasi', 'payment_via_id');

        $txSelect = [
            'transaksi_donasi.donasi_id',
            'transaksi_donasi.donatur_id',
            'transaksi_donasi.no_hp_input',
            'transaksi_donasi.campaign_id',
            'transaksi_donasi.nominal',
            'transaksi_donasi.tanggal',
            'transaksi_donasi.jam',
            'transaksi_donasi.via_bayar',
            'transaksi_donasi.status_bayar',
            'transaksi_donasi.sumber_data',
            'master_donatur.nama_lengkap',
            'master_donatur.no_hp as donatur_phone',
            'master_donatur.email as donatur_email',
        ];
        if ($hasTxPayViaCol) {
            $txSelect[] = 'transaksi_donasi.payment_via_id';
        }

        DB::table('transaksi_donasi')
            ->leftJoin('master_donatur', 'transaksi_donasi.donatur_id', '=', 'master_donatur.donatur_id')
            ->select($txSelect)
            ->orderBy('transaksi_donasi.donasi_id')
            ->chunk(4000, function ($txSlice) use ($allCampaigns, &$totalSyncedDonors, &$totalSyncedDonations) {
                $res = $this->syncHarpaBatchToWeb($this->buildHarpaTxSyncRows($txSlice), $allCampaigns);
                $totalSyncedDonors += $res['synced_donors'];
                $totalSyncedDonations += $res['synced_donations'];
            });

        DB::table('master_donatur')
            ->whereNotIn('donatur_id', ['TANPA-NOMOR', 'DNR-ERR'])
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('transaksi_donasi')
                    ->whereColumn('transaksi_donasi.donatur_id', 'master_donatur.donatur_id');
            })
            ->select(['donatur_id', 'nama_lengkap', 'no_hp', 'email', 'tgl_registrasi', 'sumber_informasi'])
            ->orderBy('donatur_id')
            ->chunk(4000, function ($dnrSlice) use ($allCampaigns, &$totalSyncedDonors) {
                $rows = [];
                foreach ($dnrSlice as $dnr) {
                    $rows[] = [
                        'name'           => $dnr->nama_lengkap ?: 'Donatur',
                        'phone'          => (string) ($dnr->no_hp ?? ''),
                        'email'          => $dnr->email,
                        'campaign_id'    => null,
                        'amount'         => 0,
                        'tanggal'        => $dnr->tgl_registrasi ? substr((string) $dnr->tgl_registrasi, 0, 10) : null,
                        'jam'            => null,
                        'via_bayar'      => null,
                        'payment_via_id' => null,
                        'status_bayar'   => 'success',
                        'source'         => $dnr->sumber_informasi ?: 'HARPA',
                        'donasi_id'      => null,
                        'donatur_id'     => $dnr->donatur_id,
                    ];
                }
                if (!empty($rows)) {
                    $res = $this->syncHarpaBatchToWeb($rows, $allCampaigns);
                    $totalSyncedDonors += $res['synced_donors'];
                }
            });

        return [
            'synced_donors'    => $totalSyncedDonors,
            'synced_donations' => $totalSyncedDonations,
        ];
    }

    /**
     * Poin 4: Kosongkan 5.005 data contoh (termasuk DNR000001-000003 & blast manual) serta data uji coba 3-9 Des 2026
     * (blast Everpro Nov, IM 2026-10/2026-11, WA Nov, WBS Pro, tracker, salinannya di donations/users & tautan Bantu Zhulfan),
     * tanpa menyentuh HarpaSetting, DonorBadge, akun staf, campaign, program, rumpun program, channel, via bayar, target, dan fundraiser.
     */
    public function purgeSampleAndTestData(bool $dryRun = true, string $scope = 'trial_dec9'): array
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');
        DB::disableQueryLog();

        $cutoff = '2026-12-10 23:59:59';
        $resetAll = ($scope === 'all_harpa_transactions');

        $txQuery = DB::table('transaksi_donasi');
        if (!$resetAll) {
            $txQuery->where(function ($q) use ($cutoff) {
                $q->where('created_at', '<=', $cutoff)
                    ->orWhereIn('donatur_id', ['DNR000001', 'DNR000002', 'DNR000003'])
                    ->orWhereIn('periode', ['2026-10', '2026-11'])
                    ->orWhere(function ($sq) {
                        $sq->where('sumber_data', 'IM')->whereBetween('tanggal', ['2026-10-01', '2026-11-30']);
                    })
                    ->orWhere(function ($sq) {
                        $sq->where('sumber_data', 'WA')->whereBetween('tanggal', ['2026-11-01', '2026-11-30']);
                    });
            });
            // Handle jika kolom periode tidak ada di transaksi_donasi
            if (!Schema::hasColumn('transaksi_donasi', 'periode')) {
                $txQuery = DB::table('transaksi_donasi')->where(function ($q) use ($cutoff) {
                    $q->where('created_at', '<=', $cutoff)
                        ->orWhereIn('donatur_id', ['DNR000001', 'DNR000002', 'DNR000003'])
                        ->orWhere(function ($sq) {
                            $sq->where('sumber_data', 'IM')->whereBetween('tanggal', ['2026-10-01', '2026-11-30']);
                        })
                        ->orWhere(function ($sq) {
                            $sq->where('sumber_data', 'WA')->whereBetween('tanggal', ['2026-11-01', '2026-11-30']);
                        });
                });
            }
        }

        $txCount = (clone $txQuery)->count();
        $blastQuery = $resetAll
            ? DB::table('raw_blast')
            : DB::table('raw_blast')->where(function ($q) use ($cutoff) {
                $q->where('created_at', '<=', $cutoff)
                    ->orWhere('batch_tarik', 'like', 'manual-%')
                    ->orWhereBetween('timestamp_blast', ['2026-11-01 00:00:00', '2026-11-30 23:59:59']);
            });
        $blastCount = (clone $blastQuery)->count();

        $wbsQuery = $resetAll
            ? DB::table('raw_cek_wa')
            : DB::table('raw_cek_wa')->where('created_at', '<=', $cutoff);
        $wbsCount = (clone $wbsQuery)->count();

        $donaturQuery = $resetAll
            ? DB::table('master_donatur')->whereNotIn('donatur_id', ['TANPA-NOMOR', 'DNR-ERR'])
            : DB::table('master_donatur')
                ->whereNotIn('donatur_id', ['TANPA-NOMOR', 'DNR-ERR'])
                ->where(function ($q) use ($cutoff) {
                    $q->where('created_at', '<=', $cutoff)
                        ->orWhereIn('donatur_id', ['DNR000001', 'DNR000002', 'DNR000003']);
                });
        $donaturCount = (clone $donaturQuery)->count();

        $webDonationsQuery = Schema::hasTable('donations')
            ? DB::table('donations')->where(function ($q) use ($resetAll, $cutoff) {
                $q->where('transaction_id', 'like', 'IM-%')
                    ->orWhere('transaction_id', 'like', 'FH-%')
                    ->orWhere('transaction_id', 'like', 'WA-%')
                    ->orWhere('transaction_id', 'like', 'HRP-%');
                if (Schema::hasColumn('donations', 'is_imported')) {
                    $q->orWhere('is_imported', true);
                }
                if (Schema::hasColumn('donations', 'notes')) {
                    $q->orWhere('notes', 'like', 'Impor Data Harpa%');
                }
                if (!$resetAll) {
                    // Hanya target transaksi hasil impor / sebelum cutover
                    $q->where('created_at', '<=', $cutoff);
                }
            })
            : null;
        $webDonationsCount = $webDonationsQuery ? (clone $webDonationsQuery)->count() : 0;

        $webUsersQuery = DB::table('users')
            ->where('role', 'user')
            ->where(function ($q) use ($resetAll, $cutoff) {
                $q->where('email', 'like', 'donor_%@donor.harpa.id')
                    ->orWhere('email', 'like', '%@donor.local')
                    ->orWhere('source_info', 'like', 'Sistem Data Harpa%');
                if ($resetAll) {
                    $q->orWhere('can_login', false);
                } else {
                    $q->where('created_at', '<=', $cutoff);
                }
            });
        $webUsersCount = (clone $webUsersQuery)->count();

        $summary = [
            'scope'         => $scope,
            'dry_run'       => $dryRun,
            'transaksi'     => $txCount,
            'donatur_harpa' => $donaturCount,
            'raw_blast'     => $blastCount,
            'raw_cek_wa'    => $wbsCount,
            'web_donations' => $webDonationsCount,
            'web_donors'    => $webUsersCount,
        ];

        if ($dryRun) {
            return $summary;
        }

        DB::beginTransaction();
        try {
            // 1. Kumpulkan ref_asal & campaign terdampak sebelum menghapus transaksi
            $affectedCampaignIds = $webDonationsQuery
                ? (clone $webDonationsQuery)->whereNotNull('campaign_id')->distinct()->pluck('campaign_id')->filter()->values()->all()
                : [];

            // 2. Hapus salinan di web (donations & akun donatur non-staf)
            if ($webDonationsQuery) {
                $webDonationIds = (clone $webDonationsQuery)->pluck('id')->all();
                foreach (array_chunk($webDonationIds, 1000) as $idChunk) {
                    DB::table('donations')->whereIn('id', $idChunk)->delete();
                }
            }

            if ($webUsersCount > 0) {
                $userIds = (clone $webUsersQuery)->pluck('id')->all();
                foreach (array_chunk($userIds, 1000) as $uChunk) {
                    if (Schema::hasTable('donations')) {
                        DB::table('donations')->whereIn('user_id', $uChunk)->update(['user_id' => null]);
                    }
                    DB::table('users')->whereIn('id', $uChunk)->delete();
                }
            }

            // 3. Recalculate current_amount campaign dari donasi sah yang masih tersisa (mis. Bantu Zhulfan kembali bersih)
            if (!empty($affectedCampaignIds) && Schema::hasTable('campaigns')) {
                foreach ($affectedCampaignIds as $cid) {
                    $realSum = (float) DB::table('donations')
                        ->where('campaign_id', $cid)
                        ->where('payment_status', 'Success')
                        ->sum('amount');
                    DB::table('campaigns')->where('id', $cid)->update(['current_amount' => $realSum]);
                }
            }

            // 4. Hapus tabel operasional Harpa sesuai cakupan
            if ($resetAll) {
                DB::table('transaksi_donasi')->delete();
                DB::table('raw_fh_im')->delete();
                DB::table('raw_wa')->delete();
                DB::table('kontrol_tarik')->delete();
                DB::table('raw_blast')->delete();
                DB::table('kontrol_blast')->delete();
                DB::table('raw_cek_wa')->delete();
                if (Schema::hasTable('harpa_daftar_kirim_tracker')) {
                    DB::table('harpa_daftar_kirim_tracker')->delete();
                }
            } else {
                $txBatchLabels = (clone $txQuery)->whereNotNull('batch_tarik')->distinct()->pluck('batch_tarik')->all();
                $txDonasiIds = (clone $txQuery)->pluck('donasi_id')->all();
                foreach (array_chunk($txDonasiIds, 1000) as $dChunk) {
                    DB::table('transaksi_donasi')->whereIn('donasi_id', $dChunk)->delete();
                }
                DB::table('raw_fh_im')->where(function ($q) use ($cutoff, $txBatchLabels) {
                    $q->where('created_at', '<=', $cutoff);
                    if (!empty($txBatchLabels)) {
                        $q->orWhereIn('batch_tarik', $txBatchLabels);
                    }
                })->delete();
                DB::table('raw_wa')->where(function ($q) use ($cutoff, $txBatchLabels) {
                    $q->where('created_at', '<=', $cutoff);
                    if (!empty($txBatchLabels)) {
                        $q->orWhereIn('batch_tarik', $txBatchLabels);
                    }
                })->delete();
                DB::table('kontrol_tarik')->where(function ($q) use ($cutoff) {
                    $q->where('created_at', '<=', $cutoff)->orWhereIn('periode', ['2026-10', '2026-11']);
                })->delete();

                $blastBatches = (clone $blastQuery)->whereNotNull('batch_tarik')->distinct()->pluck('batch_tarik')->all();
                (clone $blastQuery)->delete();
                DB::table('kontrol_blast')->where(function ($q) use ($cutoff, $blastBatches) {
                    $q->where('created_at', '<=', $cutoff)
                        ->orWhere('batch_label', 'like', 'manual-%');
                    if (!empty($blastBatches)) {
                        $q->orWhereIn('batch_label', $blastBatches);
                    }
                })->delete();

                (clone $wbsQuery)->delete();

                if (Schema::hasTable('harpa_daftar_kirim_tracker')) {
                    DB::table('harpa_daftar_kirim_tracker')->where('created_at', '<=', $cutoff)->delete();
                }
            }

            // 5. Hapus donatur & nomor Harpa contoh/uji coba yang sudah tidak memiliki transaksi tersisa
            $donaturIds = (clone $donaturQuery)
                ->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('transaksi_donasi')
                        ->whereColumn('transaksi_donasi.donatur_id', 'master_donatur.donatur_id');
                })
                ->pluck('donatur_id')
                ->all();

            foreach (array_chunk($donaturIds, 1000) as $dnrChunk) {
                DB::table('master_nomor')->whereIn('donatur_id', $dnrChunk)->delete();
                DB::table('master_donatur')->whereIn('donatur_id', $dnrChunk)->delete();
            }

            // Nomor yatim piatu yang juga tidak punya donatur asli
            DB::table('master_nomor')
                ->whereNotIn('donatur_id', ['TANPA-NOMOR', 'DNR-ERR'])
                ->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('master_donatur')
                        ->whereColumn('master_donatur.donatur_id', 'master_nomor.donatur_id');
                })
                ->delete();

            MasterDonatur::ensureSystemDonorsExist();

            DB::commit();
            return $summary;
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Gagal purgeSampleAndTestData: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Poin 8: Pratinjau impor file Master Program (PRG), Master Campaign (CMP), dan Daftar Alias (2 langkah).
     */
    public function parseMasterOrAliasPreview(string $type, string $filePath, ?string $extension = null): array
    {
        @set_time_limit(180);
        $fileData = $this->readFile($filePath, $extension);
        $headers = $fileData['headers'];
        $rows = $fileData['rows'];

        $headerMap = [];
        foreach ($headers as $idx => $name) {
            $key = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', str_replace(' ', '_', trim((string) $name))));
            if ($key !== '' && !isset($headerMap[$key])) {
                $headerMap[$key] = $idx;
            }
        }

        $col = function (array $aliases) use ($headerMap): int {
            foreach ($aliases as $a) {
                if (isset($headerMap[$a])) {
                    return $headerMap[$a];
                }
            }
            return -1;
        };

        $prepared = [];
        $issues = [];
        $insertCount = 0;
        $updateCount = 0;

        if ($type === 'master_program') {
            $cCode = $col(['program_id', 'code', 'kode', 'kode_program']);
            $cName = $col(['nama_program', 'name', 'program']);
            $cWil = $col(['wilayah', 'region']);
            $cJenis = $col(['jenis_bantuan', 'rumpun_program', 'rumpun', 'kategori']);
            $cDana = $col(['jenis_dana', 'sumber_dana']);
            $cPen = $col(['penerima', 'penerima_manfaat']);
            $cMomen = $col(['momen', 'moment']);
            $cAktif = $col(['is_aktif', 'aktif', 'status']);

            if ($cName < 0) {
                return ['status' => 'ERROR', 'message' => 'Kolom nama_program wajib ada pada file Master Program.'];
            }

            $existingByCode = \App\Models\Program::whereNotNull('code')->pluck('id', 'code')->all();
            $existingByName = [];
            foreach (\App\Models\Program::all(['id', 'name', 'code']) as $pr) {
                $existingByName[$this->normalizeCampaignTitle($pr->name)] = $pr->id;
            }

            foreach ($rows as $idx => $r) {
                $name = trim((string) ($r[$cName] ?? ''));
                if ($name === '') {
                    continue;
                }
                $code = $cCode >= 0 ? strtoupper(trim((string) ($r[$cCode] ?? ''))) : '';
                $normName = $this->normalizeCampaignTitle($name);
                $matchedId = ($code !== '' && isset($existingByCode[$code]))
                    ? $existingByCode[$code]
                    : ($existingByName[$normName] ?? null);

                if (!$matchedId && preg_match('/^PRG0*(\d+)$/i', $code, $m)) {
                    $numId = (int) $m[1];
                    if (\App\Models\Program::where('id', $numId)->exists()) {
                        $matchedId = $numId;
                    }
                }

                $rawAktif = $cAktif >= 0 ? strtolower(trim((string) ($r[$cAktif] ?? '1'))) : '1';
                $statusVal = in_array($rawAktif, ['0', 'nonaktif', 'tidak', 'false', 'inactive'], true) ? 'Nonaktif' : 'Aktif';

                $matchedId ? $updateCount++ : $insertCount++;
                $prepared[] = [
                    'matched_id'    => $matchedId,
                    'code'          => $code ?: null,
                    'name'          => $name,
                    'wilayah'       => $cWil >= 0 ? trim((string) ($r[$cWil] ?? '')) : null,
                    'jenis_bantuan' => $cJenis >= 0 ? trim((string) ($r[$cJenis] ?? '')) : null,
                    'jenis_dana'    => $cDana >= 0 ? trim((string) ($r[$cDana] ?? '')) : null,
                    'penerima'      => $cPen >= 0 ? trim((string) ($r[$cPen] ?? '')) : null,
                    'momen'         => $cMomen >= 0 ? trim((string) ($r[$cMomen] ?? '')) : null,
                    'status'        => $statusVal,
                ];
            }
        } elseif ($type === 'master_campaign') {
            $cCode = $col(['campaign_id', 'code', 'kode', 'kode_campaign']);
            $cProg = $col(['program_id', 'kode_program', 'rumpun']);
            $cTitle = $col(['nama_campaign', 'title', 'campaign', 'judul_campaign']);
            $cCat = $col(['sumber_data', 'kategori', 'category']);
            $cTarget = $col(['target_dana', 'target_amount', 'target']);
            $cAktif = $col(['is_aktif', 'aktif', 'status']);
            $cInt = $col(['is_internal', 'internal']);

            if ($cTitle < 0) {
                return ['status' => 'ERROR', 'message' => 'Kolom nama_campaign wajib ada pada file Master Campaign.'];
            }

            $existingByTitle = [];
            foreach (Campaign::all(['id', 'title']) as $cp) {
                $existingByTitle[$this->normalizeCampaignTitle($cp->title)] = $cp->id;
            }
            $programByCode = \App\Models\Program::whereNotNull('code')->get(['id', 'code', 'program_group_id', 'name'])->keyBy('code');

            foreach ($rows as $idx => $r) {
                $title = trim((string) ($r[$cTitle] ?? ''));
                if ($title === '') {
                    continue;
                }
                $cmpCode = $cCode >= 0 ? strtoupper(trim((string) ($r[$cCode] ?? ''))) : '';
                $prgCode = $cProg >= 0 ? strtoupper(trim((string) ($r[$cProg] ?? ''))) : '';
                $matchedId = $existingByTitle[$this->normalizeCampaignTitle($title)] ?? null;
                if (!$matchedId && preg_match('/^CMP0*(\d+)$/i', $cmpCode, $m)) {
                    $numId = (int) $m[1];
                    if (Campaign::where('id', $numId)->exists()) {
                        $matchedId = $numId;
                    }
                }

                $target = $cTarget >= 0 ? $this->parseAmountString($r[$cTarget] ?? 0) : 0;
                $rawAktif = $cAktif >= 0 ? strtolower(trim((string) ($r[$cAktif] ?? '1'))) : '1';
                $statusVal = in_array($rawAktif, ['0', 'nonaktif', 'pending', 'rejected', 'false'], true) ? 'pending' : 'approved';
                $rawInt = $cInt >= 0 ? strtolower(trim((string) ($r[$cInt] ?? '0'))) : '0';
                $isInternal = in_array($rawInt, ['1', 'ya', 'yes', 'true', 'internal'], true);

                $progObj = $prgCode !== '' ? $programByCode->get($prgCode) : null;
                if (!$progObj && preg_match('/^PRG0*(\d+)$/i', $prgCode, $pm)) {
                    $progObj = \App\Models\Program::find((int) $pm[1]);
                }

                $matchedId ? $updateCount++ : $insertCount++;
                $prepared[] = [
                    'matched_id'   => $matchedId,
                    'campaign_ref' => $cmpCode,
                    'program_ref'  => $prgCode,
                    'group_id'     => $progObj?->program_group_id,
                    'title'        => $title,
                    'category'     => ($cCat >= 0 ? trim((string) ($r[$cCat] ?? '')) : '') ?: ($progObj?->name ?: 'Kemanusiaan'),
                    'target_amount'=> $target > 0 ? $target : 10000000,
                    'status'       => $statusVal,
                    'is_internal'  => $isInternal,
                ];
            }
        } elseif ($type === 'ref_campaign_alias') {
            $cRaw = $col(['teks_asli', 'alias', 'campaign_raw', 'judul_ekspor']);
            $cCamp = $col(['campaign_id', 'id_campaign', 'cmp_id']);
            $cStandar = $col(['nama_campaign_standar', 'campaign_standar', 'nama_campaign', 'campaign']);
            $cProg = $col(['program_id']);
            $cNote = $col(['catatan', 'notes']);

            if ($cRaw < 0) {
                return ['status' => 'ERROR', 'message' => 'Kolom teks_asli wajib ada pada file Daftar Alias.'];
            }

            $campaigns = Campaign::all(['id', 'title']);
            $campByTitle = [];
            foreach ($campaigns as $cp) {
                $campByTitle[$this->normalizeCampaignTitle($cp->title)] = $cp->id;
            }
            $existingAliases = [];
            foreach (RefCampaignAlias::all(['id', 'teks_asli']) as $al) {
                $existingAliases[$this->normalizeCampaignTitle($al->teks_asli)] = $al->id;
            }

            foreach ($rows as $idx => $r) {
                $rawText = trim((string) ($r[$cRaw] ?? ''));
                if ($rawText === '') {
                    continue;
                }
                $cmpRef = $cCamp >= 0 ? strtoupper(trim((string) ($r[$cCamp] ?? ''))) : '';
                $stdTitle = $cStandar >= 0 ? trim((string) ($r[$cStandar] ?? '')) : '';

                $resolvedCampId = null;
                if (is_numeric($cmpRef) && $campaigns->contains('id', (int) $cmpRef)) {
                    $resolvedCampId = (int) $cmpRef;
                } elseif (preg_match('/^CMP0*(\d+)$/i', $cmpRef, $m) && $campaigns->contains('id', (int) $m[1])) {
                    $resolvedCampId = (int) $m[1];
                } elseif ($stdTitle !== '') {
                    $resolvedCampId = $campByTitle[$this->normalizeCampaignTitle($stdTitle)] ?? null;
                }

                if (!$resolvedCampId) {
                    if (count($issues) < 25) {
                        $issues[] = "Baris #" . ($idx + 2) . ": Alias \"{$rawText}\" tidak menemukan campaign target ({$cmpRef} / {$stdTitle}).";
                    }
                    continue;
                }

                $normRaw = $this->normalizeCampaignTitle($rawText);
                isset($existingAliases[$normRaw]) ? $updateCount++ : $insertCount++;
                $progId = $cProg >= 0 && preg_match('/(\d+)/', (string) ($r[$cProg] ?? ''), $pm) ? (int) $pm[1] : null;
                if ($progId && !\App\Models\Program::where('id', $progId)->exists()) {
                    $progId = null;
                }

                $prepared[] = [
                    'teks_asli'             => $rawText,
                    'campaign_id'           => $resolvedCampId,
                    'nama_campaign_standar' => $stdTitle ?: ($campaigns->firstWhere('id', $resolvedCampId)?->title ?? ''),
                    'program_id'            => $progId,
                    'catatan'               => $cNote >= 0 ? trim((string) ($r[$cNote] ?? '')) : 'Impor Daftar Alias Massal',
                ];
            }
        } else {
            return ['status' => 'ERROR', 'message' => 'Tipe master import tidak dikenal.'];
        }

        return [
            'status'       => 'PREVIEW',
            'type'         => $type,
            'total_file'   => count($rows),
            'valid_count'  => count($prepared),
            'insert_count' => $insertCount,
            'update_count' => $updateCount,
            'issue_count'  => count($issues),
            'issues'       => $issues,
            'sample_rows'  => array_slice($prepared, 0, 10),
            'rows'         => $prepared,
        ];
    }

    /**
     * Poin 8 Langkah 2: Simpan Master Program / Campaign / Alias setelah konfirmasi pengguna.
     */
    public function commitMasterOrAliasImport(string $type, array $preparedRows): array
    {
        if (empty($preparedRows)) {
            return ['saved' => 0, 'applied_tx' => 0];
        }

        $saved = 0;
        $appliedTx = 0;

        DB::beginTransaction();
        try {
            if ($type === 'master_program') {
                foreach ($preparedRows as $row) {
                    $groupId = null;
                    if (!empty($row['jenis_bantuan'])) {
                        $pg = \App\Models\ProgramGroup::firstOrCreate(['name' => $row['jenis_bantuan']]);
                        $groupId = $pg->id;
                    }
                    $payload = [
                        'code'             => $row['code'],
                        'name'             => $row['name'],
                        'program_group_id' => $groupId,
                        'wilayah'          => $row['wilayah'],
                        'jenis_bantuan'    => $row['jenis_bantuan'],
                        'jenis_dana'       => $row['jenis_dana'],
                        'penerima'         => $row['penerima'],
                        'momen'            => $row['momen'],
                        'status'           => $row['status'] ?? 'Aktif',
                    ];
                    if (!empty($row['matched_id'])) {
                        \App\Models\Program::where('id', $row['matched_id'])->update($payload);
                    } else {
                        \App\Models\Program::create($payload);
                    }
                    $saved++;
                }
            } elseif ($type === 'master_campaign') {
                foreach ($preparedRows as $row) {
                    $payload = [
                        'group_id'      => $row['group_id'],
                        'title'         => $row['title'],
                        'category'      => $row['category'] ?: 'Kemanusiaan',
                        'target_amount' => $row['target_amount'] ?? 10000000,
                        'status'        => $row['status'] ?? 'approved',
                        'is_internal'   => (bool) ($row['is_internal'] ?? false),
                    ];
                    if (!empty($row['matched_id'])) {
                        Campaign::where('id', $row['matched_id'])->update($payload);
                    } else {
                        $payload['author_id'] = auth()->id() ?: 1;
                        $payload['current_amount'] = 0;
                        $payload['description'] = $row['title'];
                        Campaign::create($payload);
                    }
                    $saved++;
                }
            } elseif ($type === 'ref_campaign_alias') {
                $pendingAliases = [];
                foreach ($preparedRows as $row) {
                    RefCampaignAlias::updateOrCreate(
                        ['teks_asli' => $row['teks_asli']],
                        [
                            'campaign_id'           => $row['campaign_id'],
                            'nama_campaign_standar' => $row['nama_campaign_standar'],
                            'program_id'            => $row['program_id'],
                            'catatan'               => $row['catatan'] ?: 'Impor Daftar Alias Massal',
                        ]
                    );
                    $pendingAliases[$this->normalizeCampaignTitle($row['teks_asli'])] = $row['campaign_id'];
                    $saved++;
                }

                // Langsung terapkan ke transaksi menunggu yang belum punya campaign_id
                foreach (TransaksiDonasi::whereNull('campaign_id')->whereNotNull('campaign_title_raw')->get(['donasi_id', 'campaign_title_raw']) as $tx) {
                    $norm = $this->normalizeCampaignTitle($tx->campaign_title_raw);
                    if ($norm !== '' && isset($pendingAliases[$norm])) {
                        TransaksiDonasi::where('donasi_id', $tx->donasi_id)->update(['campaign_id' => $pendingAliases[$norm]]);
                        $appliedTx++;
                    }
                }
            }

            DB::commit();
            return ['saved' => $saved, 'applied_tx' => $appliedTx];
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Poin 10: Pratinjau impor catatan CRM Payday (Oktober-November atau bulan lainnya) sebelum disimpan.
     */
    public function parseCrmNotesPreview(string $filePath, string $defaultMonth = '', string $tab = 'payday', ?string $extension = null): array
    {
        @set_time_limit(180);
        $fileData = $this->readFile($filePath, $extension);
        $headers = $fileData['headers'];
        $rows = $fileData['rows'];

        $headerMap = [];
        foreach ($headers as $idx => $name) {
            $key = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', str_replace(' ', '_', trim((string) $name))));
            if ($key !== '' && !isset($headerMap[$key])) {
                $headerMap[$key] = $idx;
            }
        }

        $col = function (array $aliases) use ($headerMap): int {
            foreach ($aliases as $a) {
                if (isset($headerMap[$a])) {
                    return $headerMap[$a];
                }
            }
            return -1;
        };

        $cPhone = $col(['no_hp', 'phone', 'nomor', 'nomor_hp', 'whatsapp', 'receiver_number']);
        $cDate = $col(['tanggal_kirim', 'tgl_kirim', 'batch_date', 'tanggal', 'tgl']);
        $cNote = $col(['catatan_crm', 'catatan', 'notes', 'note', 'keterangan']);
        $cStatus = $col(['status', 'status_kirim']);

        if ($cPhone < 0 || $cNote < 0) {
            return ['status' => 'ERROR', 'message' => 'Kolom wajib no_hp dan catatan_crm harus tersedia pada file.'];
        }

        $baseMonth = preg_match('/^\d{4}-\d{2}$/', $defaultMonth) ? $defaultMonth : date('Y-m');
        $knownPhones = MasterNomor::pluck('donatur_id', 'no_hp')->all();
        $prepared = [];
        $issues = [];
        $unknownCount = 0;

        foreach ($rows as $idx => $r) {
            $rawPhone = trim((string) ($r[$cPhone] ?? ''));
            $note = trim((string) ($r[$cNote] ?? ''));
            if ($rawPhone === '' && $note === '') {
                continue;
            }

            $norm = MasterNomor::normalize($rawPhone);
            if (!$norm['is_valid']) {
                if (count($issues) < 25) {
                    $issues[] = "Baris #" . ($idx + 2) . ": Nomor tidak valid ({$rawPhone}).";
                }
                continue;
            }
            if ($note === '') {
                if (count($issues) < 25) {
                    $issues[] = "Baris #" . ($idx + 2) . ": Catatan CRM kosong untuk {$norm['number']}.";
                }
                continue;
            }

            $rawDate = $cDate >= 0 ? trim((string) ($r[$cDate] ?? '')) : '';
            $batchDateStr = null;
            if (is_numeric($rawDate) && (int) $rawDate >= 1 && (int) $rawDate <= 31) {
                $batchDateStr = $baseMonth . '-' . str_pad((string) ((int) $rawDate), 2, '0', STR_PAD_LEFT);
            } elseif ($rawDate !== '') {
                $parsed = $this->parseDateString($rawDate);
                $batchDateStr = $parsed ? $parsed->toDateString() : null;
            } else {
                $batchDateStr = $baseMonth . '-01';
            }

            if (!$batchDateStr) {
                if (count($issues) < 25) {
                    $issues[] = "Baris #" . ($idx + 2) . ": Tanggal kirim tidak terbaca ({$rawDate}).";
                }
                continue;
            }

            if (!isset($knownPhones[$norm['number']])) {
                $unknownCount++;
            }

            $rawSt = $cStatus >= 0 ? strtoupper(trim((string) ($r[$cStatus] ?? 'PENDING'))) : 'PENDING';
            $statusVal = in_array($rawSt, ['PENDING', 'DELIVERED', 'READ', 'FAILED'], true) ? $rawSt : 'PENDING';

            $prepared[] = [
                'no_hp'       => $norm['number'],
                'tab'         => $tab,
                'batch_date'  => $batchDateStr,
                'status'      => $statusVal,
                'catatan_crm' => $note,
                'known'       => isset($knownPhones[$norm['number']]),
            ];
        }

        return [
            'status'        => 'PREVIEW',
            'tab'           => $tab,
            'default_month' => $baseMonth,
            'total_file'    => count($rows),
            'valid_count'   => count($prepared),
            'unknown_count' => $unknownCount,
            'issue_count'   => count($issues),
            'issues'        => $issues,
            'sample_rows'   => array_slice($prepared, 0, 10),
            'rows'          => $prepared,
        ];
    }

    /**
     * Poin 10 Langkah 2: Simpan catatan CRM Payday ke harpa_daftar_kirim_tracker.
     */
    public function commitCrmNotesImport(array $preparedRows, int $userId): int
    {
        if (empty($preparedRows) || !Schema::hasTable('harpa_daftar_kirim_tracker')) {
            return 0;
        }

        $nowStr = now('Asia/Makassar')->toDateTimeString();
        $saved = 0;

        DB::beginTransaction();
        try {
            foreach ($preparedRows as $row) {
                DB::table('harpa_daftar_kirim_tracker')->updateOrInsert(
                    [
                        'no_hp'      => $row['no_hp'],
                        'tab'        => $row['tab'],
                        'batch_date' => $row['batch_date'],
                    ],
                    [
                        'status'      => $row['status'] ?? 'PENDING',
                        'catatan_crm' => $row['catatan_crm'],
                        'updated_by'  => $userId,
                        'updated_at'  => $nowStr,
                        'created_at'  => $nowStr,
                    ]
                );
                $saved++;
            }
            DB::commit();
            return $saved;
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }
}


