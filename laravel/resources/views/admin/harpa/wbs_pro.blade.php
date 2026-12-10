@extends('layouts.app')

@section('content')
<div class="min-h-screen bg-slate-50/60 pb-20">
    <div class="max-w-[1600px] mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="grid grid-cols-1 lg:grid-cols-[280px_1fr] gap-8 items-start min-w-0">
            <!-- Sidebar Menu -->
            <aside class="hidden lg:block space-y-6 shrink-0 w-[280px]">
                @include('admin.sidebar', ['active' => 'harpa_wbs'])
            </aside>

            <!-- Main Content Area -->
            <div class="space-y-6 min-w-0">
                <!-- Top Header Bar -->
                <div class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6 shadow-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2 text-xs font-bold text-slate-600 uppercase tracking-widest">
                            <span>Sistem Data Harpa</span>
                            <span aria-hidden="true">/</span>
                            <span class="text-primary-600 font-black">Alur E: Cek Nomor WhatsApp</span>
                        </div>
                        <h1 class="text-xl sm:text-2xl font-montserrat font-black text-slate-900 tracking-tight mt-1 flex items-center gap-2">
                            <i class="fa-solid fa-phone-slash text-rose-700" aria-hidden="true"></i> Nomor Mati &amp; Hasil WBS Pro
                        </h1>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('admin.harpa.workbook.export', 'blast') }}" class="inline-flex items-center min-h-[44px] gap-2 px-4 py-2.5 rounded-xl bg-[#063f5c] hover:bg-[#04324a] text-white font-bold text-xs uppercase tracking-wider shadow-xs transition-colors" title="Unduh workbook lengkap 19 sheet format DB_BLAST (.xlsx)">
                            <i class="fa-solid fa-file-excel text-[#f7ad1a]" aria-hidden="true"></i>
                            Export DB_BLAST (.XLSX)
                        </a>
                        <a href="{{ route('admin.harpa.wbs.export') }}" class="inline-flex items-center min-h-[44px] gap-2 px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-bold text-xs uppercase tracking-wider shadow-xs transition-colors">
                            <i class="fa-solid fa-file-csv text-emerald-700" aria-hidden="true"></i>
                            Export Nomor Mati (.CSV)
                        </a>
                        <a href="{{ route('admin.harpa.template.download', 'wbs') }}" class="inline-flex items-center min-h-[44px] gap-2 px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs uppercase tracking-wider shadow-xs transition-colors">
                            <i class="fa-solid fa-file-arrow-down text-slate-300" aria-hidden="true"></i>
                            Template (.CSV)
                        </a>
                        <button type="button" onclick="document.getElementById('modal-manual-wbs').classList.remove('hidden')" class="inline-flex items-center min-h-[44px] gap-2 px-4 py-2.5 rounded-xl bg-white border border-slate-300 hover:border-[#063f5c] text-slate-800 hover:text-[#063f5c] font-bold text-xs uppercase tracking-wider shadow-xs transition-colors cursor-pointer">
                            <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                            + Tandai Manual
                        </button>
                        <button type="button" onclick="document.getElementById('modal-upload-wbs').classList.remove('hidden')" class="inline-flex items-center min-h-[44px] gap-2 px-5 py-2.5 rounded-xl bg-rose-700 hover:bg-rose-800 text-white font-bold text-xs uppercase tracking-wider shadow-xs transition-colors cursor-pointer">
                            <i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i>
                            Unggah Hasil WBS Pro
                        </button>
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
                <i class="fa-solid fa-circle-xmark text-rose-600 text-sm shrink-0" aria-hidden="true"></i>
                <span class="font-semibold">{{ session('error') }}</span>
            </div>
        @endif

        <!-- LAYAR PERIKSA 2 LANGKAH WBS PRO -->
        @if(!empty($wbsPreview))
            <div class="bg-white rounded-3xl border-2 border-[#063f5c] p-6 sm:p-8 shadow-sm space-y-5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-200">
                    <div>
                        <span class="text-xs font-black uppercase tracking-wider text-amber-800">Layar Periksa Hasil WBS Pro (Belum Tersimpan)</span>
                        <h2 class="text-base font-montserrat font-black text-slate-900 mt-0.5">File: {{ $wbsPreview['file_name'] ?? '-' }} ({{ number_format($wbsPreview['total_rows'] ?? 0) }} baris)</h2>
                    </div>
                    <form action="{{ route('admin.harpa.wbs.submit') }}" method="POST">
                        @csrf
                        <input type="hidden" name="cancel_preview" value="1">
                        <button type="submit" class="min-h-[44px] px-4 py-2 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 font-bold text-xs cursor-pointer">Batalkan</button>
                    </form>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                    <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200">
                        <span class="text-slate-600 font-bold block">Mati (Dikenal di Master)</span>
                        <span class="text-lg font-black text-rose-800">{{ number_format($wbsPreview['known_dead_count'] ?? 0) }}</span>
                    </div>
                    <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200">
                        <span class="text-slate-600 font-bold block">Mati (Belum Dikenal, Disimpan)</span>
                        <span class="text-lg font-black text-amber-800">{{ number_format($wbsPreview['unknown_dead_count'] ?? 0) }}</span>
                    </div>
                    <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200">
                        <span class="text-slate-600 font-bold block">Aktif (Dilewati)</span>
                        <span class="text-lg font-black text-emerald-800">{{ number_format($wbsPreview['active_count'] ?? 0) }}</span>
                    </div>
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                        <span class="text-slate-600 font-bold block">Format Tidak Valid</span>
                        <span class="text-lg font-black text-slate-800">{{ number_format($wbsPreview['invalid_count'] ?? 0) }}</span>
                    </div>
                </div>

                <p class="text-xs text-slate-600 leading-relaxed">Nomor mati yang belum dikenal tetap disimpan ke tabel cek WA dan status matinya otomatis aktif bila nomor tersebut masuk lewat impor donasi atau blast di kemudian hari.</p>

                <form action="{{ route('admin.harpa.wbs.submit') }}" method="POST" class="flex justify-end">
                    @csrf
                    <input type="hidden" name="confirm_token" value="{{ $wbsPreview['token'] }}">
                    <button type="submit" class="min-h-[44px] px-6 py-2.5 rounded-xl bg-rose-700 hover:bg-rose-800 text-white font-bold text-xs uppercase tracking-wider shadow-xs cursor-pointer">
                        <i class="fa-solid fa-floppy-disk mr-1.5" aria-hidden="true"></i> Simpan Hasil WBS Pro
                    </button>
                </form>
            </div>
        @endif

        <!-- STATS & INFO ALUR E -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="bg-white rounded-3xl border border-slate-200 p-6 shadow-sm flex items-center gap-4">
                <div class="w-14 h-14 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 flex items-center justify-center text-2xl shrink-0">
                    <i class="fa-solid fa-ban" aria-hidden="true"></i>
                </div>
                <div>
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-600 block">Total Nomor Mati Tercatat</span>
                    <h2 class="text-2xl font-montserrat font-black text-slate-900 mt-0.5">{{ number_format($totalDead) }}</h2>
                    <p class="text-xs text-slate-600 font-semibold mt-0.5">Dikeluarkan otomatis dari daftar kirim</p>
                </div>
            </div>

            <div class="md:col-span-2 bg-[#063f5c] text-white rounded-3xl p-6 flex flex-col justify-between shadow-sm">
                <div class="space-y-1.5">
                    <span class="text-xs font-black uppercase tracking-widest text-[#f7ad1a]">Aturan Alur E (WBS Pro)</span>
                    <h2 class="text-sm font-bold leading-relaxed">
                        Nomor yang tidak aktif di WhatsApp otomatis ditandai nonaktif dan tidak pernah dihapus.
                    </h2>
                    <p class="text-xs text-slate-200">
                        Nomor mati otomatis dikeluarkan dari daftar Kirim Jumat, Kirim Payday, dan Kirim Perkenalan, lalu memicu peringatan agar CRM meminta nomor baru jika pemiliknya donatur.
                    </p>
                </div>
            </div>
        </div>

        <!-- TABEL DAFTAR NOMOR MATI -->
        <div class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 shadow-sm space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                <div>
                    <h2 class="text-sm font-montserrat font-black uppercase tracking-wider text-slate-800">
                        Daftar Nomor Tidak Aktif
                    </h2>
                    <p class="text-xs text-slate-600 font-medium mt-0.5">Nomor-nomor ini aman dari pengiriman pesan dan menunggu tindak lanjut CRM jika memiliki transaksi.</p>
                </div>
            </div>

            @if($deadNumbers->isEmpty())
                <div class="text-center py-12 text-slate-600">
                    <i class="fa-regular fa-circle-check text-3xl mb-2 text-emerald-700" aria-hidden="true"></i>
                    <p class="text-xs font-bold text-slate-700">Tidak ada nomor mati yang tercatat.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-xs font-black uppercase tracking-wider text-slate-600 border-b border-slate-200">
                            <tr>
                                <th class="py-3 px-4">Nomor HP</th>
                                <th class="py-3 px-4">Donatur ID</th>
                                <th class="py-3 px-4">Nama Donatur</th>
                                <th class="py-3 px-4">Status Nomor</th>
                                <th class="py-3 px-4">WA Aktif</th>
                                <th class="py-3 px-4">Terakhir Diperbarui</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($deadNumbers as $dn)
                                <tr class="hover:bg-slate-50">
                                    <td class="py-3 px-4 font-mono font-bold text-rose-700">{{ $dn->no_hp }}</td>
                                    <td class="py-3 px-4 font-mono text-primary-700 font-bold">{{ $dn->donatur_id ?: '-' }}</td>
                                    <td class="py-3 px-4 font-semibold text-slate-800">{{ $dn->donatur ? $dn->donatur->nama_lengkap : '-' }}</td>
                                    <td class="py-3 px-4">
                                        <span class="px-2 py-0.5 rounded-md text-[11px] font-bold uppercase tracking-wider bg-slate-100 text-slate-700">
                                            {{ $dn->status_nomor }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-4">
                                        <span class="text-xs font-bold uppercase tracking-wider text-rose-700">
                                            0 (Mati)
                                        </span>
                                    </td>
                                    <td class="py-3 px-4 text-slate-600">{{ $dn->updated_at ? $dn->updated_at->format('d M Y H:i') : '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="pt-4 border-t border-slate-200">
                    {{ $deadNumbers->links() }}
                </div>
            @endif
            </div>
        </div>
    </div>
</div>

<!-- Modal Upload WBS Pro -->
<div id="modal-upload-wbs" role="dialog" aria-modal="true" aria-labelledby="modal-upload-wbs-title" onclick="if(event.target === this) this.classList.add('hidden')" class="hidden fixed inset-0 z-50 bg-slate-900/75 flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-2xl w-full p-6 sm:p-8 space-y-6 shadow-2xl max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-3 border-b border-slate-200">
            <div>
                <h2 id="modal-upload-wbs-title" class="text-base font-montserrat font-black text-slate-800">Unggah Hasil WBS Pro (Cek Nomor WhatsApp)</h2>
                <p class="text-xs text-slate-600 font-medium">Impor data sapuan nomor WhatsApp aktif &amp; tidak aktif (mati)</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-upload-wbs').classList.add('hidden')" aria-label="Tutup modal unggah WBS" class="min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-xl text-slate-600 hover:text-slate-900 hover:bg-slate-100 transition">
                <i class="fa-solid fa-xmark text-lg" aria-hidden="true"></i>
            </button>
        </div>

        <!-- Download Template Banner -->
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-start gap-2.5">
                <i class="fa-solid fa-file-csv text-[#063f5c] text-base mt-0.5 shrink-0" aria-hidden="true"></i>
                <div>
                    <h3 class="text-xs font-bold text-slate-900">Format File Cek Nomor WBS (.CSV)</h3>
                    <p class="text-xs text-slate-600 font-medium">Gunakan template resmi untuk format kolom nomor HP dan status keaktifan.</p>
                </div>
            </div>
            <a href="{{ route('admin.harpa.template.download', 'wbs') }}" class="inline-flex items-center justify-center min-h-[44px] gap-2 px-4 py-2 rounded-xl bg-[#063f5c] hover:bg-primary-700 text-white font-black text-xs uppercase tracking-wider transition whitespace-nowrap">
                <i class="fa-solid fa-download" aria-hidden="true"></i>
                Unduh Template WBS
            </a>
        </div>

        <form action="{{ route('admin.harpa.wbs.submit') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf

            <div>
                <label for="upload_wbs_batch_label" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">Label Sapuan (Batch Label)</label>
                <input id="upload_wbs_batch_label" type="text" name="batch_label" value="wbs-sapuan-{{ date('Y-m-d') }}" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 rounded-xl px-4 py-2.5 text-xs font-bold text-slate-700 outline-none focus:border-primary-600">
            </div>

            <div>
                <label for="upload_wbs_file" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">Pilih File Hasil WBS Pro (.xlsx / .csv)</label>
                <input id="upload_wbs_file" type="file" name="file" accept=".xlsx,.xls,.csv,.txt" required class="block w-full text-xs text-slate-700 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-black file:bg-rose-700 file:text-white cursor-pointer">
                <p class="text-xs text-slate-600 mt-1">Unggah file utuh dari WBS Pro; sistem otomatis mengenali nomor yang tidak aktif/mati.</p>
            </div>

            <!-- Panduan Format Kolom & Contoh Preview Data WBS -->
            <div x-data="{ showWbsGuide: true }" class="rounded-2xl border border-slate-200 p-4 bg-slate-50 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-black uppercase tracking-wider text-slate-700 flex items-center gap-1.5">
                        <i class="fa-solid fa-circle-info text-rose-700" aria-hidden="true"></i>
                        Format 2 Kolom Standar WBS Pro
                    </span>
                    <button type="button" @click="showWbsGuide = !showWbsGuide" :aria-expanded="showWbsGuide ? 'true' : 'false'" class="text-xs text-primary-700 font-bold hover:underline cursor-pointer">
                        <span x-text="showWbsGuide ? 'Tutup' : 'Lihat'"></span>
                    </button>
                </div>

                <div x-show="showWbsGuide" x-transition class="space-y-3">
                    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-100 text-xs font-black uppercase tracking-wider text-slate-600 border-b border-slate-200">
                                <tr>
                                    <th class="py-2 px-3">Kolom</th>
                                    <th class="py-2 px-3">Alias Header</th>
                                    <th class="py-2 px-3 text-center">Status</th>
                                    <th class="py-2 px-3">Aturan Nilai</th>
                                    <th class="py-2 px-3">Contoh Nilai</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 text-slate-700 font-medium">
                                <tr>
                                    <td class="py-1.5 px-3 font-mono font-bold text-primary-700">no_hp</td>
                                    <td class="py-1.5 px-3 text-slate-600 font-mono text-xs">phone, nomor, whatsapp</td>
                                    <td class="py-1.5 px-3 text-center"><span class="text-xs font-bold text-rose-700">Wajib</span></td>
                                    <td class="py-1.5 px-3 text-slate-700 text-xs">Format 628 atau 08 (11–14 digit)</td>
                                    <td class="py-1.5 px-3 font-mono font-bold text-slate-800">081234567890</td>
                                </tr>
                                <tr>
                                    <td class="py-1.5 px-3 font-mono font-bold text-primary-700">status</td>
                                    <td class="py-1.5 px-3 text-slate-600 font-mono text-xs">wa_status, status_wa</td>
                                    <td class="py-1.5 px-3 text-center"><span class="text-xs font-bold text-rose-700">Wajib</span></td>
                                    <td class="py-1.5 px-3 text-slate-700 text-xs">Kata kunci "mati", "invalid", "tidak aktif", "bukan wa", atau "aktif"</td>
                                    <td class="py-1.5 px-3"><span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md border border-slate-200 bg-slate-50 text-xs font-bold text-rose-700">Mati / Invalid</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="pt-4 flex justify-end gap-2 border-t border-slate-200">
                <button type="button" onclick="document.getElementById('modal-upload-wbs').classList.add('hidden')" class="min-h-[44px] px-5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold uppercase tracking-wider cursor-pointer">
                    Batal
                </button>
                <button type="submit" class="min-h-[44px] px-6 py-2.5 rounded-xl bg-rose-700 hover:bg-rose-800 text-white text-xs font-black uppercase tracking-widest shadow-sm cursor-pointer">
                    Proses Hasil WBS
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Tandai Nomor Mati / Aktif Manual -->
<div id="modal-manual-wbs" role="dialog" aria-modal="true" aria-labelledby="modal-manual-wbs-title" onclick="if(event.target === this) this.classList.add('hidden')" class="hidden fixed inset-0 z-50 bg-slate-900/75 flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-lg w-full p-6 sm:p-8 space-y-6 shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-slate-200">
            <div>
                <h2 id="modal-manual-wbs-title" class="text-base font-montserrat font-black text-slate-800">Tandai Status Nomor Manual</h2>
                <p class="text-xs text-slate-600 font-medium">Ubah status WhatsApp nomor donatur secara langsung</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-manual-wbs').classList.add('hidden')" aria-label="Tutup modal tandai nomor manual" class="min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-xl text-slate-600 hover:text-slate-900 hover:bg-slate-100 transition">
                <i class="fa-solid fa-xmark text-lg" aria-hidden="true"></i>
            </button>
        </div>

        <form action="{{ route('admin.harpa.wbs.manual') }}" method="POST" class="space-y-4">
            @csrf

            <div>
                <label for="manual_wbs_phone" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Nomor WhatsApp / HP <span class="text-rose-700">*</span></label>
                <input id="manual_wbs_phone" type="text" name="no_hp" required placeholder="08xxxxxxxxxx atau 628xxxxxxxxxx" class="w-full min-h-[44px] bg-slate-50 border border-slate-300 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 outline-none focus:bg-white focus:ring-2 focus:ring-rose-600">
                <span class="text-xs text-slate-600 mt-1 block">Otomatis dinormalisasi ke format 628 (11–14 digit).</span>
            </div>

            <div>
                <label for="manual_wbs_status" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Status WhatsApp <span class="text-rose-700">*</span></label>
                <select id="manual_wbs_status" name="status_wa" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 rounded-xl px-4 py-2.5 text-xs font-bold text-slate-800 outline-none focus:border-primary-600">
                    <option value="0">Nomor Mati / Hangus / Tidak Terdaftar di WhatsApp</option>
                    <option value="1">Nomor Aktif / Sudah Hidup Kembali</option>
                </select>
            </div>

            <div>
                <label for="manual_wbs_date" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Tanggal Pengecekan</label>
                <input id="manual_wbs_date" type="date" name="tgl_cek" value="{{ date('Y-m-d') }}" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 rounded-xl px-4 py-2 text-xs font-bold text-slate-700 outline-none focus:border-primary-600">
            </div>

            <div>
                <label for="manual_wbs_catatan" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Catatan / Alasan</label>
                <input id="manual_wbs_catatan" type="text" name="catatan" placeholder="Contoh: Nomor tidak aktif saat dihubungi telepon seluler..." class="w-full min-h-[44px] bg-slate-50 border border-slate-300 rounded-xl px-4 py-2.5 text-sm font-medium text-slate-700 outline-none focus:border-primary-600">
            </div>

            <div class="pt-3 flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('modal-manual-wbs').classList.add('hidden')" class="min-h-[44px] px-5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold uppercase tracking-wider">
                    Batal
                </button>
                <button type="submit" class="min-h-[44px] px-6 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-black uppercase tracking-widest shadow-sm cursor-pointer">
                    Simpan Status Nomor
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        document.getElementById('modal-upload-wbs')?.classList.add('hidden');
        document.getElementById('modal-manual-wbs')?.classList.add('hidden');
    }
});
</script>
@endsection

