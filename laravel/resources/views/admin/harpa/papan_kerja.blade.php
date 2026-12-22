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
                            <span class="text-primary-600 font-black">Gerbang Berhenti</span>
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
        <!-- Flash Messages -->
        @if(session('success'))
            <div role="status" class="p-3.5 rounded-xl bg-white border border-slate-200 border-l-4 border-l-emerald-600 text-slate-800 text-xs font-medium flex items-center gap-3 shadow-xs">
                <i class="fa-solid fa-circle-check text-emerald-600 text-sm shrink-0" aria-hidden="true"></i>
                <span class="font-semibold">{{ session('success') }}</span>
            </div>
        @endif
        @if(session('error'))
            <div role="alert" class="p-3.5 rounded-xl bg-white border border-slate-200 border-l-4 border-l-rose-600 text-slate-800 text-xs font-medium flex items-center gap-3 shadow-xs">
                <i class="fa-solid fa-circle-exclamation text-rose-600 text-sm shrink-0" aria-hidden="true"></i>
                <span class="font-semibold">{{ session('error') }}</span>
            </div>
        @endif
        @if(session('info'))
            <div role="status" class="p-3.5 rounded-xl bg-white border border-slate-200 border-l-4 border-l-[#063f5c] text-slate-800 text-xs font-medium flex items-center gap-3 shadow-xs">
                <i class="fa-solid fa-circle-info text-[#063f5c] text-sm shrink-0" aria-hidden="true"></i>
                <span class="font-semibold">{{ session('info') }}</span>
            </div>
        @endif
        @if(session('warning'))
            <div role="alert" class="p-3.5 rounded-xl bg-white border border-slate-200 border-l-4 border-l-amber-500 text-slate-800 text-xs font-medium flex items-center gap-3 shadow-xs">
                <i class="fa-solid fa-triangle-exclamation text-amber-600 text-sm shrink-0" aria-hidden="true"></i>
                <span class="font-semibold">{{ session('warning') }}</span>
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
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <!-- Check 1: Nomor Baru -->
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-xs font-bold text-slate-700 uppercase tracking-wider">Nomor Belum Terdaftar</span>
                        <span class="text-sm font-black tabular-nums {{ count($pendingData['unregistered_numbers'] ?? []) > 0 ? 'text-amber-800' : 'text-slate-800' }}">
                            {{ count($pendingData['unregistered_numbers'] ?? []) }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-600 font-medium">Nomor valid yang belum memiliki ID donatur.</p>
                </div>

                <!-- Check 2: Judul Campaign Belum Dipetakan -->
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-xs font-bold text-slate-700 uppercase tracking-wider">Campaign Belum Dipetakan</span>
                        <span class="text-sm font-black tabular-nums {{ count($pendingData['unmapped_campaigns'] ?? []) > 0 ? 'text-rose-700' : 'text-slate-800' }}">
                            {{ count($pendingData['unmapped_campaigns'] ?? []) }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-600 font-medium">Judul ejaan baru yang belum ada di daftar alias kampanye.</p>
                </div>

                <!-- Check 3: Tanggal Gagal Dibaca -->
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-xs font-bold text-slate-700 uppercase tracking-wider">Tanggal Gagal Dibaca</span>
                        <span class="text-sm font-black tabular-nums {{ count($pendingData['date_errors'] ?? []) > 0 ? 'text-rose-700' : 'text-slate-800' }}">
                            {{ count($pendingData['date_errors'] ?? []) }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-600 font-medium">Format tanggal rusak yang menghentikan proses.</p>
                </div>

                <!-- Check 4: Transaksi Tanpa Nomor Valid -->
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-xs font-bold text-slate-700 uppercase tracking-wider">Tanpa Nomor Valid</span>
                        <span class="text-sm font-black tabular-nums {{ ($pendingData['tanpa_nomor_count'] ?? 0) > 0 ? 'text-amber-800' : 'text-slate-800' }}">
                            {{ $pendingData['tanpa_nomor_count'] ?? 0 }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-600 font-medium">Disimpan sebagai TANPA-NOMOR (tidak digugurkan, dikecualikan dari RFM).</p>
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
                                    <button type="submit" class="w-full sm:w-auto min-h-[44px] px-5 py-2.5 rounded-xl bg-[#063f5c] hover:bg-[#04324a] text-white text-xs font-black uppercase tracking-wider shadow-sm transition-colors">
                                        Simpan Alias
                                    </button>
                                </div>
                            </form>
                        @endforeach
                    </div>
                </div>
            @endif
        @else
            <!-- KONDISI TENANG: ANTREAN TERVERIFIKASI -->
            <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 p-4 rounded-xl bg-slate-50 border border-slate-200">
                    <div>
                        <h2 class="text-sm font-montserrat font-bold text-slate-900">Papan Kerja Bersih (Tidak Ada Antrean)</h2>
                        <p class="text-xs text-slate-600 mt-1">Seluruh data donasi yang telah diimpor sebelumnya telah lolos verifikasi dan tersimpan rapi di database.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <a href="{{ route('admin.harpa.import_donasi') }}" class="inline-flex items-center min-h-[38px] gap-2 px-3.5 py-2 rounded-xl bg-[#063f5c] hover:bg-[#04324a] text-white font-semibold text-xs transition-colors">
                            <i class="fa-solid fa-cloud-arrow-up text-xs"></i>
                            Impor Data Baru
                        </a>
                        <a href="{{ route('admin.transactions_list') }}" class="inline-flex items-center min-h-[38px] gap-2 px-3.5 py-2 rounded-xl bg-white hover:bg-slate-100 border border-slate-300 text-slate-700 font-semibold text-xs transition-colors">
                            <i class="fa-solid fa-list text-xs"></i>
                            Daftar Transaksi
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
                        <div class="overflow-x-auto border border-slate-200 rounded-xl">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-50 text-[11px] font-bold text-slate-600 border-b border-slate-200">
                                    <tr>
                                        <th class="py-2.5 px-3">Donasi ID</th>
                                        <th class="py-2.5 px-3">Tanggal</th>
                                        <th class="py-2.5 px-3">Donatur / No. HP</th>
                                        <th class="py-2.5 px-3">Campaign</th>
                                        <th class="py-2.5 px-3 text-right">Nominal</th>
                                        <th class="py-2.5 px-3 text-center">Status</th>
                                        <th class="py-2.5 px-3 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    @foreach($recentTransactions as $rt)
                                        <tr class="hover:bg-slate-50/80 transition-colors">
                                            <td class="py-2.5 px-3 font-mono font-bold text-primary-700 whitespace-nowrap">{{ $rt->donasi_id }}</td>
                                            <td class="py-2.5 px-3 text-slate-600 whitespace-nowrap">{{ $rt->tanggal ? $rt->tanggal->format('d M Y') : '-' }}</td>
                                            <td class="py-2.5 px-3">
                                                <span class="font-bold text-slate-800 block truncate max-w-xs">{{ $rt->donatur->nama_lengkap ?? 'Donatur ' . $rt->donatur_id }}</span>
                                                <span class="font-mono text-[11px] text-slate-500">{{ $rt->no_hp_input ?: '-' }}</span>
                                            </td>
                                            <td class="py-2.5 px-3 text-slate-700 truncate max-w-xs">
                                                {{ $rt->campaign->title ?? ($rt->campaign_title_raw ?: 'Donasi Umum') }}
                                            </td>
                                            <td class="py-2.5 px-3 font-bold text-slate-900 whitespace-nowrap text-right">
                                                Rp {{ number_format($rt->total, 0, ',', '.') }}
                                            </td>
                                            <td class="py-2.5 px-3 text-center text-xs text-slate-600 font-medium whitespace-nowrap">
                                                Valid
                                            </td>
                                            <td class="py-2.5 px-3 text-right whitespace-nowrap">
                                                <form action="{{ route('admin.harpa.transaction.delete', $rt->donasi_id) }}" method="POST" class="inline" onsubmit="return confirm('Hapus transaksi {{ $rt->donasi_id }} (Rp {{ number_format($rt->total, 0, ',', '.') }})?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="text-slate-500 hover:text-rose-700 font-medium text-xs px-2 py-1 rounded hover:bg-slate-100 transition-colors" title="Hapus transaksi ini">
                                                        <i class="fa-solid fa-trash-can mr-1 text-slate-500" aria-hidden="true"></i> Hapus
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="p-6 text-center bg-slate-50 rounded-xl border border-dashed border-slate-300 text-xs text-slate-500">
                            Belum ada transaksi donasi yang diimpor. Silakan klik tombol <strong>"Impor Data Baru"</strong> di atas.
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
                            <p class="text-[11px] text-slate-500 font-medium">Petakan judul campaign dari file ekspor agar otomatis terhubung ke campaign resmi.</p>
                        </div>
                        <span class="text-xs font-bold text-slate-600">{{ count($existingAliases ?? []) }} Alias Terdaftar</span>
                    </div>

                    <!-- Form Tambah Alias Baru Secara Langsung -->
                    <form action="{{ route('admin.harpa.papan_kerja.approve') }}" method="POST" class="p-4 bg-slate-50 rounded-xl border border-slate-200 space-y-3">
                        @csrf
                        <input type="hidden" name="action" value="map_alias">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <label class="text-[11px] font-bold text-slate-700 uppercase tracking-wider block mb-1">Teks Asli di File Ekspor:</label>
                                <input type="text" name="teks_asli" required placeholder="Contoh: DARURAT! Penuhi Kebutuhan Mendesak Palestina" class="w-full min-h-[40px] bg-white border border-slate-300 rounded-xl px-3 py-2 text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-primary-600 outline-none">
                            </div>
                            <div>
                                <label class="text-[11px] font-bold text-slate-700 uppercase tracking-wider block mb-1">Hubungkan ke Campaign Resmi Sistem:</label>
                                <select name="campaign_id" required class="w-full min-h-[40px] bg-white border border-slate-300 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:ring-2 focus:ring-primary-600 outline-none">
                                    <option value="">-- Pilih Campaign Resmi --</option>
                                    @foreach($campaigns as $camp)
                                        <option value="{{ $camp->id }}">{{ $camp->title }} (ID: {{ $camp->id }})</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="flex justify-end pt-1">
                            <button type="submit" class="min-h-[38px] px-4 py-2 rounded-xl bg-[#063f5c] hover:bg-[#04324a] text-white text-xs font-semibold transition-colors">
                                <i class="fa-solid fa-plus mr-1"></i> Simpan Alias Campaign
                            </button>
                        </div>
                    </form>

                    <!-- Tabel Daftar Alias Aktif -->
                    @if(isset($existingAliases) && $existingAliases->isNotEmpty())
                        <div class="overflow-x-auto border border-slate-200 rounded-xl">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-50 text-[11px] font-bold text-slate-600 border-b border-slate-200">
                                    <tr>
                                        <th class="py-2.5 px-3">Teks Asli di File Ekspor</th>
                                        <th class="py-2.5 px-3">Campaign Resmi Sistem</th>
                                        <th class="py-2.5 px-3">Program</th>
                                        <th class="py-2.5 px-3">Catatan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    @foreach($existingAliases as $al)
                                        <tr class="hover:bg-slate-50/80 transition-colors">
                                            <td class="py-2.5 px-3 font-semibold text-slate-800">"{{ $al->teks_asli }}"</td>
                                            <td class="py-2.5 px-3 font-bold text-primary-700">
                                                {{ $al->campaign->title ?? $al->nama_campaign_standar }}
                                                <span class="text-[10px] text-slate-500 font-mono">(ID: {{ $al->campaign_id }})</span>
                                            </td>
                                            <td class="py-2.5 px-3 text-slate-600">{{ $al->campaign->programGroup->name ?? 'Palestina' }}</td>
                                            <td class="py-2.5 px-3 text-[11px] text-slate-500">{{ $al->catatan ?: '-' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        @endif

        <!-- DAFTAR CAMPAIGN BELUM DIPETAKAN (JUMLAH BARIS, NOMINAL, PETAKAN / BUAT BARU) -->
        @if(isset($unmappedAliases) && $unmappedAliases->isNotEmpty())
            <div class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 shadow-sm space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-slate-200">
                    <div>
                        <h2 class="text-sm font-montserrat font-black uppercase tracking-wider text-slate-800 flex items-center gap-2">
                            <i class="fa-solid fa-diagram-project text-[#063f5c]" aria-hidden="true"></i>
                            Campaign Belum Dipetakan ({{ $unmappedAliases->count() }} Judul)
                        </h2>
                        <p class="text-xs text-slate-600 mt-0.5">Petakan ke campaign yang sudah ada atau buat campaign baru; teks asli otomatis tersimpan sebagai alias dan diterapkan tanpa unggah ulang.</p>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 font-black uppercase">
                            <tr>
                                <th class="py-3 px-3">Judul dari File Impor</th>
                                <th class="py-3 px-3">Jumlah Baris</th>
                                <th class="py-3 px-3">Total Nominal</th>
                                <th class="py-3 px-3">Petakan ke Campaign Ada</th>
                                <th class="py-3 px-3">Buat Campaign Baru</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($unmappedAliases as $ua)
                                <tr class="hover:bg-slate-50 align-top">
                                    <td class="py-3 px-3 font-bold text-slate-900 max-w-xs break-words">{{ $ua->campaign_title_raw }}</td>
                                    <td class="py-3 px-3 font-mono font-bold text-[#063f5c]">{{ number_format($ua->jml_baris) }}</td>
                                    <td class="py-3 px-3 font-bold text-emerald-700 whitespace-nowrap">Rp {{ number_format((float)$ua->total_nominal, 0, ',', '.') }}</td>
                                    <td class="py-3 px-3">
                                        <form action="{{ route('admin.harpa.papan_kerja.approve') }}" method="POST" class="flex items-center gap-1.5">
                                            @csrf
                                            <input type="hidden" name="action" value="map_alias">
                                            <input type="hidden" name="teks_asli" value="{{ $ua->campaign_title_raw }}">
                                            <select name="campaign_id" aria-label="Pilih campaign untuk {{ $ua->campaign_title_raw }}" required class="min-h-[40px] border border-slate-300 rounded-lg px-2 py-1 text-xs bg-white max-w-[200px] cursor-pointer">
                                                <option value="">-- Pilih Campaign --</option>
                                                @foreach($campaigns as $camp)
                                                    <option value="{{ $camp->id }}">{{ $camp->title }}{{ !empty($camp->is_internal) ? ' [Internal]' : '' }}</option>
                                                @endforeach
                                            </select>
                                            <button type="submit" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-[#063f5c] hover:bg-[#04324a] text-white font-bold text-xs cursor-pointer">Petakan</button>
                                        </form>
                                    </td>
                                    <td class="py-3 px-3">
                                        <form action="{{ route('admin.harpa.papan_kerja.approve') }}" method="POST" class="flex flex-wrap items-center gap-1.5">
                                            @csrf
                                            <input type="hidden" name="action" value="create_and_map_campaign">
                                            <input type="hidden" name="teks_asli" value="{{ $ua->campaign_title_raw }}">
                                            <input type="text" name="campaign_title" aria-label="Nama campaign baru" value="{{ $ua->campaign_title_raw }}" required class="min-h-[40px] border border-slate-300 rounded-lg px-2 py-1 text-xs bg-white w-44">
                                            <select name="program_group_id" aria-label="Pilih rumpun program" class="min-h-[40px] border border-slate-300 rounded-lg px-2 py-1 text-xs bg-white cursor-pointer">
                                                <option value="">Rumpun Program</option>
                                                @foreach($programGroups ?? [] as $pg)
                                                    <option value="{{ $pg->id }}">{{ $pg->name }}</option>
                                                @endforeach
                                            </select>
                                            <input type="hidden" name="is_internal" value="1">
                                            <button type="submit" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white font-bold text-xs cursor-pointer">Buat &amp; Petakan</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <!-- IMPOR MASSAL MASTER PROGRAM, CAMPAIGN & ALIAS (Poin 8) -->
        <div id="masterImportCard" class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="p-6 border-b border-slate-100 bg-slate-50/60 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div>
                    <h2 class="text-base font-black text-slate-900 flex items-center gap-2 uppercase tracking-wider">
                        <i class="fa-solid fa-file-import text-[#063f5c]" aria-hidden="true"></i>
                        Impor Massal Master Program (PRG), Campaign (CMP) &amp; Daftar Alias
                    </h2>
                    <p class="text-xs text-slate-600 mt-1">Unggah file CSV atau Excel untuk memperbarui Master Program, Master Campaign, atau pemetaan Alias secara serentak lewat pratinjau 2 langkah.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('admin.harpa.template.download', 'master_program') }}" class="px-3 py-2 min-h-[44px] rounded-xl bg-white border border-slate-300 text-xs font-bold text-slate-800 hover:border-[#063f5c] hover:text-[#063f5c] transition-colors inline-flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-download text-emerald-700" aria-hidden="true"></i> Template PRG
                    </a>
                    <a href="{{ route('admin.harpa.template.download', 'master_campaign') }}" class="px-3 py-2 min-h-[44px] rounded-xl bg-white border border-slate-300 text-xs font-bold text-slate-800 hover:border-[#063f5c] hover:text-[#063f5c] transition-colors inline-flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-download text-emerald-700" aria-hidden="true"></i> Template CMP
                    </a>
                    <a href="{{ route('admin.harpa.template.download', 'ref_campaign_alias') }}" class="px-3 py-2 min-h-[44px] rounded-xl bg-white border border-slate-300 text-xs font-bold text-slate-800 hover:border-[#063f5c] hover:text-[#063f5c] transition-colors inline-flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-download text-emerald-700" aria-hidden="true"></i> Template Alias
                    </a>
                </div>
            </div>

            <div class="p-6 space-y-5">
                @if(!empty($masterPreview))
                    <div id="masterPreview" class="rounded-2xl border-2 border-[#063f5c] bg-slate-50 p-5 space-y-4">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div>
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-[#063f5c] text-white text-[11px] font-black uppercase tracking-wider">
                                    Pratinjau Langkah 1 dari 2
                                </span>
                                <h3 class="text-sm font-black text-slate-900 mt-1.5">
                                    File: {{ $masterPreview['file_name'] ?? 'Dokumen' }}
                                    ({{ match($masterPreview['type'] ?? '') {
                                        'master_program'     => 'Master Program (PRG)',
                                        'master_campaign'    => 'Master Campaign (CMP)',
                                        'ref_campaign_alias' => 'Daftar Alias Campaign',
                                        default              => $masterPreview['type'] ?? '-',
                                    } }})
                                </h3>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-xs font-bold">
                                <span class="px-3 py-1.5 rounded-lg bg-white border border-slate-200 text-slate-800">Total File: {{ number_format($masterPreview['total_file'] ?? 0) }}</span>
                                <span class="px-3 py-1.5 rounded-lg bg-emerald-100 text-emerald-900">Siap Simpan: {{ number_format($masterPreview['valid_count'] ?? 0) }} (Baru: {{ number_format($masterPreview['insert_count'] ?? 0) }}, Perbarui: {{ number_format($masterPreview['update_count'] ?? 0) }})</span>
                                @if(($masterPreview['issue_count'] ?? 0) > 0)
                                    <span class="px-3 py-1.5 rounded-lg bg-amber-100 text-amber-900">Peringatan: {{ number_format($masterPreview['issue_count']) }}</span>
                                @endif
                            </div>
                        </div>

                        @if(!empty($masterPreview['issues']))
                            <div class="bg-amber-50 border border-amber-300 rounded-xl p-3 text-xs text-amber-900 space-y-1 max-h-36 overflow-y-auto">
                                <div class="font-black uppercase tracking-wider">Baris Tidak Terpetakan / Dilewati:</div>
                                <ul class="list-disc pl-5 space-y-0.5">
                                    @foreach($masterPreview['issues'] as $iss)
                                        <li>{{ $iss }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if(!empty($masterPreview['sample_rows']))
                            <div class="overflow-x-auto bg-white rounded-xl border border-slate-200">
                                <table class="w-full text-left text-xs">
                                    <thead class="bg-slate-100 text-[11px] font-black uppercase text-slate-700 border-b border-slate-200">
                                        @if(($masterPreview['type'] ?? '') === 'master_program')
                                            <tr>
                                                <th class="py-2.5 px-3">Aksi</th>
                                                <th class="py-2.5 px-3">Kode PRG</th>
                                                <th class="py-2.5 px-3">Nama Program</th>
                                                <th class="py-2.5 px-3">Jenis Bantuan</th>
                                                <th class="py-2.5 px-3">Wilayah</th>
                                                <th class="py-2.5 px-3">Status</th>
                                            </tr>
                                        @elseif(($masterPreview['type'] ?? '') === 'master_campaign')
                                            <tr>
                                                <th class="py-2.5 px-3">Aksi</th>
                                                <th class="py-2.5 px-3">Nama Campaign</th>
                                                <th class="py-2.5 px-3">Program</th>
                                                <th class="py-2.5 px-3">Kategori</th>
                                                <th class="py-2.5 px-3 text-right">Target Dana</th>
                                                <th class="py-2.5 px-3">Status</th>
                                            </tr>
                                        @else
                                            <tr>
                                                <th class="py-2.5 px-3">Teks Asli (Ekspor)</th>
                                                <th class="py-2.5 px-3">ID Campaign Target</th>
                                                <th class="py-2.5 px-3">Nama Campaign Standar</th>
                                                <th class="py-2.5 px-3">Catatan</th>
                                            </tr>
                                        @endif
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach($masterPreview['sample_rows'] as $sr)
                                            <tr>
                                                @if(($masterPreview['type'] ?? '') === 'master_program')
                                                    <td class="py-2 px-3 font-bold">{{ !empty($sr['matched_id']) ? 'Perbarui' : 'Baru' }}</td>
                                                    <td class="py-2 px-3 font-mono">{{ $sr['code'] ?: '-' }}</td>
                                                    <td class="py-2 px-3 font-bold text-slate-900">{{ $sr['name'] }}</td>
                                                    <td class="py-2 px-3">{{ $sr['jenis_bantuan'] ?: '-' }}</td>
                                                    <td class="py-2 px-3">{{ $sr['wilayah'] ?: '-' }}</td>
                                                    <td class="py-2 px-3">{{ $sr['status'] }}</td>
                                                @elseif(($masterPreview['type'] ?? '') === 'master_campaign')
                                                    <td class="py-2 px-3 font-bold">{{ !empty($sr['matched_id']) ? 'Perbarui' : 'Baru' }}</td>
                                                    <td class="py-2 px-3 font-bold text-slate-900">{{ $sr['title'] }}</td>
                                                    <td class="py-2 px-3 font-mono">{{ $sr['program_ref'] ?: '-' }}</td>
                                                    <td class="py-2 px-3">{{ $sr['category'] }}</td>
                                                    <td class="py-2 px-3 text-right font-mono">Rp {{ number_format($sr['target_amount'] ?? 0, 0, ',', '.') }}</td>
                                                    <td class="py-2 px-3">{{ $sr['status'] }}</td>
                                                @else
                                                    <td class="py-2 px-3 font-bold text-slate-900">{{ $sr['teks_asli'] }}</td>
                                                    <td class="py-2 px-3 font-mono">#{{ $sr['campaign_id'] }}</td>
                                                    <td class="py-2 px-3">{{ $sr['nama_campaign_standar'] }}</td>
                                                    <td class="py-2 px-3 text-slate-600">{{ $sr['catatan'] }}</td>
                                                @endif
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif

                        <div class="flex flex-wrap items-center justify-end gap-3 pt-1">
                            <form action="{{ route('admin.harpa.master_import') }}" method="POST">
                                @csrf
                                <input type="hidden" name="action" value="cancel">
                                <button type="submit" class="px-4 py-2.5 min-h-[44px] rounded-xl border border-slate-300 bg-white text-slate-800 text-xs font-bold hover:bg-slate-100 cursor-pointer">
                                    Batalkan Pratinjau
                                </button>
                            </form>
                            @if(($masterPreview['valid_count'] ?? 0) > 0)
                                <form action="{{ route('admin.harpa.master_import') }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="action" value="confirm">
                                    <input type="hidden" name="token" value="{{ $masterPreview['token'] }}">
                                    <input type="hidden" name="type" value="{{ $masterPreview['type'] }}">
                                    <button type="submit" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-[#063f5c] hover:bg-[#052f45] text-white text-xs font-black uppercase tracking-wider cursor-pointer shadow-sm">
                                        Konfirmasi &amp; Simpan ({{ number_format($masterPreview['valid_count']) }} Baris)
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endif

                <form action="{{ route('admin.harpa.master_import') }}" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                    @csrf
                    <input type="hidden" name="action" value="preview">
                    <div class="md:col-span-4 space-y-1.5">
                        <label for="master_import_type" class="block text-xs font-bold text-slate-800">Jenis Data Master</label>
                        <select id="master_import_type" name="master_type" class="w-full min-h-[44px] rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-800 focus:border-[#063f5c] focus:ring-1 focus:ring-[#063f5c]">
                            <option value="master_program">Master Program (PRG)</option>
                            <option value="master_campaign">Master Campaign (CMP)</option>
                            <option value="ref_campaign_alias" selected>Daftar Alias Campaign (ref_campaign_alias)</option>
                        </select>
                    </div>
                    <div class="md:col-span-5 space-y-1.5">
                        <label for="master_import_file" class="block text-xs font-bold text-slate-800">File CSV / XLSX / XLS (Maks 15 MB)</label>
                        <input id="master_import_file" type="file" name="file" accept=".csv,.txt,.xlsx,.xls" required class="w-full min-h-[44px] rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-700 file:mr-3 file:py-1 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-slate-100 file:text-slate-800">
                    </div>
                    <div class="md:col-span-3">
                        <button type="submit" class="w-full min-h-[44px] px-4 py-2.5 rounded-xl bg-[#f7ad1a] hover:bg-[#e09c10] text-slate-950 font-black text-xs uppercase tracking-wider transition-colors cursor-pointer inline-flex items-center justify-center gap-2">
                            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                            Periksa File (Pratinjau)
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- TABEL KONTROL UNGGAH PER BULAN & SUMBER (Poin 8) -->
        @if(!empty($uploadControlMonths))
            <div class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 shadow-sm space-y-4">
                <div class="pb-3 border-b border-slate-200">
                    <h2 class="text-sm font-montserrat font-black uppercase tracking-wider text-slate-800 flex items-center gap-2">
                        <i class="fa-solid fa-table-cells text-[#063f5c]" aria-hidden="true"></i>
                        Kontrol Unggah per Bulan &amp; Sumber (FH, IM, WA, Everpro, WBS Pro)
                    </h2>
                    <p class="text-xs text-slate-600 mt-0.5">Memastikan tidak ada bulan yang terlewat dari ekspor masing-masing platform.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 font-black uppercase">
                            <tr>
                                <th class="py-2.5 px-3">Periode</th>
                                <th class="py-2.5 px-3">FH</th>
                                <th class="py-2.5 px-3">IM</th>
                                <th class="py-2.5 px-3">WA</th>
                                <th class="py-2.5 px-3">Everpro</th>
                                <th class="py-2.5 px-3">WBS Pro</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($uploadControlMonths as $ym => $srcMap)
                                <tr>
                                    <td class="py-2.5 px-3 font-mono font-bold text-slate-900">{{ $ym }}</td>
                                    @foreach(['FH', 'IM', 'WA', 'EVERPRO', 'WBS'] as $sKey)
                                        @php $cell = $srcMap[$sKey] ?? null; @endphp
                                        <td class="py-2.5 px-3">
                                            @if($cell)
                                                <span class="font-bold text-emerald-700 block">Sudah ({{ number_format($cell['rows']) }} baris)</span>
                                                @if($cell['total'] > 0)
                                                    <span class="text-[11px] text-slate-600">Rp {{ number_format($cell['total'], 0, ',', '.') }}</span>
                                                @endif
                                            @else
                                                <span class="text-slate-500 font-medium">Belum</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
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
                                <th class="py-3 px-4">Status</th>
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
                                    <td class="py-3 px-4">
                                        <span class="px-2 py-0.5 rounded-md text-[11px] font-bold uppercase {{ $tx->status_bayar === 'success' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                            {{ $tx->status_bayar ?: 'success' }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-4 font-bold text-slate-800">Rp {{ number_format($tx->nominal, 0, ',', '.') }}</td>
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

