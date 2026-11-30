@extends('layouts.app')

@section('content')
<div class="min-h-screen bg-slate-50/60 pb-20">
    <div class="max-w-[1600px] mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="grid grid-cols-1 lg:grid-cols-[280px_1fr] gap-8 items-start min-w-0">
            <!-- Sidebar Menu -->
            <aside class="hidden lg:block space-y-6 shrink-0 w-[280px]">
                @include('admin.sidebar', ['active' => 'harpa_papan_kerja'])
            </aside>

            <!-- Main Content Area -->
            <div class="space-y-6 min-w-0">
                <!-- Top Header Bar -->
                <div class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6 shadow-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2 text-xs font-bold text-slate-600 uppercase tracking-widest">
                            <span>Sistem Data Harpa</span>
                            <span aria-hidden="true">/</span>
                            <span class="text-primary-600 font-black">Gerbang Berhenti &amp; Kontrol Data</span>
                        </div>
                        <h1 class="text-xl sm:text-2xl font-montserrat font-black text-slate-900 tracking-tight mt-1 flex items-center gap-2">
                            <i class="fa-solid fa-clipboard-check text-[#f7ad1a]" aria-hidden="true"></i> Papan Kerja &amp; Persetujuan
                        </h1>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('admin.harpa.workbook.export', 'induk') }}" class="inline-flex items-center min-h-[44px] gap-2 px-4 py-2.5 rounded-xl bg-[#063f5c] hover:bg-[#04324a] text-white font-bold text-xs uppercase tracking-wider shadow-xs transition-colors" title="Unduh workbook lengkap 20 sheet format HARPA_DB_INDUK (.xlsx)">
                            <i class="fa-solid fa-file-excel text-[#f7ad1a]" aria-hidden="true"></i>
                            Export DB_INDUK (.XLSX)
                        </a>
                        <a href="{{ route('admin.harpa.import_donasi') }}" class="inline-flex items-center min-h-[44px] gap-2 px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs uppercase tracking-wider transition-colors">
                            <i class="fa-solid fa-arrow-left text-sm" aria-hidden="true"></i>
                            Kembali ke Impor
                        </a>
                    </div>
                </div>

                <!-- 4 KPI Ringkasan Status Database Harpa -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl bg-[#063f5c]/10 text-[#063f5c] flex items-center justify-center text-xl shrink-0">
                            <i class="fa-solid fa-receipt"></i>
                        </div>
                        <div class="min-w-0">
                            <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider block">Total Transaksi Masuk</span>
                            <span class="text-lg font-montserrat font-black text-slate-900 truncate block">{{ number_format($totalTransaksi ?? 0) }}</span>
                        </div>
                    </div>

                    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center text-xl shrink-0">
                            <i class="fa-solid fa-hand-holding-dollar"></i>
                        </div>
                        <div class="min-w-0">
                            <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider block">Total Nominal Terdata</span>
                            <span class="text-lg font-montserrat font-black text-slate-900 truncate block">Rp {{ number_format($totalNominal ?? 0, 0, ',', '.') }}</span>
                        </div>
                    </div>

                    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl bg-sky-50 text-sky-700 flex items-center justify-center text-xl shrink-0">
                            <i class="fa-solid fa-users"></i>
                        </div>
                        <div class="min-w-0">
                            <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider block">Master Donatur Unik</span>
                            <span class="text-lg font-montserrat font-black text-slate-900 truncate block">{{ number_format($totalDonatur ?? 0) }} Donatur</span>
                        </div>
                    </div>

                    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl bg-teal-50 text-teal-700 flex items-center justify-center text-xl shrink-0">
                            <i class="fa-brands fa-whatsapp"></i>
                        </div>
                        <div class="min-w-0">
                            <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider block">Nomor WA Valid &amp; Aktif</span>
                            <span class="text-lg font-montserrat font-black text-slate-900 truncate block">{{ number_format($totalNomorAktif ?? 0) }} Nomor</span>
                        </div>
                    </div>
                </div>
        <!-- Flash Messages -->
        @if(session('success'))
            <div role="status" class="p-4 rounded-2xl bg-emerald-50 border border-emerald-300 text-emerald-800 text-xs font-bold flex items-center gap-3 shadow-sm">
                <i class="fa-solid fa-circle-check text-emerald-700 text-base" aria-hidden="true"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif
        @if(session('info'))
            <div role="status" class="p-4 rounded-2xl bg-sky-50 border border-sky-300 text-sky-900 text-xs font-bold flex items-center gap-3 shadow-sm">
                <i class="fa-solid fa-circle-info text-sky-700 text-base" aria-hidden="true"></i>
                <span>{{ session('info') }}</span>
            </div>
        @endif
        @if(session('warning'))
            <div role="alert" class="p-4 rounded-2xl bg-amber-50 border border-amber-300 text-amber-900 text-xs font-bold flex items-center gap-3 shadow-sm">
                <i class="fa-solid fa-triangle-exclamation text-amber-700 text-base" aria-hidden="true"></i>
                <span>{{ session('warning') }}</span>
            </div>
        @endif

        @if(!empty($pendingData))
            <!-- STATUS BANNER GERBANG BERHENTI -->
            <div class="p-6 sm:p-8 rounded-3xl bg-white border border-slate-200 shadow-sm">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div class="flex items-start gap-3">
                        <i class="fa-solid {{ $pendingData['status'] === 'STOP' ? 'fa-hand text-rose-700' : 'fa-circle-check text-emerald-700' }} text-xl mt-0.5 shrink-0" aria-hidden="true"></i>
                        <div>
                            <span class="text-xs font-black uppercase tracking-widest {{ $pendingData['status'] === 'STOP' ? 'text-rose-700' : 'text-emerald-700' }}">
                                STATUS: {{ $pendingData['status'] }}
                            </span>
                            <h2 class="text-base sm:text-lg font-montserrat font-black text-slate-900 mt-1">
                                Tarikan {{ $pendingData['sumber'] }} Periode {{ $pendingData['periode'] }} ({{ number_format($pendingData['total_rows']) }} Baris)
                            </h2>
                            <p class="text-xs text-slate-600 font-medium mt-0.5">
                                {{ $pendingData['status'] === 'STOP' ? 'Pemeriksaan menemukan kendala yang harus diselesaikan sebelum data masuk ke daftar transaksi.' : 'Semua pemeriksaan lolos! Data siap disimpan permanen.' }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TABEL PEMERIKSAAN GERBANG BERHENTI -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <!-- Check 1: Nomor Baru -->
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-xs font-bold text-slate-700 uppercase tracking-wider">Nomor Belum Terdaftar</span>
                        <span class="text-sm font-black tabular-nums {{ count($pendingData['unregistered_numbers'] ?? []) > 0 ? 'text-amber-800' : 'text-emerald-700' }}">
                            {{ count($pendingData['unregistered_numbers'] ?? []) }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-600 font-medium">Nomor valid yang belum memiliki ID donatur.</p>
                </div>

                <!-- Check 2: Judul Campaign Belum Dipetakan -->
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-xs font-bold text-slate-700 uppercase tracking-wider">Campaign Belum Dipetakan</span>
                        <span class="text-sm font-black tabular-nums {{ count($pendingData['unmapped_campaigns'] ?? []) > 0 ? 'text-rose-700' : 'text-emerald-700' }}">
                            {{ count($pendingData['unmapped_campaigns'] ?? []) }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-600 font-medium">Judul ejaan baru yang belum ada di daftar alias kampanye.</p>
                </div>

                <!-- Check 3: Tanggal Gagal Dibaca -->
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-xs font-bold text-slate-700 uppercase tracking-wider">Tanggal Gagal Dibaca</span>
                        <span class="text-sm font-black tabular-nums {{ count($pendingData['date_errors'] ?? []) > 0 ? 'text-rose-700' : 'text-emerald-700' }}">
                            {{ count($pendingData['date_errors'] ?? []) }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-600 font-medium">Format tanggal rusak yang menghentikan proses.</p>
                </div>
            </div>

            <!-- RESOLVE: NOMOR BELUM TERDAFTAR -->
            @if(!empty($pendingData['unregistered_numbers']))
                <div class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 shadow-sm space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                        <div>
                            <h2 class="text-sm font-montserrat font-black uppercase tracking-wider text-slate-800">
                                1. Setujui Pendaftaran Donatur Baru
                            </h2>
                            <p class="text-xs text-slate-600 font-medium mt-0.5">Setiap nomor unik akan otomatis dibuatkan ID donatur baru (DNRxxxxxx).</p>
                        </div>
                        <span class="text-xs font-bold text-primary-700">{{ count($pendingData['unregistered_numbers']) }} Nomor</span>
                    </div>

                    <div class="max-h-80 overflow-y-auto space-y-2 pr-2">
                        @foreach($pendingData['unregistered_numbers'] as $phone => $name)
                            <div class="flex items-center justify-between gap-3 p-3.5 bg-slate-50 rounded-2xl border border-slate-200">
                                <div>
                                    <span class="font-mono text-xs font-bold text-slate-800">{{ $phone }}</span>
                                    <span class="text-slate-500 text-xs mx-2" aria-hidden="true">&bull;</span>
                                    <span class="text-xs font-semibold text-slate-700">{{ $name }}</span>
                                </div>
                                <form action="{{ route('admin.harpa.papan_kerja.approve') }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="action" value="register_donor">
                                    <input type="hidden" name="phone" value="{{ $phone }}">
                                    <input type="hidden" name="name" value="{{ $name }}">
                                    <button type="submit" class="min-h-[40px] px-4 py-2 rounded-xl bg-primary-600 hover:bg-primary-700 text-white text-xs font-bold uppercase tracking-wider shadow-sm transition-colors">
                                        Daftarkan
                                    </button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- RESOLVE: CAMPAIGN BELUM DIPETAKAN -->
            @if(!empty($pendingData['unmapped_campaigns']))
                <div class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 shadow-sm space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                        <div>
                            <h2 class="text-sm font-montserrat font-black uppercase tracking-wider text-slate-800">
                                2. Petakan Judul Campaign Baru ke Master Campaign
                            </h2>
                            <p class="text-xs text-slate-600 font-medium mt-0.5">Ejaan judul ekspor tidak diubah; cukup daftarkan ejaannya sebagai alias.</p>
                        </div>
                        <span class="text-xs font-bold text-rose-700">{{ count($pendingData['unmapped_campaigns']) }} Judul</span>
                    </div>

                    <div class="space-y-3">
                        @foreach($pendingData['unmapped_campaigns'] as $rawTitle)
                            <form action="{{ route('admin.harpa.papan_kerja.approve') }}" method="POST" class="flex flex-col sm:flex-row sm:items-center gap-3 p-4 bg-slate-50 rounded-2xl border border-slate-200">
                                @csrf
                                <input type="hidden" name="action" value="map_alias">
                                <input type="hidden" name="teks_asli" value="{{ $rawTitle }}">
                                <div class="flex-1">
                                    <span class="text-[11px] font-bold text-slate-600 uppercase tracking-widest block">Teks Asli di File Ekspor:</span>
                                    <span class="text-xs font-bold text-slate-800">"{{ $rawTitle }}"</span>
                                </div>
                                <div class="flex-1">
                                    <select name="campaign_id" aria-label="Pilih campaign resmi untuk {{ $rawTitle }}" required class="w-full min-h-[44px] bg-white border border-slate-300 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:ring-2 focus:ring-primary-600 outline-none">
                                        <option value="">-- Hubungkan ke Campaign Resmi --</option>
                                        @foreach($campaigns as $camp)
                                            <option value="{{ $camp->id }}">{{ $camp->title }} (ID: {{ $camp->id }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <button type="submit" class="w-full sm:w-auto min-h-[44px] px-5 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-black uppercase tracking-wider shadow-sm transition-colors">
                                        Simpan Alias
                                    </button>
                                </div>
                            </form>
                        @endforeach
                    </div>
                </div>
            @endif
        @else
            <!-- KONDISI TENANG: SEMUA DATA LOLOS VERIFIKASI -->
            <div class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 shadow-sm space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 p-5 rounded-2xl bg-slate-50 border border-slate-200">
                    <div class="flex items-start gap-4">
                        <div class="w-12 h-12 rounded-xl bg-emerald-100 border border-emerald-200 text-emerald-800 flex items-center justify-center text-xl shrink-0">
                            <i class="fa-solid fa-check-double"></i>
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-emerald-200 text-emerald-900">Status Database: 100% Bersih</span>
                                <span class="text-xs text-slate-500 font-bold">Tidak ada antrean tertahan</span>
                            </div>
                            <h2 class="text-base sm:text-lg font-montserrat font-black text-slate-900 mt-1">Papan Kerja Siap &amp; Tidak Ada Kendala</h2>
                            <p class="text-xs text-slate-600 font-medium mt-0.5">Semua data donasi dari impor terakhir telah tervalidasi dan tersimpan di database induk. Anda dapat mengunduh rekapan Excel atau memetakan alias campaign di bawah.</p>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <a href="{{ route('admin.harpa.import_donasi') }}" class="inline-flex items-center min-h-[42px] gap-2 px-4 py-2 rounded-xl bg-primary-600 hover:bg-primary-700 text-white font-bold text-xs uppercase tracking-wider shadow-sm transition-colors">
                            <i class="fa-solid fa-cloud-arrow-up"></i>
                            Impor File Baru
                        </a>
                        <a href="{{ route('admin.transactions_list') }}" class="inline-flex items-center min-h-[42px] gap-2 px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-800 font-bold text-xs uppercase tracking-wider transition-colors">
                            <i class="fa-solid fa-table-list"></i>
                            Buka Daftar Transaksi
                        </a>
                    </div>
                </div>

                <!-- Live Feed: 10 Transaksi Terakhir yang Berhasil Masuk Database -->
                <div class="space-y-3 pt-2">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-xs font-montserrat font-black uppercase tracking-wider text-slate-800 flex items-center gap-2">
                                <i class="fa-solid fa-clock-rotate-left text-primary-600"></i>
                                10 Transaksi Terakhir Berhasil Masuk ke Database
                            </h3>
                            <p class="text-[11px] text-slate-500 font-medium">Data real-time hasil impor donasi yang tersimpan di sistem.</p>
                        </div>
                        <a href="{{ route('admin.transactions_list') }}" class="text-xs font-bold text-primary-700 hover:underline">
                            Lihat Semua &rarr;
                        </a>
                    </div>

                    @if(isset($recentTransactions) && $recentTransactions->isNotEmpty())
                        <div class="overflow-x-auto border border-slate-200 rounded-2xl">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-100/70 text-[11px] font-black uppercase tracking-wider text-slate-600 border-b border-slate-200">
                                    <tr>
                                        <th class="py-3 px-4">Donasi ID</th>
                                        <th class="py-3 px-4">Tanggal</th>
                                        <th class="py-3 px-4">Donatur / No. HP</th>
                                        <th class="py-3 px-4">Campaign</th>
                                        <th class="py-3 px-4">Nominal</th>
                                        <th class="py-3 px-4 text-center">Status DB</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    @foreach($recentTransactions as $rt)
                                        <tr class="hover:bg-slate-50/80 transition-colors">
                                            <td class="py-3 px-4 font-mono font-bold text-primary-700 whitespace-nowrap">{{ $rt->donasi_id }}</td>
                                            <td class="py-3 px-4 text-slate-600 whitespace-nowrap">{{ $rt->tanggal ? $rt->tanggal->format('d M Y') : '-' }}</td>
                                            <td class="py-3 px-4">
                                                <span class="font-bold text-slate-800 block truncate max-w-xs">{{ $rt->donatur->nama_lengkap ?? 'Donatur ' . $rt->donatur_id }}</span>
                                                <span class="font-mono text-[11px] text-slate-500">{{ $rt->no_hp_input ?: '-' }}</span>
                                            </td>
                                            <td class="py-3 px-4 text-slate-700 truncate max-w-xs">
                                                {{ $rt->campaign->title ?? ($rt->campaign_title_raw ?: 'Donasi Umum') }}
                                            </td>
                                            <td class="py-3 px-4 font-bold text-slate-900 whitespace-nowrap">
                                                Rp {{ number_format($rt->total, 0, ',', '.') }}
                                            </td>
                                            <td class="py-3 px-4 text-center">
                                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-black uppercase tracking-wider bg-emerald-50 border border-emerald-200 text-emerald-800">
                                                    <i class="fa-solid fa-check text-[9px]"></i> Valid
                                                </span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="p-6 text-center bg-slate-50 rounded-2xl border border-dashed border-slate-300 text-xs text-slate-500">
                            Belum ada transaksi donasi yang diimpor. Silakan klik tombol <strong>"Impor File Baru"</strong> di atas.
                        </div>
                    @endif
                </div>

                <!-- Pusat Pemetaan Alias Kampanye (Alias Mapping Manager) -->
                <div class="space-y-4 pt-4 border-t border-slate-200">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <div>
                            <h3 class="text-xs font-montserrat font-black uppercase tracking-wider text-slate-800 flex items-center gap-2">
                                <i class="fa-solid fa-tags text-[#f7ad1a]"></i>
                                Pemetaan Alias Judul Campaign (Alur A)
                            </h3>
                            <p class="text-[11px] text-slate-500 font-medium">Petakan judul campaign dari file ekspor (misal Facebook/IM) agar otomatis terhubung ke campaign resmi.</p>
                        </div>
                        <span class="text-xs font-bold text-slate-600">{{ count($existingAliases ?? []) }} Alias Terdaftar</span>
                    </div>

                    <!-- Form Tambah Alias Baru Secara Langsung -->
                    <form action="{{ route('admin.harpa.papan_kerja.approve') }}" method="POST" class="p-4 bg-slate-50 rounded-2xl border border-slate-200 space-y-3">
                        @csrf
                        <input type="hidden" name="action" value="map_alias">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <label class="text-[11px] font-bold text-slate-700 uppercase tracking-wider block mb-1">Teks Asli di File Ekspor:</label>
                                <input type="text" name="teks_asli" required placeholder="Contoh: DARURAT! Penuhi Kebutuhan Mendesak Palestina" class="w-full min-h-[42px] bg-white border border-slate-300 rounded-xl px-3 py-2 text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-primary-600 outline-none">
                            </div>
                            <div>
                                <label class="text-[11px] font-bold text-slate-700 uppercase tracking-wider block mb-1">Hubungkan ke Campaign Resmi Sistem:</label>
                                <select name="campaign_id" required class="w-full min-h-[42px] bg-white border border-slate-300 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:ring-2 focus:ring-primary-600 outline-none">
                                    <option value="">-- Pilih Campaign Resmi --</option>
                                    @foreach($campaigns as $camp)
                                        <option value="{{ $camp->id }}">{{ $camp->title }} (ID: {{ $camp->id }})</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="flex justify-end pt-1">
                            <button type="submit" class="min-h-[40px] px-5 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-black uppercase tracking-wider shadow-sm transition-colors">
                                <i class="fa-solid fa-plus mr-1"></i> Simpan Alias Campaign
                            </button>
                        </div>
                    </form>

                    <!-- Tabel Daftar Alias Aktif -->
                    @if(isset($existingAliases) && $existingAliases->isNotEmpty())
                        <div class="overflow-x-auto border border-slate-200 rounded-2xl">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-100/70 text-[11px] font-black uppercase tracking-wider text-slate-600 border-b border-slate-200">
                                    <tr>
                                        <th class="py-3 px-4">Teks Asli di File Ekspor</th>
                                        <th class="py-3 px-4">Campaign Resmi Sistem</th>
                                        <th class="py-3 px-4">Program</th>
                                        <th class="py-3 px-4">Catatan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    @foreach($existingAliases as $al)
                                        <tr class="hover:bg-slate-50/80 transition-colors">
                                            <td class="py-3 px-4 font-semibold text-slate-800">"{{ $al->teks_asli }}"</td>
                                            <td class="py-3 px-4 font-bold text-primary-700">
                                                {{ $al->campaign->title ?? $al->nama_campaign_standar }}
                                                <span class="text-[10px] text-slate-500 font-mono">(ID: {{ $al->campaign_id }})</span>
                                            </td>
                                            <td class="py-3 px-4 text-slate-600">{{ $al->campaign->programGroup->name ?? 'Palestina' }}</td>
                                            <td class="py-3 px-4 text-[11px] text-slate-500">{{ $al->catatan ?: '-' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        @endif

        <!-- DAFTAR TRANSAKSI TANPA-NOMOR (BISA DIPERBAIKI) -->
        <div class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 shadow-sm space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                <div>
                    <h2 class="text-sm font-montserrat font-black uppercase tracking-wider text-slate-800 flex items-center gap-2">
                        <i class="fa-solid fa-triangle-exclamation text-amber-700" aria-hidden="true"></i>
                        Daftar Transaksi "TANPA-NOMOR" (Bisa Diperbaiki)
                    </h2>
                    <p class="text-xs text-slate-600 font-medium mt-0.5">Sesuai aturan SOP, transaksi tanpa nomor tetap disimpan dan tidak boleh digugurkan.</p>
                </div>
                <span class="text-xs font-bold text-slate-700">{{ $tanpaNomorTransactions->count() }} Transaksi</span>
            </div>

            @if($tanpaNomorTransactions->isEmpty())
                <p class="text-xs text-slate-600 py-4 text-center font-medium">Tidak ada transaksi yang berstatus TANPA-NOMOR.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-xs font-black uppercase tracking-wider text-slate-600 border-b border-slate-200">
                            <tr>
                                <th class="py-3 px-4">Donasi ID</th>
                                <th class="py-3 px-4">Tanggal</th>
                                <th class="py-3 px-4">Nominal</th>
                                <th class="py-3 px-4">Campaign</th>
                                <th class="py-3 px-4">Nomor Input Asli</th>
                                <th class="py-3 px-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($tanpaNomorTransactions as $tx)
                                <tr class="hover:bg-slate-50">
                                    <td class="py-3 px-4 font-mono font-bold text-primary-700">{{ $tx->donasi_id }}</td>
                                    <td class="py-3 px-4 text-slate-600">{{ $tx->tanggal->format('d M Y') }}</td>
                                    <td class="py-3 px-4 font-bold text-slate-800">Rp {{ number_format($tx->total, 0, ',', '.') }}</td>
                                    <td class="py-3 px-4 text-slate-700 truncate max-w-xs">{{ $tx->campaign_title_raw ?: '-' }}</td>
                                    <td class="py-3 px-4 font-mono text-rose-700 font-semibold">{{ $tx->no_hp_input ?: '(kosong)' }}</td>
                                    <td class="py-3 px-4 text-right">
                                        <button type="button" onclick="promptFixNumber('{{ $tx->donasi_id }}', '{{ $tx->no_hp_input }}')" class="min-h-[36px] px-3 py-1.5 bg-white border border-slate-300 hover:border-[#063f5c] text-slate-800 hover:text-[#063f5c] rounded-lg text-xs font-bold uppercase tracking-wider transition-colors">
                                            Perbaiki Nomor
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            </div>
        </div>
    </div>
</div>

<script>
    function promptFixNumber(donasiId, oldPhone) {
        const newPhone = prompt("Masukkan nomor HP yang valid untuk donasi " + donasiId + " (format 628...):", oldPhone || "");
        if (newPhone) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = "{{ route('admin.harpa.papan_kerja.approve') }}";
            
            const csrf = document.createElement('input');
            csrf.type = 'hidden';
            csrf.name = '_token';
            csrf.value = "{{ csrf_token() }}";
            form.appendChild(csrf);

            const act = document.createElement('input');
            act.type = 'hidden';
            act.name = 'action';
            act.value = 'register_donor';
            form.appendChild(act);

            const pInput = document.createElement('input');
            pInput.type = 'hidden';
            pInput.name = 'phone';
            pInput.value = newPhone;
            form.appendChild(pInput);

            const nInput = document.createElement('input');
            nInput.type = 'hidden';
            nInput.name = 'name';
            nInput.value = "Donatur " + donasiId;
            form.appendChild(nInput);

            document.body.appendChild(form);
            form.submit();
        }
    }
</script>
@endsection

