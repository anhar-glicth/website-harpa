@extends('layouts.app')

@section('content')
<div class="min-h-screen bg-slate-50/60 pb-20">
    <div class="max-w-[1600px] mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="grid grid-cols-1 lg:grid-cols-[280px_1fr] gap-8 items-start min-w-0">
            <!-- Sidebar Menu -->
            <aside class="hidden lg:block space-y-6 shrink-0 w-[280px]">
                @include('admin.sidebar', ['active' => 'harpa_settings'])
            </aside>

            <!-- Main Content Area -->
            <div class="space-y-6 min-w-0">
                <!-- Top Header Bar -->
                <div class="bg-white border border-slate-200/80 rounded-2xl p-5 sm:p-6 shadow-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2 text-xs font-bold text-slate-600 uppercase tracking-widest">
                            <span>Sistem Data Harpa</span>
                            <span aria-hidden="true">/</span>
                            <span class="text-primary-600 font-black">Pengaturan Ambang Batas</span>
                        </div>
                        <h1 class="text-xl sm:text-2xl font-montserrat font-black text-slate-900 tracking-tight mt-1 flex items-center gap-2">
                            <i class="fa-solid fa-sliders text-[#f7ad1a]" aria-hidden="true"></i> Parameter Sistem Harpa
                        </h1>
                    </div>
                    <div class="flex items-center gap-2">
                        <a href="{{ route('admin.harpa.rekap') }}" class="inline-flex items-center min-h-[44px] gap-2 px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs uppercase tracking-wider transition-colors">
                            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                            Kembali ke Rekap
                        </a>
                    </div>
                </div>

                <div class="max-w-4xl space-y-6">
        <!-- Flash Messages -->
        @if(session('success'))
            <div role="status" class="p-3.5 rounded-xl bg-white border border-slate-200 border-l-4 border-l-emerald-600 text-slate-800 text-xs font-medium flex items-center gap-3 shadow-xs">
                <i class="fa-solid fa-circle-check text-emerald-600 text-sm shrink-0" aria-hidden="true"></i>
                <span class="font-semibold">{{ session('success') }}</span>
            </div>
        @endif

        <form action="{{ route('admin.harpa.settings.update') }}" method="POST" class="space-y-6">
            @csrf

            <!-- Card 1: Ambang Batas Waterfall Blast -->
            <div class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 shadow-sm space-y-4">
                <div class="pb-3 border-b border-slate-200 flex items-center gap-3">
                    <div class="w-10 h-10 rounded-2xl bg-primary-50 text-primary-700 flex items-center justify-center text-lg">
                        <i class="fa-solid fa-filter" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-montserrat font-black uppercase tracking-wider text-slate-800">1. Ambang Batas Waterfall Blast</h2>
                        <p class="text-xs text-slate-600 font-medium">Aturan penentuan segmen ARSIP Bermasalah, Tidak Pernah Baca, dan Berhenti Baca.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2">
                    <div>
                        <label for="threshold_failed_beruntun" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Ambang Gagal Beruntun (Pesan)</label>
                        <input id="threshold_failed_beruntun" type="number" name="threshold_failed_beruntun" value="{{ \App\Models\Harpa\HarpaSetting::get('threshold_failed_beruntun', 2) }}" min="1" max="10" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 outline-none">
                        <span class="text-xs text-slate-600 mt-1 block">Bawaan: 2x (masuk ARSIP Bermasalah)</span>
                    </div>

                    <div>
                        <label for="threshold_total_blast_read0" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Ambang Total Blast Read=0</label>
                        <input id="threshold_total_blast_read0" type="number" name="threshold_total_blast_read0" value="{{ \App\Models\Harpa\HarpaSetting::get('threshold_total_blast_read0', 3) }}" min="1" max="10" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 outline-none">
                        <span class="text-xs text-slate-600 mt-1 block">Bawaan: 3x (masuk ARSIP Tidak Pernah Baca)</span>
                    </div>

                    <div>
                        <label for="threshold_blast_sejak_read" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Ambang Blast Sejak Read</label>
                        <input id="threshold_blast_sejak_read" type="number" name="threshold_blast_sejak_read" value="{{ \App\Models\Harpa\HarpaSetting::get('threshold_blast_sejak_read', 3) }}" min="1" max="10" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 outline-none">
                        <span class="text-xs text-slate-600 mt-1 block">Bawaan: 3x (masuk ARSIP Berhenti Baca)</span>
                    </div>
                </div>
            </div>

            <!-- Card 2: Kalender & Masa Tenggang Broadcast -->
            <div class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 shadow-sm space-y-4">
                <div class="pb-3 border-b border-slate-200 flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-slate-100 border border-slate-200 text-[#063f5c] flex items-center justify-center text-lg">
                        <i class="fa-solid fa-calendar-days" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-montserrat font-black uppercase tracking-wider text-slate-800">2. Kalender & Masa Tenggang Broadcast</h2>
                        <p class="text-xs text-slate-600 font-medium">Jadwal pengiriman Payday dan masa transisi donatur perkenalan.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2">
                    <div>
                        <label for="payday_start_day" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Tanggal Mulai Payday</label>
                        <input id="payday_start_day" type="number" name="payday_start_day" value="{{ \App\Models\Harpa\HarpaSetting::get('payday_start_day', 1) }}" min="1" max="31" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 outline-none">
                        <span class="text-xs text-slate-600 mt-1 block">Bawaan: Tgl 1</span>
                    </div>

                    <div>
                        <label for="payday_end_day" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Tanggal Selesai Payday</label>
                        <input id="payday_end_day" type="number" name="payday_end_day" value="{{ \App\Models\Harpa\HarpaSetting::get('payday_end_day', 5) }}" min="1" max="31" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 outline-none">
                        <span class="text-xs text-slate-600 mt-1 block">Bawaan: Tgl 5</span>
                    </div>

                    <div>
                        <label for="masa_uji_jumat" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Masa Uji Donatur Baru (Jumat)</label>
                        <input id="masa_uji_jumat" type="number" name="masa_uji_jumat" value="{{ \App\Models\Harpa\HarpaSetting::get('masa_uji_jumat', 4) }}" min="1" max="12" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 outline-none">
                        <span class="text-xs text-slate-600 mt-1 block">Bawaan: 4 Jumat (aturan 30 Nov)</span>
                    </div>

                    <div>
                        <label for="payday_rotation_map" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Pola Rotasi Payday Bulanan</label>
                        <input id="payday_rotation_map" type="text" name="payday_rotation_map" value="{{ \App\Models\Harpa\HarpaSetting::get('payday_rotation_map', '5->1,2->3,3->4,4->5,baru->2') }}" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-xs font-mono font-bold text-slate-800 outline-none">
                        <span class="text-xs text-slate-600 mt-1 block">Contoh: 5->1,2->3,3->4,4->5,baru->2</span>
                    </div>

                    <div>
                        <label for="payday_max_rounds" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Batas Putaran Payday</label>
                        <input id="payday_max_rounds" type="number" name="payday_max_rounds" value="{{ \App\Models\Harpa\HarpaSetting::get('payday_max_rounds', 5) }}" min="1" max="12" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 outline-none">
                        <span class="text-xs text-slate-600 mt-1 block">Berhenti setelah 5 putaran tanpa donasi</span>
                    </div>

                    <div>
                        <label for="payday_campaign_ids" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">ID Kampanye Payday Bulan Ini</label>
                        <input id="payday_campaign_ids" type="text" name="payday_campaign_ids" value="{{ \App\Models\Harpa\HarpaSetting::get('payday_campaign_ids', '') }}" placeholder="Contoh: 12,15" class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-xs font-mono font-bold text-slate-800 outline-none">
                        <span class="text-xs text-slate-600 mt-1 block">Pisahkan dengan koma untuk identifikasi donatur payday</span>
                    </div>

                    <div>
                        <label for="donasi_terakhir_max_bulan" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Jendela AKTIF Donatur (Bulan)</label>
                        <input id="donasi_terakhir_max_bulan" type="number" name="donasi_terakhir_max_bulan" value="{{ \App\Models\Harpa\HarpaSetting::get('donasi_terakhir_max_bulan', 3) }}" min="0" max="36" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 outline-none">
                        <span class="text-xs text-slate-600 mt-1 block">Bawaan: 3 bulan (WA success sejak tgl 1)</span>
                    </div>

                    <div>
                        <label for="blast_start_date" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Tanggal Awal Lacak Tak Baca</label>
                        <input id="blast_start_date" type="date" name="blast_start_date" min="2026-06-12" value="{{ \App\Models\Harpa\HarpaSetting::get('blast_start_date', '2026-06-12') }}" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-xs font-bold text-slate-800 outline-none">
                        <span class="text-xs text-slate-600 mt-1 block">Tidak boleh lebih awal dari 2026-06-12</span>
                    </div>

                    <div>
                        <label for="donatur_tak_baca_end_date" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Tanggal Akhir Lacak Tak Baca</label>
                        <input id="donatur_tak_baca_end_date" type="date" name="donatur_tak_baca_end_date" value="{{ \App\Models\Harpa\HarpaSetting::get('donatur_tak_baca_end_date', '') }}" class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-xs font-bold text-slate-800 outline-none">
                        <span class="text-xs text-slate-600 mt-1 block">Kosongkan untuk otomatis sampai hari ini</span>
                    </div>
                </div>
            </div>

            <!-- Card 3: Ambang Batas RFM Analitik -->
            <div class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 shadow-sm space-y-4">
                <div class="pb-3 border-b border-slate-200 flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-slate-100 border border-slate-200 text-[#063f5c] flex items-center justify-center text-lg">
                        <i class="fa-solid fa-brain" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-montserrat font-black uppercase tracking-wider text-slate-800">3. Ambang Batas RFM Donatur</h2>
                        <p class="text-xs text-slate-600 font-medium">Parameter penentuan segmen CHAMPION, FRESH, POTENTIAL, dan DORMANT.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2">
                    <div>
                        <label for="threshold_champion_min_freq" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Minimal Frekuensi CHAMPION</label>
                        <input id="threshold_champion_min_freq" type="number" name="threshold_champion_min_freq" value="{{ \App\Models\Harpa\HarpaSetting::get('threshold_champion_min_freq', 3) }}" min="1" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 outline-none">
                        <span class="text-xs text-slate-600 mt-1 block">Bawaan: 3 kali</span>
                    </div>

                    <div>
                        <label for="threshold_champion_min_amount" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Minimal Nominal CHAMPION (Rp)</label>
                        <input id="threshold_champion_min_amount" type="number" name="threshold_champion_min_amount" value="{{ \App\Models\Harpa\HarpaSetting::get('threshold_champion_min_amount', 1000000) }}" min="10000" step="10000" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 outline-none">
                        <span class="text-xs text-slate-600 mt-1 block">Bawaan: Rp 1.000.000</span>
                    </div>

                    <div>
                        <label for="threshold_days_champion_vs_at_risk" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Batas Hari CHAMPION vs AT RISK</label>
                        <input id="threshold_days_champion_vs_at_risk" type="number" name="threshold_days_champion_vs_at_risk" value="{{ \App\Models\Harpa\HarpaSetting::get('threshold_days_champion_vs_at_risk', 90) }}" min="1" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 outline-none">
                        <span class="text-xs text-slate-600 mt-1 block">Bawaan: 90 hari</span>
                    </div>

                    <div>
                        <label for="threshold_days_fresh" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Batas Hari FRESH (Donatur Baru)</label>
                        <input id="threshold_days_fresh" type="number" name="threshold_days_fresh" value="{{ \App\Models\Harpa\HarpaSetting::get('threshold_days_fresh', 30) }}" min="1" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 outline-none">
                        <span class="text-xs text-slate-600 mt-1 block">Bawaan: 30 hari</span>
                    </div>

                    <div>
                        <label for="threshold_days_potential_vs_dormant" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Batas Hari POTENTIAL vs DORMANT</label>
                        <input id="threshold_days_potential_vs_dormant" type="number" name="threshold_days_potential_vs_dormant" value="{{ \App\Models\Harpa\HarpaSetting::get('threshold_days_potential_vs_dormant', 180) }}" min="1" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 outline-none">
                        <span class="text-xs text-slate-600 mt-1 block">Bawaan: 180 hari</span>
                    </div>

                    <div>
                        <label for="window_rfm_months" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Jendela RFM (Bulan)</label>
                        <input id="window_rfm_months" type="number" name="window_rfm_months" value="{{ \App\Models\Harpa\HarpaSetting::get('window_rfm_months', 12) }}" min="1" max="60" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 outline-none">
                        <span class="text-xs text-slate-600 mt-1 block">Bawaan: 12 bulan</span>
                    </div>

                    <div>
                        <label for="rfm_reference_month" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Bulan Terakhir yang Dihitung (RFM)</label>
                        <input id="rfm_reference_month" type="month" name="rfm_reference_month" value="{{ \App\Models\Harpa\HarpaSetting::get('rfm_reference_month', '') }}" class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-xs font-bold text-slate-800 outline-none">
                        <span class="text-xs text-slate-600 mt-1 block">Kosongkan untuk memakai bulan berjalan</span>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="threshold_aktif_min_freq" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Min. Frekuensi AKTIF</label>
                            <input id="threshold_aktif_min_freq" type="number" name="threshold_aktif_min_freq" value="{{ \App\Models\Harpa\HarpaSetting::get('threshold_aktif_min_freq', 1) }}" min="1" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 outline-none">
                        </div>
                        <div>
                            <label for="threshold_loyal_min_freq" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Min. Frekuensi LOYAL</label>
                            <input id="threshold_loyal_min_freq" type="number" name="threshold_loyal_min_freq" value="{{ \App\Models\Harpa\HarpaSetting::get('threshold_loyal_min_freq', 3) }}" min="1" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-primary-600 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 outline-none">
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex justify-end pt-2">
                <button type="submit" class="min-h-[44px] bg-primary-600 hover:bg-primary-700 text-white font-black text-xs uppercase tracking-widest px-8 py-3.5 rounded-xl shadow-md transition-colors flex items-center gap-2 cursor-pointer">
                    <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                    Simpan Pengaturan
                </button>
            </div>
        </form>

        @if(Auth::user()->isAdmin())
            <div class="bg-white rounded-3xl border border-rose-200 p-6 sm:p-8 shadow-sm space-y-4">
                <div class="pb-3 border-b border-rose-100 flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 flex items-center justify-center text-lg">
                        <i class="fa-solid fa-broom" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-montserrat font-black uppercase tracking-wider text-rose-800">4. Pembersihan Data Contoh &amp; Uji Coba (Poin 4)</h2>
                        <p class="text-xs text-slate-600 font-medium">Menghapus donatur contoh, blast manual, dan batch uji coba 3-9 Des 2026 (IM, WA, Everpro, WBS Pro) serta salinannya tanpa menyentuh akun staf, pengaturan, Master Badge, kampanye, atau program.</p>
                    </div>
                </div>

                @if(session('error'))
                    <div role="alert" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
                        {{ session('error') }}
                    </div>
                @endif

                <form action="{{ route('admin.harpa.settings.purge_test_data') }}" method="POST"
                      onsubmit="return confirm('Yakin ingin mengosongkan data contoh dan uji coba sekarang? Tindakan ini tidak dapat dibatalkan.');"
                      class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
                    @csrf
                    <div>
                        <label for="purge_scope" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Cakupan Pembersihan</label>
                        <select id="purge_scope" name="scope" class="w-full min-h-[44px] bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2 text-xs font-bold text-slate-800 cursor-pointer">
                            <option value="trial_dec9">Data Contoh &amp; Uji Coba (&le; 10 Des 2026)</option>
                            <option value="all_harpa_transactions">Reset Semua Data Transaksi &amp; Blast Harpa</option>
                        </select>
                    </div>
                    <div>
                        <label for="purge_confirm_text" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Ketik: <span class="font-mono text-rose-700">KOSONGKAN DATA UJI</span></label>
                        <input id="purge_confirm_text" type="text" name="confirm_text" required autocomplete="off" placeholder="KOSONGKAN DATA UJI"
                               class="w-full min-h-[44px] bg-slate-50 border border-slate-300 focus:border-rose-600 rounded-xl px-3.5 py-2 text-xs font-bold text-slate-800 outline-none">
                    </div>
                    <div>
                        <button type="submit" class="w-full min-h-[44px] bg-rose-700 hover:bg-rose-800 text-white rounded-xl px-4 py-2.5 text-xs font-black uppercase tracking-wider transition-colors cursor-pointer">
                            Kosongkan Data Uji
                        </button>
                    </div>
                </form>
            </div>
        @endif
    </div>
            </div>
        </div>
    </div>
</div>
@endsection

