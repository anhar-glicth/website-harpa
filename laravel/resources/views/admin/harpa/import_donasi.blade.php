@extends('layouts.app')

@section('content')
<div class="min-h-screen bg-slate-50/60 pb-20">
    <div class="max-w-[1600px] mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="grid grid-cols-1 lg:grid-cols-[280px_1fr] gap-8 items-start min-w-0">
            <!-- Sidebar Menu -->
            <aside class="hidden lg:block space-y-6 shrink-0 w-[280px]">
                @include('admin.sidebar', ['active' => 'harpa_import_donasi'])
            </aside>

            <!-- Main Content Area -->
            <div class="space-y-6 min-w-0">
                <!-- Top Header Bar -->
                <div class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6 shadow-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2 text-xs font-bold text-slate-600 uppercase tracking-widest">
                            <span>Sistem Data Harpa</span>
                            <span aria-hidden="true">/</span>
                            <span class="text-primary-600 font-black">Alur A: Masuk Data Donasi</span>
                        </div>
                        <h1 class="text-xl sm:text-2xl font-montserrat font-black text-slate-900 tracking-tight mt-1">
                            Impor Data Donasi (FH, IM, WA)
                        </h1>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('admin.harpa.workbook.export', 'induk') }}" class="inline-flex items-center min-h-[44px] gap-2 px-4 py-2.5 rounded-xl bg-[#063f5c] hover:bg-[#04324a] text-white font-bold text-xs uppercase tracking-wider shadow-xs transition-colors" title="Unduh workbook lengkap 20 sheet format HARPA_DB_INDUK (.xlsx)">
                            <i class="fa-solid fa-file-excel text-[#f7ad1a]" aria-hidden="true"></i>
                            Export DB_INDUK (.XLSX)
                        </a>
                        <a href="{{ route('admin.harpa.template.download', 'donasi') }}" class="inline-flex items-center min-h-[44px] gap-2 px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-bold text-xs uppercase tracking-wider shadow-xs transition-colors">
                            <i class="fa-solid fa-file-arrow-down text-emerald-700" aria-hidden="true"></i>
                            Unduh Template (.CSV)
                        </a>
                        <a href="{{ route('admin.harpa.papan_kerja') }}" class="inline-flex items-center min-h-[44px] gap-2 px-4 py-2.5 rounded-xl bg-white border border-slate-300 text-slate-800 hover:border-[#063f5c] hover:text-[#063f5c] font-bold text-xs uppercase tracking-wider transition-colors">
                            <i class="fa-solid fa-clipboard-check text-sm" aria-hidden="true"></i>
                            Buka Papan Kerja
                        </a>
                    </div>
                </div>
        <!-- Flash Messages -->
        @if(session('success'))
            <div role="status" class="mb-6 p-3.5 rounded-xl bg-white border border-slate-200 border-l-4 border-l-emerald-600 text-slate-800 text-xs font-medium flex items-center gap-3 shadow-xs">
                <i class="fa-solid fa-circle-check text-emerald-600 text-sm shrink-0" aria-hidden="true"></i>
                <span class="font-semibold">{{ session('success') }}</span>
            </div>
        @endif
        @if(session('warning'))
            <div role="alert" class="mb-6 p-3.5 rounded-xl bg-white border border-slate-200 border-l-4 border-l-amber-500 text-slate-800 text-xs font-medium flex items-center gap-3 shadow-xs">
                <i class="fa-solid fa-triangle-exclamation text-amber-600 text-sm shrink-0" aria-hidden="true"></i>
                <span class="font-semibold">{{ session('warning') }}</span>
            </div>
        @endif
        @if(session('error'))
            <div role="alert" class="mb-6 p-3.5 rounded-xl bg-white border border-slate-200 border-l-4 border-l-rose-600 text-slate-800 text-xs font-medium flex items-center gap-3 shadow-xs">
                <i class="fa-solid fa-circle-xmark text-rose-600 text-sm shrink-0" aria-hidden="true"></i>
                <span class="font-semibold">{{ session('error') }}</span>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <!-- Left 2 Cols: Switcher Tabs (Bulk Upload / Manual Input) -->
            <div class="lg:col-span-2 space-y-6">
                <div x-data="{ activeTab: '{{ old('nama_lengkap') ? 'manual' : 'bulk' }}' }" class="space-y-6">
                    
                    <!-- Tab Switcher Header -->
                    <div class="flex flex-wrap items-center gap-2 p-1.5 bg-slate-200 rounded-2xl w-fit">
                        <button type="button" 
                                @click="activeTab = 'bulk'" 
                                :aria-pressed="activeTab === 'bulk' ? 'true' : 'false'"
                                :class="activeTab === 'bulk' ? 'bg-white text-primary-700 shadow-sm' : 'text-slate-700 hover:text-slate-900'"
                                class="min-h-[44px] flex items-center gap-2 px-5 py-2.5 rounded-xl font-montserrat font-black text-xs uppercase tracking-wider transition-colors cursor-pointer">
                            <i class="fa-solid fa-file-excel text-emerald-700" aria-hidden="true"></i>
                            Unggah File Excel/CSV (Massal)
                        </button>
                        <button type="button" 
                                @click="activeTab = 'manual'" 
                                :aria-pressed="activeTab === 'manual' ? 'true' : 'false'"
                                :class="activeTab === 'manual' ? 'bg-white text-emerald-700 shadow-sm' : 'text-slate-700 hover:text-slate-900'"
                                class="min-h-[44px] flex items-center gap-2 px-5 py-2.5 rounded-xl font-montserrat font-black text-xs uppercase tracking-wider transition-colors cursor-pointer">
                            <i class="fa-solid fa-pen-to-square text-primary-600" aria-hidden="true"></i>
                            Input Donasi Manual (Satuan)
                        </button>
                    </div>

                    <!-- TAB 1: UNGGAH FILE EXCEL/CSV (MASSAL) -->
                    <div x-show="activeTab === 'bulk'" x-transition:enter="transition ease-out duration-200" class="space-y-8">
                        <!-- Upload Card -->
                        <div class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 shadow-sm">
                            <div class="flex items-center gap-3 mb-6 pb-4 border-b border-slate-200">
                                <div class="w-10 h-10 rounded-2xl bg-primary-50 text-primary-700 flex items-center justify-center text-lg">
                                    <i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i>
                                </div>
                                <div>
                                    <h2 class="text-base font-montserrat font-black text-slate-800">Unggah File Ekspor Donasi</h2>
                                    <p class="text-xs text-slate-600 font-medium">Mendukung format .xlsx, .xls, .csv dari ForHumanity, Indonesia Madani, atau CRM WA</p>
                                </div>
                            </div>

                            <form id="harpaImportForm" action="{{ route('admin.harpa.import_donasi.submit') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
                                @csrf

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <!-- Sumber Data -->
                                    <div>
                                        <label for="import_source" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">
                                            Sumber Data <span class="text-rose-700">*</span>
                                        </label>
                                        <select id="import_source" name="source" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 rounded-xl px-4 py-2.5 text-xs font-bold text-slate-700 focus:bg-white focus:ring-2 focus:ring-primary-600 outline-none transition">
                                            <option value="IM">Indonesia Madani (Web Sendiri - Bulanan)</option>
                                            <option value="FH">ForHumanity (Web Mitra - Bulanan)</option>
                                            <option value="WA">Catatan CRM WhatsApp (Mingguan)</option>
                                        </select>
                                    </div>

                                    <!-- Periode Kalender -->
                                    <div>
                                        <label for="import_periode" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">
                                            Periode Kalender (YYYY-MM) <span class="text-rose-700">*</span>
                                        </label>
                                        <input id="import_periode" type="month" name="periode" value="{{ date('Y-m', strtotime('-1 month')) }}" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 rounded-xl px-4 py-2.5 text-xs font-bold text-slate-700 focus:bg-white focus:ring-2 focus:ring-primary-600 outline-none transition">
                                        <span class="text-xs text-slate-600 mt-1 block">Periode wajib satu bulan penuh untuk mencegah tumpang tindih.</span>
                                    </div>
                                </div>

                                <!-- Download Template Callout Banner -->
                                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div class="flex items-start gap-2.5">
                                        <i class="fa-solid fa-file-csv text-[#063f5c] text-base mt-0.5 shrink-0" aria-hidden="true"></i>
                                        <div>
                                            <h3 class="text-xs font-bold text-slate-900">Format File Donasi Standar (.CSV / .Excel)</h3>
                                            <p class="text-xs text-slate-600 font-medium">Unduh template acuan dengan 9 kolom standar agar data terbaca 100% tanpa error.</p>
                                        </div>
                                    </div>
                                    <a href="{{ route('admin.harpa.template.download', 'donasi') }}" class="inline-flex items-center justify-center min-h-[44px] gap-2 px-4 py-2 rounded-xl bg-[#063f5c] hover:bg-primary-700 text-white font-black text-xs uppercase tracking-wider transition whitespace-nowrap">
                                        <i class="fa-solid fa-download" aria-hidden="true"></i>
                                        Unduh Template CSV
                                    </a>
                                </div>

                                <!-- File Input -->
                                <div>
                                    <label for="import_file" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">
                                        Pilih File (.xlsx / .csv) <span class="text-rose-700">*</span>
                                    </label>
                                    <div class="border-2 border-dashed border-slate-300 hover:border-primary-600 rounded-2xl p-6 text-center transition-colors bg-slate-50">
                                        <i class="fa-solid fa-file-excel text-3xl text-[#063f5c] mb-2" aria-hidden="true"></i>
                                        <input id="import_file" type="file" name="file" accept=".xlsx,.xls,.csv,.txt" required class="block w-full text-xs text-slate-700 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-black file:bg-primary-600 file:text-white hover:file:bg-primary-700 cursor-pointer">
                                        <p class="text-xs text-slate-600 mt-2">Maksimal ukuran file: 50 MB (mendukung 50.000+ baris). Data mentah akan disimpan apa adanya di database.</p>
                                    </div>
                                </div>

                                <!-- Checkbox Commit Langsung (tidak tercentang bawaan agar nomor baru dicek dulu di Papan Kerja) -->
                                <div class="flex items-start gap-3 p-4 bg-slate-50 rounded-2xl border border-slate-200">
                                    <input type="checkbox" id="commit_directly" name="commit_directly" value="1" class="w-4 h-4 mt-0.5 rounded border-slate-400 text-[#063f5c] focus:ring-[#063f5c] cursor-pointer">
                                    <label for="commit_directly" class="text-xs text-slate-700 font-semibold cursor-pointer">
                                        <strong>Proses &amp; Daftarkan Donatur Otomatis (Opsional):</strong> Jika tidak dicentang (bawaan), nomor baru dan judul campaign yang belum dipetakan akan ditahan dulu di Papan Kerja untuk diperiksa sebelum didaftarkan.
                                    </label>
                                </div>

                                <!-- Panel Progress Impor Bertahap (Otomatis aktif saat submit untuk file besar / 50.000+ baris) -->
                                <div id="harpaImportProgress" class="hidden p-4 rounded-xl bg-white border border-slate-200 space-y-2.5" aria-live="polite">
                                    <div class="flex items-center justify-between gap-2 text-xs">
                                        <span id="harpaImportStatusText" class="font-bold text-slate-800">Mengunggah dan memeriksa file...</span>
                                        <span id="harpaImportPercentText" class="font-mono font-bold text-[#063f5c] tabular-nums">0%</span>
                                    </div>
                                    <div class="w-full bg-slate-200 rounded-md h-2.5 overflow-hidden">
                                        <div id="harpaImportBar" class="bg-[#063f5c] h-2.5 transition-all duration-200" style="width: 0%"></div>
                                    </div>
                                    <p id="harpaImportSubText" class="text-xs text-slate-600">Mohon jangan menutup halaman ini hingga proses impor selesai.</p>
                                </div>

                                <div id="harpaImportWarning" role="alert" class="hidden p-4 rounded-xl bg-amber-50 border border-amber-200 border-l-4 border-l-amber-500 text-amber-950 text-xs space-y-2 shadow-xs">
                                    <div class="flex items-start gap-3">
                                        <i class="fa-solid fa-triangle-exclamation text-amber-700 text-sm mt-0.5 shrink-0" aria-hidden="true"></i>
                                        <div class="space-y-1">
                                            <p class="font-bold text-amber-900">Peringatan Struktur Kolom File Tidak Sesuai Template</p>
                                            <p id="harpaImportWarningText" class="font-medium leading-relaxed text-amber-900"></p>
                                        </div>
                                    </div>
                                    <div class="pl-6">
                                        <a href="{{ route('admin.harpa.template.download', 'donasi') }}" class="inline-flex items-center min-h-[44px] gap-1.5 font-bold text-[#063f5c] hover:underline">
                                            <i class="fa-solid fa-download" aria-hidden="true"></i>
                                            Unduh Template CSV Standar (9 Kolom)
                                        </a>
                                    </div>
                                </div>

                                <div id="harpaImportError" role="alert" class="hidden p-3.5 rounded-xl bg-white border border-slate-200 border-l-4 border-l-rose-600 text-slate-800 text-xs font-medium flex items-center gap-3 shadow-xs">
                                    <i class="fa-solid fa-circle-xmark text-rose-600 text-sm shrink-0" aria-hidden="true"></i>
                                    <span id="harpaImportErrorText" class="font-semibold"></span>
                                </div>

                                <div class="pt-2 flex justify-end">
                                    <button id="harpaImportBtn" type="submit" class="min-h-[44px] bg-primary-600 hover:bg-primary-700 disabled:opacity-60 disabled:cursor-not-allowed text-white font-black text-xs uppercase tracking-widest px-8 py-3.5 rounded-xl shadow-md transition-colors flex items-center gap-2 cursor-pointer">
                                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                                        <span id="harpaImportBtnText">Periksa File (Langkah 1)</span>
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- LAYAR PERIKSA 2 LANGKAH IMPOR DONASI -->
                        <div id="harpaPreviewCard" class="hidden bg-white rounded-3xl border border-[#063f5c]/30 p-6 sm:p-8 shadow-sm space-y-5" aria-live="polite">
                            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 pb-4">
                                <div>
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-amber-50 border border-amber-200 text-amber-800 text-[11px] font-black uppercase tracking-wider">
                                        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Layar Periksa (Belum Tersimpan ke Database)
                                    </span>
                                    <h2 id="harpaPreviewTitle" class="text-base font-montserrat font-black text-slate-900 mt-2">Ringkasan Pemeriksaan File</h2>
                                    <p id="harpaPreviewSubtitle" class="text-xs text-slate-600 font-medium mt-0.5"></p>
                                </div>
                            </div>

                            <!-- Summary KPI Grid -->
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                                <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200">
                                    <span class="text-[11px] font-bold uppercase text-slate-600 block">Siap Masuk</span>
                                    <span id="pvTotalRows" class="text-lg font-black font-mono text-[#063f5c]">0</span>
                                    <span class="block text-[11px] text-slate-500">transaksi baru</span>
                                </div>
                                <div class="p-3.5 rounded-2xl bg-emerald-50 border border-emerald-200">
                                    <span class="text-[11px] font-bold uppercase text-emerald-800 block">Status Success</span>
                                    <span id="pvSuccessCount" class="text-lg font-black font-mono text-emerald-800">0</span>
                                    <span id="pvSuccessNominal" class="block text-[11px] font-bold text-emerald-700">Rp 0</span>
                                </div>
                                <div class="p-3.5 rounded-2xl bg-amber-50 border border-amber-200">
                                    <span class="text-[11px] font-bold uppercase text-amber-800 block">Status Waiting</span>
                                    <span id="pvWaitingCount" class="text-lg font-black font-mono text-amber-900">0</span>
                                    <span id="pvWaitingNominal" class="block text-[11px] font-bold text-amber-800">Rp 0</span>
                                </div>
                                <div class="p-3.5 rounded-2xl bg-rose-50 border border-rose-200">
                                    <span class="text-[11px] font-bold uppercase text-rose-800 block">TANPA-NOMOR</span>
                                    <span id="pvTanpaCount" class="text-lg font-black font-mono text-rose-800">0</span>
                                    <span id="pvTanpaNominal" class="block text-[11px] font-bold text-rose-700">Rp 0</span>
                                </div>
                            </div>

                            <!-- Problematic Rows Summary -->
                            <div id="harpaPreviewIssues" class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-2 text-xs text-slate-700"></div>

                            <!-- Confirmation Action Buttons -->
                            <div class="flex flex-wrap items-center justify-end gap-3 pt-2 border-t border-slate-200">
                                <button type="button" id="harpaPreviewCancelBtn" class="min-h-[44px] px-5 py-2.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 text-xs font-bold uppercase tracking-wider cursor-pointer">
                                    Batalkan (Jangan Simpan)
                                </button>
                                <button type="button" id="harpaPreviewPapanBtn" class="hidden min-h-[44px] px-5 py-2.5 rounded-xl bg-[#f7ad1a] hover:bg-amber-500 text-[#063f5c] text-xs font-black uppercase tracking-wider cursor-pointer">
                                    Kirim ke Papan Kerja (Tahan Nomor Baru)
                                </button>
                                <button type="button" id="harpaPreviewConfirmBtn" class="min-h-[44px] px-6 py-2.5 rounded-xl bg-[#063f5c] hover:bg-[#04324a] text-white text-xs font-black uppercase tracking-wider shadow-sm cursor-pointer">
                                    Simpan Data ke Sistem
                                </button>
                            </div>
                        </div>

                        <!-- Panduan Format Kolom & Contoh Tabel Donasi -->
                        <div x-data="{ openPreview: true, viewMode: 'table' }" class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 shadow-sm space-y-5">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-200">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl bg-slate-100 border border-slate-200 text-[#063f5c] flex items-center justify-center text-lg shrink-0">
                                        <i class="fa-solid fa-table-columns" aria-hidden="true"></i>
                                    </div>
                                    <div>
                                        <h2 class="text-base font-montserrat font-black text-slate-800 flex items-center gap-2">
                                            Panduan Format Kolom &amp; Contoh Tabel
                                        </h2>
                                        <p class="text-xs text-slate-600 font-medium">Susunan header dan contoh baris data yang dikenali oleh Harpa Data Engine</p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('admin.harpa.template.download', 'donasi') }}" class="min-h-[40px] px-3.5 py-2 rounded-xl bg-white text-slate-800 hover:border-[#063f5c] hover:text-[#063f5c] text-xs font-black uppercase tracking-wider transition flex items-center gap-1.5 border border-slate-300">
                                        <i class="fa-solid fa-download" aria-hidden="true"></i> Unduh File Contoh (.CSV)
                                    </a>
                                    <button type="button" @click="openPreview = !openPreview" :aria-expanded="openPreview ? 'true' : 'false'" class="min-h-[40px] px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition flex items-center gap-1 cursor-pointer">
                                        <span x-text="openPreview ? 'Sembunyikan' : 'Buka Panduan'"></span>
                                        <i class="fa-solid text-[10px]" :class="openPreview ? 'fa-chevron-up' : 'fa-chevron-down'" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>

                            <div x-show="openPreview" x-transition class="space-y-5">
                                <!-- Mode Switcher: Penjelasan Kolom vs Contoh Data -->
                                <div class="flex items-center gap-2 p-1 bg-slate-100 rounded-xl w-fit text-xs font-bold">
                                    <button type="button" @click="viewMode = 'table'" :class="viewMode === 'table' ? 'bg-white text-primary-700 shadow-sm' : 'text-slate-700 hover:text-slate-900'" class="min-h-[38px] px-3 py-1.5 rounded-lg transition cursor-pointer">
                                        <i class="fa-solid fa-table mr-1" aria-hidden="true"></i> Preview Contoh Data (Tabel)
                                    </button>
                                    <button type="button" @click="viewMode = 'columns'" :class="viewMode === 'columns' ? 'bg-white text-primary-700 shadow-sm' : 'text-slate-700 hover:text-slate-900'" class="min-h-[38px] px-3 py-1.5 rounded-lg transition cursor-pointer">
                                        <i class="fa-solid fa-list-check mr-1" aria-hidden="true"></i> Penjelasan 9 Kolom Standar
                                    </button>
                                </div>

                                <!-- VIEW 1: PREVIEW CONTOH DATA (TABEL) -->
                                <div x-show="viewMode === 'table'" class="overflow-x-auto rounded-2xl border border-slate-200">
                                    <table class="w-full text-left text-xs whitespace-nowrap">
                                        <thead class="bg-slate-50 text-xs font-black uppercase tracking-wider text-slate-600 border-b border-slate-200">
                                            <tr>
                                                <th class="py-3 px-3.5 bg-slate-100">invoice_id *</th>
                                                <th class="py-3 px-3.5">tanggal *</th>
                                                <th class="py-3 px-3.5">campaign *</th>
                                                <th class="py-3 px-3.5">nama *</th>
                                                <th class="py-3 px-3.5">no_hp *</th>
                                                <th class="py-3 px-3.5 text-right">nominal *</th>
                                                <th class="py-3 px-3.5 text-right">kode_unik</th>
                                                <th class="py-3 px-3.5">status *</th>
                                                <th class="py-3 px-3.5">via_bayar</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-200 text-slate-700 font-medium">
                                            <tr class="hover:bg-slate-50">
                                                <td class="py-2.5 px-3.5 font-mono font-bold text-primary-700">INV-202611-001</td>
                                                <td class="py-2.5 px-3.5 font-mono text-xs">2026-11-01 08:30:15</td>
                                                <td class="py-2.5 px-3.5 font-semibold text-slate-800">Sedekah Subuh Palestina</td>
                                                <td class="py-2.5 px-3.5">Ahmad Fadhilah</td>
                                                <td class="py-2.5 px-3.5 font-mono font-bold text-emerald-700">081234567890</td>
                                                <td class="py-2.5 px-3.5 text-right font-mono font-bold">100000</td>
                                                <td class="py-2.5 px-3.5 text-right font-mono text-slate-600">125</td>
                                                <td class="py-2.5 px-3.5 font-mono text-xs font-bold text-emerald-700">success</td>
                                                <td class="py-2.5 px-3.5">BCA</td>
                                            </tr>
                                            <tr class="hover:bg-slate-50">
                                                <td class="py-2.5 px-3.5 font-mono font-bold text-primary-700">INV-202611-002</td>
                                                <td class="py-2.5 px-3.5 font-mono text-xs">2026-11-01 10:15:40</td>
                                                <td class="py-2.5 px-3.5 font-semibold text-slate-800">Bantuan Air Bersih Gaza</td>
                                                <td class="py-2.5 px-3.5">Siti Rahmawati</td>
                                                <td class="py-2.5 px-3.5 font-mono font-bold text-emerald-700">6285712345678</td>
                                                <td class="py-2.5 px-3.5 text-right font-mono font-bold">250000</td>
                                                <td class="py-2.5 px-3.5 text-right font-mono text-slate-600">340</td>
                                                <td class="py-2.5 px-3.5 font-mono text-xs font-bold text-emerald-700">success</td>
                                                <td class="py-2.5 px-3.5">Mandiri</td>
                                            </tr>
                                            <tr class="hover:bg-slate-50">
                                                <td class="py-2.5 px-3.5 font-mono font-bold text-primary-700">INV-202611-003</td>
                                                <td class="py-2.5 px-3.5 font-mono text-xs">2026-11-02 14:05:12</td>
                                                <td class="py-2.5 px-3.5 font-semibold text-slate-800">Paket Pangan Darurat Jabalia</td>
                                                <td class="py-2.5 px-3.5">Budi Santoso</td>
                                                <td class="py-2.5 px-3.5 font-mono font-bold text-emerald-700">081987654321</td>
                                                <td class="py-2.5 px-3.5 text-right font-mono font-bold">500000</td>
                                                <td class="py-2.5 px-3.5 text-right font-mono text-slate-600">0</td>
                                                <td class="py-2.5 px-3.5 font-mono text-xs font-bold text-emerald-700">success</td>
                                                <td class="py-2.5 px-3.5">QRIS</td>
                                            </tr>
                                            <tr class="hover:bg-slate-50">
                                                <td class="py-2.5 px-3.5 font-mono font-bold text-primary-700">INV-202611-004</td>
                                                <td class="py-2.5 px-3.5 font-mono text-xs">2026-11-02 19:45:00</td>
                                                <td class="py-2.5 px-3.5 font-semibold text-slate-800">Hangatkan Gaza Musim Dingin</td>
                                                <td class="py-2.5 px-3.5">Hj. Nurhayati</td>
                                                <td class="py-2.5 px-3.5 font-mono font-bold text-emerald-700">6281399887766</td>
                                                <td class="py-2.5 px-3.5 text-right font-mono font-bold">1000000</td>
                                                <td class="py-2.5 px-3.5 text-right font-mono text-slate-600">500</td>
                                                <td class="py-2.5 px-3.5 font-mono text-xs font-bold text-emerald-700">success</td>
                                                <td class="py-2.5 px-3.5">BSI</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- VIEW 2: PENJELASAN 9 KOLOM STANDAR -->
                                <div x-show="viewMode === 'columns'" class="overflow-x-auto rounded-2xl border border-slate-200">
                                    <table class="w-full text-left text-xs">
                                        <thead class="bg-slate-50 text-xs font-black uppercase tracking-wider text-slate-600 border-b border-slate-200">
                                            <tr>
                                                <th class="py-2.5 px-3.5">Nama Kolom Standar</th>
                                                <th class="py-2.5 px-3.5">Variasi Header Dikenali</th>
                                                <th class="py-2.5 px-3.5 text-center">Status</th>
                                                <th class="py-2.5 px-3.5">Format &amp; Contoh Nilai</th>
                                                <th class="py-2.5 px-3.5">Penjelasan</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-200 text-slate-700">
                                            <tr>
                                                <td class="py-2 px-3.5 font-mono font-bold text-primary-700">invoice_id</td>
                                                <td class="py-2 px-3.5 text-slate-600 font-mono text-xs">id_transaksi, invoice, transaksi_id</td>
                                                <td class="py-2 px-3.5 text-center"><span class="text-xs font-bold text-rose-700">Wajib</span></td>
                                                <td class="py-2 px-3.5 font-mono text-xs">INV-202611-001</td>
                                                <td class="py-2 px-3.5 text-slate-700 text-xs">ID unik transaksi untuk mencegah duplikasi.</td>
                                            </tr>
                                            <tr>
                                                <td class="py-2 px-3.5 font-mono font-bold text-primary-700">tanggal</td>
                                                <td class="py-2 px-3.5 text-slate-600 font-mono text-xs">date, waktu, created_at</td>
                                                <td class="py-2 px-3.5 text-center"><span class="text-xs font-bold text-rose-700">Wajib</span></td>
                                                <td class="py-2 px-3.5 font-mono text-xs">2026-11-01 08:30:00</td>
                                                <td class="py-2 px-3.5 text-slate-700 text-xs">Waktu donasi (YYYY-MM-DD atau DD/MM/YYYY).</td>
                                            </tr>
                                            <tr>
                                                <td class="py-2 px-3.5 font-mono font-bold text-primary-700">campaign</td>
                                                <td class="py-2 px-3.5 text-slate-600 font-mono text-xs">program, judul_campaign, judul_program</td>
                                                <td class="py-2 px-3.5 text-center"><span class="text-xs font-bold text-rose-700">Wajib</span></td>
                                                <td class="py-2 px-3.5 font-semibold text-slate-800">Sedekah Subuh Palestina</td>
                                                <td class="py-2 px-3.5 text-slate-700 text-xs">Judul program donasi tujuan.</td>
                                            </tr>
                                            <tr>
                                                <td class="py-2 px-3.5 font-mono font-bold text-primary-700">nama</td>
                                                <td class="py-2 px-3.5 text-slate-600 font-mono text-xs">nama_lengkap, name, donatur</td>
                                                <td class="py-2 px-3.5 text-center"><span class="text-xs font-bold text-rose-700">Wajib</span></td>
                                                <td class="py-2 px-3.5">Ahmad Fadhilah</td>
                                                <td class="py-2 px-3.5 text-slate-700 text-xs">Nama lengkap donatur.</td>
                                            </tr>
                                            <tr>
                                                <td class="py-2 px-3.5 font-mono font-bold text-primary-700">no_hp</td>
                                                <td class="py-2 px-3.5 text-slate-600 font-mono text-xs">phone, telepon, whatsapp</td>
                                                <td class="py-2 px-3.5 text-center"><span class="text-xs font-bold text-rose-700">Wajib</span></td>
                                                <td class="py-2 px-3.5 font-mono font-bold text-emerald-700">081234567890 / 628...</td>
                                                <td class="py-2 px-3.5 text-slate-700 text-xs">Nomor WhatsApp donatur (11–14 digit). Otomatis dinormalisasi ke 628.</td>
                                            </tr>
                                            <tr>
                                                <td class="py-2 px-3.5 font-mono font-bold text-primary-700">nominal</td>
                                                <td class="py-2 px-3.5 text-slate-600 font-mono text-xs">amount, donasi</td>
                                                <td class="py-2 px-3.5 text-center"><span class="text-xs font-bold text-rose-700">Wajib</span></td>
                                                <td class="py-2 px-3.5 font-mono font-bold">100000</td>
                                                <td class="py-2 px-3.5 text-slate-700 text-xs">Nominal donasi murni (angka tanpa titik/Rp).</td>
                                            </tr>
                                            <tr>
                                                <td class="py-2 px-3.5 font-mono font-bold text-primary-700">kode_unik</td>
                                                <td class="py-2 px-3.5 text-slate-600 font-mono text-xs">unique_code</td>
                                                <td class="py-2 px-3.5 text-center"><span class="px-2 py-0.5 rounded text-[11px] font-bold bg-slate-200 text-slate-700">Opsional</span></td>
                                                <td class="py-2 px-3.5 font-mono">125</td>
                                                <td class="py-2 px-3.5 text-slate-700 text-xs">Kode unik transfer (jika ada).</td>
                                            </tr>
                                            <tr>
                                                <td class="py-2 px-3.5 font-mono font-bold text-primary-700">status</td>
                                                <td class="py-2 px-3.5 text-slate-600 font-mono text-xs">payment_status</td>
                                                <td class="py-2 px-3.5 text-center"><span class="text-xs font-bold text-rose-700">Wajib</span></td>
                                                <td class="py-2 px-3.5 font-mono">success / waiting</td>
                                                <td class="py-2 px-3.5 text-slate-700 text-xs">Status verifikasi bayar.</td>
                                            </tr>
                                            <tr>
                                                <td class="py-2 px-3.5 font-mono font-bold text-primary-700">via_bayar</td>
                                                <td class="py-2 px-3.5 text-slate-600 font-mono text-xs">payment_method, bank</td>
                                                <td class="py-2 px-3.5 text-center"><span class="px-2 py-0.5 rounded text-[11px] font-bold bg-slate-200 text-slate-700">Opsional</span></td>
                                                <td class="py-2 px-3.5">BCA / Mandiri / QRIS</td>
                                                <td class="py-2 px-3.5 text-slate-700 text-xs">Metode transfer / channel bank.</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Info Aturan Data -->
                        <div class="bg-[#063f5c] text-white rounded-3xl p-6 sm:p-8 space-y-4 shadow-sm">
                            <div class="flex items-center gap-2 text-xs font-black uppercase tracking-widest text-[#f7ad1a]">
                                <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                                Aturan Data Harpa (SOP-DA-001)
                            </div>
                            <ul class="text-xs text-slate-200 space-y-2 list-disc list-inside leading-relaxed font-medium">
                                <li><strong>Identitas utama adalah ID Donatur (DNRxxxxxx)</strong>, bukan nomor HP. Satu donatur boleh memiliki lebih dari satu nomor.</li>
                                <li><strong>Nomor HP selalu teks</strong> format <code class="text-[#f7ad1a]">628...</code> (11–14 digit). Kolom nomor dilarang bertipe angka.</li>
                                <li><strong>Data mentah tidak pernah diubah</strong> atau dihapus. Transaksi yang nomornya tidak valid disimpan dengan ID <code class="text-[#f7ad1a]">TANPA-NOMOR</code>.</li>
                                <li><strong>Gerbang Berhenti (Papan Kerja)</strong> akan menahan data jika ada judul campaign belum dipetakan atau tanggal gagal dibaca.</li>
                            </ul>
                        </div>
                    </div>

                    <!-- TAB 2: INPUT DONASI MANUAL (SATUAN) -->
                    <div x-show="activeTab === 'manual'" x-transition:enter="transition ease-out duration-200" x-cloak class="space-y-8">
                        <div class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 shadow-sm">
                            <div class="flex items-center gap-3 mb-6 pb-4 border-b border-slate-200">
                                <div class="w-10 h-10 rounded-xl bg-slate-100 border border-slate-200 text-[#063f5c] flex items-center justify-center text-lg">
                                    <i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i>
                                </div>
                                <div>
                                    <h2 class="text-base font-montserrat font-black text-slate-800">Formulir Input Donasi Manual</h2>
                                    <p class="text-xs text-slate-600 font-medium">Input langsung transaksi donasi satuan. Otomatis mendaftarkan donatur &amp; terintegrasi ke Rekap Waterfall Harpa</p>
                                </div>
                            </div>

                            <form action="{{ route('admin.harpa.import_donasi.manual') }}" method="POST" class="space-y-5">
                                @csrf

                                <!-- Section: Informasi Donatur -->
                                <div class="bg-slate-50 p-4 sm:p-5 rounded-2xl border border-slate-200 space-y-4">
                                    <span class="text-xs font-black uppercase tracking-wider text-slate-700 flex items-center gap-2">
                                        <i class="fa-solid fa-user-tag text-primary-600" aria-hidden="true"></i> Data Donatur
                                    </span>

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        <div>
                                            <label for="manual_nama_lengkap" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                                                Nama Lengkap Donatur <span class="text-rose-700">*</span>
                                            </label>
                                            <input id="manual_nama_lengkap" type="text" name="nama_lengkap" value="{{ old('nama_lengkap') }}" required placeholder="Contoh: Bpk. H. Rahmat Hidayat" class="w-full min-h-[44px] bg-white border border-slate-300 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 focus:ring-2 focus:ring-emerald-600 outline-none transition">
                                        </div>

                                        <div>
                                            <label for="manual_no_hp" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                                                Nomor WhatsApp / HP <span class="text-rose-700">*</span>
                                            </label>
                                            <input id="manual_no_hp" type="text" name="no_hp" value="{{ old('no_hp') }}" required placeholder="08xxxxxxxxxx atau 628xxxxxxxxxx" class="w-full min-h-[44px] bg-white border border-slate-300 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 focus:ring-2 focus:ring-emerald-600 outline-none transition">
                                            <span class="text-xs text-slate-600 mt-1 block">Otomatis dinormalisasi ke format 628 (11–14 digit).</span>
                                        </div>

                                        <div>
                                            <label for="manual_email" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                                                Email Donatur <span class="text-slate-600 font-normal">(Opsional)</span>
                                            </label>
                                            <input id="manual_email" type="email" name="email" value="{{ old('email') }}" placeholder="donatur@email.com" class="w-full min-h-[44px] bg-white border border-slate-300 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 focus:ring-2 focus:ring-emerald-600 outline-none transition">
                                        </div>

                                        <div>
                                            <label for="manual_sumber_data" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                                                Sumber Data / Saluran <span class="text-rose-700">*</span>
                                            </label>
                                            <select id="manual_sumber_data" name="sumber_data" required class="w-full min-h-[44px] bg-white border border-slate-300 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 focus:ring-2 focus:ring-emerald-600 outline-none transition">
                                                <option value="WA" {{ old('sumber_data') === 'WA' ? 'selected' : '' }}>Catatan CRM WhatsApp (WA)</option>
                                                <option value="IM" {{ old('sumber_data') === 'IM' ? 'selected' : '' }}>Indonesia Madani (IM)</option>
                                                <option value="FH" {{ old('sumber_data') === 'FH' ? 'selected' : '' }}>ForHumanity (FH)</option>
                                                <option value="MANUAL" {{ old('sumber_data') === 'MANUAL' ? 'selected' : '' }}>Langsung / Kantor Harpa (MANUAL)</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                <!-- Section: Informasi Transaksi -->
                                <div class="bg-slate-50 p-4 sm:p-5 rounded-2xl border border-slate-200 space-y-4">
                                    <span class="text-xs font-black uppercase tracking-wider text-slate-700 flex items-center gap-2">
                                        <i class="fa-solid fa-receipt text-emerald-700" aria-hidden="true"></i> Detail Transaksi &amp; Donasi
                                    </span>

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        <div class="sm:col-span-2">
                                            <label for="manual_campaign_id" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                                                Program / Campaign Tujuan
                                            </label>
                                            <select id="manual_campaign_id" name="campaign_id" class="w-full min-h-[44px] bg-white border border-slate-300 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 focus:ring-2 focus:ring-emerald-600 outline-none transition">
                                                <option value="">-- Donasi Umum / Pilih Campaign Terdaftar --</option>
                                                @foreach($campaigns as $camp)
                                                    <option value="{{ $camp->id }}" {{ old('campaign_id') == $camp->id ? 'selected' : '' }}>
                                                        {{ $camp->title }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div>
                                            <label for="manual_nominal" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                                                Nominal Donasi (Rp) <span class="text-rose-700">*</span>
                                            </label>
                                            <div class="relative">
                                                <span class="absolute left-4 top-1/2 -translate-y-1/2 text-xs font-black text-slate-600">Rp</span>
                                                <input id="manual_nominal" type="number" name="nominal" value="{{ old('nominal') }}" min="1000" step="1000" required placeholder="100000" class="w-full min-h-[44px] bg-white border border-slate-300 rounded-xl pl-11 pr-4 py-2.5 text-sm font-bold text-slate-800 focus:ring-2 focus:ring-emerald-600 outline-none transition">
                                            </div>
                                        </div>

                                        <div>
                                            <label for="manual_via_bayar" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                                                Metode Pembayaran (Via Bayar)
                                            </label>
                                            <select id="manual_via_bayar" name="via_bayar" class="w-full min-h-[44px] bg-white border border-slate-300 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 focus:ring-2 focus:ring-emerald-600 outline-none transition">
                                                <option value="Transfer BCA" {{ old('via_bayar') == 'Transfer BCA' ? 'selected' : '' }}>Transfer BCA</option>
                                                <option value="Transfer Mandiri" {{ old('via_bayar') == 'Transfer Mandiri' ? 'selected' : '' }}>Transfer Bank Mandiri</option>
                                                <option value="Transfer BSI" {{ old('via_bayar') == 'Transfer BSI' ? 'selected' : '' }}>Transfer BSI (Bank Syariah Indonesia)</option>
                                                <option value="Transfer BRI" {{ old('via_bayar') == 'Transfer BRI' ? 'selected' : '' }}>Transfer BRI</option>
                                                <option value="QRIS" {{ old('via_bayar') == 'QRIS' ? 'selected' : '' }}>QRIS / E-Wallet</option>
                                                <option value="Tunai" {{ old('via_bayar') == 'Tunai' ? 'selected' : '' }}>Tunai / Cash Langsung</option>
                                            </select>
                                        </div>

                                        <div>
                                            <label for="manual_tanggal" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                                                Tanggal Donasi <span class="text-rose-700">*</span>
                                            </label>
                                            <input id="manual_tanggal" type="date" name="tanggal" value="{{ old('tanggal', date('Y-m-d')) }}" required class="w-full min-h-[44px] bg-white border border-slate-300 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 focus:ring-2 focus:ring-emerald-600 outline-none transition">
                                        </div>

                                        <div>
                                            <label for="manual_jam" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                                                Jam Donasi
                                            </label>
                                            <input id="manual_jam" type="time" name="jam" value="{{ old('jam', date('H:i')) }}" class="w-full min-h-[44px] bg-white border border-slate-300 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 focus:ring-2 focus:ring-emerald-600 outline-none transition">
                                        </div>

                                        <div>
                                            <label for="manual_status_bayar" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                                                Status Pembayaran <span class="text-rose-700">*</span>
                                            </label>
                                            <select id="manual_status_bayar" name="status_bayar" required class="w-full min-h-[44px] bg-white border border-slate-300 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 focus:ring-2 focus:ring-emerald-600 outline-none transition">
                                                <option value="success" {{ old('status_bayar', 'success') === 'success' ? 'selected' : '' }}>Success (Berhasil / Lunas)</option>
                                                <option value="waiting" {{ old('status_bayar') === 'waiting' ? 'selected' : '' }}>Waiting (Menunggu Konfirmasi)</option>
                                            </select>
                                        </div>

                                        <div>
                                            <label for="manual_catatan" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                                                Catatan / Keterangan
                                            </label>
                                            <input id="manual_catatan" type="text" name="catatan" value="{{ old('catatan') }}" placeholder="Keterangan tambahan..." class="w-full min-h-[44px] bg-white border border-slate-300 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 focus:ring-2 focus:ring-emerald-600 outline-none transition">
                                        </div>
                                    </div>
                                </div>

                                <div class="pt-2 flex justify-end">
                                    <button type="submit" class="min-h-[44px] bg-emerald-700 hover:bg-emerald-800 text-white font-black text-xs uppercase tracking-widest px-8 py-3.5 rounded-xl shadow-md transition-colors flex items-center gap-2 cursor-pointer">
                                        <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                                        Simpan Donasi Manual
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                </div>
            </div>

            <!-- Right Col: Log Tarikan Terakhir & Donasi Terbaru -->
            <div class="space-y-6">
                <!-- Donasi Terbaru Masuk -->
                @if(isset($latestManual) && $latestManual->isNotEmpty())
                    <div class="bg-white rounded-3xl border border-slate-200 p-6 shadow-sm">
                        <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-200">
                            <h2 class="text-xs font-montserrat font-black uppercase tracking-wider text-slate-800 flex items-center gap-2">
                                <i class="fa-solid fa-clock-rotate-left text-emerald-700" aria-hidden="true"></i> Donasi Terbaru Masuk
                            </h2>
                            <span class="text-xs font-bold text-slate-600">Riwayat Terbaru</span>
                        </div>
                        <div class="space-y-3">
                            @foreach($latestManual as $lm)
                                <div class="p-3 bg-slate-50 rounded-2xl border border-slate-200 hover:bg-slate-100 transition space-y-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-bold text-slate-800 break-words">
                                            {{ $lm->donatur?->nama_lengkap ?: 'Donatur' }}
                                        </span>
                                        <span class="text-xs font-black text-slate-900 whitespace-nowrap">
                                            Rp {{ number_format($lm->nominal, 0, ',', '.') }}
                                        </span>
                                    </div>
                                    <div class="flex items-center justify-between text-xs text-slate-600">
                                        <span class="font-mono text-primary-700 font-bold">{{ $lm->donasi_id }}</span>
                                        <span>{{ $lm->tanggal?->format('d M Y') }}</span>
                                    </div>
                                    <div class="text-xs text-slate-600 flex items-center gap-1.5 pt-0.5">
                                        <span class="px-1.5 py-0.5 rounded border border-slate-200 bg-white text-slate-800 font-black uppercase text-xs">{{ $lm->sumber_data }}</span>
                                        <span class="truncate">{{ $lm->campaign_title_raw }}</span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
                <div class="bg-white rounded-3xl border border-slate-200 p-6 shadow-sm">
                    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-200">
                        <h2 class="text-xs font-montserrat font-black uppercase tracking-wider text-slate-800">
                            Log Tarikan Terakhir
                        </h2>
                        <span class="text-xs font-bold text-slate-600">Riwayat Impor</span>
                    </div>

                    @if($kontrolTarik->isEmpty())
                        <div class="text-center py-8 text-slate-600">
                            <i class="fa-regular fa-folder-open text-2xl mb-2 text-slate-500" aria-hidden="true"></i>
                            <p class="text-xs font-bold">Belum ada riwayat tarikan donasi.</p>
                        </div>
                    @else
                        <div class="space-y-3">
                            @foreach($kontrolTarik as $kt)
                                <div class="p-3.5 bg-slate-50 rounded-2xl border border-slate-200 space-y-1.5 hover:bg-slate-100 transition">
                                    <div class="flex items-center justify-between">
                                        <span class="text-xs font-black uppercase tracking-wider {{ $kt->sumber === 'IM' ? 'text-[#063f5c]' : ($kt->sumber === 'FH' ? 'text-amber-800' : 'text-emerald-700') }}">
                                            {{ $kt->sumber }} &bull; {{ $kt->periode }}
                                        </span>
                                        <span class="text-xs font-bold text-slate-700">{{ number_format($kt->jml_baris) }} baris</span>
                                    </div>
                                    <div class="text-xs text-slate-600 font-medium">
                                        <span>Ditarik: {{ $kt->ditarik_oleh ?: 'Sistem' }}</span>
                                        <span class="text-slate-600 mx-1" aria-hidden="true">&bull;</span>
                                        <span>{{ $kt->tgl_tarik->format('d M Y H:i') }}</span>
                                    </div>
                                    @if($kt->id_pertama && $kt->id_terakhir)
                                        <div class="text-xs font-mono text-slate-600 truncate">
                                            ID: {{ $kt->id_pertama }} &rarr; {{ $kt->id_terakhir }}
                                        </div>
                                    @endif
                                    @if(Auth::user()->isAdmin())
                                        <div class="pt-1 flex justify-end">
                                            <button type="button"
                                                    onclick="window.openBatchDeleteModal({{ (int) $kt->id }}, @js($kt->sumber . ' • ' . $kt->periode), {{ (int) $kt->jml_baris }})"
                                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 min-h-[36px] rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-xs transition-colors cursor-pointer">
                                                <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                                                <span>Hapus Batch</span>
                                            </button>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('harpaImportForm');
    if (!form) return;

    const btn = document.getElementById('harpaImportBtn');
    const btnText = document.getElementById('harpaImportBtnText');
    const progressWrap = document.getElementById('harpaImportProgress');
    const statusText = document.getElementById('harpaImportStatusText');
    const percentText = document.getElementById('harpaImportPercentText');
    const bar = document.getElementById('harpaImportBar');
    const subText = document.getElementById('harpaImportSubText');
    const warnBox = document.getElementById('harpaImportWarning');
    const warnText = document.getElementById('harpaImportWarningText');
    const errBox = document.getElementById('harpaImportError');
    const errText = document.getElementById('harpaImportErrorText');
    const previewCard = document.getElementById('harpaPreviewCard');
    const previewTitle = document.getElementById('harpaPreviewTitle');
    const previewSubtitle = document.getElementById('harpaPreviewSubtitle');
    const previewIssues = document.getElementById('harpaPreviewIssues');
    const previewCancelBtn = document.getElementById('harpaPreviewCancelBtn');
    const previewPapanBtn = document.getElementById('harpaPreviewPapanBtn');
    const previewConfirmBtn = document.getElementById('harpaPreviewConfirmBtn');

    let activePreviewData = null;

    function resetSubmitState() {
        btn.disabled = false;
        btnText.textContent = 'Periksa File (Langkah 1)';
    }

    function fmtRp(val) {
        return 'Rp ' + Number(val || 0).toLocaleString('id-ID');
    }

    function escHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    function showWarning(msg) {
        progressWrap.classList.add('hidden');
        warnText.textContent = msg || 'Struktur kolom file tidak sesuai dengan template.';
        warnBox.classList.remove('hidden');
        resetSubmitState();
    }

    function showError(msg) {
        progressWrap.classList.add('hidden');
        errText.textContent = msg || 'Terjadi kesalahan saat mengimpor data.';
        errBox.classList.remove('hidden');
        resetSubmitState();
    }

    function renderPreview(d) {
        activePreviewData = d;
        progressWrap.classList.add('hidden');
        previewTitle.textContent = `Pratinjau Impor ${d.source} (Periode ${d.periode})`;
        previewSubtitle.textContent = `${Number(d.total_rows || 0).toLocaleString('id-ID')} baris siap diproses (${d.total_chunks || 0} batch chunk).`;

        document.getElementById('pvTotalRows').textContent = Number(d.total_rows || 0).toLocaleString('id-ID');
        document.getElementById('pvSuccessCount').textContent = Number(d.success_count || 0).toLocaleString('id-ID');
        document.getElementById('pvSuccessNominal').textContent = fmtRp(d.success_nominal || 0);
        document.getElementById('pvWaitingCount').textContent = Number(d.waiting_count || 0).toLocaleString('id-ID');
        document.getElementById('pvWaitingNominal').textContent = fmtRp(d.waiting_nominal || 0);
        document.getElementById('pvTanpaCount').textContent = Number(d.tanpa_nomor_count || 0).toLocaleString('id-ID');
        document.getElementById('pvTanpaNominal').textContent = fmtRp(d.tanpa_nomor_nominal || 0);

        const lines = [];
        if (d.duplicate_count > 0) lines.push(`<div class="text-amber-800 font-semibold">&bull; Invoice sudah pernah masuk (otomatis dilewati): <strong>${d.duplicate_count}</strong></div>`);
        if (d.new_donors_count > 0) lines.push(`<div class="text-[#063f5c] font-semibold">&bull; Nomor valid baru belum terdaftar: <strong>${d.new_donors_count}</strong></div>`);
        if (d.unmapped_campaigns_count > 0) lines.push(`<div class="text-[#063f5c] font-semibold">&bull; Judul campaign belum dipetakan alias: <strong>${d.unmapped_campaigns_count}</strong> (${escHtml((d.unmapped_campaigns || []).join(', '))})</div>`);
        if (d.period_mismatch_count > 0) lines.push(`<div class="text-amber-800 font-semibold">&bull; Tanggal di luar periode ${escHtml(d.periode)}: <strong>${d.period_mismatch_count}</strong> baris</div>`);
        if (d.date_errors_count > 0) lines.push(`<div class="text-rose-700 font-bold">&bull; Format tanggal tidak terbaca (wajib diperbaiki): <strong>${d.date_errors_count}</strong> baris</div>`);
        if (d.invalid_phone_count > 0) lines.push(`<div class="text-amber-800 font-semibold">&bull; Nomor HP bukan format 62 / kosong (TANPA-NOMOR): <strong>${d.tanpa_nomor_count}</strong> baris (contoh baris ${d.invalid_phone_samples.map(s => '#' + s.row + ' [' + escHtml(s.raw) + ']').slice(0, 5).join(', ')})</div>`);
        if (d.unusual_nominal_count > 0) lines.push(`<div class="text-rose-700 font-semibold">&bull; Nominal tidak wajar (&lt; Rp 1.000 atau &gt; Rp 500jt): <strong>${d.unusual_nominal_count}</strong> sampel (contoh ${d.unusual_nominal_samples.map(s => 'baris #' + s.row + ': "' + escHtml(s.raw) + '" -> ' + fmtRp(s.parsed)).slice(0, 5).join('; ')})</div>`);
        if (d.invalid_status_count > 0) lines.push(`<div class="text-amber-800 font-semibold">&bull; Status bayar di luar daftar standar: <strong>${d.invalid_status_count}</strong> sampel (${d.invalid_status_samples.map(s => 'baris #' + s.row + ' "' + escHtml(s.raw) + '"').slice(0, 5).join(', ')})</div>`);
        if ((d.column_warnings || []).length > 0) lines.push(`<div class="text-slate-700">&bull; Catatan kolom: ${escHtml(d.column_warnings.join(' '))}</div>`);
        if (lines.length === 0) lines.push('<div class="text-emerald-700 font-semibold">Semua baris bersih dan valid untuk langsung disimpan.</div>');

        previewIssues.innerHTML = lines.join('');

        const needsPapan = (!d.commit_directly && (d.new_donors_count > 0 || d.unmapped_campaigns_count > 0 || d.date_errors_count > 0));
        if (needsPapan) {
            previewPapanBtn.classList.remove('hidden');
        } else {
            previewPapanBtn.classList.add('hidden');
        }

        previewConfirmBtn.disabled = (Number(d.total_rows || 0) <= 0 || Number(d.date_errors_count || 0) > 0);
        previewCard.classList.remove('hidden');
        previewCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        resetSubmitState();
    }

    previewCancelBtn.addEventListener('click', async function () {
        if (!activePreviewData) return;
        const csrfToken = form.querySelector('input[name="_token"]').value;
        await fetch("{{ route('admin.harpa.import_donasi.cancel') }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            body: JSON.stringify({ token: activePreviewData.token })
        });
        activePreviewData = null;
        previewCard.classList.add('hidden');
        resetSubmitState();
    });

    previewPapanBtn.addEventListener('click', async function () {
        if (!activePreviewData) return;
        const csrfToken = form.querySelector('input[name="_token"]').value;
        previewPapanBtn.disabled = true;
        const resp = await fetch("{{ route('admin.harpa.import_donasi.to_papan_kerja') }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            body: JSON.stringify({ token: activePreviewData.token })
        });
        const data = await resp.json();
        window.location.href = data.redirect || "{{ route('admin.harpa.papan_kerja') }}";
    });

    previewConfirmBtn.addEventListener('click', async function () {
        if (!activePreviewData) return;
        const csrfToken = form.querySelector('input[name="_token"]').value;
        const totalChunks = Number(activePreviewData.total_chunks || 1);
        const totalRows = Number(activePreviewData.total_rows || 0);
        const token = activePreviewData.token;

        previewConfirmBtn.disabled = true;
        previewCancelBtn.disabled = true;
        previewPapanBtn.disabled = true;
        progressWrap.classList.remove('hidden');

        try {
            for (let idx = 0; idx < totalChunks; idx++) {
                const pctStart = Math.round(10 + ((idx / totalChunks) * 85));
                statusText.textContent = `Menyimpan batch ${idx + 1} dari ${totalChunks} (${totalRows.toLocaleString('id-ID')} total baris)...`;
                percentText.textContent = pctStart + '%';
                bar.style.width = pctStart + '%';
                subText.textContent = 'Data disimpan bertahap per 2.000 baris agar bebas timeout.';

                const chunkResp = await fetch("{{ route('admin.harpa.import_donasi.chunk') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({ token: token, chunk_index: idx })
                });

                const chunkData = await chunkResp.json();
                if (!chunkResp.ok || chunkData.status === 'ERROR') {
                    throw new Error(chunkData.message || `Gagal menyimpan batch ${idx + 1}.`);
                }

                if (chunkData.status === 'ALL_DONE') {
                    bar.style.width = '100%';
                    percentText.textContent = '100%';
                    statusText.textContent = chunkData.message || 'Semua batch berhasil disimpan.';
                    subText.textContent = 'Memuat ulang halaman...';
                    window.location.href = chunkData.redirect || "{{ route('admin.harpa.import_donasi') }}";
                    return;
                }
            }
        } catch (err) {
            previewConfirmBtn.disabled = false;
            previewCancelBtn.disabled = false;
            previewPapanBtn.disabled = false;
            showError(err.message || 'Gagal menyimpan data.');
        }
    });

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        warnBox.classList.add('hidden');
        errBox.classList.add('hidden');
        previewCard.classList.add('hidden');
        progressWrap.classList.remove('hidden');
        btn.disabled = true;
        btnText.textContent = 'Memeriksa File...';
        statusText.textContent = 'Mengunggah & memvalidasi file donasi (tanpa menyimpan ke DB)...';
        percentText.textContent = '25%';
        bar.style.width = '25%';
        subText.textContent = 'Memeriksa format kolom, nominal, tanggal, duplikasi, status, dan nomor baru.';

        try {
            const formData = new FormData(form);
            const csrfToken = form.querySelector('input[name="_token"]').value;

            const prepResp = await fetch("{{ route('admin.harpa.import_donasi.prepare') }}", {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            });

            let prepData;
            try {
                prepData = await prepResp.json();
            } catch (_) {
                throw new Error('Server mengembalikan respons tidak valid (Status ' + prepResp.status + ').');
            }

            if (!prepResp.ok || prepData.status === 'ERROR') {
                throw new Error(prepData.message || 'Gagal memeriksa file.');
            }

            if (prepData.status === 'COLUMN_MISMATCH') {
                showWarning(prepData.message);
                return;
            }

            if (prepData.status === 'PREVIEW') {
                renderPreview(prepData);
                return;
            }

            if (prepData.status === 'STOP' || prepData.status === 'SIAP' || prepData.status === 'SUCCESS') {
                bar.style.width = '100%';
                percentText.textContent = '100%';
                statusText.textContent = prepData.message || 'Selesai memeriksa file.';
                window.location.href = prepData.redirect || "{{ route('admin.harpa.papan_kerja') }}";
                return;
            }
        } catch (err) {
            showError(err.message || 'Gagal terhubung ke server.');
        }
    });
});
</script>

