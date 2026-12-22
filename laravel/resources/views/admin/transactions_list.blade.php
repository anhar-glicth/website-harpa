@extends('layouts.app')

@section('content')
@php
    $pageIdsJson = $donations->pluck('id')->values()->all();
    $activeFiltersJson = request()->only([
        'search',
        'start_date',
        'end_date',
        'start_time',
        'end_time',
        'start_insert_date',
        'end_insert_date',
        'program_id',
        'program_group_id',
        'donor_channel_id',
        'payment_via_id',
        'pic_prospect',
        'source_info',
        'min_amount',
        'max_amount',
        'office_id',
        'segment',
    ]);
@endphp
<div class="container max-w-7xl mx-auto px-4 py-8" x-data="{
    showAdvanceSearch: true,
    showAddModal: false,
    showEditModal: false,
    showDeleteModal: false,
    showBulkDeleteModal: false,
    showImportModal: false,
    selectedItem: null,
    selectedId: null,
    selectedTrxId: '',
    selectedIds: [],
    pageIds: {{ \Illuminate\Support\Js::from($pageIdsJson) }},
    bulkFilterTotal: {{ (int) $totalQuantity }},
    bulkMode: 'filtered',
    bulkConfirmText: '',
    bulkRunning: false,
    bulkProgressPct: 0,
    bulkStatusText: '',
    bulkError: '',
    activeFilters: {{ \Illuminate\Support\Js::from($activeFiltersJson) }},
    toggleAllPage(checked) {
        this.selectedIds = checked ? [...this.pageIds] : [];
    },
    toggleRowSelection(id) {
        if (this.selectedIds.includes(id)) {
            this.selectedIds = this.selectedIds.filter(item => item !== id);
        } else {
            this.selectedIds = [...this.selectedIds, id];
        }
    },
    openBulkDelete() {
        this.bulkMode = this.selectedIds.length > 0 ? 'selected' : 'filtered';
        this.bulkConfirmText = '';
        this.bulkError = '';
        this.bulkProgressPct = 0;
        this.bulkStatusText = '';
        this.showBulkDeleteModal = true;
    },
    async executeBulkDelete() {
        if (this.bulkRunning) return;
        if (this.bulkMode === 'selected' && this.selectedIds.length === 0) {
            this.bulkError = 'Pilih minimal 1 transaksi di tabel.';
            return;
        }
        if (this.bulkMode === 'filtered') {
            if (this.bulkFilterTotal <= 0) {
                this.bulkError = 'Tidak ada data yang cocok dengan filter saat ini.';
                return;
            }
            if (this.bulkConfirmText.trim().toUpperCase() !== 'HAPUS') {
                this.bulkError = 'Ketik HAPUS terlebih dahulu untuk mengonfirmasi penghapusan massal.';
                return;
            }
        }

        this.bulkRunning = true;
        this.bulkError = '';
        this.bulkProgressPct = 5;
        this.bulkStatusText = this.bulkMode === 'selected'
            ? `Menghapus ${this.selectedIds.length} transaksi terpilih...`
            : `Memulai hapus massal (${this.bulkFilterTotal.toLocaleString('id-ID')} data)...`;

        const csrfToken = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';
        const targetInitial = this.bulkMode === 'selected' ? this.selectedIds.length : Math.max(this.bulkFilterTotal, 1);
        let deletedAccum = 0;

        try {
            while (true) {
                const payload = this.bulkMode === 'selected'
                    ? { mode: 'selected', ids: this.selectedIds }
                    : Object.assign({ mode: 'filtered', confirm_text: 'HAPUS' }, this.activeFilters);

                const resp = await fetch('{{ route('admin.transactions.bulk_delete') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify(payload)
                });

                const data = await resp.json();
                if (!resp.ok || data.status === 'ERROR') {
                    throw new Error(data.message || 'Gagal menghapus data massal.');
                }

                deletedAccum += Number(data.deleted_now || 0);
                const remaining = Number(data.remaining_count || 0);
                const denom = Math.max(targetInitial, deletedAccum + remaining, 1);
                this.bulkProgressPct = data.done ? 100 : Math.min(95, Math.max(10, Math.round((deletedAccum / denom) * 100)));
                this.bulkStatusText = data.message || `Menghapus... tersisa ${remaining.toLocaleString('id-ID')} data.`;

                if (data.done) {
                    window.location.reload();
                    return;
                }
            }
        } catch (err) {
            this.bulkError = err.message || 'Terjadi kesalahan saat menghapus massal.';
            this.bulkRunning = false;
        }
    },
    editData: {
        id: null,
        donor_name: '',
        donor_phone: '',
        donor_email: '',
        amount: '',
        donation_date: '',
        campaign_id: '',
        payment_via_id: '',
        payment_status: 'Success',
        source: '',
        pic: '',
        notes: ''
    },
    formatDateTimeLocal(val) {
        if (!val) return '';
        const str = String(val);
        if (/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/.test(str) && !str.endsWith('Z')) {
            return str.replace(' ', 'T').slice(0, 16);
        }
        const d = new Date(str);
        if (isNaN(d.getTime())) return '';
        const pad = n => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
    },
    openEdit(item) {
        this.editData = {
            id: item.id,
            donor_name: item.donor_name ?? '',
            donor_phone: item.donor_phone ?? '',
            donor_email: item.donor_email ?? '',
            amount: item.amount ?? '',
            donation_date: this.formatDateTimeLocal(item.donation_date ?? item.created_at),
            campaign_id: item.campaign_id ?? '',
            payment_via_id: item.payment_via_id ?? '',
            payment_status: item.payment_status ?? 'Success',
            source: item.source ?? '',
            pic: item.pic ?? '',
            notes: item.notes ?? ''
        };
        this.showEditModal = true;
    },
    openDelete(id, trxId) {
        this.selectedId = id;
        this.selectedTrxId = trxId;
        this.showDeleteModal = true;
    }
}">

    <div class="grid grid-cols-1 lg:grid-cols-[280px_1fr] gap-8 items-start min-w-0">

        {{-- Sidebar --}}
        <aside class="hidden lg:block space-y-5">
            @include('admin.sidebar', ['active' => 'transactions_list'])
        </aside>

        {{-- Main Content Column (Locked min-w-0 to prevent horizontal page scrolling) --}}
        <div class="space-y-6 min-w-0 overflow-hidden">

            {{-- Header Page Title & Subnav --}}
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="space-y-1">
                    <h1 class="text-2xl sm:text-3xl font-montserrat font-black text-slate-900 uppercase tracking-tight italic">
                        Daftar <span class="text-primary-600">Transaksi Donasi</span>
                    </h1>
                    <div class="w-12 h-1 bg-primary-500 rounded-full"></div>
                </div>

                {{-- Segmented Pills Subnav --}}
                @include('admin.partials.transactions_subnav', ['active' => 'transactions_list'])
            </div>

            {{-- Flash Messages --}}
            @if(session('success'))
                <div role="status" class="bg-white border border-slate-200 border-l-4 border-l-emerald-600 text-slate-800 px-4 py-3 rounded-xl text-xs font-medium flex items-center gap-3 shadow-xs">
                    <i class="fa-solid fa-circle-check text-emerald-600 text-sm shrink-0"></i>
                    <span class="font-semibold">{{ session('success') }}</span>
                </div>
            @endif
            @if(session('error'))
                <div role="alert" class="bg-white border border-slate-200 border-l-4 border-l-rose-600 text-slate-800 px-4 py-3 rounded-xl text-xs font-medium flex items-center gap-3 shadow-xs">
                    <i class="fa-solid fa-circle-exclamation text-rose-600 text-sm shrink-0"></i>
                    <span class="font-semibold">{{ session('error') }}</span>
                </div>
            @endif
            @if($errors->any())
                <div role="alert" class="bg-white border border-slate-200 border-l-4 border-l-rose-600 text-slate-800 px-4 py-3 rounded-xl text-xs font-medium flex items-start gap-3 shadow-xs">
                    <i class="fa-solid fa-circle-exclamation text-rose-600 text-sm mt-0.5 shrink-0"></i>
                    <ul class="list-disc list-inside space-y-1">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Dashboard Summary Bar --}}
            <div class="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
                <div class="bg-slate-50 px-4 py-2.5 border-b border-slate-200 text-xs font-bold text-slate-600 flex items-center gap-2">
                    <i class="fa-solid fa-chart-pie text-primary-600"></i> Ringkasan Transaksi
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-slate-100 text-center">
                    {{-- Total Quantity --}}
                    <div class="p-4 space-y-1">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500 block">Jumlah Quantity</span>
                        <p class="text-2xl font-black text-slate-900 font-mono">{{ number_format($totalQuantity) }}</p>
                    </div>

                    {{-- Total Donatur --}}
                    <div class="p-4 space-y-1">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500 block">Jumlah Donatur</span>
                        <p class="text-2xl font-black text-slate-900 font-mono">{{ number_format($totalDonorsCount) }}</p>
                    </div>

                    {{-- Total Capaian --}}
                    <div class="p-4 space-y-1">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500 block">Total Capaian</span>
                        <p class="text-2xl font-black text-[#063f5c] font-mono">
                            Rp {{ number_format($totalCapaian, 0, ',', '.') }}
                        </p>
                    </div>
                </div>
            </div>

            {{-- Filter Container & Search Bar (Presisi Form Screenshot User) --}}
            <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-sm space-y-4">
                
                <form action="{{ route('admin.transactions_list') }}" method="GET" class="space-y-4">
                    
                    {{-- Row 1: Search Bar & Tgl Donasi --}}
                    <div class="flex flex-wrap items-center gap-3">
                        <label for="tl_search" class="text-xs font-bold text-slate-700">Search :</label>
                        <input id="tl_search" type="text" name="search" value="{{ request('search') }}" 
                               placeholder="ID Trx/Nama Donatur/ID Donatur/No HP/Email/No Kw/Ket" 
                               class="flex-1 min-h-[44px] border border-slate-300 rounded-xl px-4 py-2 text-xs font-medium focus:border-primary-600 focus:ring-1 focus:ring-primary-600 min-w-[280px]">
                        
                        <label for="tl_start_date" class="text-xs font-bold text-slate-700">Tgl Donasi :</label>
                        <input id="tl_start_date" type="date" name="start_date" value="{{ request('start_date') }}" class="min-h-[44px] border border-slate-300 rounded-xl px-3 py-1.5 text-xs">
                        <span class="text-xs text-slate-600 font-semibold">s/d</span>
                        <input aria-label="Tanggal donasi akhir" type="date" name="end_date" value="{{ request('end_date') }}" class="min-h-[44px] border border-slate-300 rounded-xl px-3 py-1.5 text-xs">

                        <button type="submit" class="min-h-[44px] bg-white hover:border-[#063f5c] text-slate-800 hover:text-[#063f5c] border border-slate-300 font-bold px-4 py-2 rounded-xl text-xs inline-flex items-center gap-1.5 transition-colors">
                            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Search
                        </button>
                        
                        <button type="button" @click="showAdvanceSearch = !showAdvanceSearch" 
                                :aria-expanded="showAdvanceSearch"
                                class="min-h-[44px] bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 font-bold px-4 py-2 rounded-xl text-xs inline-flex items-center gap-1.5 transition-colors">
                            <i class="fa-solid fa-sliders" aria-hidden="true"></i> Advance Search
                        </button>
                    </div>

                    {{-- Advance Search Drawer (4 Rows of Filters - Fixed Responsive Grid) --}}
                    <div x-show="showAdvanceSearch" x-collapse class="bg-slate-50 border border-slate-200 p-4 rounded-xl space-y-3 text-xs text-slate-700 shadow-inner">
                        
                        {{-- Row 1: Waktu Donasi (Range), Rumpun Program, Program --}}
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-3 items-center">
                            <div class="md:col-span-2 lg:col-span-5 flex items-center gap-2 min-w-0">
                                <span class="w-24 shrink-0 text-xs font-semibold whitespace-nowrap">Waktu Donasi</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <input aria-label="Jam donasi mulai" type="time" name="start_time" value="{{ request('start_time') }}" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                <span class="shrink-0 text-slate-600 font-medium text-xs">s/d</span>
                                <input aria-label="Jam donasi akhir" type="time" name="end_time" value="{{ request('end_time') }}" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                            </div>
                            <div class="md:col-span-1 lg:col-span-4 flex items-center gap-2 min-w-0">
                                <span class="w-24 shrink-0 text-xs font-semibold whitespace-nowrap">Rumpun Program</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter rumpun program" name="program_group_id" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="">Pilih Rumpun Program</option>
                                    @foreach($programGroups as $pg)
                                        <option value="{{ $pg->id }}" {{ request('program_group_id') == $pg->id ? 'selected' : '' }}>{{ $pg->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="md:col-span-1 lg:col-span-3 flex items-center gap-2 min-w-0">
                                <span class="w-16 shrink-0 text-xs font-semibold whitespace-nowrap">Program</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter program" name="program_id" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="">Pilih Program</option>
                                    @foreach($programs as $prg)
                                        <option value="{{ $prg->id }}" {{ request('program_id') == $prg->id ? 'selected' : '' }}>{{ $prg->title }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        {{-- Row 2: Nominal (Range), Channel Donasi, Via Bayar --}}
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-3 items-center">
                            <div class="md:col-span-2 lg:col-span-5 flex items-center gap-2 min-w-0">
                                <span class="w-24 shrink-0 text-xs font-semibold whitespace-nowrap">Nominal</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <input aria-label="Nominal minimum" type="number" name="min_amount" value="{{ request('min_amount') }}" placeholder="Min Rp" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                <span class="shrink-0 text-slate-600 font-medium text-xs">s/d</span>
                                <input aria-label="Nominal maksimum" type="number" name="max_amount" value="{{ request('max_amount') }}" placeholder="Maks Rp" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                            </div>
                            <div class="md:col-span-1 lg:col-span-4 flex items-center gap-2 min-w-0">
                                <span class="w-24 shrink-0 text-xs font-semibold whitespace-nowrap">Channel Donasi</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter channel donasi" name="donor_channel_id" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="">Pilih Channel Donasi</option>
                                    @foreach($donorChannels as $dc)
                                        <option value="{{ $dc->id }}" {{ request('donor_channel_id') == $dc->id ? 'selected' : '' }}>{{ $dc->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="md:col-span-1 lg:col-span-3 flex items-center gap-2 min-w-0">
                                <span class="w-16 shrink-0 text-xs font-semibold whitespace-nowrap">Via Bayar</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter via bayar" name="payment_via_id" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="">Pilih Via Bayar</option>
                                    @foreach($paymentVias as $pv)
                                        <option value="{{ $pv->id }}" {{ request('payment_via_id') == $pv->id ? 'selected' : '' }}>{{ $pv->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        {{-- Row 3: PIC Prospek, Sumber Informasi, Kantor Layanan --}}
                        <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-12 gap-3 items-center">
                            <div class="lg:col-span-4 flex items-center gap-2 min-w-0">
                                <span class="w-24 shrink-0 text-xs font-semibold whitespace-nowrap">PIC Prospek</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter PIC prospek" name="pic_prospect" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="">Pilih PIC Prospek</option>
                                    @foreach($picUsers as $pu)
                                        <option value="{{ $pu->id }}" {{ (string) request('pic_prospect') === (string) $pu->id ? 'selected' : '' }}>{{ $pu->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="lg:col-span-4 flex items-center gap-2 min-w-0">
                                <span class="w-24 shrink-0 text-xs font-semibold whitespace-nowrap">Sumber Info</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <input aria-label="Filter sumber info" type="text" name="source_info" value="{{ request('source_info') }}" placeholder="Sumber Informasi" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                            </div>
                            <div class="lg:col-span-4 flex items-center gap-2 min-w-0">
                                <span class="w-24 shrink-0 text-xs font-semibold whitespace-nowrap">Kantor Layanan</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter kantor layanan" name="office_id" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="">Pilih Kantor Layanan</option>
                                    @foreach($offices as $ofc)
                                        <option value="{{ $ofc->id }}" {{ request('office_id') == $ofc->id ? 'selected' : '' }}>{{ $ofc->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        {{-- Row 4: Tgl Insert (Range) & Segmen (Expanded to prevent any overlap) --}}
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-3 items-center">
                            <div class="md:col-span-1 lg:col-span-7 flex items-center gap-2 min-w-0">
                                <span class="w-24 shrink-0 text-xs font-semibold whitespace-nowrap">Tgl Insert</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <input aria-label="Tanggal insert mulai" type="date" name="start_insert_date" value="{{ request('start_insert_date') }}" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                <span class="shrink-0 text-slate-600 font-medium text-xs">s/d</span>
                                <input aria-label="Tanggal insert akhir" type="date" name="end_insert_date" value="{{ request('end_insert_date') }}" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                            </div>
                            <div class="md:col-span-1 lg:col-span-5 flex items-center gap-2 min-w-0">
                                <span class="w-24 shrink-0 text-xs font-semibold whitespace-nowrap">Segmen</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <input aria-label="Filter segmen" type="text" name="segment" value="{{ request('segment') }}" placeholder="Segmen" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                            </div>
                        </div>

                    </div>
                </form>

            </div>

            {{-- Action Toolbar: Add, Edit, Print, Delete, Export, Import, Link Bukti Donasi --}}
            <div class="flex flex-wrap items-center gap-2 pt-1 pb-1">
                <button type="button" @click="showAddModal = true" class="bg-[#063f5c] hover:bg-[#04324a] text-white font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 shadow-xs transition-colors">
                    <i class="fa-solid fa-circle-plus"></i> Tambah Transaksi
                </button>

                <button type="button" 
                        @click="if(selectedItem) { openEdit(selectedItem); } else { alert('Pilih transaksi dari tabel terlebih dahulu.'); }" 
                        class="bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 transition-colors">
                    <i class="fa-solid fa-pen-to-square"></i> Edit
                </button>

                <button type="button" 
                        @click="if(selectedItem) { window.open('/admin/transactions/' + selectedItem.id + '/receipt', '_blank'); } else { alert('Pilih transaksi dari tabel terlebih dahulu.'); }" 
                        class="bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 transition-colors"
                        title="Cetak kwitansi dari 1 baris yang dipilih">
                    <i class="fa-solid fa-print"></i> Cetak Kwitansi
                </button>

                <a href="{{ route('admin.transactions.batch_receipt', request()->query()) }}" target="_blank" 
                   class="bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 transition-colors"
                   title="Download atau Cetak Semua Kwitansi Hasil Filter (atau Keseluruhan)">
                    <i class="fa-solid fa-file-invoice" aria-hidden="true"></i> Cetak Massal
                </a>

                <button type="button" 
                        @click="if(selectedId) { openDelete(selectedId, selectedTrxId); } else { alert('Pilih transaksi dari tabel terlebih dahulu.'); }" 
                        class="bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 transition-colors">
                    <i class="fa-solid fa-trash-can"></i> Hapus
                </button>

                @if(Auth::user()->isAdmin())
                <button type="button"
                        @click="openBulkDelete()"
                        class="bg-rose-700 hover:bg-rose-800 text-white font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 shadow-xs transition-colors cursor-pointer"
                        title="Hapus banyak transaksi terpilih atau sesuai filter (Khusus Super Admin)">
                    <i class="fa-solid fa-trash-can-arrow-up" aria-hidden="true"></i>
                    <span>Hapus Massal</span>
                    <span x-show="selectedIds.length > 0" x-cloak class="px-1.5 py-0.5 rounded-md bg-white/20 text-[11px] font-mono tabular-nums" x-text="selectedIds.length"></span>
                </button>
                @endif

                <a href="{{ route('admin.transactions.export', request()->query()) }}" class="bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 shadow-xs transition-colors">
                    <i class="fa-solid fa-file-excel text-emerald-700"></i> Export Excel
                </a>

                <button type="button" @click="showImportModal = true" class="bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 shadow-xs transition-colors">
                    <i class="fa-solid fa-file-import text-primary-600"></i> Import Data
                </button>

                <button type="button" 
                        @click="if(selectedItem) { window.open(selectedItem.public_receipt_url || ('/admin/transactions/' + selectedItem.id + '/receipt'), '_blank'); } else { alert('Pilih transaksi dari tabel terlebih dahulu.'); }" 
                        class="bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 transition-colors">
                    <i class="fa-solid fa-link" aria-hidden="true"></i> Link Bukti Donasi
                </button>
            </div>

            {{-- Table Transaksi Container --}}
            <div class="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs w-full">
                
                {{-- Horizontal Scrollable Wrapper --}}
                <div class="w-full overflow-x-auto overflow-y-hidden scrollbar-thin scrollbar-thumb-slate-300 scrollbar-track-slate-100">
                    <table class="w-full text-left border-collapse whitespace-nowrap min-w-[2400px]">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-slate-700 text-xs font-bold uppercase tracking-wider">
                                @if(Auth::user()->isAdmin())
                                    <th class="py-3.5 px-3 text-center w-11">
                                        <input type="checkbox"
                                               aria-label="Pilih semua transaksi di halaman ini"
                                               :checked="pageIds.length > 0 && selectedIds.length === pageIds.length"
                                               @change="toggleAllPage($event.target.checked)"
                                               class="w-4 h-4 rounded border-slate-400 text-[#063f5c] focus:ring-[#063f5c] cursor-pointer">
                                    </th>
                                @endif
                                <th class="py-3.5 px-4 text-center">No</th>
                                <th class="py-3.5 px-4">ID Transaksi</th>
                                <th class="py-3.5 px-4">ID Donatur</th>
                                <th class="py-3.5 px-4 text-center">Tgl Donasi</th>
                                <th class="py-3.5 px-4 text-center">Tgl Insert</th>
                                <th class="py-3.5 px-4 text-center">Tgl Konfirmasi</th>
                                <th class="py-3.5 px-4">Nama Lengkap</th>
                                <th class="py-3.5 px-4">No HP</th>
                                <th class="py-3.5 px-4">Email</th>
                                <th class="py-3.5 px-4">Kantor Layanan</th>
                                <th class="py-3.5 px-4">Segmen</th>
                                <th class="py-3.5 px-4">Profil</th>
                                <th class="py-3.5 px-4">Channel Donasi</th>
                                <th class="py-3.5 px-4">Rumpun Program</th>
                                <th class="py-3.5 px-4">Program Donasi</th>
                                <th class="py-3.5 px-4 text-center">Qty</th>
                                <th class="py-3.5 px-4 text-right">Nominal Donasi</th>
                                <th class="py-3.5 px-4">Via Bayar</th>
                                <th class="py-3.5 px-4">PIC Prospek</th>
                                <th class="py-3.5 px-4">Sumber Informasi</th>
                                <th class="py-3.5 px-4">No Kwitansi</th>
                                <th class="py-3.5 px-4 text-center">Link Kwitansi</th>
                                <th class="py-3.5 px-4 text-center">WA</th>
                                <th class="py-3.5 px-4">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody class="text-xs font-semibold text-slate-700 divide-y divide-slate-100">
                            @forelse($donations as $index => $trx)
                                @php
                                    $trxCode = $trx->transaction_id ?: ('TRX-' . str_pad($trx->id, 6, '0', STR_PAD_LEFT));
                                    $donorCode = $trx->user ? ($trx->user->donor_id ?: ('DNR-' . str_pad($trx->user->id, 5, '0', STR_PAD_LEFT))) : '-';
                                    $donorName = $trx->donor_name ?: ($trx->user ? $trx->user->name : 'Sahabat Donatur');
                                    $rawPhone = $trx->donor_phone ?: ($trx->user ? $trx->user->phone : '');

                                    // Format nomor HP ke format internasional WhatsApp (628...)
                                    $cleanPhone = preg_replace('/[^0-9]/', '', (string)$rawPhone);
                                    if (str_starts_with($cleanPhone, '0')) {
                                        $cleanPhone = '62' . substr($cleanPhone, 1);
                                    } elseif (str_starts_with($cleanPhone, '8')) {
                                        $cleanPhone = '62' . $cleanPhone;
                                    }

                                    $programTitle = $trx->campaign ? $trx->campaign->title : 'Program Donasi';
                                    $nominal = 'Rp ' . number_format($trx->amount ?: 0, 0, ',', '.');
                                    $viaBayar = $trx->payment_method ?: ($trx->paymentVia ? $trx->paymentVia->name : 'Transfer Bank');
                                    $kwitansiUrl = $trx->publicReceiptUrl();

                                    $waMessage = "Assalamu'alaikum Kak {$donorName}, mohon ijin perkenalkan saya Putri dari Customer Service Official😊🙏\n\n"
                                        . "Terima kasih atas kesediaan Kak {$donorName} berdonasi pada program {$programTitle} sebesar {$nominal} melalui {$viaBayar}.\n\n"
                                        . "Berikut Putri sertakan kwitansi donasi atas donasi tersebut:\n"
                                        . "{$kwitansiUrl}\n\n"
                                        . "Putri dan segenap teman-teman di Harapan Palestina mendo'akan Kak {$donorName} semoga diberi balasan kebaikan yang berlipat ganda, lancar berkah rezekinya serta selalu dalam keadaan sehat sekeluarga. Aamiin Allahumma Aamiin.🤲🏼😊";

                                    $waLink = $cleanPhone ? 'https://wa.me/' . $cleanPhone . '?text=' . rawurlencode($waMessage) : null;
                                @endphp
                                <tr @click="selectedItem = {{ json_encode($trx) }}; selectedId = {{ $trx->id }}; selectedTrxId = '{{ $trxCode }}'" 
                                    :class="selectedId === {{ $trx->id }} ? 'bg-primary-50/80 border-l-4 border-[#063f5c]' : 'hover:bg-slate-50/80'"
                                    class="cursor-pointer transition-colors">
                                    @if(Auth::user()->isAdmin())
                                        <td class="py-3.5 px-3 text-center" @click.stop>
                                            <input type="checkbox"
                                                   aria-label="Pilih transaksi {{ $trxCode }}"
                                                   :checked="selectedIds.includes({{ $trx->id }})"
                                                   @change="toggleRowSelection({{ $trx->id }})"
                                                   class="w-4 h-4 rounded border-slate-400 text-[#063f5c] focus:ring-[#063f5c] cursor-pointer">
                                        </td>
                                    @endif
                                    <td class="py-3.5 px-4 text-center font-mono text-slate-600">{{ $donations->firstItem() + $index }}</td>
                                    <td class="py-3.5 px-4 font-mono font-bold text-primary-700">{{ $trxCode }}</td>
                                    <td class="py-3.5 px-4 font-mono text-slate-600">{{ $donorCode }}</td>
                                    <td class="py-3.5 px-4 text-center font-mono text-slate-600">{{ $trx->donation_date ? $trx->donation_date->format('Y-m-d H:i:s') : ($trx->created_at ? $trx->created_at->format('Y-m-d H:i:s') : '-') }}</td>
                                    <td class="py-3.5 px-4 text-center font-mono text-slate-600">{{ $trx->created_at ? $trx->created_at->format('Y-m-d H:i:s') : '-' }}</td>
                                    <td class="py-3.5 px-4 text-center font-mono text-slate-600">{{ $trx->updated_at ? $trx->updated_at->format('Y-m-d') : ($trx->created_at ? $trx->created_at->format('Y-m-d') : '-') }}</td>
                                    <td class="py-3.5 px-4 font-bold text-slate-900">{{ $trx->donor_name ?: ($trx->user ? $trx->user->name : 'Hamba Allah') }}</td>
                                    <td class="py-3.5 px-4 font-mono text-slate-600">{{ $trx->donor_phone ?: ($trx->user ? $trx->user->phone : '-') }}</td>
                                    <td class="py-3.5 px-4 text-slate-600">{{ $trx->donor_email ?: ($trx->user ? $trx->user->email : '-') }}</td>
                                    <td class="py-3.5 px-4 text-slate-800">{{ $trx->user && $trx->user->office ? $trx->user->office->name : '-' }}</td>
                                    <td class="py-3.5 px-4 text-slate-600">{{ $trx->user ? ($trx->user->donor_segment ?: 'Umum') : 'Umum' }}</td>
                                    <td class="py-3.5 px-4 text-slate-600">{{ $trx->user ? ($trx->user->donor_profile ?: 'Individu') : 'Individu' }}</td>
                                    <td class="py-3.5 px-4 text-slate-600 font-medium">{{ $trx->donorChannel ? $trx->donorChannel->name : ($trx->source ?: 'Web') }}</td>
                                    <td class="py-3.5 px-4 text-slate-800">{{ $trx->campaign && $trx->campaign->group ? $trx->campaign->group->name : ($trx->campaign ? $trx->campaign->category : '-') }}</td>
                                    <td class="py-3.5 px-4 text-slate-900 font-medium">{{ $trx->campaign ? $trx->campaign->title : '-' }}</td>
                                    <td class="py-3.5 px-4 text-center font-mono font-bold text-slate-900">1</td>
                                    <td class="py-3.5 px-4 text-right font-black text-slate-900 font-mono">Rp {{ number_format($trx->amount ?: 0, 0, ',', '.') }}</td>
                                    <td class="py-3.5 px-4 text-slate-700">{{ $trx->payment_method ?: ($trx->paymentVia ? $trx->paymentVia->name : '-') }}</td>
                                    <td class="py-3.5 px-4 text-slate-600">{{ $trx->picUser ? $trx->picUser->name : ($trx->pic ?: '-') }}</td>
                                    <td class="py-3.5 px-4 text-slate-600">{{ $trx->source ?: ($trx->donorChannel ? $trx->donorChannel->name : 'Web') }}</td>
                                    <td class="py-3.5 px-4 font-mono text-slate-600">{{ $trx->receipt_no ?: ($trx->transaction_id ?: $trx->id) }}</td>
                                    <td class="py-3.5 px-4 text-center">
                                        <a href="{{ $trx->publicReceiptUrl() }}" target="_blank" class="inline-flex items-center gap-1 text-[#063f5c] hover:underline font-bold text-xs" @click.stop title="Lihat Kwitansi Digital">
                                            <i class="fa-solid fa-arrow-up-right-from-square text-[10px]" aria-hidden="true"></i> Lihat
                                        </a>
                                    </td>
                                    <td class="py-3.5 px-4 text-center">
                                        @if($cleanPhone)
                                            <a href="{{ $waLink }}" target="_blank" rel="noopener noreferrer" 
                                               class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-300 rounded-lg font-bold text-xs shadow-xs transition-all active:scale-95" 
                                               @click.stop 
                                               title="Kirim Kwitansi via WhatsApp ke {{ $rawPhone }}">
                                                <i class="fa-brands fa-whatsapp text-sm text-emerald-600" aria-hidden="true"></i>
                                                <span>WA</span>
                                            </a>
                                        @else
                                            <button type="button" 
                                                    @click.stop="alert('Nomor HP/WhatsApp donatur belum tercatat untuk transaksi ini.')" 
                                                    class="inline-flex items-center gap-1.5 px-2.5 py-1.5 bg-slate-100 text-slate-400 border border-slate-200 rounded-lg font-semibold text-xs cursor-not-allowed" 
                                                    title="Nomor WhatsApp belum tersedia">
                                                <i class="fa-brands fa-whatsapp text-sm text-slate-400" aria-hidden="true"></i>
                                                <span>No WA</span>
                                            </button>
                                        @endif
                                    </td>
                                    <td class="py-3.5 px-4 text-slate-600 italic max-w-xs truncate">{{ $trx->notes ?: ($trx->prayer ?: '-') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ Auth::user()->isAdmin() ? 25 : 24 }}" class="py-12 text-center text-slate-600 font-bold">Belum ada data transaksi. Silakan klik + Add untuk menambah transaksi baru.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($donations->hasPages())
                    <div class="p-4 border-t border-slate-100 bg-slate-50/50">
                        {{ $donations->links() }}
                    </div>
                @endif
            </div>

        </div>
    </div>

    {{-- Modal Add Transaksi --}}
    <div x-show="showAddModal" x-cloak @keydown.escape.window="showAddModal = false" role="dialog" aria-modal="true" aria-labelledby="add-trx-title" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60" @click="showAddModal = false"></div>
        <div class="relative z-10 bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl space-y-5">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h2 id="add-trx-title" class="text-base font-black text-slate-900 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-circle-plus text-primary-600"></i> Tambah Transaksi Donasi Baru
                </h2>
                <button type="button" @click="showAddModal = false" aria-label="Tutup modal tambah transaksi" class="w-11 h-11 inline-flex items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 text-lg"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form action="{{ route('admin.transactions.store') }}" method="POST" class="space-y-4 text-xs font-semibold text-slate-700">
                @csrf
                <div class="space-y-1">
                    <label for="add_trx_name">Nama Donatur <span class="text-rose-700">*</span></label>
                    <input id="add_trx_name" type="text" name="donor_name" required placeholder="Contoh: Ahmad Abdullah" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="add_trx_phone">No HP / WA Donatur</label>
                        <input id="add_trx_phone" type="text" name="donor_phone" placeholder="Contoh: 08123456789" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                    <div class="space-y-1">
                        <label for="add_trx_email">Email Donatur</label>
                        <input id="add_trx_email" type="email" name="donor_email" placeholder="Contoh: donatur@email.com" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="add_trx_amount">Nominal Donasi (Rp) <span class="text-rose-700">*</span></label>
                        <input id="add_trx_amount" type="number" name="amount" required min="1000" step="any" placeholder="Contoh: 50000" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                    <div class="space-y-1">
                        <label for="add_trx_date">Tgl Donasi <span class="text-rose-700">*</span></label>
                        <input id="add_trx_date" type="datetime-local" name="donation_date" value="{{ date('Y-m-d\TH:i') }}" required class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="add_trx_campaign">Program Donasi <span class="text-rose-700">*</span></label>
                        <select id="add_trx_campaign" name="campaign_id" required class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Program</option>
                            @foreach($programs as $prg)
                                <option value="{{ $prg->id }}">{{ $prg->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="add_trx_payment">Via Bayar</label>
                        <select id="add_trx_payment" name="payment_via_id" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Via Bayar</option>
                            @foreach($paymentVias as $pv)
                                <option value="{{ $pv->id }}">{{ $pv->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="space-y-1">
                        <label for="add_trx_status">Status Pembayaran</label>
                        <select id="add_trx_status" name="payment_status" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="Success">Success</option>
                            <option value="Pending">Pending</option>
                            <option value="Failed">Failed</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="add_trx_source">Sumber / Channel</label>
                        <input id="add_trx_source" type="text" name="source" placeholder="Web / Meta Ads" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                    <div class="space-y-1">
                        <label for="add_trx_pic">PIC</label>
                        <input id="add_trx_pic" type="text" name="pic" placeholder="Nama PIC" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                </div>
                <div class="space-y-1">
                    <label for="add_trx_notes">Keterangan / Doa</label>
                    <textarea id="add_trx_notes" name="notes" rows="2" placeholder="Catatan transaksi atau titipan doa donatur..." class="w-full border border-slate-300 rounded-xl p-3 focus:border-primary-600"></textarea>
                </div>
                <div class="flex justify-end gap-3 pt-3">
                    <button type="button" @click="showAddModal = false" class="px-5 py-2.5 min-h-[44px] rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 font-bold">Batal</button>
                    <button type="submit" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-[#063f5c] hover:bg-[#04324a] text-white font-bold shadow-xs">Simpan Transaksi</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Edit Transaksi --}}
    <div x-show="showEditModal" x-cloak @keydown.escape.window="showEditModal = false" role="dialog" aria-modal="true" aria-labelledby="edit-trx-title" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60" @click="showEditModal = false"></div>
        <div class="relative z-10 bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl space-y-5 max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h2 id="edit-trx-title" class="text-base font-black text-slate-900 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-pen-to-square text-primary-600"></i> Edit Data Transaksi
                </h2>
                <button type="button" @click="showEditModal = false" aria-label="Tutup modal edit transaksi" class="w-11 h-11 inline-flex items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 text-lg"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form :action="'{{ url('admin/transactions') }}/' + editData.id + '/update'" method="POST" class="space-y-4 text-xs font-semibold text-slate-700">
                @csrf
                @method('PUT')
                <div class="space-y-1">
                    <label for="edit_trx_name">Nama Donatur <span class="text-rose-700">*</span></label>
                    <input id="edit_trx_name" type="text" name="donor_name" x-model="editData.donor_name" required class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="edit_trx_phone">No HP / WA Donatur</label>
                        <input id="edit_trx_phone" type="text" name="donor_phone" x-model="editData.donor_phone" placeholder="Contoh: 08123456789" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                    <div class="space-y-1">
                        <label for="edit_trx_email">Email Donatur</label>
                        <input id="edit_trx_email" type="email" name="donor_email" x-model="editData.donor_email" placeholder="Contoh: donatur@email.com" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="edit_trx_amount">Nominal Donasi (Rp) <span class="text-rose-700">*</span></label>
                        <input id="edit_trx_amount" type="number" name="amount" x-model="editData.amount" required min="1000" step="any" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                    <div class="space-y-1">
                        <label for="edit_trx_date">Tgl Donasi <span class="text-rose-700">*</span></label>
                        <input id="edit_trx_date" type="datetime-local" name="donation_date" x-model="editData.donation_date" required class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="edit_trx_campaign">Program Donasi <span class="text-rose-700">*</span></label>
                        <select id="edit_trx_campaign" name="campaign_id" x-model="editData.campaign_id" required class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Program</option>
                            @foreach($programs as $prg)
                                <option value="{{ $prg->id }}">{{ $prg->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="edit_trx_payment">Via Bayar</label>
                        <select id="edit_trx_payment" name="payment_via_id" x-model="editData.payment_via_id" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Via Bayar</option>
                            @foreach($paymentVias as $pv)
                                <option value="{{ $pv->id }}">{{ $pv->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="space-y-1">
                        <label for="edit_trx_status">Status Pembayaran</label>
                        <select id="edit_trx_status" name="payment_status" x-model="editData.payment_status" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="Success">Success</option>
                            <option value="Pending">Pending</option>
                            <option value="Failed">Failed</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="edit_trx_source">Sumber / Channel</label>
                        <input id="edit_trx_source" type="text" name="source" x-model="editData.source" placeholder="Web / Meta Ads" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                    <div class="space-y-1">
                        <label for="edit_trx_pic">PIC</label>
                        <input id="edit_trx_pic" type="text" name="pic" x-model="editData.pic" placeholder="Nama PIC" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                </div>
                <div class="space-y-1">
                    <label for="edit_trx_notes">Keterangan / Doa</label>
                    <textarea id="edit_trx_notes" name="notes" x-model="editData.notes" rows="2" class="w-full border border-slate-300 rounded-xl p-3 focus:border-primary-600"></textarea>
                </div>
                <div class="flex justify-end gap-3 pt-3">
                    <button type="button" @click="showEditModal = false" class="px-5 py-2.5 min-h-[44px] rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 font-bold">Batal</button>
                    <button type="submit" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-[#063f5c] hover:bg-[#04324a] text-white font-bold shadow-xs">Perbarui Transaksi</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Delete Transaksi --}}
    <div x-show="showDeleteModal" x-cloak @keydown.escape.window="showDeleteModal = false" role="dialog" aria-modal="true" aria-labelledby="delete-trx-title" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60" @click="showDeleteModal = false"></div>
        <div class="relative z-10 bg-white rounded-3xl max-w-sm w-full p-6 shadow-2xl space-y-4 text-center">
            <div class="w-14 h-14 bg-rose-50 text-rose-700 rounded-full flex items-center justify-center text-2xl mx-auto">
                <i class="fa-solid fa-trash-can"></i>
            </div>
            <div class="space-y-1">
                <h2 id="delete-trx-title" class="text-base font-black text-slate-900">Konfirmasi Hapus</h2>
                <p class="text-xs text-slate-600 font-medium">Apakah Anda yakin ingin menghapus transaksi <span class="font-bold text-slate-900" x-text="selectedTrxId"></span>?</p>
            </div>
            <form :action="'{{ url('admin/transactions') }}/' + selectedId + '/delete'" method="POST" class="flex justify-center gap-3 pt-2">
                @csrf
                @method('DELETE')
                <button type="button" @click="showDeleteModal = false" class="px-5 py-2.5 min-h-[44px] rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 font-bold text-xs">Batal</button>
                <button type="submit" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-rose-700 hover:bg-rose-800 text-white font-bold text-xs shadow-md">Ya, Hapus Data</button>
            </form>
        </div>
    </div>

    @if(Auth::user()->isAdmin())
    {{-- Modal Hapus Massal Transaksi (Khusus Super Admin) --}}
    <div x-show="showBulkDeleteModal" x-cloak @keydown.escape.window="if (!bulkRunning) showBulkDeleteModal = false" role="dialog" aria-modal="true" aria-labelledby="bulk-delete-trx-title" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60" @click="if (!bulkRunning) showBulkDeleteModal = false"></div>
        <div class="relative z-10 bg-white border border-slate-200 rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-3">
                <div class="flex items-center gap-2.5">
                    <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-700 flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-trash-can-arrow-up" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h2 id="bulk-delete-trx-title" class="text-sm font-montserrat font-black text-slate-900 uppercase tracking-wider">Hapus Massal Transaksi</h2>
                        <p class="text-xs text-slate-600 font-medium">Akses khusus Super Admin</p>
                    </div>
                </div>
                <button type="button" @click="if (!bulkRunning) showBulkDeleteModal = false" aria-label="Tutup modal hapus massal" class="w-11 h-11 inline-flex items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 text-lg cursor-pointer">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>

            <div class="space-y-2.5 text-xs">
                <label class="flex items-start gap-3 p-3 rounded-xl border cursor-pointer transition-colors" :class="bulkMode === 'selected' ? 'bg-rose-50/70 border-rose-300' : 'bg-slate-50 border-slate-200 hover:bg-slate-100'">
                    <input type="radio" name="bulk_delete_mode" value="selected" x-model="bulkMode" :disabled="bulkRunning || selectedIds.length === 0" class="mt-0.5 text-rose-700 focus:ring-rose-700">
                    <div>
                        <span class="font-bold text-slate-900 block">Hapus Baris Terpilih (<span class="font-mono" x-text="selectedIds.length"></span> transaksi)</span>
                        <span class="text-slate-600">Menghapus transaksi yang Anda centang pada halaman tabel saat ini.</span>
                    </div>
                </label>

                <label class="flex items-start gap-3 p-3 rounded-xl border cursor-pointer transition-colors" :class="bulkMode === 'filtered' ? 'bg-rose-50/70 border-rose-300' : 'bg-slate-50 border-slate-200 hover:bg-slate-100'">
                    <input type="radio" name="bulk_delete_mode" value="filtered" x-model="bulkMode" :disabled="bulkRunning" class="mt-0.5 text-rose-700 focus:ring-rose-700">
                    <div>
                        <span class="font-bold text-slate-900 block">Hapus Semua Hasil Filter/Pencarian (<span class="font-mono" x-text="bulkFilterTotal.toLocaleString('id-ID')"></span> transaksi)</span>
                        <span class="text-slate-600">Menghapus bertahap seluruh data yang cocok dengan filter aktif (per 1.500 baris agar bebas timeout).</span>
                    </div>
                </label>
            </div>

            <div x-show="bulkMode === 'filtered'" class="space-y-1.5">
                <label for="bulk_delete_confirm_input" class="block text-xs font-bold text-slate-700">
                    Ketik <span class="font-mono text-rose-700">HAPUS</span> untuk melanjutkan:
                </label>
                <input id="bulk_delete_confirm_input" type="text" x-model="bulkConfirmText" :disabled="bulkRunning" autocomplete="off" placeholder="Ketik HAPUS" class="w-full min-h-[44px] border border-slate-300 rounded-xl px-4 py-2 text-xs font-bold text-slate-900 focus:border-rose-600 focus:ring-1 focus:ring-rose-600 outline-none">
            </div>

            <div x-show="bulkRunning" x-cloak class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                <div class="flex items-center justify-between text-xs">
                    <span class="font-bold text-slate-800" x-text="bulkStatusText"></span>
                    <span class="font-mono font-bold text-rose-700 tabular-nums" x-text="bulkProgressPct + '%'"></span>
                </div>
                <div class="w-full bg-slate-200 rounded-md h-2.5 overflow-hidden">
                    <div class="bg-rose-700 h-2.5 transition-all duration-200" :style="'width: ' + bulkProgressPct + '%'"></div>
                </div>
            </div>

            <div x-show="bulkError" x-cloak role="alert" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold" x-text="bulkError"></div>

            <div class="flex justify-end gap-2.5 pt-2">
                <button type="button" @click="if (!bulkRunning) showBulkDeleteModal = false" :disabled="bulkRunning" class="px-5 py-2.5 min-h-[44px] rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 disabled:opacity-50 font-bold text-xs cursor-pointer">Batal</button>
                <button type="button" @click="executeBulkDelete()" :disabled="bulkRunning" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-rose-700 hover:bg-rose-800 disabled:opacity-60 disabled:cursor-not-allowed text-white font-bold text-xs shadow-sm cursor-pointer">Ya, Hapus Massal</button>
            </div>
        </div>
    </div>
    @endif

    {{-- Modal Import CSV --}}
    <div x-show="showImportModal" x-cloak @keydown.escape.window="showImportModal = false" role="dialog" aria-modal="true" aria-labelledby="import-trx-title" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60" @click="showImportModal = false"></div>
        <div class="relative z-10 bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl space-y-4">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h2 id="import-trx-title" class="text-base font-black text-slate-900 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-file-import text-primary-600"></i> Import Data Transaksi (CSV)
                </h2>
                <button type="button" @click="showImportModal = false" aria-label="Tutup modal import transaksi" class="w-11 h-11 inline-flex items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 text-lg"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form action="{{ route('admin.transactions.import') }}" method="POST" enctype="multipart/form-data" class="space-y-4 text-xs font-semibold text-slate-700">
                @csrf
                <div class="space-y-1.5">
                    <label for="import_trx_file" class="block font-bold text-slate-800">Pilih File CSV (.csv)</label>
                    <input id="import_trx_file" type="file" name="file" accept=".csv,.txt" required class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px]">
                </div>

                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3.5 space-y-2 text-slate-600">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-slate-800">Format Kolom yang Didukung:</span>
                        <a href="{{ route('admin.transactions.template') }}" class="text-[#063f5c] hover:underline font-bold inline-flex items-center gap-1">
                            <i class="fa-solid fa-download"></i> Unduh Template CSV
                        </a>
                    </div>
                    <ul class="list-disc list-inside space-y-1 text-[11px] leading-relaxed">
                        <li><strong>Format Template CSV:</strong> ID Transaksi, Donatur, Nominal, Whatsapp, Email, Campaign, Program, Bank, Payment Status, Date &amp; Time, Sumber, PIC, Keterangan.</li>
                        <li>Mendukung alias header standar lain seperti <code>Nama Lengkap</code>, <code>No HP</code>, <code>Nominal Donasi</code>, <code>Program Donasi</code>, <code>Via Bayar</code>, <code>Tgl Donasi</code>.</li>
                        <li>Maksimal ukuran file 50 MB (mendukung 50.000+ baris transaksi sekaligus).</li>
                    </ul>
                </div>

                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" @click="showImportModal = false" class="px-5 py-2.5 min-h-[44px] rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 font-bold">Batal</button>
                    <button type="submit" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-[#063f5c] hover:bg-[#04324a] text-white font-bold shadow-xs inline-flex items-center gap-1.5">
                        <i class="fa-solid fa-cloud-arrow-up"></i> Upload &amp; Import
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
