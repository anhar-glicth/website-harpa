<?php

namespace App\Http\Controllers\Harpa;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Donation;
use App\Models\Harpa\KontrolBlast;
use App\Models\Harpa\KontrolTarik;
use App\Models\Harpa\MasterDonatur;
use App\Models\Harpa\MasterNomor;
use App\Models\Harpa\RawBlast;
use App\Models\Harpa\RawCekWa;
use App\Models\Harpa\RefCampaignAlias;
use App\Models\Harpa\RefPerkenalanTerkirim;
use App\Models\Harpa\TransaksiDonasi;
use App\Services\Harpa\HarpaDataEngineService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class HarpaDataController extends Controller
{
    protected HarpaDataEngineService $engine;

    public function __construct(HarpaDataEngineService $engine)
    {
        $this->engine = $engine;
    }

    /**
     * Layar Gerbang Berhenti / Papan Kerja (Approval Queue).
     */
    public function papanKerja(Request $request)
    {
        MasterDonatur::ensureSystemDonorsExist();
        $pendingData = session('harpa_pending_import');

        // Alias campaign yang belum terpetakan di sistem lengkap dengan jumlah baris & total nominal (Poin 8)
        $unmappedAliases = TransaksiDonasi::whereNull('campaign_id')
            ->whereNotNull('campaign_title_raw')
            ->where('campaign_title_raw', '!=', '')
            ->selectRaw('campaign_title_raw, COUNT(*) as jml_baris, SUM(nominal) as total_nominal')
            ->groupBy('campaign_title_raw')
            ->orderByDesc('jml_baris')
            ->get();

        // Nomor belum terdaftar atau berstatus TANPA-NOMOR yang bisa diperbaiki
        $tanpaNomorTransactions = TransaksiDonasi::where('donatur_id', 'TANPA-NOMOR')
            ->latest('tanggal')
            ->take(100)
            ->get();

        $campaigns = Campaign::orderBy('title')->get();
        $programGroups = \App\Models\ProgramGroup::orderBy('name')->get();

        // Tabel kontrol unggah per bulan & per sumber (FH, IM, WA, Everpro, WBS Pro) (Poin 8)
        $uploadControlMonths = [];
        foreach (KontrolTarik::all() as $kt) {
            $ym = (string) $kt->periode;
            $src = strtoupper((string) $kt->sumber);
            $uploadControlMonths[$ym][$src] = [
                'uploaded' => true,
                'rows'     => (int) $kt->jml_baris,
                'total'    => (float) TransaksiDonasi::where('sumber_data', $src)->where('tanggal', 'like', "{$ym}%")->where('status_bayar', 'success')->sum('nominal'),
            ];
        }
        foreach (KontrolBlast::all() as $kb) {
            $ym = $kb->tgl_blast ? \Carbon\Carbon::parse($kb->tgl_blast)->format('Y-m') : date('Y-m');
            $prev = $uploadControlMonths[$ym]['EVERPRO'] ?? ['uploaded' => true, 'rows' => 0, 'total' => 0];
            $prev['rows'] += (int) $kb->jml_baris_export;
            $uploadControlMonths[$ym]['EVERPRO'] = $prev;
        }
        foreach (RawCekWa::selectRaw("SUBSTR(tgl_cek, 1, 7) as ym, COUNT(*) as cnt")->groupBy('ym')->get() as $wbs) {
            if (!empty($wbs->ym)) {
                $uploadControlMonths[$wbs->ym]['WBS'] = [
                    'uploaded' => true,
                    'rows'     => (int) $wbs->cnt,
                    'total'    => 0,
                ];
            }
        }
        krsort($uploadControlMonths);

        // Metrik Ringkasan Database Harpa (pakai nominal transaksi success agar sama dengan Laporan Analitik)
        $totalTransaksi = TransaksiDonasi::count();
        $totalNominal = (float) TransaksiDonasi::where('status_bayar', 'success')->sum('nominal');
        $totalDonatur = MasterDonatur::whereNotIn('donatur_id', ['TANPA-NOMOR', 'DNR-ERR'])->count();
        $totalNomorAktif = MasterNomor::where('wa_aktif', true)->count();

        // 10 Transaksi Terakhir yang Berhasil Masuk Database Bersih
        $recentTransactions = TransaksiDonasi::with('donatur', 'campaign', 'paymentVia')
            ->orderBy('tgl_input', 'desc')
            ->orderBy('tanggal', 'desc')
            ->take(10)
            ->get();

        // Daftar Alias Campaign yang Sudah Terpetakan
        $existingAliases = RefCampaignAlias::with('campaign')
            ->latest()
            ->take(15)
            ->get();

        return view('admin.harpa.papan_kerja', [
            'active'                 => 'harpa_papan_kerja',
            'pendingData'            => $pendingData,
            'unmappedAliases'        => $unmappedAliases,
            'tanpaNomorTransactions' => $tanpaNomorTransactions,
            'campaigns'              => $campaigns,
            'programGroups'          => $programGroups,
            'uploadControlMonths'    => $uploadControlMonths,
            'totalTransaksi'         => $totalTransaksi,
            'totalNominal'           => $totalNominal,
            'totalDonatur'           => $totalDonatur,
            'totalNomorAktif'        => $totalNomorAktif,
            'recentTransactions'     => $recentTransactions,
            'existingAliases'        => $existingAliases,
            'masterPreview'          => session('harpa_master_import_preview'),
        ]);
    }

    /**
     * Menyetujui pendaftaran donatur baru dan pemetaan campaign di Papan Kerja.
     */
    public function papanKerjaApprove(Request $request)
    {
        if (!Auth::user()?->canUploadManageDonorData()) {
            return back()->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengubah atau memetakan data donatur.');
        }

        $action = $request->input('action');

        if ($action === 'register_donor') {
            $request->validate([
                'phone' => 'required|string',
                'name'  => 'required|string|max:255',
            ]);

            $norm = MasterNomor::normalize($request->phone);
            if (!$norm['is_valid']) {
                return back()->with('error', 'Nomor tidak valid format 628 (11-14 digit).');
            }

            $phone = $norm['number'];
            if (MasterNomor::where('no_hp', $phone)->exists()) {
                return back()->with('info', 'Nomor ini sudah terdaftar.');
            }

            $isDeadWbs = RawCekWa::where('no_hp', $phone)->where('is_wa_aktif', false)->exists();
            $firstTxDate = TransaksiDonasi::where('no_hp_input', $phone)->min('tanggal');
            $tglRegistrasi = $firstTxDate ? \Carbon\Carbon::parse($firstTxDate)->toDateString() : now()->toDateString();

            $nextDnr = MasterDonatur::generateNextId();
            $donatur = MasterDonatur::create([
                'donatur_id'     => $nextDnr,
                'no_hp'          => $phone,
                'nama_lengkap'   => $request->name,
                'is_aktif'       => true,
                'tgl_registrasi' => $tglRegistrasi,
                'tgl_input'      => now(),
            ]);

            MasterNomor::create([
                'no_hp'        => $phone,
                'donatur_id'   => $nextDnr,
                'status_nomor' => $isDeadWbs ? 'salah' : 'aktif',
                'wa_aktif'     => !$isDeadWbs,
                'tgl_catat'    => $tglRegistrasi,
            ]);

            // Update transaksi TANPA-NOMOR jika nomor inputnya cocok
            TransaksiDonasi::where('no_hp_input', $phone)
                ->where('donatur_id', 'TANPA-NOMOR')
                ->update(['donatur_id' => $nextDnr]);

            return back()->with('success', "Donatur baru {$request->name} ({$nextDnr}) berhasil didaftarkan.");
        }

        if ($action === 'map_alias') {
            $request->validate([
                'teks_asli'   => 'required|string',
                'campaign_id' => 'required|exists:campaigns,id',
            ]);

            $campaign = Campaign::findOrFail($request->campaign_id);

            RefCampaignAlias::updateOrCreate(
                ['teks_asli' => trim($request->teks_asli)],
                [
                    'campaign_id'            => $campaign->id,
                    'nama_campaign_standar'  => $campaign->title,
                    'program_id'             => $campaign->program_id ?? null,
                    'catatan'                => 'Dipetakan via Papan Kerja oleh ' . Auth::user()->name,
                ]
            );

            // Update transaksi yang memiliki judul ini (abaikan huruf besar-kecil & spasi berlebih)
            $normTarget = $this->engine->normalizeCampaignTitle($request->teks_asli);
            $matchingIds = TransaksiDonasi::whereNull('campaign_id')
                ->whereNotNull('campaign_title_raw')
                ->select('donasi_id', 'campaign_title_raw')
                ->get()
                ->filter(fn ($tx) => $this->engine->normalizeCampaignTitle($tx->campaign_title_raw) === $normTarget)
                ->pluck('donasi_id')
                ->all();

            if (!empty($matchingIds)) {
                TransaksiDonasi::whereIn('donasi_id', $matchingIds)
                    ->update(['campaign_id' => $campaign->id]);
            }

            return back()->with('success', "Judul \"{$request->teks_asli}\" berhasil dipetakan ke campaign \"{$campaign->title}\".");
        }

        if ($action === 'create_and_map_campaign') {
            $request->validate([
                'teks_asli'        => 'required|string|max:255',
                'campaign_title'   => 'required|string|max:255',
                'program_group_id' => 'nullable|exists:program_groups,id',
                'is_internal'      => 'nullable|boolean',
            ]);

            $group = $request->filled('program_group_id')
                ? \App\Models\ProgramGroup::find($request->program_group_id)
                : null;

            $campData = [
                'author_id'      => Auth::id(),
                'group_id'       => $group?->id,
                'title'          => trim($request->campaign_title),
                'category'       => $group?->name ?: 'Kemanusiaan',
                'description'    => 'Campaign dibuat langsung dari pemetaan Papan Kerja.',
                'target_amount'  => 100000000,
                'current_amount' => 0,
                'status'         => 'approved',
            ];
            if (\Illuminate\Support\Facades\Schema::hasColumn('campaigns', 'is_internal')) {
                $campData['is_internal'] = $request->boolean('is_internal', true);
            }

            $campaign = Campaign::create($campData);

            RefCampaignAlias::updateOrCreate(
                ['teks_asli' => trim($request->teks_asli)],
                [
                    'campaign_id'           => $campaign->id,
                    'nama_campaign_standar' => $campaign->title,
                    'program_id'            => $group?->id,
                    'catatan'               => 'Campaign baru & alias dibuat otomatis dari Papan Kerja oleh ' . Auth::user()->name,
                ]
            );

            $normTarget = $this->engine->normalizeCampaignTitle($request->teks_asli);
            $matchingIds = TransaksiDonasi::whereNull('campaign_id')
                ->whereNotNull('campaign_title_raw')
                ->select('donasi_id', 'campaign_title_raw')
                ->get()
                ->filter(fn ($tx) => $this->engine->normalizeCampaignTitle($tx->campaign_title_raw) === $normTarget)
                ->pluck('donasi_id')
                ->all();

            if (!empty($matchingIds)) {
                TransaksiDonasi::whereIn('donasi_id', $matchingIds)
                    ->update(['campaign_id' => $campaign->id]);
            }

            return back()->with('success', "Campaign baru \"{$campaign->title}\" berhasil dibuat, disimpan sebagai alias, dan diterapkan ke " . count($matchingIds) . " transaksi tertahan.");
        }

        return back()->with('info', 'Tidak ada aksi yang dijalankan.');
    }

    /**
     * Poin 8: Impor massal Master Program (PRG), Master Campaign (CMP), & Daftar Alias dengan Pratinjau 2 Langkah.
     */
    public function importMasterOrAlias(Request $request)
    {
        $action = $request->input('action', 'preview');

        if ($action === 'cancel') {
            $preview = session('harpa_master_import_preview');
            if (!empty($preview['cache_key'])) {
                \Illuminate\Support\Facades\Cache::forget($preview['cache_key']);
            }
            session()->forget('harpa_master_import_preview');
            return redirect()->route('admin.harpa.papan_kerja')->with('info', 'Pratinjau impor master/alias dibatalkan. Tidak ada perubahan yang disimpan.');
        }

        if ($action === 'confirm') {
            $request->validate([
                'token' => 'required|string',
                'type'  => 'required|in:master_program,master_campaign,ref_campaign_alias',
            ]);

            $cacheKey = 'harpa_master_preview_' . Auth::id() . '_' . $request->input('token');
            $rows = \Illuminate\Support\Facades\Cache::get($cacheKey);
            if (!is_array($rows)) {
                session()->forget('harpa_master_import_preview');
                return redirect()->route('admin.harpa.papan_kerja')->with('error', 'Sesi pratinjau telah kedaluwarsa. Silakan unggah ulang file untuk diperiksa.');
            }

            $res = $this->engine->commitMasterOrAliasImport($request->input('type'), $rows);
            \Illuminate\Support\Facades\Cache::forget($cacheKey);
            session()->forget('harpa_master_import_preview');

            $label = match ($request->input('type')) {
                'master_program'     => 'Master Program (PRG)',
                'master_campaign'    => 'Master Campaign (CMP)',
                'ref_campaign_alias' => 'Daftar Alias Campaign',
            };

            $msg = "{$label}: {$res['saved']} baris berhasil disimpan.";
            if (($res['applied_tx'] ?? 0) > 0) {
                $msg .= " {$res['applied_tx']} transaksi tertahan otomatis dipetakan ke campaign tujuannya.";
            }

            return redirect()->route('admin.harpa.papan_kerja')->with('success', $msg);
        }

        $request->validate([
            'master_type' => 'required|in:master_program,master_campaign,ref_campaign_alias',
            'file'        => 'required|file|mimes:csv,txt,xlsx,xls|max:15360',
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        $preview = $this->engine->parseMasterOrAliasPreview($request->input('master_type'), $file->getRealPath(), $ext);

        if (($preview['status'] ?? '') === 'ERROR') {
            return redirect()->route('admin.harpa.papan_kerja')->with('error', $preview['message'] ?? 'Gagal membaca file master/alias.');
        }

        $token = (string) \Illuminate\Support\Str::uuid();
        $cacheKey = 'harpa_master_preview_' . Auth::id() . '_' . $token;
        \Illuminate\Support\Facades\Cache::put($cacheKey, $preview['rows'] ?? [], now()->addHours(2));

        unset($preview['rows']);
        $preview['token'] = $token;
        $preview['cache_key'] = $cacheKey;
        $preview['file_name'] = $file->getClientOriginalName();

        session(['harpa_master_import_preview' => $preview]);

        return redirect()->route('admin.harpa.papan_kerja')->with('info', 'Pratinjau file siap diperiksa. Silakan cek ringkasan sebelum konfirmasi simpan.');
    }

    /**
     * Hapus transaksi donasi dari Sistem Data Harpa dan sinkronkan ke tabel donations.
     */
    public function deleteTransaction(Request $request, string $donasiId)
    {
        try {
            $user = Auth::user();
            if (!$user || !$user->canUploadManageDonorData()) {
                return redirect()->route('admin.harpa.papan_kerja')->with('error', 'Akses ditolak: Hanya Super Admin, CRM, CS Web, Data Analyst, atau staf berizin yang berhak menghapus transaksi.');
            }

            DB::beginTransaction();

            // 1. Hapus dari tabel transaksi_donasi Harpa Data
            TransaksiDonasi::where('donasi_id', $donasiId)->delete();

            // 2. Hapus juga dari tabel donations web jika ada
            Donation::where('transaction_id', $donasiId)->delete();

            if (is_numeric($donasiId)) {
                Donation::where('id', $donasiId)->delete();
            }

            DB::commit();

            return redirect()->route('admin.harpa.papan_kerja')->with('success', "Transaksi {$donasiId} berhasil dihapus dari sistem.");
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error("Gagal menghapus transaksi {$donasiId}: " . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return redirect()->route('admin.harpa.papan_kerja')->with('error', 'Terjadi kendala saat menghapus transaksi. Silakan coba lagi.');
        }
    }

    /**
     * Halaman Upload & Impor Data Donasi (Alur A: FH, IM, WA) + Input Manual.
     */
    public function importDonationsForm(Request $request)
    {
        MasterDonatur::ensureSystemDonorsExist();
        $kontrolTarik = KontrolTarik::latest('tgl_tarik')->take(20)->get();
        $campaigns = Campaign::orderBy('title')->get();
        $paymentVias = \App\Models\PaymentVia::orderBy('name')->get();
        $latestManual = TransaksiDonasi::with('donatur', 'paymentVia')
            ->latest('tgl_input')
            ->take(8)
            ->get();

        return view('admin.harpa.import_donasi', [
            'active'         => 'harpa_import_donasi',
            'kontrolTarik'   => $kontrolTarik,
            'campaigns'      => $campaigns,
            'paymentVias'    => $paymentVias,
            'latestManual'   => $latestManual,
        ]);
    }

    /**
     * Simpan Donasi Manual langsung ke Sistem Data Harpa.
     */
    public function storeManualDonation(Request $request)
    {
        if (!Auth::user()?->canUploadManageDonorData()) {
            return back()->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengunggah atau menambah data donasi.');
        }

        // Sanitasi input nominal dari titik, koma, spasi, atau format Rp
        if ($request->has('nominal')) {
            $rawNominal = preg_replace('/[^0-9]/', '', (string)$request->nominal);
            $request->merge(['nominal' => $rawNominal !== '' ? (float)$rawNominal : 0]);
        }

        $request->validate([
            'nama_lengkap'       => 'required|string|max:255',
            'no_hp'              => 'required|string|max:50',
            'email'              => 'nullable|email|max:255',
            'sumber_data'        => 'required|in:WA,IM,FH,MANUAL',
            'campaign_id'        => 'nullable|exists:campaigns,id',
            'campaign_title_raw' => 'nullable|string|max:255',
            'tanggal'            => 'required|date',
            'jam'                => 'nullable|string',
            'nominal'            => 'required|numeric|min:1000',
            'payment_via_id'     => 'nullable|exists:payment_via,id',
            'via_bayar'          => 'nullable|string|max:100',
            'status_bayar'       => 'required|in:success,waiting',
            'catatan'            => 'nullable|string|max:500',
        ]);

        DB::beginTransaction();
        try {
            MasterDonatur::ensureSystemDonorsExist();

            // 1. Normalisasi Nomor HP sesuai standar Harpa (628...)
            $normPhone = MasterNomor::normalize($request->no_hp);
            $cleanPhone = $normPhone['number'];
            $isPhoneValid = $normPhone['is_valid'];

            $donaturId = null;
            if ($isPhoneValid) {
                $existingNomor = MasterNomor::find($cleanPhone);
                if ($existingNomor) {
                    $donaturId = $existingNomor->donatur_id;
                    $existingDonatur = MasterDonatur::find($donaturId);
                    if ($existingDonatur) {
                        if (empty($existingDonatur->nama_lengkap) || $existingDonatur->nama_lengkap === 'Donatur') {
                            $existingDonatur->nama_lengkap = trim($request->nama_lengkap);
                        }
                        if (empty($existingDonatur->email) && $request->email) {
                            $existingDonatur->email = trim($request->email);
                        }
                        $existingDonatur->save();
                    }
                } else {
                    $donaturId = MasterDonatur::generateNextId();
                    MasterDonatur::create([
                        'donatur_id'       => $donaturId,
                        'no_hp'            => $cleanPhone,
                        'nama_lengkap'     => trim($request->nama_lengkap),
                        'email'            => $request->email ? trim($request->email) : null,
                        'is_aktif'         => true,
                        'tgl_registrasi'   => $request->tanggal ?: now()->toDateString(),
                        'sumber_informasi' => 'Input Manual (' . $request->sumber_data . ')',
                        'pic_prospek'      => Auth::user()->name,
                        'tgl_input'        => now(),
                    ]);

                    MasterNomor::create([
                        'no_hp'        => $cleanPhone,
                        'donatur_id'   => $donaturId,
                        'status_nomor' => 'aktif',
                        'wa_aktif'     => true,
                        'tgl_catat'    => now()->toDateString(),
                        'catatan'      => 'Input manual via Harpa Data Engine',
                    ]);
                }
            } else {
                $donaturId = 'TANPA-NOMOR';
            }

            // 2. Resolve Campaign Name
            $campaignId = $request->campaign_id;
            $campaignTitle = $request->campaign_title_raw;
            if ($campaignId) {
                $campaign = Campaign::find($campaignId);
                if ($campaign) {
                    $campaignTitle = $campaign->title;
                }
            }
            if (empty($campaignTitle)) {
                $campaignTitle = 'Donasi Umum';
            }

            // 3. Generate ID Donasi & resolusi PaymentVia
            $source = $request->sumber_data ?: 'MANUAL';
            $donasiId = TransaksiDonasi::generateNextId($source);
            $paymentViaId = $request->filled('payment_via_id')
                ? (int) $request->payment_via_id
                : $this->engine->resolvePaymentViaId($request->via_bayar);
            $viaBayarText = $request->filled('via_bayar')
                ? $request->via_bayar
                : ($paymentViaId ? (\App\Models\PaymentVia::find($paymentViaId)?->name ?: 'Transfer Bank') : 'Transfer Bank');

            // 4. Simpan ke transaksi_donasi
            TransaksiDonasi::create([
                'donasi_id'          => $donasiId,
                'donatur_id'         => $donaturId,
                'no_hp_input'        => $cleanPhone ?: $request->no_hp,
                'campaign_id'        => $campaignId,
                'campaign_title_raw' => $campaignTitle,
                'tanggal'            => $request->tanggal,
                'jam'                => $request->jam ?: now()->format('H:i:s'),
                'nominal'            => $request->nominal,
                'kode_unik'          => 0,
                'total'              => $request->nominal,
                'via_bayar'          => $viaBayarText,
                'bank_id'            => $viaBayarText,
                'payment_via_id'     => $paymentViaId,
                'status_bayar'       => $request->status_bayar ?: 'success',
                'channel_donasi'     => strtolower($source),
                'channel_konversi'   => 'manual',
                'pic_transaksi'      => Auth::user()->name,
                'sumber_data'        => $source,
                'ref_asal'           => 'MNL-' . strtoupper(Str::random(8)),
                'batch_tarik'        => 'manual-' . date('Y-m'),
                'tgl_input'          => now(),
            ]);

            // Hubungkan otomatis ke User (List Donatur) & tabel donations
            try {
                $this->engine->syncHarpaRecordToWeb(
                    name: (string)$request->nama_lengkap,
                    phone: $cleanPhone ?: $request->no_hp,
                    email: $request->email ? trim((string)$request->email) : null,
                    campaignId: $campaignId,
                    amount: (float)$request->nominal,
                    tanggal: (string)$request->tanggal,
                    jam: $request->jam ?: now()->format('H:i:s'),
                    viaBayar: $viaBayarText,
                    statusBayar: $request->status_bayar ?: 'success',
                    source: $source,
                    donasiId: $donasiId,
                    donaturId: $donaturId,
                    paymentViaId: $paymentViaId
                );
            } catch (\Throwable $syncErr) {
                Log::warning('Gagal sinkron donasi manual ke List Donatur: ' . $syncErr->getMessage());
            }

            DB::commit();

            return redirect()->route('admin.harpa.import_donasi')
                ->with('success', "Donasi manual berhasil dicatat! ID: {$donasiId} | Donatur: {$request->nama_lengkap} ({$donaturId}) | Rp " . number_format($request->nominal, 0, ',', '.'));
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Gagal simpan donasi manual Harpa: ' . $e->getMessage());
            return back()->withInput()->with('error', 'Gagal menyimpan donasi manual: ' . $e->getMessage());
        }
    }

    /**
     * Submit File Impor Data Donasi (FH, IM, WA).
     */
    public function importDonationsSubmit(Request $request)
    {
        if (!Auth::user()?->canUploadManageDonorData()) {
            return back()->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengunggah data donasi.');
        }

        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $request->validate([
            'file'            => 'required|file|max:51200',
            'source'          => 'required|in:FH,IM,WA',
            'periode'         => 'required|string|regex:/^\d{4}-\d{2}$/',
            'commit_directly' => 'nullable|boolean',
        ]);

        $file = $request->file('file');
        $source = $request->source;
        $periode = $request->periode;
        $userName = Auth::user()->name;
        $commitDirectly = (bool) $request->commit_directly;

        try {
            $res = $this->engine->processDonationImport(
                $file->getRealPath(),
                $source,
                $periode,
                $userName,
                $commitDirectly,
                $file->getClientOriginalExtension()
            );

            if ($res['status'] === 'COLUMN_MISMATCH') {
                return back()->withInput()->with('warning', $res['message']);
            }

            if ($res['status'] === 'SUCCESS') {
                session()->forget('harpa_pending_import');
                $redirect = redirect()->route('admin.harpa.import_donasi')
                    ->with('success', $res['message']);
                if (!empty($res['warning'])) {
                    $redirect->with('warning', $res['warning']);
                }
                return $redirect;
            }

            if ($res['status'] === 'STOP') {
                session(['harpa_pending_import' => $res]);
                return redirect()->route('admin.harpa.papan_kerja')
                    ->with('warning', "Proses impor tertahan di Gerbang Berhenti (Papan Kerja): " . ($res['message'] ?? 'Terdapat nomor baru atau judul campaign yang belum dipetakan.'));
            }

            return back()->with('error', $res['message'] ?? 'Terjadi kesalahan saat memproses data.');
        } catch (\Throwable $e) {
            Log::error('Harpa Import Donasi Error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);
            return back()->with('error', 'Terjadi kendala saat memproses file impor. Pastikan format file valid atau hubungi administrator.');
        }
    }

    /**
     * Tahap 1 Impor Bertahap (AJAX): Unggah, parsing, dan pecah ke chunk 2.000 baris agar bebas 504 timeout.
     */
    public function importDonationsPrepare(Request $request)
    {
        if (!Auth::user()?->canUploadManageDonorData()) {
            return response()->json([
                'status'  => 'ERROR',
                'message' => 'Akses ditolak: Anda tidak memiliki izin untuk mengunggah data donasi.',
            ], 403);
        }

        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $request->validate([
            'file'            => 'required|file|max:51200',
            'source'          => 'required|in:FH,IM,WA',
            'periode'         => 'required|string|regex:/^\d{4}-\d{2}$/',
            'commit_directly' => 'nullable|boolean',
        ]);

        $file = $request->file('file');
        $source = $request->source;
        $periode = $request->periode;
        $userName = Auth::user()->name;
        $commitDirectly = (bool) $request->commit_directly;

        try {
            $res = $this->engine->prepareDonationImportChunks(
                $file->getRealPath(),
                $source,
                $periode,
                $userName,
                $commitDirectly,
                $file->getClientOriginalExtension(),
                2000
            );

            if ($res['status'] === 'COLUMN_MISMATCH') {
                return response()->json([
                    'status'           => 'COLUMN_MISMATCH',
                    'message'          => $res['message'],
                    'missing_required' => $res['missing_required'] ?? [],
                    'detected_headers' => $res['detected_headers'] ?? [],
                ]);
            }

            if ($res['status'] === 'SUCCESS') {
                session()->forget('harpa_pending_import');
                session()->flash('success', $res['message']);
                if (!empty($res['warning'])) {
                    session()->flash('warning', $res['warning']);
                }
                return response()->json([
                    'status'   => 'SUCCESS',
                    'message'  => $res['message'],
                    'redirect' => route('admin.harpa.import_donasi'),
                ]);
            }

            if ($res['status'] === 'PREVIEW') {
                return response()->json($res);
            }

            if ($res['status'] === 'STOP' || $res['status'] === 'SIAP') {
                session(['harpa_pending_import' => $res]);
                session()->flash('warning', "Proses impor tertahan di Gerbang Berhenti (Papan Kerja): " . ($res['message'] ?? 'Terdapat nomor baru atau judul campaign yang belum dipetakan.'));
                return response()->json([
                    'status'   => $res['status'],
                    'message'  => $res['message'] ?? 'Dialihkan ke Papan Kerja.',
                    'redirect' => route('admin.harpa.papan_kerja'),
                ]);
            }

            return response()->json($res);
        } catch (\Throwable $e) {
            Log::error('Harpa Prepare Import Error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json([
                'status'  => 'ERROR',
                'message' => 'Gagal membaca atau memeriksa file. Pastikan format file sesuai template.',
            ], 422);
        }
    }

    /**
     * Batalkan pratinjau impor donasi (hapus berkas sementara tanpa menyentuh DB).
     */
    public function importDonationsCancel(Request $request)
    {
        if (!Auth::user()?->canUploadManageDonorData()) {
            return response()->json(['status' => 'ERROR', 'message' => 'Akses ditolak.'], 403);
        }

        $token = (string) $request->input('token', '');
        $this->engine->cancelDonationImportPreview($token);

        return response()->json([
            'status'  => 'CANCELLED',
            'message' => 'Unggahan dibatalkan. Tidak ada data yang disimpan ke database.',
        ]);
    }

    /**
     * Alihkan pratinjau impor donasi ke Papan Kerja untuk pemeriksaan nomor baru/alias.
     */
    public function importDonationsToPapanKerja(Request $request)
    {
        if (!Auth::user()?->canUploadManageDonorData()) {
            return response()->json(['status' => 'ERROR', 'message' => 'Akses ditolak.'], 403);
        }

        $token = (string) $request->input('token', '');
        $stopSummary = $this->engine->getDonationPreviewStopSummary($token);
        if (!$stopSummary) {
            return response()->json([
                'status'  => 'ERROR',
                'message' => 'Sesi pratinjau tidak ditemukan atau sudah kedaluwarsa.',
            ], 404);
        }

        session(['harpa_pending_import' => $stopSummary]);
        session()->flash('warning', 'Impor tertahan di Papan Kerja agar nomor baru dan alias campaign dapat diperiksa terlebih dahulu.');

        return response()->json([
            'status'   => 'REDIRECT',
            'redirect' => route('admin.harpa.papan_kerja'),
        ]);
    }

    /**
     * Tahap 2 Impor Bertahap (AJAX): Simpan 1 chunk (maks 2.000 baris) per request.
     */
    public function importDonationsChunk(Request $request)
    {
        if (!Auth::user()?->canUploadManageDonorData()) {
            return response()->json([
                'status'  => 'ERROR',
                'message' => 'Akses ditolak: Anda tidak memiliki izin untuk mengunggah data donasi.',
            ], 403);
        }

        $request->validate([
            'token'       => 'required|string',
            'chunk_index' => 'required|integer|min:0',
        ]);

        try {
            $res = $this->engine->commitDonationChunk(
                $request->input('token'),
                (int) $request->input('chunk_index')
            );

            if (($res['status'] ?? '') === 'ALL_DONE') {
                session()->forget('harpa_pending_import');
                session()->flash('success', $res['message']);
                if (!empty($res['warning'])) {
                    session()->flash('warning', $res['warning']);
                }
                $res['redirect'] = route('admin.harpa.import_donasi');
            }

            return response()->json($res);
        } catch (\Throwable $e) {
            Log::error('Harpa Chunk Import Error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json([
                'status'  => 'ERROR',
                'message' => 'Terjadi kendala saat menyimpan batch data. Silakan coba lagi.',
            ], 500);
        }
    }

    /**
     * Hapus massal 1 batch impor donasi bertahap (Khusus Super Admin).
     */
    public function deleteDonationBatch(Request $request)
    {
        $user = Auth::user();
        if (!$user || !$user->isAdmin()) {
            return response()->json([
                'status'  => 'ERROR',
                'message' => 'Akses ditolak: Hanya Super Admin yang berhak menghapus batch data massal.',
            ], 403);
        }

        $request->validate([
            'kontrol_id'   => 'required|integer|min:1',
            'confirm_text' => 'required|string',
        ]);

        if (strtoupper(trim((string) $request->input('confirm_text'))) !== 'HAPUS') {
            return response()->json([
                'status'  => 'ERROR',
                'message' => 'Ketik HAPUS untuk mengonfirmasi penghapusan batch massal.',
            ], 422);
        }

        try {
            $res = $this->engine->deleteDonationImportBatchChunk(
                (int) $request->input('kontrol_id'),
                2000
            );

            if (!empty($res['done'])) {
                session()->flash('success', $res['message']);
            }

            return response()->json($res);
        } catch (\Throwable $e) {
            Log::error('Harpa Batch Delete Error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'status'  => 'ERROR',
                'message' => 'Terjadi kendala saat menghapus batch data. Silakan coba lagi.',
            ], 500);
        }
    }

    /**
     * Modul Riwayat Blast Everpro (Alur B) & 6 Diagnosa Integritas.
     */
    public function blastHistory(Request $request)
    {
        $query = RawBlast::latest('timestamp_blast');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('batch')) {
            $query->where('batch_tarik', 'like', "%{$request->batch}%");
        }
        if ($request->filled('search')) {
            $query->where(function($q) use ($request) {
                $q->where('receiver_number', 'like', "%{$request->search}%")
                  ->orWhere('broadcast_id', 'like', "%{$request->search}%");
            });
        }

        $blasts = $query->paginate(25)->withQueryString();
        $diagnosa = $this->engine->getDiagnosaBlast();
        $kontrolBlast = KontrolBlast::latest('tgl_blast')->take(15)->get();
        $broadcastSummary = RawBlast::selectRaw('broadcast_id, MIN(batch_tarik) as batch_label, MIN(timestamp_blast) as first_ts, COUNT(*) as total_rows')
            ->groupBy('broadcast_id')
            ->orderByDesc('first_ts')
            ->take(30)
            ->get();
        $campaigns = Campaign::orderBy('title')->get(['id', 'title']);

        return view('admin.harpa.blast_history', [
            'active'           => 'harpa_blast',
            'blasts'           => $blasts,
            'diagnosa'         => $diagnosa,
            'kontrolBlast'     => $kontrolBlast,
            'broadcastSummary' => $broadcastSummary,
            'campaigns'        => $campaigns,
            'blastPreview'     => session('harpa_blast_preview'),
        ]);
    }

    /**
     * Submit Impor Ekspor Blast Everpro (2 langkah: layar periksa dulu, simpan setelah dikonfirmasi).
     */
    public function importBlastSubmit(Request $request)
    {
        if (!Auth::user()?->canUploadManageDonorData()) {
            return back()->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengunggah data blast.');
        }

        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        // Pembatalan layar periksa
        if ($request->boolean('cancel_preview')) {
            $preview = session('harpa_blast_preview');
            if (!empty($preview['temp_path']) && @is_file($preview['temp_path'])) {
                @unlink($preview['temp_path']);
            }
            session()->forget('harpa_blast_preview');
            return redirect()->route('admin.harpa.blast_history')->with('success', 'Unggahan blast dibatalkan. Tidak ada data yang tersimpan.');
        }

        // Langkah 2: Konfirmasi simpan dari layar periksa
        if ($request->filled('confirm_token')) {
            $preview = session('harpa_blast_preview');
            if (!$preview || ($preview['token'] ?? '') !== $request->input('confirm_token') || empty($preview['temp_path']) || !is_file($preview['temp_path'])) {
                return redirect()->route('admin.harpa.blast_history')->with('error', 'Sesi layar periksa tidak ditemukan atau sudah kedaluwarsa. Silakan unggah ulang file.');
            }

            $perBroadcastMeta = [];
            foreach ((array) $request->input('broadcast_meta', []) as $bid => $meta) {
                $perBroadcastMeta[$bid] = [
                    'jenis'       => $meta['jenis'] ?? 'jumat',
                    'tanggal'     => $meta['tanggal'] ?? date('Y-m-d'),
                    'campaign_id' => !empty($meta['campaign_id']) ? (int) $meta['campaign_id'] : null,
                ];
            }

            try {
                $res = $this->engine->processBlastImport(
                    $preview['temp_path'],
                    $preview['batch_label'],
                    Auth::user()->name,
                    $preview['extension'] ?? null,
                    false,
                    (bool) ($preview['convert_utc'] ?? true),
                    $perBroadcastMeta
                );

                @unlink($preview['temp_path']);
                session()->forget('harpa_blast_preview');

                if ($res['status'] === 'SUCCESS') {
                    return redirect()->route('admin.harpa.blast_history')->with('success', $res['message']);
                }

                return back()->with('error', $res['message'] ?? 'Gagal memproses data blast.');
            } catch (\Throwable $e) {
                Log::error('Harpa Confirm Blast Error: ' . $e->getMessage());
                return back()->with('error', 'Terjadi kendala saat menyimpan data blast.');
            }
        }

        // Langkah 1: Unggah & tampilkan layar periksa (dry run, belum disimpan ke DB)
        $request->validate([
            'file'        => 'required|file|max:51200',
            'batch_type'  => 'required|in:jumat,payday,perkenalan',
            'batch_date'  => 'required|date',
        ]);

        $batchLabel = $request->batch_type . '-' . $request->batch_date;
        $file = $request->file('file');
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $convertUtc = $request->has('convert_utc') ? $request->boolean('convert_utc') : true;

        try {
            $previewDir = storage_path('app/harpa_previews');
            if (!is_dir($previewDir)) {
                mkdir($previewDir, 0755, true);
            }
            $token = (string) Str::uuid();
            $tempPath = "{$previewDir}/blast_{$token}.{$ext}";
            copy($file->getRealPath(), $tempPath);

            $preview = $this->engine->processBlastImport($tempPath, $batchLabel, Auth::user()->name, $ext, true, $convertUtc);
            $preview['token'] = $token;
            $preview['temp_path'] = $tempPath;
            $preview['extension'] = $ext;
            $preview['convert_utc'] = $convertUtc;
            $preview['file_name'] = $file->getClientOriginalName();

            session(['harpa_blast_preview' => $preview]);

            return redirect()->route('admin.harpa.blast_history')
                ->with('success', 'File blast berhasil diperiksa. Periksa ringkasan & tetapkan jenis/campaign per BROADCAST ID lalu tekan Simpan.');
        } catch (\Throwable $e) {
            Log::error('Harpa Import Blast Preview Error: ' . $e->getMessage());
            return back()->with('error', 'Terjadi kendala saat memeriksa file blast. Pastikan format file valid.');
        }
    }

    /**
     * Perbaiki label / jenis / tanggal / campaign untuk satu BROADCAST ID tertentu (Poin 6).
     */
    public function updateBroadcastMeta(Request $request)
    {
        if (!Auth::user()?->canUploadManageDonorData()) {
            return back()->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengubah metadata broadcast.');
        }

        $request->validate([
            'broadcast_id' => 'required|string|max:120',
            'batch_type'   => 'required|in:jumat,payday,perkenalan',
            'batch_date'   => 'required|date',
            'campaign_id'  => 'nullable|exists:campaigns,id',
        ]);

        $newLabel = $request->batch_type . '-' . $request->batch_date;
        $updatePayload = ['batch_tarik' => $newLabel];
        if (\Illuminate\Support\Facades\Schema::hasColumn('raw_blast', 'jenis_broadcast')) {
            $updatePayload['jenis_broadcast'] = $request->batch_type;
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('raw_blast', 'campaign_id')) {
            $updatePayload['campaign_id'] = $request->filled('campaign_id') ? (int) $request->campaign_id : null;
        }

        $updated = RawBlast::where('broadcast_id', $request->broadcast_id)->update($updatePayload);

        return back()->with('success', "Label BROADCAST ID {$request->broadcast_id} berhasil diperbarui ke {$newLabel} ({$updated} baris).");
    }

    /**
     * Hapus unggahan blast per BROADCAST ID (Khusus Super Admin, Poin 6).
     */
    public function deleteBroadcast(Request $request)
    {
        if (!Auth::user()?->isAdmin()) {
            return back()->with('error', 'Akses ditolak: Hanya Super Admin yang dapat menghapus data per BROADCAST ID.');
        }

        $request->validate([
            'broadcast_id' => 'required|string|max:120',
        ]);

        $bid = $request->input('broadcast_id');
        $deleted = RawBlast::where('broadcast_id', $bid)->delete();
        RefPerkenalanTerkirim::where('broadcast_id', $bid)->delete();

        return back()->with('success', "Data BROADCAST ID {$bid} ({$deleted} baris) berhasil dihapus. Anda dapat mengunggah ulang dengan label yang benar.");
    }

    /**
     * Fitur Catat Manual Blast dinonaktifkan sesuai revisi Poin 6 (status resmi hanya dari ekspor Everpro).
     */
    public function storeManualBlast(Request $request)
    {
        return redirect()->route('admin.harpa.blast_history')
            ->with('error', 'Fitur Catat Manual Blast dinonaktifkan. Status riwayat blast resmi hanya berasal dari unggahan ekspor Everpro.');
    }

    /**
     * Modul Cek Nomor WhatsApp (WBS Pro) & Nomor Mati (Alur E).
     */
    public function wbsPro(Request $request)
    {
        $deadNumbers = MasterNomor::where('wa_aktif', false)
            ->with('donatur')
            ->latest('updated_at')
            ->paginate(25);

        $totalDead = MasterNomor::where('wa_aktif', false)->count();
        $recentChecks = RawCekWa::latest('tgl_cek')->take(10)->get();

        return view('admin.harpa.wbs_pro', [
            'active'       => 'harpa_wbs',
            'deadNumbers'  => $deadNumbers,
            'totalDead'    => $totalDead,
            'recentChecks' => $recentChecks,
            'wbsPreview'   => session('harpa_wbs_preview'),
        ]);
    }

    /**
     * Submit File Hasil Cek WBS Pro (2 langkah: layar periksa dulu, simpan setelah tombol Simpan ditekan).
     */
    public function importWbsSubmit(Request $request)
    {
        if (!Auth::user()?->canUploadManageDonorData()) {
            return back()->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengunggah hasil WBS Pro.');
        }

        if ($request->boolean('cancel_preview')) {
            $preview = session('harpa_wbs_preview');
            if (!empty($preview['temp_path']) && @is_file($preview['temp_path'])) {
                @unlink($preview['temp_path']);
            }
            session()->forget('harpa_wbs_preview');
            return redirect()->route('admin.harpa.wbs')->with('success', 'Unggahan hasil WBS Pro dibatalkan. Tidak ada data yang tersimpan.');
        }

        if ($request->filled('confirm_token')) {
            $preview = session('harpa_wbs_preview');
            if (!$preview || ($preview['token'] ?? '') !== $request->input('confirm_token') || empty($preview['temp_path']) || !is_file($preview['temp_path'])) {
                return redirect()->route('admin.harpa.wbs')->with('error', 'Sesi layar periksa WBS Pro tidak ditemukan. Silakan unggah ulang file.');
            }

            $res = $this->engine->processWbsDeadNumbersImport(
                $preview['temp_path'],
                $preview['batch_label'],
                Auth::user()->name,
                $preview['extension'] ?? null,
                false
            );

            @unlink($preview['temp_path']);
            session()->forget('harpa_wbs_preview');

            if ($res['status'] === 'SUCCESS') {
                return redirect()->route('admin.harpa.wbs')->with('success', $res['message']);
            }
            return back()->with('error', $res['message'] ?? 'Gagal memproses hasil WBS Pro.');
        }

        $request->validate([
            'file'        => 'required|file|max:15360',
            'batch_label' => 'nullable|string|max:100',
        ]);

        $file = $request->file('file');
        $batchLabel = $request->batch_label ?: ('wbs-' . date('Y-m-d'));
        $ext = strtolower((string) $file->getClientOriginalExtension());

        $previewDir = storage_path('app/harpa_previews');
        if (!is_dir($previewDir)) {
            mkdir($previewDir, 0755, true);
        }
        $token = (string) Str::uuid();
        $tempPath = "{$previewDir}/wbs_{$token}.{$ext}";
        copy($file->getRealPath(), $tempPath);

        $preview = $this->engine->processWbsDeadNumbersImport($tempPath, $batchLabel, Auth::user()->name, $ext, true);
        $preview['token'] = $token;
        $preview['temp_path'] = $tempPath;
        $preview['extension'] = $ext;
        $preview['file_name'] = $file->getClientOriginalName();

        session(['harpa_wbs_preview' => $preview]);

        return redirect()->route('admin.harpa.wbs')
            ->with('success', 'File WBS Pro selesai diperiksa. Cek ringkasan di bawah ini lalu tekan Simpan untuk memproses.');
    }

    /**
     * Tandai Nomor Mati / Aktif Kembali Secara Manual.
     */
    public function storeManualDeadNumber(Request $request)
    {
        if (!Auth::user()?->canUploadManageDonorData()) {
            return back()->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengubah status nomor donatur.');
        }

        $request->validate([
            'no_hp'       => 'required|string|max:50',
            'status_wa'   => 'required|in:0,1',
            'tgl_cek'     => 'required|date',
            'catatan'     => 'nullable|string|max:255',
        ]);

        $norm = MasterNomor::normalize($request->no_hp);
        $phone = $norm['number'];
        if (!$norm['is_valid'] || !$phone) {
            return back()->withInput()->with('error', 'Format nomor HP tidak valid (wajib 628... panjang 11-14 digit).');
        }

        $isWaAktif = (bool)$request->status_wa;

        DB::beginTransaction();
        try {
            // Update MasterNomor jika ada (pakai kosakata standar: aktif / salah)
            $master = MasterNomor::find($phone);
            if ($master) {
                $master->wa_aktif = $isWaAktif;
                $master->status_nomor = $isWaAktif ? 'aktif' : 'salah';
                if (!empty($request->catatan)) {
                    $master->catatan = $request->catatan;
                }
                $master->save();
            }

            if (!$isWaAktif) {
                // Catat di RawCekWa sebagai nomor mati
                RawCekWa::updateOrCreate(
                    ['no_hp' => $phone],
                    [
                        'is_wa_aktif' => false,
                        'tgl_cek'     => $request->tgl_cek,
                        'catatan'     => $request->catatan ?: ('Ditandai manual oleh ' . Auth::user()->name),
                        'batch_tarik' => 'manual-' . date('Y-m'),
                    ]
                );
            } else {
                // Jika aktif kembali, hapus dari catatan nomor mati
                RawCekWa::where('no_hp', $phone)->delete();
            }

            DB::commit();

            $statusText = $isWaAktif ? 'AKTIF KEMBALI' : 'MATI (TIDAK AKTIF)';
            return redirect()->route('admin.harpa.wbs')
                ->with('success', "Nomor {$phone} berhasil diperbarui statusnya menjadi: {$statusText}!");
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withInput()->with('error', 'Gagal memperbarui status nomor: ' . $e->getMessage());
        }
    }

    /**
     * ALUR C: Rekap per nomor & waterfall keputusan.
     */
    public function rekapSegmen(Request $request)
    {
        $filterSegmen = $request->query('segmen');
        $search = $request->query('search');

        $segments = $this->engine->getRekapSegments($filterSegmen, $search);

        // Agregasi jumlah per segmen (samakan key dengan segmen dari engine)
        $counts = [
            'total'                  => count($segments),
            'AKTIF Donatur'          => 0,
            'AKTIF Pembaca'          => 0,
            'PANTAU Data Belum Cukup'=> 0,
            'BELUM PERNAH DI-BLAST'  => 0,
            'ARSIP Nomor Bermasalah' => 0,
            'ARSIP Tidak Pernah Baca'=> 0,
            'ARSIP Berhenti Baca'    => 0,
            'ARSIP Nomor Tidak Valid'=> 0,
        ];

        // Jika ada filter, ambil total semua segmen untuk kartu ringkasan
        $allSegs = $filterSegmen ? $this->engine->getRekapSegments() : $segments;
        foreach ($allSegs as $s) {
            $segName = $s['segmen'];
            if (isset($counts[$segName])) {
                $counts[$segName]++;
            }
        }
        $counts['total'] = count($allSegs);

        $perPage = 50;
        $page = max(1, (int) $request->query('page', 1));
        $totalItems = count($segments);
        $pagedItems = array_slice($segments, ($page - 1) * $perPage, $perPage);
        $paginator = new \Illuminate\Pagination\LengthAwarePaginator(
            $pagedItems,
            $totalItems,
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('admin.harpa.rekap_segmen', [
            'active'       => 'harpa_rekap',
            'segments'     => $paginator,
            'counts'       => $counts,
            'filterSegmen' => $filterSegmen,
            'search'       => $search,
        ]);
    }

    /**
     * ALUR D: Daftar kirim untuk tim CRM.
     */
    public function daftarKirim(Request $request)
    {
        $tab = $request->query('tab', 'jumat');
        $bulan = $request->query('bulan');
        $sumber = $request->query('sumber');
        $batchDate = $request->query('batch_date', date('Y-m-d'));
        $paydayDay = $request->filled('payday_day') ? (int) $request->query('payday_day') : null;

        // Kunci Daftar Kirim jika ada pemeriksa DIAGNOSA wajib yang gagal (Poin 11)
        $diagnosaLocked = $this->engine->isDiagnosaLocked();
        $diagnosaStatus = $diagnosaLocked ? $this->engine->getDiagnosaBlast() : [];

        $data = $diagnosaLocked ? [] : match ($tab) {
            'jumat'       => $this->engine->getKirimJumatList(),
            'payday'      => $this->engine->getKirimPaydayList($batchDate, $paydayDay),
            'perkenalan'  => $this->engine->getKirimPerkenalanList($bulan, $sumber),
            'jumat_baru'  => $this->engine->getKirimJumatBaruList(),
            'nomor_mati'  => $this->engine->getAlertNomorMatiList(),
            default       => $this->engine->getKirimJumatList(),
        };

        // Ambil status tracking internal CRM (terpisah dari raw_blast agar tidak mengotori waterfall)
        $batchLabel = $tab . '-' . $batchDate;
        $trackerRecords = collect();
        $historicalNotesMap = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('harpa_daftar_kirim_tracker')) {
            $trackerRecords = DB::table('harpa_daftar_kirim_tracker')
                ->where('tab', $tab)
                ->whereDate('batch_date', $batchDate)
                ->get()
                ->keyBy('no_hp');

            if ($tab === 'payday') {
                $histRows = DB::table('harpa_daftar_kirim_tracker')
                    ->where('tab', 'payday')
                    ->whereNotNull('catatan_crm')
                    ->where('catatan_crm', '!=', '')
                    ->orderByDesc('batch_date')
                    ->orderByDesc('updated_at')
                    ->get(['no_hp', 'catatan_crm']);
                foreach ($histRows as $hr) {
                    if (!isset($historicalNotesMap[$hr->no_hp])) {
                        $historicalNotesMap[$hr->no_hp] = $hr->catatan_crm;
                    }
                }
            }
        }

        // Riwayat resmi dari ekspor Everpro (hanya untuk tampilan referensi)
        $blastRecords = RawBlast::where(function($q) use ($batchDate, $batchLabel) {
            $q->whereDate('timestamp_blast', $batchDate)
              ->orWhere('batch_tarik', $batchLabel);
        })->orderBy('timestamp_blast', 'desc')->get()->keyBy('receiver_number');

        $perkenalanMap = [];
        if ($tab === 'perkenalan') {
            $perkenalanMap = RefPerkenalanTerkirim::whereDate('tgl_dikirim', $batchDate)
                ->pluck('tgl_dikirim', 'no_hp')
                ->all();
        }

        $stats = [
            'total'     => count($data),
            'delivered' => 0,
            'read'      => 0,
            'failed'    => 0,
            'pending'   => 0,
        ];

        foreach ($data as &$row) {
            $phone = $row['no_hp'] ?? ($row['no_hp_lama'] ?? null);
            if (!$phone) {
                $row['current_status'] = 'PENDING';
                $stats['pending']++;
                continue;
            }

            $status = 'PENDING';
            if (isset($trackerRecords[$phone])) {
                $trk = $trackerRecords[$phone];
                $rawStatus = strtoupper((string) $trk->status);
                if (in_array($rawStatus, ['READ', 'DELIVERED', 'FAILED', 'PENDING'], true)) {
                    $status = $rawStatus;
                }
                if (!empty($trk->catatan_crm)) {
                    $row['catatan'] = $trk->catatan_crm;
                    $row['catatan_crm'] = $trk->catatan_crm;
                }
            } elseif (isset($blastRecords[$phone])) {
                $rawStatus = strtoupper($blastRecords[$phone]->status);
                if (str_contains($rawStatus, 'READ')) {
                    $status = 'READ';
                } elseif (str_contains($rawStatus, 'DELIVER') || str_contains($rawStatus, 'SUCC')) {
                    $status = 'DELIVERED';
                } elseif (str_contains($rawStatus, 'FAIL')) {
                    $status = 'FAILED';
                }
            } elseif (isset($perkenalanMap[$phone])) {
                $status = 'DELIVERED';
            }

            $row['current_status'] = $status;
            if (empty($row['catatan_crm']) && isset($historicalNotesMap[$phone])) {
                $row['catatan'] = $historicalNotesMap[$phone];
                $row['catatan_crm'] = $historicalNotesMap[$phone];
            }

            if ($status === 'READ') {
                $stats['read']++;
            } elseif ($status === 'DELIVERED') {
                $stats['delivered']++;
            } elseif ($status === 'FAILED') {
                $stats['failed']++;
            } else {
                $stats['pending']++;
            }
        }
        unset($row);

        $stats['finished'] = $stats['read'] + $stats['delivered'] + $stats['failed'];
        $stats['percent'] = $stats['total'] > 0 ? round(($stats['finished'] / $stats['total']) * 100) : 0;

        // Pagination server-side agar halaman tidak berat (sebelumnya 8,4 MB / 42 detik)
        $perPage = 50;
        $page = max(1, (int) $request->query('page', 1));
        $totalData = count($data);
        $pagedData = array_slice($data, ($page - 1) * $perPage, $perPage);
        $paginator = new \Illuminate\Pagination\LengthAwarePaginator(
            $pagedData,
            $totalData,
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $clientData = [];
        foreach ($pagedData as $r) {
            $phone = $r['no_hp'] ?? ($r['no_hp_lama'] ?? '');
            $name = $r['nama'] ?? ($r['nama_lengkap'] ?? 'Donatur');
            $donaturId = $r['donatur_id'] ?? '-';
            $status = $r['current_status'] ?? 'PENDING';
            $totalDonasi = $r['total_donasi'] ?? 0;

            $clientData[] = [
                'no_hp'           => (string)$phone,
                'nama'            => (string)$name,
                'donatur_id'      => (string)$donaturId,
                'total_donasi'    => (int)$totalDonasi,
                'status'          => (string)$status,
                'segmen'          => (string)($r['segmen'] ?? ''),
                'jadwal'          => (string)($r['jadwal'] ?? ''),
                'alasan'          => (string)($r['alasan'] ?? ''),
                'read_terakhir'   => isset($r['read_terakhir']) && $r['read_terakhir'] ? $r['read_terakhir']->format('d M Y') : 'Belum Pernah',
                'tanggal_kirim'   => (string)($r['tanggal_kirim'] ?? ''),
                'sumber'          => (string)($r['sumber'] ?? ''),
                'bulan_donasi'    => (string)($r['bulan_donasi'] ?? ''),
                'frekuensi'       => (int)($r['frekuensi'] ?? 0),
                'program'         => (string)($r['program_terakhir'] ?? ''),
                'tgl_dikenalkan'  => (string)($r['tgl_dikenalkan'] ?? ''),
                'sisa_hari_baru'  => (int)($r['sisa_hari_baru'] ?? 0),
                'donasi_terakhir' => (string)($r['donasi_terakhir'] ?? ($r['tgl_donasi_terakhir'] ?? '-')),
                'pic_crm'         => (string)($r['pic_crm'] ?? ''),
                'catatan'         => (string)($r['catatan'] ?? ($r['catatan_crm'] ?? '')),
                'catatan_crm'     => (string)($r['catatan_crm'] ?? ($r['catatan'] ?? '')),
            ];
        }

        return view('admin.harpa.daftar_kirim', [
            'active'          => 'harpa_daftar_kirim',
            'tab'             => $tab,
            'data'            => $paginator,
            'clientData'      => $clientData,
            'bulan'           => $bulan,
            'sumber'          => $sumber,
            'batchDate'       => $batchDate,
            'paydayDay'       => $paydayDay,
            'batchLabel'      => $batchLabel,
            'stats'           => $stats,
            'diagnosaLocked'  => $diagnosaLocked,
            'diagnosaStatus'  => $diagnosaStatus,
            'crmNotesPreview' => session('harpa_crm_notes_preview'),
        ]);
    }

    /**
     * Update status tracking pengiriman broadcast (Alur D)
     * Mendukung update per nomor atau batch massal via AJAX
     */
    public function updateDaftarKirimStatus(Request $request)
    {
        $validated = $request->validate([
            'phones'     => 'required',
            'status'     => 'required|in:PENDING,DELIVERED,READ,FAILED',
            'tab'        => 'nullable|string',
            'batch_date' => 'nullable|date',
            'catatan'    => 'nullable|string',
        ]);

        $rawPhones = is_array($validated['phones']) ? $validated['phones'] : [$validated['phones']];
        $status = strtoupper($validated['status']);
        $tab = $validated['tab'] ?? 'jumat';
        $batchDate = $validated['batch_date'] ?? date('Y-m-d');
        $batchLabel = $tab . '-' . $batchDate;
        $catatan = $validated['catatan'] ?? null;

        $phones = [];
        foreach ($rawPhones as $p) {
            $norm = MasterNomor::normalize((string) $p);
            if ($norm['is_valid'] && !empty($norm['number'])) {
                $phones[] = $norm['number'];
            }
        }
        $phones = array_values(array_unique($phones));

        if (empty($phones)) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada nomor WhatsApp yang valid.'
            ], 422);
        }

        // Pastikan tabel tracker terpisah tersedia (status tracker tidak boleh masuk raw_blast/waterfall)
        if (!\Illuminate\Support\Facades\Schema::hasTable('harpa_daftar_kirim_tracker')) {
            \Illuminate\Support\Facades\Schema::create('harpa_daftar_kirim_tracker', function (\Illuminate\Database\Schema\Blueprint $table) {
                $table->id();
                $table->string('no_hp', 32)->index();
                $table->string('tab', 32)->default('jumat');
                $table->date('batch_date')->index();
                $table->string('status', 20)->default('PENDING');
                $table->text('catatan_crm')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['no_hp', 'tab', 'batch_date'], 'hdk_tracker_unique');
            });
        }

        DB::beginTransaction();
        try {
            $now = now();
            if ($status === 'PENDING' && ($catatan === null || trim($catatan) === '')) {
                DB::table('harpa_daftar_kirim_tracker')
                    ->where('tab', $tab)
                    ->whereDate('batch_date', $batchDate)
                    ->whereIn('no_hp', $phones)
                    ->delete();
            } else {
                foreach ($phones as $phone) {
                    $existing = DB::table('harpa_daftar_kirim_tracker')
                        ->where('no_hp', $phone)
                        ->where('tab', $tab)
                        ->whereDate('batch_date', $batchDate)
                        ->first();

                    $payload = [
                        'status'      => $status,
                        'updated_by'  => Auth::id(),
                        'updated_at'  => $now,
                    ];
                    if ($catatan !== null) {
                        $payload['catatan_crm'] = trim($catatan);
                    }

                    if ($existing) {
                        DB::table('harpa_daftar_kirim_tracker')
                            ->where('id', $existing->id)
                            ->update($payload);
                    } else {
                        DB::table('harpa_daftar_kirim_tracker')->insert(array_merge($payload, [
                            'no_hp'      => $phone,
                            'tab'        => $tab,
                            'batch_date' => $batchDate,
                            'created_at' => $now,
                        ]));
                    }
                }
            }

            DB::commit();

            return response()->json([
                'success'       => true,
                'message'       => count($phones) . ' nomor berhasil diupdate ke status ' . $status . ' (catatan kerja CRM, tidak mengubah riwayat resmi Everpro).',
                'status'        => $status,
                'updated_count' => count($phones),
                'phones'        => $phones,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error updateDaftarKirimStatus: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kendala saat memperbarui status pengiriman. Silakan coba lagi atau hubungi administrator.'
            ], 500);
        }
    }

    /**
     * Ekspor Daftar Kirim ke Excel (.xlsx) dengan Nomor HP bertipe teks agar tidak berubah menjadi 6,28E+12 di Excel.
     */
    public function exportDaftarKirim(Request $request, string $type)
    {
        if (!Auth::user()?->canDownloadDonorData()) {
            return redirect()->route('admin.harpa.daftar_kirim')->with('error', 'Akses ditolak: Hanya Super Admin, CRM, CS Web, Data Analyst, atau staf berizin yang dapat mengekspor Daftar Kirim.');
        }

        if ($this->engine->isDiagnosaLocked()) {
            return redirect()->route('admin.harpa.daftar_kirim')->with('error', 'Daftar Kirim sedang terkunci karena ada pemeriksa DIAGNOSA yang gagal. Perbaiki data blast terlebih dahulu.');
        }

        $bulan = $request->query('bulan');
        $sumber = $request->query('sumber');
        $batchDate = $request->query('batch_date', date('Y-m-d'));
        $paydayDay = $request->filled('payday_day') ? (int) $request->query('payday_day') : null;
        $maskPhone = (bool) $request->query('mask', false);

        $data = match ($type) {
            'jumat'       => $this->engine->getKirimJumatList(),
            'payday'      => $this->engine->getKirimPaydayList($batchDate, $paydayDay),
            'perkenalan'  => $this->engine->getKirimPerkenalanList($bulan, $sumber),
            'jumat_baru'  => $this->engine->getKirimJumatBaruList(),
            'nomor_mati'  => $this->engine->getAlertNomorMatiList(),
            default       => [],
        };

        // Muat catatan CRM per nomor untuk tanggal kirim ini jika tersedia (+ fallback historis payday)
        $notesMap = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('harpa_daftar_kirim_tracker')) {
            $notesMap = DB::table('harpa_daftar_kirim_tracker')
                ->where('tab', $type)
                ->whereDate('batch_date', $batchDate)
                ->pluck('catatan_crm', 'no_hp')
                ->all();

            if ($type === 'payday') {
                $histNotes = DB::table('harpa_daftar_kirim_tracker')
                    ->where('tab', 'payday')
                    ->whereNotNull('catatan_crm')
                    ->where('catatan_crm', '!=', '')
                    ->orderByDesc('batch_date')
                    ->orderByDesc('updated_at')
                    ->get(['no_hp', 'catatan_crm']);
                foreach ($histNotes as $hn) {
                    if (empty($notesMap[$hn->no_hp])) {
                        $notesMap[$hn->no_hp] = $hn->catatan_crm;
                    }
                }
            }
        }

        if (!class_exists(\Shuchkin\SimpleXLSXGen::class) && file_exists(app_path('Support/SimpleXLSXGen.php'))) {
            require_once app_path('Support/SimpleXLSXGen.php');
        }

        $asText = fn ($val) => "\0" . (string) $val; // Paksa tipe string di SimpleXLSXGen agar bebas 6,28E+12
        $rows = [];

        if ($type === 'nomor_mati') {
            $rows[] = ['<b>Nomor HP Lama</b>', '<b>Donatur ID</b>', '<b>Nama Lengkap</b>', '<b>Total Donasi</b>', '<b>Donasi Terakhir</b>', '<b>PIC CRM</b>', '<b>Catatan CRM</b>'];
            foreach ($data as $row) {
                $rawPhone = (string) ($row['no_hp_lama'] ?? '');
                $phone = $maskPhone ? substr($rawPhone, 0, 5) . '****' : $rawPhone;
                $rows[] = [
                    $asText($phone),
                    $asText($row['donatur_id'] ?? '-'),
                    (string) ($row['nama_lengkap'] ?? ''),
                    (float) ($row['total_donasi'] ?? 0),
                    $asText($row['donasi_terakhir'] ?? '-'),
                    (string) ($row['pic_crm'] ?? ''),
                    (string) ($notesMap[$rawPhone] ?? ($row['catatan'] ?? '')),
                ];
            }
        } elseif ($type === 'perkenalan') {
            $rows[] = ['<b>Nomor HP</b>', '<b>Total Donasi</b>', '<b>Frekuensi</b>', '<b>Tgl Donasi Terakhir</b>', '<b>Donatur ID</b>', '<b>Nama Lengkap</b>', '<b>Bulan Donasi</b>', '<b>Sumber</b>', '<b>Program Terakhir</b>', '<b>Catatan CRM</b>'];
            foreach ($data as $row) {
                $rawPhone = (string) ($row['no_hp'] ?? '');
                $phone = $maskPhone ? substr($rawPhone, 0, 5) . '****' : $rawPhone;
                $rows[] = [
                    $asText($phone),
                    (float) ($row['total_donasi'] ?? 0),
                    (int) ($row['frekuensi'] ?? 0),
                    $asText($row['tgl_donasi_terakhir'] ?? '-'),
                    $asText($row['donatur_id'] ?? '-'),
                    (string) ($row['nama_lengkap'] ?? ''),
                    $asText($row['bulan_donasi'] ?? '-'),
                    (string) ($row['sumber'] ?? ''),
                    (string) ($row['program_terakhir'] ?? ''),
                    (string) ($notesMap[$rawPhone] ?? ($row['catatan_crm'] ?? '')),
                ];
            }
        } elseif ($type === 'jumat_baru') {
            $rows[] = ['<b>Nomor HP</b>', '<b>Donatur ID</b>', '<b>Nama Lengkap</b>', '<b>Tgl Dikenalkan</b>', '<b>Sisa Jumat Masa Uji</b>', '<b>Sumber</b>', '<b>Bulan Donasi</b>', '<b>Catatan</b>', '<b>Catatan CRM</b>'];
            foreach ($data as $row) {
                $rawPhone = (string) ($row['no_hp'] ?? '');
                $phone = $maskPhone ? substr($rawPhone, 0, 5) . '****' : $rawPhone;
                $rows[] = [
                    $asText($phone),
                    $asText($row['donatur_id'] ?? '-'),
                    (string) ($row['nama_lengkap'] ?? ''),
                    $asText($row['tgl_dikenalkan'] ?? '-'),
                    (int) ($row['sisa_hari_baru'] ?? 0),
                    (string) ($row['sumber'] ?? ''),
                    $asText($row['bulan_donasi'] ?? '-'),
                    (string) ($row['catatan'] ?? ''),
                    (string) ($notesMap[$rawPhone] ?? ($row['catatan_crm'] ?? '')),
                ];
            }
        } elseif ($type === 'payday') {
            $rows[] = ['<b>Nomor HP</b>', '<b>Tanggal Kirim (1-5)</b>', '<b>Donatur ID</b>', '<b>Nama Lengkap</b>', '<b>Sumber</b>', '<b>Bulan Donasi</b>', '<b>Segmen</b>', '<b>Jadwal</b>', '<b>Total Donasi</b>', '<b>Read Terakhir</b>', '<b>Catatan CRM</b>'];
            foreach ($data as $row) {
                $rawPhone = (string) ($row['no_hp'] ?? '');
                $phone = $maskPhone ? substr($rawPhone, 0, 5) . '****' : $rawPhone;
                $rows[] = [
                    $asText($phone),
                    (int) ($row['tanggal_kirim'] ?? 1),
                    $asText($row['donatur_id'] ?? '-'),
                    (string) ($row['nama'] ?? ''),
                    (string) ($row['sumber'] ?? 'EVERPRO'),
                    $asText($row['bulan_donasi'] ?? '-'),
                    (string) ($row['segmen'] ?? ''),
                    (string) ($row['jadwal'] ?? ''),
                    (float) ($row['total_donasi'] ?? 0),
                    $asText(!empty($row['read_terakhir']) ? $row['read_terakhir']->format('Y-m-d') : '-'),
                    (string) ($notesMap[$rawPhone] ?? ''),
                ];
            }
        } else {
            $rows[] = ['<b>Nomor HP</b>', '<b>Donatur ID</b>', '<b>Nama Lengkap</b>', '<b>Segmen</b>', '<b>Jadwal / Status</b>', '<b>Total Donasi</b>', '<b>Read Terakhir</b>', '<b>Alasan Waterfall</b>', '<b>Catatan CRM</b>'];
            foreach ($data as $row) {
                $rawPhone = (string) ($row['no_hp'] ?? '');
                $phone = $maskPhone ? substr($rawPhone, 0, 5) . '****' : $rawPhone;
                $rows[] = [
                    $asText($phone),
                    $asText($row['donatur_id'] ?? '-'),
                    (string) ($row['nama'] ?? ''),
                    (string) ($row['segmen'] ?? ''),
                    (string) ($row['jadwal'] ?? ''),
                    (float) ($row['total_donasi'] ?? 0),
                    $asText(!empty($row['read_terakhir']) ? $row['read_terakhir']->format('Y-m-d') : '-'),
                    (string) ($row['alasan'] ?? ''),
                    (string) ($notesMap[$rawPhone] ?? ''),
                ];
            }
        }

        $filename = "harpa_daftar_kirim_{$type}_" . date('Ymd_His') . ".xlsx";
        $xlsx = \Shuchkin\SimpleXLSXGen::fromArray($rows, strtoupper($type));
        $binary = (string) $xlsx;

        if (ob_get_length()) {
            ob_end_clean();
        }

        return response($binary, 200, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control'       => 'max-age=0',
        ]);
    }

    /**
     * Poin 10: Impor catatan CRM historis Payday (Oktober-November atau bulan lainnya) dengan pratinjau 2 langkah.
     */
    public function importCrmNotes(Request $request)
    {
        $action = $request->input('action', 'preview');
        $redirectParams = ['tab' => $request->input('tab', 'payday')];
        if ($request->filled('batch_date')) {
            $redirectParams['batch_date'] = $request->input('batch_date');
        }

        if ($action === 'cancel') {
            $preview = session('harpa_crm_notes_preview');
            if (!empty($preview['cache_key'])) {
                \Illuminate\Support\Facades\Cache::forget($preview['cache_key']);
            }
            session()->forget('harpa_crm_notes_preview');
            return redirect()->route('admin.harpa.daftar_kirim', $redirectParams)->with('info', 'Pratinjau impor catatan CRM dibatalkan.');
        }

        if ($action === 'confirm') {
            $request->validate([
                'token' => 'required|string',
            ]);
            $cacheKey = 'harpa_crm_notes_preview_' . Auth::id() . '_' . $request->input('token');
            $rows = \Illuminate\Support\Facades\Cache::get($cacheKey);
            if (!is_array($rows)) {
                session()->forget('harpa_crm_notes_preview');
                return redirect()->route('admin.harpa.daftar_kirim', $redirectParams)->with('error', 'Sesi pratinjau catatan CRM telah kedaluwarsa. Silakan unggah ulang file.');
            }

            $saved = $this->engine->commitCrmNotesImport($rows, (int) Auth::id());
            \Illuminate\Support\Facades\Cache::forget($cacheKey);
            session()->forget('harpa_crm_notes_preview');

            return redirect()->route('admin.harpa.daftar_kirim', $redirectParams)
                ->with('success', "{$saved} catatan CRM Payday berhasil disimpan dan akan muncul di tabel maupun ekspor Excel.");
        }

        $request->validate([
            'file'          => 'required|file|mimes:csv,txt,xlsx,xls|max:10240',
            'default_month' => 'nullable|regex:/^\d{4}-\d{2}$/',
            'tab'           => 'nullable|in:payday,jumat,perkenalan,jumat_baru',
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        $defaultMonth = (string) $request->input('default_month', '2026-11');
        $tab = (string) $request->input('tab', 'payday');

        $preview = $this->engine->parseCrmNotesPreview($file->getRealPath(), $defaultMonth, $tab, $ext);
        if (($preview['status'] ?? '') === 'ERROR') {
            return redirect()->route('admin.harpa.daftar_kirim', $redirectParams)->with('error', $preview['message'] ?? 'Gagal membaca file catatan CRM.');
        }

        $token = (string) \Illuminate\Support\Str::uuid();
        $cacheKey = 'harpa_crm_notes_preview_' . Auth::id() . '_' . $token;
        \Illuminate\Support\Facades\Cache::put($cacheKey, $preview['rows'] ?? [], now()->addHours(2));

        unset($preview['rows']);
        $preview['token'] = $token;
        $preview['cache_key'] = $cacheKey;
        $preview['file_name'] = $file->getClientOriginalName();

        session(['harpa_crm_notes_preview' => $preview]);

        return redirect()->route('admin.harpa.daftar_kirim', $redirectParams)
            ->with('info', 'Pratinjau catatan CRM siap diperiksa. Klik Konfirmasi Simpan untuk menempelkan ke Daftar Kirim.');
    }

    /**
     * Download template format file CSV/Excel untuk Alur Impor Harpa (Alur A, B, E)
     */
    public function downloadTemplate(string $type)
    {
        return match ($type) {
            'donasi'             => $this->downloadDonasiTemplate(),
            'blast'              => $this->downloadBlastTemplate(),
            'wbs'                => $this->downloadWbsTemplate(),
            'master_program'     => $this->downloadMasterProgramTemplate(),
            'master_campaign'    => $this->downloadMasterCampaignTemplate(),
            'ref_campaign_alias' => $this->downloadRefAliasTemplate(),
            'crm_notes'          => $this->downloadCrmNotesTemplate(),
            default              => abort(404, 'Template tidak ditemukan'),
        };
    }

    private function downloadDonasiTemplate()
    {
        $filename = "template_impor_donasi_harpa.csv";
        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM agar rapi di Microsoft Excel
            fputcsv($handle, [
                'invoice_id',
                'tanggal',
                'campaign',
                'nama',
                'no_hp',
                'nominal',
                'kode_unik',
                'status',
                'via_bayar',
                'tools',
            ]);

            $sampleRows = [
                ['INV-202611-001', '2026-11-01 08:30:15', 'Sedekah Subuh Palestina', 'Ahmad Fadhilah', '081234567890', '100000', '125', 'success', 'BCA', 'Everpro'],
                ['INV-202611-002', '2026-11-01 10:15:40', 'Bantuan Air Bersih Gaza', 'Siti Rahmawati', '6285712345678', '250000', '340', 'success', 'Mandiri', 'Organik'],
                ['INV-202611-003', '2026-11-02 14:05:12', 'Paket Pangan Darurat Jabalia', 'Budi Santoso', '081987654321', '500000', '0', 'success', 'QRIS', 'Everpro'],
                ['INV-202611-004', '2026-11-02 19:45:00', 'Hangatkan Gaza Musim Dingin', 'Hj. Nurhayati', '6281399887766', '1000000', '500', 'success', 'BSI', 'Organik'],
                ['INV-202611-005', '2026-11-03 07:20:10', 'Ambulans Darurat Khan Younis', 'Fikri Haikal', '082155443322', '50000', '12', 'waiting', 'BRI', 'Everpro'],
            ];

            foreach ($sampleRows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function downloadMasterProgramTemplate()
    {
        $filename = "template_master_program_harpa.csv";
        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, ['program_id', 'nama_program', 'wilayah', 'jenis_bantuan', 'jenis_dana', 'penerima', 'momen', 'is_aktif']);
            $sampleRows = [
                ['PRG001', 'Bantuan Pangan Palestina', 'Palestina', 'Pangan', 'Infaq', 'Pengungsi Gaza', 'Darurat', '1'],
                ['PRG002', 'Air Bersih & Sanitasi Gaza', 'Palestina', 'Air Bersih', 'Wakaf', 'Keluarga Terdampak', 'Reguler', '1'],
                ['PRG003', 'Ambulans & Medis Khan Younis', 'Palestina', 'Kesehatan', 'Zakat & Infaq', 'Klinik Darurat', 'Darurat', '1'],
            ];
            foreach ($sampleRows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function downloadMasterCampaignTemplate()
    {
        $filename = "template_master_campaign_harpa.csv";
        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, ['campaign_id', 'program_id', 'nama_campaign', 'sumber_data', 'target_dana', 'is_aktif', 'is_internal']);
            $sampleRows = [
                ['CMP001', 'PRG001', 'Sedekah Subuh Palestina', 'Pangan', '50000000', '1', '0'],
                ['CMP002', 'PRG002', 'Bantuan Air Bersih Gaza', 'Air Bersih', '100000000', '1', '0'],
                ['CMP003', 'PRG003', 'Ambulans Darurat Khan Younis', 'Kesehatan', '250000000', '1', '0'],
            ];
            foreach ($sampleRows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function downloadRefAliasTemplate()
    {
        $filename = "template_daftar_alias_campaign_harpa.csv";
        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, ['teks_asli', 'campaign_id', 'nama_campaign_standar', 'program_id', 'catatan']);
            $sampleRows = [
                ['Sedekah Subuh Palestina - Everpro Batch 1', '1', 'Sedekah Subuh Palestina', '1', 'Alias ekspor Everpro'],
                ['Bantu Air Minum Gaza Utara', '2', 'Bantuan Air Bersih Gaza', '2', 'Alias Form Donasi'],
            ];
            foreach ($sampleRows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function downloadCrmNotesTemplate()
    {
        $filename = "template_catatan_crm_payday_harpa.csv";
        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, ['no_hp', 'tanggal_kirim', 'status', 'catatan_crm']);
            $sampleRows = [
                ['6281234567890', '2026-10-01', 'READ', 'Payday Okt: Sudah dibalas, minta dikirim link zakat'],
                ['6285712345678', '2026-10-02', 'DELIVERED', 'Payday Okt: Belum merespons, lanjut tanggal 3'],
                ['6281987654321', '2026-11-01', 'READ', 'Payday Nov: Donatur konfirmasi transfer ulang sore'],
            ];
            foreach ($sampleRows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function downloadBlastTemplate()
    {
        $filename = "template_riwayat_blast_everpro_harpa.csv";
        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
            fputcsv($handle, [
                'receiver_number',
                'broadcast_id',
                'message_id',
                'status',
                'timestamp',
            ]);

            $sampleRows = [
                ['6281234567890', 'SELLING_JUMAT_20261106', 'MSG-EVR-001', 'READ', '2026-11-06 09:15:30'],
                ['6285712345678', 'SELLING_JUMAT_20261106', 'MSG-EVR-002', 'DELIVERED', '2026-11-06 09:15:32'],
                ['6281987654321', 'SELLING_JUMAT_20261106', 'MSG-EVR-003', 'FAILED', '2026-11-06 09:15:35'],
                ['6281399887766', 'PAYDAY_20261101', 'MSG-EVR-004', 'READ', '2026-11-01 10:00:12'],
                ['6282155443322', 'PERKENALAN_DONATUR_202611', 'MSG-EVR-005', 'DELIVERED', '2026-11-02 11:30:00'],
            ];

            foreach ($sampleRows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function downloadMasterProgramTemplate()
    {
        $filename = "template_master_program_harpa.csv";
        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, ['program_id', 'nama_program', 'wilayah', 'jenis_bantuan', 'jenis_dana', 'penerima', 'momen', 'is_aktif']);
            $sampleRows = [
                ['PRG001', 'Bantuan Pangan Palestina', 'Palestina', 'Pangan', 'Infaq', 'Pengungsi Gaza', 'Darurat', '1'],
                ['PRG002', 'Air Bersih & Sanitasi Gaza', 'Palestina', 'Air Bersih', 'Wakaf', 'Keluarga Terdampak', 'Reguler', '1'],
                ['PRG003', 'Ambulans & Medis Khan Younis', 'Palestina', 'Kesehatan', 'Zakat & Infaq', 'Klinik Darurat', 'Darurat', '1'],
            ];
            foreach ($sampleRows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function downloadMasterCampaignTemplate()
    {
        $filename = "template_master_campaign_harpa.csv";
        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, ['campaign_id', 'program_id', 'nama_campaign', 'sumber_data', 'target_dana', 'is_aktif', 'is_internal']);
            $sampleRows = [
                ['CMP001', 'PRG001', 'Sedekah Subuh Palestina', 'Pangan', '50000000', '1', '0'],
                ['CMP002', 'PRG002', 'Bantuan Air Bersih Gaza', 'Air Bersih', '100000000', '1', '0'],
                ['CMP003', 'PRG003', 'Ambulans Darurat Khan Younis', 'Kesehatan', '250000000', '1', '0'],
            ];
            foreach ($sampleRows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function downloadRefAliasTemplate()
    {
        $filename = "template_daftar_alias_campaign_harpa.csv";
        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, ['teks_asli', 'campaign_id', 'nama_campaign_standar', 'program_id', 'catatan']);
            $sampleRows = [
                ['Sedekah Subuh Palestina - Everpro Batch 1', '1', 'Sedekah Subuh Palestina', '1', 'Alias ekspor Everpro'],
                ['Bantu Air Minum Gaza Utara', '2', 'Bantuan Air Bersih Gaza', '2', 'Alias Form Donasi'],
            ];
            foreach ($sampleRows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function downloadCrmNotesTemplate()
    {
        $filename = "template_catatan_crm_payday_harpa.csv";
        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, ['no_hp', 'tanggal_kirim', 'status', 'catatan_crm']);
            $sampleRows = [
                ['6281234567890', '2026-10-01', 'READ', 'Payday Okt: Sudah dibalas, minta dikirim link zakat'],
                ['6285712345678', '2026-10-02', 'DELIVERED', 'Payday Okt: Belum merespons, lanjut tanggal 3'],
                ['6281987654321', '2026-11-01', 'READ', 'Payday Nov: Donatur konfirmasi transfer ulang sore'],
            ];
            foreach ($sampleRows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function downloadWbsTemplate()
    {
        $filename = "template_hasil_wbs_pro_harpa.csv";
        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
            fputcsv($handle, [
                'no_hp',
                'status',
            ]);

            $sampleRows = [
                ['6281234567890', 'Aktif'],
                ['6285712345678', 'Aktif'],
                ['6281987654321', 'Mati / Tidak Aktif'],
                ['6281399887766', 'Invalid Number'],
                ['6282155443322', 'Bukan WhatsApp'],
                ['089912345678', 'Mati'],
            ];

            foreach ($sampleRows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function downloadMasterProgramTemplate()
    {
        $filename = "template_master_program_harpa.csv";
        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, ['program_id', 'nama_program', 'wilayah', 'jenis_bantuan', 'jenis_dana', 'penerima', 'momen', 'is_aktif']);
            $sampleRows = [
                ['PRG001', 'Bantuan Pangan Palestina', 'Palestina', 'Pangan', 'Infaq', 'Pengungsi Gaza', 'Darurat', '1'],
                ['PRG002', 'Air Bersih & Sanitasi Gaza', 'Palestina', 'Air Bersih', 'Wakaf', 'Keluarga Terdampak', 'Reguler', '1'],
                ['PRG003', 'Ambulans & Medis Khan Younis', 'Palestina', 'Kesehatan', 'Zakat & Infaq', 'Klinik Darurat', 'Darurat', '1'],
            ];
            foreach ($sampleRows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function downloadMasterCampaignTemplate()
    {
        $filename = "template_master_campaign_harpa.csv";
        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, ['campaign_id', 'program_id', 'nama_campaign', 'sumber_data', 'target_dana', 'is_aktif', 'is_internal']);
            $sampleRows = [
                ['CMP001', 'PRG001', 'Sedekah Subuh Palestina', 'Pangan', '50000000', '1', '0'],
                ['CMP002', 'PRG002', 'Bantuan Air Bersih Gaza', 'Air Bersih', '100000000', '1', '0'],
                ['CMP003', 'PRG003', 'Ambulans Darurat Khan Younis', 'Kesehatan', '250000000', '1', '0'],
            ];
            foreach ($sampleRows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function downloadRefAliasTemplate()
    {
        $filename = "template_daftar_alias_campaign_harpa.csv";
        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, ['teks_asli', 'campaign_id', 'nama_campaign_standar', 'program_id', 'catatan']);
            $sampleRows = [
                ['Sedekah Subuh Palestina - Everpro Batch 1', '1', 'Sedekah Subuh Palestina', '1', 'Alias ekspor Everpro'],
                ['Bantu Air Minum Gaza Utara', '2', 'Bantuan Air Bersih Gaza', '2', 'Alias Form Donasi'],
            ];
            foreach ($sampleRows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function downloadCrmNotesTemplate()
    {
        $filename = "template_catatan_crm_payday_harpa.csv";
        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, ['no_hp', 'tanggal_kirim', 'status', 'catatan_crm']);
            $sampleRows = [
                ['6281234567890', '2026-10-01', 'READ', 'Payday Okt: Sudah dibalas, minta dikirim link zakat'],
                ['6285712345678', '2026-10-02', 'DELIVERED', 'Payday Okt: Belum merespons, lanjut tanggal 3'],
                ['6281987654321', '2026-11-01', 'READ', 'Payday Nov: Donatur konfirmasi transfer ulang sore'],
            ];
            foreach ($sampleRows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * ALUR F: Laporan analitik donatur.
     */
    public function laporanAnalitik(Request $request)
    {
        $tab = $request->query('tab', 'hitung_donatur');

        // Jika master donatur masih kosong, otomatis sinkronkan dari data donasi web
        if (\App\Models\Harpa\MasterDonatur::count() === 0) {
            $this->engine->syncFromWebDonations();
        }

        $perPage = 50;
        $page = max(1, (int) $request->query('page', 1));

        $hitungDonaturAll = ($tab === 'hitung_donatur') ? $this->engine->getLaporanHitungDonatur() : [];
        $hitungDonatur = ($tab === 'hitung_donatur')
            ? new \Illuminate\Pagination\LengthAwarePaginator(
                array_slice($hitungDonaturAll, ($page - 1) * $perPage, $perPage),
                count($hitungDonaturAll),
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            )
            : [];

        $kohort = ($tab === 'kohort') ? $this->engine->getLaporanKohort() : [];
        $donaturTakBaca = ($tab === 'donatur_tak_baca') ? $this->engine->getLaporanDonaturTakBaca(
            $request->query('start_date'),
            $request->query('end_date') ?: (\App\Models\Harpa\HarpaSetting::get('donatur_tak_baca_end_date', '') ?: null)
        ) : [];

        $mintaNomorBaru = ($tab === 'minta_nomor_baru') ? $this->engine->getLaporanMintaNomorBaru(
            $request->filled('min_donasi') ? (float)$request->query('min_donasi') : null,
            $request->query('search')
        ) : [];

        $trackingBulanan = ($tab === 'tracking_bulanan') ? $this->engine->getLaporanTrackingBulanan(
            $request->filled('year') ? (int)$request->query('year') : null,
            $request->query('search')
        ) : [];
        if ($tab === 'tracking_bulanan' && isset($trackingBulanan['items'])) {
            $tbAll = $trackingBulanan['items'];
            $trackingBulanan['items'] = new \Illuminate\Pagination\LengthAwarePaginator(
                array_slice($tbAll, ($page - 1) * $perPage, $perPage),
                count($tbAll),
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        }

        $trackingJumat = ($tab === 'tracking_jumat') ? $this->engine->getLaporanTrackingJumat(
            $request->filled('year') ? (int)$request->query('year') : null,
            $request->filled('month') ? (int)$request->query('month') : null,
            $request->query('search')
        ) : [];

        return view('admin.harpa.laporan_analitik', [
            'active'          => 'harpa_laporan',
            'tab'             => $tab,
            'hitungDonatur'   => $hitungDonatur,
            'kohort'          => $kohort,
            'donaturTakBaca'  => $donaturTakBaca,
            'mintaNomorBaru'  => $mintaNomorBaru,
            'trackingBulanan' => $trackingBulanan,
            'trackingJumat'   => $trackingJumat,
            'startDate'       => $request->query('start_date'),
            'endDate'         => $request->query('end_date'),
            'search'          => $request->query('search'),
            'year'            => $request->query('year', (int)date('Y')),
            'month'           => $request->query('month', (int)date('m')),
            'minDonasi'       => $request->query('min_donasi'),
        ]);
    }

    /**
     * Memperbarui nomor telepon baru donatur (Minta Nomor Baru CRM).
     */
    public function updateNomorBaru(Request $request)
    {
        if (!Auth::user()?->canUploadManageDonorData()) {
            return back()->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk memperbarui nomor donatur.');
        }

        $request->validate([
            'donatur_id' => 'required|string',
            'no_hp_lama' => 'required|string',
            'nomor_baru' => 'required|string',
            'pic_crm'    => 'nullable|string|max:100',
            'catatan'    => 'nullable|string|max:255',
        ]);

        $donatur = \App\Models\Harpa\MasterDonatur::findOrFail($request->input('donatur_id'));
        $norm = \App\Models\Harpa\MasterNomor::normalize($request->input('nomor_baru'));

        if (!$norm['is_valid']) {
            return back()->with('error', 'Format nomor baru tidak valid. Pastikan nomor HP aktif diawali 08 atau 62.');
        }

        $cleanNewNumber = $norm['number'];
        $oldNumber = $request->input('no_hp_lama');
        $picCrm = $request->input('pic_crm') ?: 'Staff CRM';

        // Cegah memindahkan nomor yang sudah dimiliki donatur lain tanpa peringatan
        $existingOwner = \App\Models\Harpa\MasterNomor::with('donatur')->find($cleanNewNumber);
        if ($existingOwner && !empty($existingOwner->donatur_id) && $existingOwner->donatur_id !== $donatur->donatur_id) {
            $ownerName = $existingOwner->donatur?->nama_lengkap ?? '-';
            return back()->with('error', "Nomor {$cleanNewNumber} sudah terdaftar milik donatur lain ({$existingOwner->donatur_id} - {$ownerName}). Pembaruan dibatalkan agar nomor donatur tidak tertukar.");
        }

        \Illuminate\Support\Facades\DB::beginTransaction();
        try {
            // Perbarui data donatur
            $donatur->no_hp = $cleanNewNumber;
            if ($request->filled('pic_crm')) {
                $donatur->pic_prospek = $picCrm;
            }
            $donatur->save();

            // Tandai nomor lama memakai kosakata referensi web: 'salah' (jika mati) atau 'lama' (jika diganti)
            $oldMaster = \App\Models\Harpa\MasterNomor::find($oldNumber);
            if ($oldMaster) {
                $wasDead = !$oldMaster->wa_aktif || in_array(strtolower((string) $oldMaster->status_nomor), ['salah', 'dead', 'invalid', 'not_wa'], true);
                $oldMaster->wa_aktif = false;
                $oldMaster->status_nomor = $wasDead ? 'salah' : 'lama';
                $oldMaster->catatan = 'Digantikan oleh ' . $cleanNewNumber . ' (' . $picCrm . ')';
                $oldMaster->save();
            }

            // Daftarkan nomor baru dengan kosakata standar 'aktif'
            \App\Models\Harpa\MasterNomor::updateOrCreate(
                ['no_hp' => $cleanNewNumber],
                [
                    'donatur_id'   => $donatur->donatur_id,
                    'status_nomor' => 'aktif',
                    'wa_aktif'     => true,
                    'tgl_catat'    => now()->toDateString(),
                    'catatan'      => $request->input('catatan') ?: 'Nomor baru hasil reaktivasi CRM',
                ]
            );

            \Illuminate\Support\Facades\DB::commit();
            return back()->with('success', "Nomor donatur {$donatur->nama_lengkap} ({$donatur->donatur_id}) berhasil diperbarui menjadi {$cleanNewNumber}.");
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            Log::error('Gagal updateNomorBaru: ' . $e->getMessage());
            return back()->with('error', 'Terjadi kendala saat memperbarui nomor donatur. Silakan coba lagi.');
        }
    }

    /**
     * Ekspor data laporan analitik ke file CSV.
     */
    public function exportLaporanAnalitik(Request $request, string $type)
    {
        if (!Auth::user()?->canDownloadDonorData()) {
            return redirect()->route('admin.harpa.laporan')->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengekspor data laporan donatur.');
        }

        $filename = "laporan_{$type}_" . date('Ymd_His') . ".csv";

        return response()->streamDownload(function () use ($type, $request) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM

            if ($type === 'minta_nomor_baru') {
                fputcsv($handle, ['no_hp_lama', 'donatur_id', 'total_donasi', 'nama_lengkap', 'nomor_baru', 'pic_crm', 'status_wa', 'donasi_terakhir', 'catatan']);
                $data = $this->engine->getLaporanMintaNomorBaru(
                    $request->filled('min_donasi') ? (float)$request->query('min_donasi') : null,
                    $request->query('search')
                );
                foreach ($data['items'] as $row) {
                    fputcsv($handle, [
                        $row['no_hp_lama'],
                        $row['donatur_id'],
                        $row['total_donasi'],
                        $row['nama_lengkap'],
                        $row['nomor_baru'],
                        $row['pic_crm'],
                        $row['status_wa'],
                        $row['donasi_terakhir'],
                        $row['catatan'],
                    ]);
                }
            } elseif ($type === 'tracking_bulanan') {
                $year = $request->query('year', (int)date('Y'));
                fputcsv($handle, ['donatur_id', 'nama_lengkap', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des', 'total', 'frekuensi', 'rata_rata', 'kategori', 'badge']);
                $data = $this->engine->getLaporanTrackingBulanan((int)$year, $request->query('search'));
                foreach ($data['items'] as $row) {
                    $m = $row['monthly'];
                    fputcsv($handle, [
                        $row['donatur_id'],
                        $row['nama_lengkap'],
                        $m[1], $m[2], $m[3], $m[4], $m[5], $m[6], $m[7], $m[8], $m[9], $m[10], $m[11], $m[12],
                        $row['total'],
                        $row['frekuensi'],
                        round($row['rata_rata']),
                        $row['kategori'],
                        $row['badge'],
                    ]);
                }
            } elseif ($type === 'tracking_jumat') {
                $year = $request->query('year', (int)date('Y'));
                $month = $request->query('month', (int)date('m'));
                fputcsv($handle, ['donatur_id', 'nama_lengkap', 'bulan', 'J1', 'J2', 'J3', 'J4', 'J5', 'total_bulan', 'donasi_everpro', 'donasi_organik', 'jml_blast', 'jml_read', 'status_terakhir', 'catatan_crm']);
                $data = $this->engine->getLaporanTrackingJumat((int)$year, (int)$month, $request->query('search'));
                foreach ($data['items'] as $row) {
                    fputcsv($handle, [
                        $row['donatur_id'],
                        $row['nama_lengkap'],
                        $month,
                        $row['j1'],
                        $row['j2'],
                        $row['j3'],
                        $row['j4'],
                        $row['j5'],
                        $row['total_bulan'],
                        $row['everpro_total'] ?? 0,
                        $row['organik_total'] ?? 0,
                        $row['jml_blast'],
                        $row['jml_read'],
                        $row['status_terakhir'],
                        $row['catatan_crm'],
                    ]);
                }
            } elseif ($type === 'hitung_donatur') {
                fputcsv($handle, ['donatur_id', 'nama_lengkap', 'no_hp', 'kategori', 'badge', 'segmen_rfm', 'frekuensi', 'total_donasi', 'donasi_terakhir', 'recency_hari']);
                foreach ($this->engine->getLaporanHitungDonatur() as $row) {
                    fputcsv($handle, [
                        $row['donatur_id'],
                        $row['nama_lengkap'],
                        $row['no_hp'],
                        $row['kategori'],
                        $row['badge'],
                        $row['segmen_rfm'],
                        $row['frekuensi'],
                        $row['total_donasi'],
                        $row['donasi_terakhir'],
                        $row['days_since_last'],
                    ]);
                }
            } elseif ($type === 'kohort') {
                $headers = ['bulan_gabung', 'jml_donatur'];
                for ($m = 0; $m <= 11; $m++) {
                    $headers[] = "M+{$m} (%)";
                }
                fputcsv($handle, $headers);
                foreach ($this->engine->getLaporanKohort() as $month => $info) {
                    $line = [$month, $info['cohort_size']];
                    for ($m = 0; $m <= 11; $m++) {
                        $activeCount = $info['months'][$m] ?? 0;
                        $pct = $info['cohort_size'] > 0 ? round(($activeCount / $info['cohort_size']) * 100, 1) : 0;
                        $line[] = $activeCount > 0 ? "{$pct}%" : '-';
                    }
                    fputcsv($handle, $line);
                }
            } elseif ($type === 'donatur_tak_baca') {
                fputcsv($handle, ['donatur_id', 'nama_lengkap', 'no_hp', 'total_donasi', 'frekuensi', 'tgl_donasi_terakhir', 'jml_blast', 'read_blast', 'catatan_analisis']);
                $rows = $this->engine->getLaporanDonaturTakBaca(
                    $request->query('start_date'),
                    $request->query('end_date')
                );
                foreach ($rows as $row) {
                    fputcsv($handle, [
                        $row['donatur_id'],
                        $row['nama_lengkap'],
                        $row['no_hp'],
                        $row['total_donasi'],
                        $row['frekuensi'],
                        $row['donasi_terakhir'] ?: '-',
                        $row['total_blast'],
                        $row['read_blast'],
                        $row['catatan'],
                    ]);
                }
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Ekspor Workbook Lengkap Multi-Sheet (.xlsx) sesuai 3 Spreadsheet Acuan:
     * - induk: HARPA_DB_INDUK (20 sheet)
     * - blast: DB_BLAST (19 sheet)
     * - analitik: HARPA_ANALITIK (14 sheet)
     */
    public function exportWorkbook(Request $request, string $workbook)
    {
        if (!Auth::user()?->canDownloadDonorData()) {
            return back()->with('error', 'Akses ditolak: Hanya Super Admin, CRM, CS Web, Data Analyst, atau staf berizin yang dapat mengekspor data donatur.');
        }

        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        if (!class_exists(\Shuchkin\SimpleXLSXGen::class)) {
            if (file_exists(app_path('Support/SimpleXLSXGen.php'))) {
                require_once app_path('Support/SimpleXLSXGen.php');
            }
        }

        try {
            $exporter = app(\App\Services\Harpa\HarpaSpreadsheetExportService::class);
            $stamp = date('Ymd_His');

            switch (strtolower($workbook)) {
                case 'induk':
                    $binary = $exporter->generateDbIndukWorkbook();
                    $filename = "HARPA_DB_INDUK_{$stamp}.xlsx";
                    break;

                case 'blast':
                    $binary = $exporter->generateDbBlastWorkbook();
                    $filename = "HARPA_DB_BLAST_{$stamp}.xlsx";
                    break;

                case 'analitik':
                    $year = $request->filled('year') ? (int) $request->query('year') : null;
                    $month = $request->filled('month') ? (int) $request->query('month') : null;
                    $binary = $exporter->generateAnalitikWorkbook(
                        $year,
                        $month,
                        $request->query('start_date'),
                        $request->query('end_date')
                    );
                    $filename = "HARPA_ANALITIK_{$stamp}.xlsx";
                    break;

                default:
                    abort(404, 'Format workbook tidak ditemukan.');
            }

            if (ob_get_length()) {
                ob_end_clean();
            }

            return response($binary, 200, [
                'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                'Cache-Control'       => 'max-age=0',
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Harpa Workbook Export Error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return back()->with('error', 'Terjadi kendala saat membuat file export Excel. Silakan coba lagi atau hubungi administrator.');
        }
    }

    /**
     * Ekspor CSV Rekap Segmen Waterfall (Alur C).
     */
    public function exportRekapSegmen(Request $request)
    {
        if (!Auth::user()?->canDownloadDonorData()) {
            return redirect()->route('admin.harpa.rekap')->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengekspor Rekap data donatur.');
        }

        $segmen = $request->query('segmen');
        $search = $request->query('search');
        $data = $this->engine->getRekapSegments($segmen ?: null, $search ?: null);
        $filename = 'harpa_rekap_segmen_' . date('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($data) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($handle, ['no_hp', 'donatur_id', 'nama', 'segmen', 'jadwal', 'alasan', 'total_blast', 'read', 'delivered', 'success', 'failed', 'total_donasi', 'donasi_count', 'tgl_donasi_terakhir', 'wa_aktif']);
            foreach ($data as $r) {
                fputcsv($handle, [
                    $r['no_hp'],
                    $r['donatur_id'],
                    $r['nama'],
                    $r['segmen'],
                    $r['jadwal'],
                    $r['alasan'],
                    $r['total_blast'],
                    $r['read'],
                    $r['delivered'],
                    $r['success'],
                    $r['failed'],
                    $r['total_donasi'],
                    $r['donasi_count'],
                    $r['tgl_donasi_terakhir'] ? \Carbon\Carbon::parse($r['tgl_donasi_terakhir'])->toDateString() : '-',
                    $r['wa_aktif'] ? 'Aktif' : 'Mati',
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Ekspor CSV Riwayat Blast Everpro (Alur B).
     */
    public function exportBlastHistory(Request $request)
    {
        if (!Auth::user()?->canDownloadDonorData()) {
            return redirect()->route('admin.harpa.blast_history')->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengekspor riwayat blast.');
        }

        $filename = 'harpa_riwayat_blast_' . date('Ymd_His') . '.csv';

        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($handle, ['receiver_number', 'broadcast_id', 'message_id', 'status', 'timestamp_blast', 'batch_tarik']);
            foreach (RawBlast::orderBy('timestamp_blast', 'desc')->cursor() as $rb) {
                fputcsv($handle, [
                    $rb->receiver_number,
                    $rb->broadcast_id,
                    $rb->message_id,
                    $rb->status,
                    $rb->timestamp_blast ? $rb->timestamp_blast->format('Y-m-d H:i:s') : '',
                    $rb->batch_tarik ?: '',
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Ekspor CSV Nomor Mati WBS Pro (Alur E).
     */
    public function exportWbsPro(Request $request)
    {
        if (!Auth::user()?->canDownloadDonorData()) {
            return redirect()->route('admin.harpa.wbs')->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengekspor data Nomor Mati.');
        }

        $filename = 'harpa_nomor_mati_wbs_' . date('Ymd_His') . '.csv';

        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($handle, ['no_hp', 'is_wa_aktif', 'tgl_cek', 'catatan', 'batch_tarik']);
            foreach (RawCekWa::orderBy('tgl_cek', 'desc')->cursor() as $cw) {
                fputcsv($handle, [
                    $cw->no_hp,
                    $cw->is_wa_aktif ? 1 : 0,
                    $cw->tgl_cek ? \Carbon\Carbon::parse($cw->tgl_cek)->toDateString() : '',
                    $cw->catatan ?: '',
                    $cw->batch_tarik ?: '',
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Trigger manual sinkronisasi data donasi web ke sistem data Harpa.
     */
    public function syncWebDonations(Request $request)
    {
        $count = $this->engine->syncFromWebDonations();
        return back()->with('success', "Berhasil menyinkronkan {$count} transaksi donasi dari website ke Sistem Data Harpa.");
    }

    /**
     * Halaman Pengaturan Ambang Batas Sistem Harpa (harpa_settings).
     */
    public function settings(Request $request)
    {
        $settings = \App\Models\Harpa\HarpaSetting::orderBy('key')->get();

        return view('admin.harpa.settings', [
            'active'   => 'harpa_settings',
            'settings' => $settings,
        ]);
    }

    /**
     * Simpan Perubahan Pengaturan Ambang Batas.
     */
    public function updateSettings(Request $request)
    {
        $inputs = $request->except(['_token']);

        foreach ($inputs as $key => $val) {
            \App\Models\Harpa\HarpaSetting::set($key, (string)$val);
        }

        return back()->with('success', 'Pengaturan ambang batas Sistem Data Harpa berhasil diperbarui.');
    }

    /**
     * Kosongkan data contoh (5.005 donatur + blast manual) & data uji coba 3-9 Des 2026 (Khusus Super Admin, Poin 4).
     */
    public function purgeSampleTestData(Request $request)
    {
        if (!Auth::user()?->isAdmin()) {
            return back()->with('error', 'Akses ditolak: Hanya Super Admin yang dapat mengosongkan data uji coba.');
        }

        $validated = $request->validate([
            'confirm_text' => 'required|string',
            'scope'        => 'nullable|in:trial_dec9,all_harpa_transactions',
        ]);

        if (strtoupper(trim($validated['confirm_text'])) !== 'KOSONGKAN DATA UJI') {
            return back()->with('error', 'Konfirmasi gagal: Ketik persis "KOSONGKAN DATA UJI" untuk melanjutkan.');
        }

        $scope = $validated['scope'] ?? 'trial_dec9';
        try {
            $res = $this->engine->purgeSampleAndTestData(false, $scope);
            return back()->with('success', "Pembersihan data uji coba selesai: {$res['transaksi']} transaksi Harpa, {$res['donatur_harpa']} donatur contoh/uji, {$res['raw_blast']} baris blast, {$res['raw_cek_wa']} baris WBS, {$res['web_donations']} salinan web, dan {$res['web_donors']} akun donatur dummy dibersihkan (data master & staf tetap utuh).");
        } catch (\Throwable $e) {
            return back()->with('error', 'Terjadi kendala saat membersihkan data uji coba. Silakan periksa log server.');
        }
    }
}