@if(Auth::user()->isAdmin())
<div id="harpaBatchDeleteModal" role="dialog" aria-modal="true" aria-labelledby="harpaBatchDeleteTitle" class="hidden fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
    <div id="harpaBatchDeleteBackdrop" class="fixed inset-0 bg-slate-900/60"></div>
    <div class="relative z-10 bg-white border border-slate-200 rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
        <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-3">
            <div class="flex items-center gap-2.5">
                <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-700 flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                </div>
                <div>
                    <h2 id="harpaBatchDeleteTitle" class="text-sm font-montserrat font-black text-slate-900 uppercase tracking-wider">Hapus Massal Batch Impor</h2>
                    <p class="text-xs text-slate-600 font-medium">Khusus Super Admin</p>
                </div>
            </div>
            <button type="button" id="harpaBatchDeleteCloseBtn" aria-label="Tutup modal hapus batch" class="w-11 h-11 inline-flex items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 text-lg cursor-pointer">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>

        <div class="p-3.5 rounded-xl bg-rose-50/70 border border-rose-200 text-xs text-slate-800 space-y-1">
            <p>Batch target: <strong id="harpaBatchDeleteLabel" class="text-rose-800"></strong> (<strong id="harpaBatchDeleteCount"></strong> baris)</p>
            <p class="text-slate-600 leading-relaxed">Aksi ini menghapus data transaksi impor dari tabel <code class="font-mono text-slate-800">transaksi_donasi</code>, data mentah <code class="font-mono text-slate-800">raw</code>, salinan di <code class="font-mono text-slate-800">donations</code>, log tarikan periode ini, serta <strong class="text-slate-800">donatur, nomor, dan data sinkron yang hanya terbentuk dari batch ini</strong>.</p>
        </div>

        <div class="space-y-1.5">
            <label for="harpaBatchDeleteConfirmInput" class="block text-xs font-bold text-slate-700">
                Ketik <span class="font-mono text-rose-700">HAPUS</span> untuk konfirmasi:
            </label>
            <input id="harpaBatchDeleteConfirmInput" type="text" autocomplete="off" placeholder="Ketik HAPUS" class="w-full min-h-[44px] border border-slate-300 rounded-xl px-4 py-2 text-xs font-bold text-slate-900 focus:border-rose-600 focus:ring-1 focus:ring-rose-600 outline-none">
        </div>

        <div id="harpaBatchDeleteProgress" class="hidden p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
            <div class="flex items-center justify-between text-xs">
                <span id="harpaBatchDeleteStatus" class="font-bold text-slate-800">Menghapus batch data...</span>
                <span id="harpaBatchDeletePercent" class="font-mono font-bold text-rose-700 tabular-nums">0%</span>
            </div>
            <div class="w-full bg-slate-200 rounded-md h-2.5 overflow-hidden">
                <div id="harpaBatchDeleteBar" class="bg-rose-700 h-2.5 transition-all duration-200" style="width: 0%"></div>
            </div>
        </div>

        <div id="harpaBatchDeleteError" role="alert" class="hidden p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold"></div>

        <div class="flex justify-end gap-2.5 pt-2">
            <button type="button" id="harpaBatchDeleteCancelBtn" class="px-5 py-2.5 min-h-[44px] rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 font-bold text-xs cursor-pointer">Batal</button>
            <button type="button" id="harpaBatchDeleteConfirmBtn" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-rose-700 hover:bg-rose-800 disabled:opacity-60 disabled:cursor-not-allowed text-white font-bold text-xs shadow-sm cursor-pointer">Hapus Batch Ini</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('harpaBatchDeleteModal');
    if (!modal) return;

    const labelEl = document.getElementById('harpaBatchDeleteLabel');
    const countEl = document.getElementById('harpaBatchDeleteCount');
    const confirmInput = document.getElementById('harpaBatchDeleteConfirmInput');
    const progressEl = document.getElementById('harpaBatchDeleteProgress');
    const statusEl = document.getElementById('harpaBatchDeleteStatus');
    const percentEl = document.getElementById('harpaBatchDeletePercent');
    const barEl = document.getElementById('harpaBatchDeleteBar');
    const errEl = document.getElementById('harpaBatchDeleteError');
    const confirmBtn = document.getElementById('harpaBatchDeleteConfirmBtn');
    const cancelBtn = document.getElementById('harpaBatchDeleteCancelBtn');
    const closeBtn = document.getElementById('harpaBatchDeleteCloseBtn');
    const backdropEl = document.getElementById('harpaBatchDeleteBackdrop');

    let targetId = null;
    let initialTotal = 0;
    let isRunning = false;

    window.openBatchDeleteModal = function (kontrolId, label, totalRows) {
        targetId = kontrolId;
        initialTotal = Number(totalRows || 0);
        labelEl.textContent = label;
        countEl.textContent = initialTotal.toLocaleString('id-ID');
        confirmInput.value = '';
        errEl.classList.add('hidden');
        errEl.textContent = '';
        progressEl.classList.add('hidden');
        barEl.style.width = '0%';
        percentEl.textContent = '0%';
        confirmBtn.disabled = false;
        modal.classList.remove('hidden');
        confirmInput.focus();
    };

    function closeModal() {
        if (isRunning) return;
        modal.classList.add('hidden');
    }

    cancelBtn.addEventListener('click', closeModal);
    closeBtn.addEventListener('click', closeModal);
    backdropEl.addEventListener('click', closeModal);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
            closeModal();
        }
    });

    confirmBtn.addEventListener('click', async function () {
        if (isRunning || !targetId) return;
        const confirmText = confirmInput.value.trim().toUpperCase();
        if (confirmText !== 'HAPUS') {
            errEl.textContent = 'Ketik HAPUS terlebih dahulu untuk melanjutkan penghapusan massal.';
            errEl.classList.remove('hidden');
            confirmInput.focus();
            return;
        }

        isRunning = true;
        errEl.classList.add('hidden');
        progressEl.classList.remove('hidden');
        confirmBtn.disabled = true;
        cancelBtn.disabled = true;
        statusEl.textContent = 'Memulai penghapusan bertahap (per 2.000 baris)...';
        percentEl.textContent = '5%';
        barEl.style.width = '5%';

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        try {
            let deletedAccum = 0;
            while (true) {
                const resp = await fetch("{{ route('admin.harpa.import_donasi.batch_delete') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({
                        kontrol_id: targetId,
                        confirm_text: confirmText
                    })
                });

                const data = await resp.json();
                if (!resp.ok || data.status === 'ERROR') {
                    throw new Error(data.message || 'Gagal menghapus batch data.');
                }

                deletedAccum += Number(data.deleted_now || 0);
                const remaining = Number(data.remaining_rows || 0);
                const denom = Math.max(initialTotal, deletedAccum + remaining, 1);
                const pct = data.done ? 100 : Math.min(95, Math.max(10, Math.round((deletedAccum / denom) * 100)));

                barEl.style.width = pct + '%';
                percentEl.textContent = pct + '%';
                statusEl.textContent = data.message || `Menghapus... tersisa ${remaining.toLocaleString('id-ID')} baris.`;

                if (data.done) {
                    window.location.href = "{{ route('admin.harpa.import_donasi') }}";
                    return;
                }
            }
        } catch (err) {
            errEl.textContent = err.message || 'Terjadi kesalahan saat menghapus batch.';
            errEl.classList.remove('hidden');
            confirmBtn.disabled = false;
            cancelBtn.disabled = false;
            isRunning = false;
        }
    });
});
</script>
@endif
@endsection

