@extends('layouts.app')

@section('content')
@php
    $pageIdsJson = $donors->pluck('id')->values()->all();
    $activeFiltersJson = request()->only([
        'search',
        'start_reg_date',
        'end_reg_date',
        'start_donation_date',
        'end_donation_date',
        'start_prospect_date',
        'end_prospect_date',
        'start_insert_date',
        'end_insert_date',
        'start_time',
        'end_time',
        'gender',
        'ever_donated',
        'ever_prospected',
        'profile',
        'segment',
        'min_nominal',
        'max_nominal',
        'last_program',
        'last_response',
        'last_via_bayar',
        'last_prospect_media',
        'pic_prospect',
        'city',
        'is_active',
        'office_id',
        'category',
        'has_phone',
        'has_email',
        'source_info',
        'rfm_last_90',
        'rfm_alltime',
        'badge',
    ]);
@endphp
<div class="container max-w-7xl mx-auto px-4 py-8" x-data="{
    showAdvanceSearch: true,
    showAddModal: false,
    showEditModal: false,
    showDeleteModal: false,
    showBulkDeleteModal: false,
    showSyncHarpaModal: false,
    showImportModal: false,
    showDetailModal: false,
    selectedItem: null,
    selectedId: null,
    selectedName: '',
    selectedIds: [],
    pageIds: {{ \Illuminate\Support\Js::from($pageIdsJson) }},
    bulkFilterTotal: {{ (int) $donors->total() }},
    bulkMode: 'filtered',
    bulkConfirmText: '',
    bulkRunning: false,
    bulkProgressPct: 0,
    bulkStatusText: '',
    bulkError: '',
    syncHarpaRunning: false,
    syncHarpaProgressPct: 0,
    syncHarpaStatusText: '',
    syncHarpaError: '',
    activeFilters: {{ \Illuminate\Support\Js::from($activeFiltersJson) }},
    openSyncHarpa() {
        this.syncHarpaError = '';
        this.syncHarpaProgressPct = 0;
        this.syncHarpaStatusText = '';
        this.showSyncHarpaModal = true;
    },
    async executeSyncHarpa() {
        if (this.syncHarpaRunning) return;
        this.syncHarpaRunning = true;
        this.syncHarpaError = '';
        this.syncHarpaProgressPct = 5;
        this.syncHarpaStatusText = 'Menyiapkan sinkronisasi bertahap dari Sistem Data Harpa...';

        let stage = 'tx';
        let offset = 0;
        let accAdded = 0;
        let accUpdated = 0;
        let accSkipped = 0;
        let accDonations = 0;
        let processedTotal = 0;
        const csrfToken = document.querySelector('meta[name=\'csrf-token\']')?.getAttribute('content') || '{{ csrf_token() }}';

        try {
            while (true) {
                const resp = await fetch('{{ route('admin.donors.sync_harpa') }}', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({
                        ajax: 1,
                        stage: stage,
                        offset: offset,
                        acc_added: accAdded,
                        acc_updated: accUpdated,
                        acc_skipped: accSkipped,
                        acc_donations: accDonations
                    })
                });
                const data = await resp.json();
                if (!resp.ok || data.status === 'ERROR') {
                    throw new Error(data.message || 'Gagal menyinkronkan data Harpa.');
                }

                accAdded += Number(data.added_donors || 0);
                accUpdated += Number(data.updated_donors || 0);
                accSkipped += Number(data.skipped_donors || 0);
                accDonations += Number(data.synced_donations || 0);
                processedTotal += Number(data.processed_now || 0);
                const grandTotal = Math.max(1, Number(data.total_tx || 0) + Number(data.total_orphans || 0));
                this.syncHarpaProgressPct = data.done ? 100 : Math.min(95, Math.max(8, Math.round((processedTotal / grandTotal) * 100)));
                this.syncHarpaStatusText = `Memproses ${processedTotal.toLocaleString('id-ID')} / ${grandTotal.toLocaleString('id-ID')} data (Ditambah: ${accAdded}, Diperbarui: ${accUpdated}, Dilewati: ${accSkipped})...`;

                if (data.done) {
                    window.location.reload();
                    return;
                }
                stage = data.stage;
                offset = Number(data.next_offset || 0);
            }
        } catch (err) {
            this.syncHarpaError = err.message || 'Terjadi kesalahan saat menyinkronkan data.';
            this.syncHarpaRunning = false;
        }
    },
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
            this.bulkError = 'Pilih minimal 1 donatur di tabel.';
            return;
        }
        if (this.bulkMode === 'filtered') {
            if (this.bulkFilterTotal <= 0) {
                this.bulkError = 'Tidak ada data donatur yang cocok dengan filter saat ini.';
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
            ? `Menghapus ${this.selectedIds.length} donatur terpilih...`
            : `Memulai hapus massal (${this.bulkFilterTotal.toLocaleString('id-ID')} data)...`;

        const csrfToken = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';
        const targetInitial = this.bulkMode === 'selected' ? this.selectedIds.length : Math.max(this.bulkFilterTotal, 1);
        let deletedAccum = 0;

        try {
            while (true) {
                const payload = this.bulkMode === 'selected'
                    ? { mode: 'selected', ids: this.selectedIds }
                    : Object.assign({ mode: 'filtered', confirm_text: 'HAPUS' }, this.activeFilters);

                const resp = await fetch('{{ route('admin.donors.bulk_delete') }}', {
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
                    throw new Error(data.message || 'Gagal menghapus data donatur massal.');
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
        name: '',
        email: '',
        phone: '',
        gender: '',
        office_id: '',
        pic_prospect_id: '',
        source_info: '',
        prospect_date: '',
        segment: '',
        address: ''
    },
    openEdit(item) {
        this.editData = {
            id: item.id,
            name: item.name ?? '',
            email: item.email ?? '',
            phone: item.phone ?? '',
            gender: item.gender ?? '',
            office_id: item.office_id ?? '',
            pic_prospect_id: item.pic_prospect_id ?? '',
            source_info: item.source_info ?? '',
            prospect_date: item.prospect_date ? String(item.prospect_date).slice(0, 10) : '',
            segment: item.segment ?? '',
            address: item.address ?? ''
        };
        this.showEditModal = true;
    },
    openDelete(id, name) {
        this.selectedId = id;
        this.selectedName = name;
        this.showDeleteModal = true;
    },
    openDetail(item) {
        this.selectedItem = item;
        this.showDetailModal = true;
    }
}">

    <div class="grid grid-cols-1 lg:grid-cols-[280px_1fr] gap-8 items-start min-w-0">

        {{-- Sidebar --}}
        <aside class="hidden lg:block space-y-5">
            @include('admin.sidebar', ['active' => 'donors_list'])
        </aside>

        {{-- Main Content Column (TerKunci min-w-0 agar tidak ikut ter-scroll ke samping) --}}
        <div class="space-y-6 min-w-0 overflow-hidden">

            {{-- Header Page Title & Subnav --}}
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="space-y-1">
                    <h1 class="text-2xl sm:text-3xl font-montserrat font-black text-slate-900 uppercase tracking-tight italic">
                        Daftar <span class="text-primary-600">Donatur Harpa</span>
                    </h1>
                    <div class="w-12 h-1 bg-primary-500 rounded-full"></div>
                </div>

                {{-- Segmented Pills Subnav --}}
                @include('admin.partials.transactions_subnav', ['active' => 'donors_list'])
            </div>

            {{-- Flash Messages --}}
            @if(session('success'))
                <div role="status" class="bg-white border border-slate-200 border-l-4 border-l-emerald-600 text-slate-800 px-4 py-3 rounded-xl text-xs font-medium flex items-center gap-3 shadow-xs">
                    <i class="fa-solid fa-circle-check text-emerald-600 text-sm shrink-0"></i>
                    <span class="font-semibold">{{ session('success') }}</span>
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

            {{-- Filter Container & Search Bar --}}
            <div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm space-y-4">
                
                <form action="{{ route('admin.donors_list') }}" method="GET" class="space-y-4">
                    
                    {{-- Row 1: Search Bar & Toggle Advance Search --}}
                    <div class="flex flex-wrap items-center gap-3">
                        <label for="donors_search" class="text-xs font-bold text-slate-700">Search :</label>
                        <input id="donors_search" type="text" name="search" value="{{ request('search') }}" 
                               placeholder="Nama Lengkap/ID/No HP/Email" 
                               class="flex-1 border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] text-xs font-medium focus:border-primary-600 focus:ring-1 focus:ring-primary-600 min-w-[240px]">
                        
                        <button type="submit" class="bg-white hover:border-[#063f5c] text-slate-800 hover:text-[#063f5c] border border-slate-300 font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 transition-colors">
                            <i class="fa-solid fa-magnifying-glass"></i> Search
                        </button>
                        
                        <button type="button" @click="showAdvanceSearch = !showAdvanceSearch" 
                                :aria-expanded="showAdvanceSearch"
                                class="min-h-[44px] bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 font-bold px-4 py-2 rounded-xl text-xs inline-flex items-center gap-1.5 transition-colors">
                            <i class="fa-solid fa-sliders" aria-hidden="true"></i> Advance Search
                        </button>
                    </div>

                    {{-- Advance Search Drawer (Form Filter Lengkap - Fixed Responsive Grid) --}}
                    <div x-show="showAdvanceSearch" x-collapse class="bg-slate-50 border border-slate-200 p-4 rounded-xl space-y-3 text-xs text-slate-700 shadow-inner">
                        
                        {{-- Row 1: Tgl Registrasi & Jenis Kelamin --}}
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-3 items-center">
                            <div class="md:col-span-1 lg:col-span-7 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">Tgl Registrasi</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <input aria-label="Tanggal registrasi mulai" type="date" name="start_reg_date" value="{{ request('start_reg_date') }}" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                <span class="shrink-0 text-slate-600 font-medium text-xs">s/d</span>
                                <input aria-label="Tanggal registrasi akhir" type="date" name="end_reg_date" value="{{ request('end_reg_date') }}" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                            </div>
                            <div class="md:col-span-1 lg:col-span-5 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">Jenis Kelamin</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter jenis kelamin" name="gender" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="All">All</option>
                                    <option value="L" {{ request('gender') === 'L' ? 'selected' : '' }}>Laki-Laki (L)</option>
                                    <option value="P" {{ request('gender') === 'P' ? 'selected' : '' }}>Perempuan (P)</option>
                                </select>
                            </div>
                        </div>

                        {{-- Row 2: Sudah Donasi & Segmen --}}
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-3 items-center">
                            <div class="md:col-span-1 lg:col-span-7 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">Sudah Donasi</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <input aria-label="Tanggal donasi mulai" type="date" name="start_donation_date" value="{{ request('start_donation_date') }}" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                <span class="shrink-0 text-slate-600 font-medium text-xs">s/d</span>
                                <input aria-label="Tanggal donasi akhir" type="date" name="end_donation_date" value="{{ request('end_donation_date') }}" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                            </div>
                            <div class="md:col-span-1 lg:col-span-5 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">Segmen</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <input aria-label="Filter segmen" type="text" name="segment" value="{{ request('segment') }}" placeholder="Segmen" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                            </div>
                        </div>

                        {{-- Row 3: Sudah Diprospek & Pernah Donasi --}}
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-3 items-center">
                            <div class="md:col-span-1 lg:col-span-7 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">Sudah Diprospek</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <input aria-label="Tanggal prospek mulai" type="date" name="start_prospect_date" value="{{ request('start_prospect_date') }}" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                <span class="shrink-0 text-slate-600 font-medium text-xs">s/d</span>
                                <input aria-label="Tanggal prospek akhir" type="date" name="end_prospect_date" value="{{ request('end_prospect_date') }}" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                            </div>
                            <div class="md:col-span-1 lg:col-span-5 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">Pernah Donasi</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter pernah donasi" name="ever_donated" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="All">All</option>
                                    <option value="Ya" {{ request('ever_donated') === 'Ya' ? 'selected' : '' }}>Ya</option>
                                    <option value="Tidak" {{ request('ever_donated') === 'Tidak' ? 'selected' : '' }}>Tidak</option>
                                </select>
                            </div>
                        </div>

                        {{-- Row 4: Profil & Pernah Diprospek --}}
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-3 items-center">
                            <div class="md:col-span-1 lg:col-span-7 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">Profil</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <input aria-label="Filter profil" type="text" name="profile" value="{{ request('profile') }}" placeholder="Aktif / Baru / Profil" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                            </div>
                            <div class="md:col-span-1 lg:col-span-5 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">Pernah Diprospek</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter pernah diprospek" name="ever_prospected" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="All">All</option>
                                    <option value="Ya" {{ request('ever_prospected') === 'Ya' ? 'selected' : '' }}>Ya</option>
                                    <option value="Tidak" {{ request('ever_prospected') === 'Tidak' ? 'selected' : '' }}>Tidak</option>
                                </select>
                            </div>
                        </div>

                        {{-- Row 5: Last Nominal, Last Program, Last Respon --}}
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-3 items-center">
                            <div class="md:col-span-2 lg:col-span-5 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">Last Nominal</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <input aria-label="Nominal minimum" type="number" name="min_nominal" value="{{ request('min_nominal') }}" placeholder="Min Rp" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                <span class="shrink-0 text-slate-600 font-medium text-xs">s/d</span>
                                <input aria-label="Nominal maksimum" type="number" name="max_nominal" value="{{ request('max_nominal') }}" placeholder="Maks Rp" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                            </div>
                            <div class="md:col-span-1 lg:col-span-4 flex items-center gap-2 min-w-0">
                                <span class="w-24 shrink-0 text-xs font-semibold whitespace-nowrap">Last Program</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter program terakhir" name="last_program" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="">Last Program Donasi</option>
                                    @foreach($campaigns as $camp)
                                        <option value="{{ $camp->id }}" {{ (string) request('last_program') === (string) $camp->id ? 'selected' : '' }}>{{ $camp->title }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="md:col-span-1 lg:col-span-3 flex items-center gap-2 min-w-0">
                                <span class="w-20 shrink-0 text-xs font-semibold whitespace-nowrap">Last Respon</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter respon terakhir" name="last_response" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="">Last Respon</option>
                                    @foreach($prospectResponses as $pr)
                                        <option value="{{ $pr->id }}" {{ (string) request('last_response') === (string) $pr->id ? 'selected' : '' }}>{{ $pr->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        {{-- Row 6: Last Waktu Donasi, Last Via Bayar, Last Media Prospek --}}
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-3 items-center">
                            <div class="md:col-span-2 lg:col-span-5 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">Last Waktu Donasi</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <input aria-label="Jam donasi mulai" type="time" name="start_time" value="{{ request('start_time') }}" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                <span class="shrink-0 text-slate-600 font-medium text-xs">s/d</span>
                                <input aria-label="Jam donasi akhir" type="time" name="end_time" value="{{ request('end_time') }}" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                            </div>
                            <div class="md:col-span-1 lg:col-span-4 flex items-center gap-2 min-w-0">
                                <span class="w-24 shrink-0 text-xs font-semibold whitespace-nowrap">Last Via Bayar</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter via bayar terakhir" name="last_via_bayar" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="">Last Via Bayar</option>
                                    @foreach($paymentVias as $pv)
                                        <option value="{{ $pv->id }}" {{ (string) request('last_via_bayar') === (string) $pv->id ? 'selected' : '' }}>{{ $pv->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="md:col-span-1 lg:col-span-3 flex items-center gap-2 min-w-0">
                                <span class="w-20 shrink-0 text-xs font-semibold whitespace-nowrap">Last Media</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter media prospek terakhir" name="last_prospect_media" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="">Last Media</option>
                                    @foreach($prospectMedia as $pm)
                                        <option value="{{ $pm->id }}" {{ (string) request('last_prospect_media') === (string) $pm->id ? 'selected' : '' }}>{{ $pm->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        {{-- Row 7: Ada No HP, Ada Email, Sumber Informasi --}}
                        <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-12 gap-3 items-center">
                            <div class="lg:col-span-4 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">Ada No HP</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter kepemilikan nomor HP" name="has_phone" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="All">All</option>
                                    <option value="Ya" {{ request('has_phone') === 'Ya' ? 'selected' : '' }}>Ya</option>
                                    <option value="Tidak" {{ request('has_phone') === 'Tidak' ? 'selected' : '' }}>Tidak</option>
                                </select>
                            </div>
                            <div class="lg:col-span-4 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">Ada Email</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter kepemilikan email" name="has_email" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="All">All</option>
                                    <option value="Ya" {{ request('has_email') === 'Ya' ? 'selected' : '' }}>Ya</option>
                                    <option value="Tidak" {{ request('has_email') === 'Tidak' ? 'selected' : '' }}>Tidak</option>
                                </select>
                            </div>
                            <div class="lg:col-span-4 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">Sumber Info</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <input aria-label="Filter sumber info" type="text" name="source_info" value="{{ request('source_info') }}" placeholder="Sumber Informasi" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                            </div>
                        </div>

                        {{-- Row 8: PIC Prospek, Kota / Kab, Aktif --}}
                        <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-12 gap-3 items-center">
                            <div class="lg:col-span-4 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">PIC Prospek</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter PIC prospek" name="pic_prospect" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="">PIC Prospek</option>
                                    @foreach($picUsers as $pu)
                                        <option value="{{ $pu->id }}" {{ (string) request('pic_prospect') === (string) $pu->id ? 'selected' : '' }}>{{ $pu->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="lg:col-span-4 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">Kota / Kab</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <input aria-label="Filter kota atau kabupaten" type="text" name="city" value="{{ request('city') }}" placeholder="Kota / Kab" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                            </div>
                            <div class="lg:col-span-4 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">Aktif</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter status aktif" name="is_active" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="All">All</option>
                                    <option value="Ya" {{ request('is_active') === 'Ya' ? 'selected' : '' }}>Ya</option>
                                    <option value="Tidak" {{ request('is_active') === 'Tidak' ? 'selected' : '' }}>Tidak</option>
                                </select>
                            </div>
                        </div>

                        {{-- Row 9: Kantor Layanan, Kategori, Badge --}}
                        <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-12 gap-3 items-center">
                            <div class="lg:col-span-4 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">Kantor Layanan</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter kantor layanan" name="office_id" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="">Pilih Kantor Layanan</option>
                                    @foreach($offices as $ofc)
                                        <option value="{{ $ofc->id }}" {{ (string) request('office_id') === (string) $ofc->id ? 'selected' : '' }}>{{ $ofc->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="lg:col-span-4 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">Kategori</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter kategori" name="category" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="All">All</option>
                                    @foreach($programGroups as $pg)
                                        <option value="{{ $pg->id }}" {{ (string) request('category') === (string) $pg->id ? 'selected' : '' }}>{{ $pg->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="lg:col-span-4 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">Badge</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter badge" name="badge" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="All">All</option>
                                    @foreach($donorBadges as $bd)
                                        <option value="{{ $bd->name }}" {{ request('badge') === $bd->name ? 'selected' : '' }}>{{ $bd->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        {{-- Row 10: Tgl Insert (Range), RFM Last 90 Days, RFM All Time --}}
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-3 items-center">
                            <div class="md:col-span-2 lg:col-span-6 flex items-center gap-2 min-w-0">
                                <span class="w-28 shrink-0 text-xs font-semibold whitespace-nowrap">Tgl Insert</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <input aria-label="Tanggal insert mulai" type="date" name="start_insert_date" value="{{ request('start_insert_date') }}" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                <span class="shrink-0 text-slate-600 font-medium text-xs">s/d</span>
                                <input aria-label="Tanggal insert akhir" type="date" name="end_insert_date" value="{{ request('end_insert_date') }}" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                            </div>
                            <div class="md:col-span-1 lg:col-span-3 flex items-center gap-2 min-w-0">
                                <span class="w-20 shrink-0 text-xs font-semibold whitespace-nowrap">RFM 90D</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter RFM 90 hari" name="rfm_last_90" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="All">All</option>
                                    @foreach(['Champions', 'Loyal Donors', 'Potential Loyalist', 'Recent Donors', 'At Risk', 'Hibernating', 'Lost'] as $segOpt)
                                        <option value="{{ $segOpt }}" {{ request('rfm_last_90') === $segOpt ? 'selected' : '' }}>{{ $segOpt }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="md:col-span-1 lg:col-span-3 flex items-center gap-2 min-w-0">
                                <span class="w-20 shrink-0 text-xs font-semibold whitespace-nowrap">RFM All</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter RFM sepanjang waktu" name="rfm_alltime" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="All">All</option>
                                    @foreach(['Champions', 'Loyal Donors', 'Potential Loyalist', 'Recent Donors', 'At Risk', 'Hibernating', 'Lost'] as $segOpt)
                                        <option value="{{ $segOpt }}" {{ request('rfm_alltime') === $segOpt ? 'selected' : '' }}>{{ $segOpt }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                    </div>
                </form>

            </div>

            {{-- Action Toolbar: Add, Edit, Delete, Export, Import, Detail Data --}}
            <div class="flex flex-wrap items-center gap-2 pt-1 pb-1">
                <button type="button" @click="showAddModal = true" class="bg-[#063f5c] hover:bg-[#04324a] text-white font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 shadow-xs transition-colors">
                    <i class="fa-solid fa-circle-plus"></i> Tambah Donatur
                </button>

                @if(Auth::user()->canUploadManageDonorData())
                <button type="button"
                        @click="if(selectedItem) { openEdit(selectedItem); } else { alert('Pilih donatur dari tabel terlebih dahulu.'); }"
                        class="bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 transition-colors cursor-pointer">
                    <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Edit
                </button>

                <button type="button"
                        @click="if(selectedId) { openDelete(selectedId, selectedName); } else { alert('Pilih donatur dari tabel terlebih dahulu.'); }"
                        class="bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 transition-colors cursor-pointer">
                    <i class="fa-solid fa-trash-can" aria-hidden="true"></i> Hapus
                </button>
                @endif

                @if(Auth::user()->isAdmin())
                <button type="button"
                        @click="openBulkDelete()"
                        class="bg-rose-700 hover:bg-rose-800 text-white font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 shadow-xs transition-colors cursor-pointer"
                        title="Hapus banyak donatur terpilih atau sesuai filter (Khusus Super Admin)">
                    <i class="fa-solid fa-trash-can-arrow-up" aria-hidden="true"></i>
                    <span>Hapus Massal</span>
                    <span x-show="selectedIds.length > 0" x-cloak class="px-1.5 py-0.5 rounded-md bg-white/20 text-[11px] font-mono tabular-nums" x-text="selectedIds.length"></span>
                </button>
                @endif

                @if(Auth::user()->canDownloadDonorData())
                <a href="{{ route('admin.donors.export', request()->query()) }}" class="bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 shadow-xs transition-colors cursor-pointer">
                    <i class="fa-solid fa-file-excel text-emerald-700" aria-hidden="true"></i> Export Excel
                </a>
                @endif

                <a href="{{ route('admin.donors.batch_receipt', request()->query()) }}" target="_blank"
                   class="bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 transition-colors cursor-pointer"
                   title="Download atau Cetak Semua Kwitansi Donatur Hasil Filter (atau Keseluruhan)">
                    <i class="fa-solid fa-file-invoice" aria-hidden="true"></i> Cetak Kwitansi Massal
                </a>

                @if(Auth::user()->canUploadManageDonorData())
                <button type="button" @click="showImportModal = true" class="bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 shadow-xs transition-colors cursor-pointer">
                    <i class="fa-solid fa-file-import text-primary-600" aria-hidden="true"></i> Import Data
                </button>
                @endif

                @if(Auth::user()->isAdmin())
                <button type="button"
                        @click="openSyncHarpa()"
                        class="bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-300 font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 shadow-xs transition-colors cursor-pointer"
                        title="Tarik dan sinkronkan donatur dari Sistem Data Harpa ke List Donatur (Khusus Super Admin, POST)">
                    <i class="fa-solid fa-arrows-rotate text-amber-700" aria-hidden="true"></i> Sinkronkan Data Harpa
                </button>
                @endif

                <button type="button" 
                        @click="if(selectedItem) { openDetail(selectedItem); } else { alert('Pilih donatur dari tabel terlebih dahulu.'); }" 
                        class="bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 transition-colors">
                    <i class="fa-solid fa-circle-info"></i> Detail Data
                </button>
            </div>

            {{-- Table Donatur Container --}}
            <div class="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs w-full">
                
                {{-- Horizontal Scrollable Wrapper --}}
                <div class="w-full overflow-x-auto overflow-y-hidden scrollbar-thin scrollbar-thumb-slate-300 scrollbar-track-slate-100">
                    <table class="w-full text-left border-collapse whitespace-nowrap min-w-[2400px]">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-slate-700 text-xs font-bold uppercase tracking-wider">
                                @if(Auth::user()->isAdmin())
                                    <th class="py-3.5 px-3 text-center w-11">
                                        <input type="checkbox"
                                               aria-label="Pilih semua donatur di halaman ini"
                                               :checked="pageIds.length > 0 && selectedIds.length === pageIds.length"
                                               @change="toggleAllPage($event.target.checked)"
                                               class="w-4 h-4 rounded border-slate-400 text-[#063f5c] focus:ring-[#063f5c] cursor-pointer">
                                    </th>
                                @endif
                                <th class="py-3.5 px-4 text-center">No</th>
                                <th class="py-3.5 px-4">ID Donatur</th>
                                <th class="py-3.5 px-4">Nama Lengkap</th>
                                <th class="py-3.5 px-4 text-center">Jenis Kelamin</th>
                                <th class="py-3.5 px-4">No HP</th>
                                <th class="py-3.5 px-4">Email</th>
                                <th class="py-3.5 px-4">Kantor Layanan</th>
                                <th class="py-3.5 px-4">Segmen</th>
                                <th class="py-3.5 px-4">Profil</th>
                                <th class="py-3.5 px-4">RFM Last 90 Days</th>
                                <th class="py-3.5 px-4">RFM All Time</th>
                                <th class="py-3.5 px-4">Kategori</th>
                                <th class="py-3.5 px-4">Badge</th>
                                <th class="py-3.5 px-4 text-center">Total Transaksi</th>
                                <th class="py-3.5 px-4 text-right">Total Nominal</th>
                                <th class="py-3.5 px-4 text-center">Tgl Registrasi</th>
                                <th class="py-3.5 px-4 text-center">Tgl Insert</th>
                                <th class="py-3.5 px-4 text-center bg-slate-100 border-l border-r border-slate-200">Aksi</th>
                                <th class="py-3.5 px-4">PIC Prospek</th>
                                <th class="py-3.5 px-4">Sumber Informasi</th>
                                <th class="py-3.5 px-4 text-center">Tgl Terakhir Donasi</th>
                                <th class="py-3.5 px-4">Program Terakhir Donasi</th>
                                <th class="py-3.5 px-4 text-right">Nominal Terakhir Donasi</th>
                                <th class="py-3.5 px-4">Via Bayar Terakhir</th>
                                <th class="py-3.5 px-4 text-center">Tgl Prospek Terakhir</th>
                                <th class="py-3.5 px-4">Media Prospek Terakhir</th>
                                <th class="py-3.5 px-4">Respon Prospek Terakhir</th>
                            </tr>
                        </thead>
                        <tbody class="text-xs font-semibold text-slate-700 divide-y divide-slate-100">
                            @forelse($donors as $index => $donor)
                                @php
                                    $phoneClean = preg_replace('/[^0-9]/', '', $donor->phone ?: '');
                                    if (!empty($phoneClean) && str_starts_with($phoneClean, '0')) {
                                        $phoneClean = '62' . substr($phoneClean, 1);
                                    }
                                    $waMsg = urlencode("Assalamu'alaikum warahmatullahi wabarakatuh, Kak " . $donor->name);
                                    $waUrl = !empty($phoneClean) ? "https://api.whatsapp.com/send?phone={$phoneClean}&text={$waMsg}" : null;
                                    $donorCode = '022607' . str_pad($donor->id, 8, '0', STR_PAD_LEFT);
                                @endphp
                                <tr @click="selectedItem = {{ json_encode($donor) }}; selectedId = {{ $donor->id }}; selectedName = '{{ addslashes($donor->name) }}'" 
                                    :class="selectedId === {{ $donor->id }} ? 'bg-primary-50 ring-1 ring-inset ring-primary-200' : 'hover:bg-slate-50/80'"
                                    class="cursor-pointer transition-colors">
                                    @if(Auth::user()->isAdmin())
                                        <td class="py-3.5 px-3 text-center" @click.stop>
                                            <input type="checkbox"
                                                   aria-label="Pilih donatur {{ $donor->name }}"
                                                   :checked="selectedIds.includes({{ $donor->id }})"
                                                   @change="toggleRowSelection({{ $donor->id }})"
                                                   class="w-4 h-4 rounded border-slate-400 text-[#063f5c] focus:ring-[#063f5c] cursor-pointer">
                                        </td>
                                    @endif
                                    <td class="py-3.5 px-4 text-center font-mono text-slate-600">{{ $donors->firstItem() + $index }}</td>
                                    <td class="py-3.5 px-4 font-mono font-bold text-emerald-700">{{ $donorCode }}</td>
                                    <td class="py-3.5 px-4 font-bold text-slate-900">{{ $donor->name }}</td>
                                    <td class="py-3.5 px-4 text-center font-bold whitespace-nowrap">
                                        @if($donor->gender === 'L')
                                            <span class="text-[#063f5c] font-black text-xs">L</span>
                                        @elseif($donor->gender === 'P')
                                            <span class="text-rose-700 font-black text-xs">P</span>
                                        @else
                                            <span class="text-slate-600">-</span>
                                        @endif
                                    </td>
                                    <td class="py-3.5 px-4 font-mono text-slate-600">{{ $donor->phone ?: '-' }}</td>
                                    <td class="py-3.5 px-4 text-slate-600">{{ $donor->email ?: '-' }}</td>
                                    <td class="py-3.5 px-4 text-slate-800">{{ $donor->office ? $donor->office->name : '-' }}</td>
                                    <td class="py-3.5 px-4 text-slate-600">{{ $donor->segment ?: '-' }}</td>
                                    @php
                                        $donorSuccessFreq = (int) ($donor->success_donations_count ?? $donor->donations_count ?? 0);
                                        $donorAktifMin = (int) ($thAktifFreq ?? 1);
                                        $donorLoyalMin = (int) ($thLoyalFreq ?? 3);
                                        $donorKat = $donorSuccessFreq >= $donorLoyalMin ? 'LOYAL' : ($donorSuccessFreq >= $donorAktifMin ? 'AKTIF' : 'BARU');
                                    @endphp
                                    <td class="py-3.5 px-4 text-slate-600">{{ $donorSuccessFreq >= $donorAktifMin ? 'Aktif' : 'Baru' }}</td>
                                    <td class="py-3.5 px-4 whitespace-nowrap">
                                        <span class="inline-block whitespace-nowrap text-amber-800 text-xs font-bold">
                                            {{ $donor->rfm_alltime ?: 'POTENTIAL' }}
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-4 whitespace-nowrap">
                                        <span class="inline-block whitespace-nowrap text-emerald-700 text-xs font-bold">
                                            {{ $donor->rfm_alltime ?: 'POTENTIAL' }}
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-4 text-slate-700 font-bold">{{ $donorKat }}</td>
                                    <td class="py-3.5 px-4 whitespace-nowrap">
                                        @php
                                            $resolvedBadge = \App\Models\DonorBadge::resolveForStats(
                                                (float) ($donor->donations_sum_amount ?? 0),
                                                (int) ($donor->success_donations_count ?? $donor->donations_count ?? 0),
                                                $donorBadges
                                            );
                                        @endphp
                                        @if($resolvedBadge)
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full border text-[11px] font-black uppercase tracking-wider {{ $resolvedBadge->pillClasses() }}">
                                                <i class="{{ $resolvedBadge->icon ?: 'fa-solid fa-medal' }}" aria-hidden="true"></i>
                                                {{ $resolvedBadge->name }}
                                            </span>
                                        @else
                                            <span class="text-slate-500 text-xs font-semibold">-</span>
                                        @endif
                                    </td>
                                    <td class="py-3.5 px-4 text-center font-mono font-bold text-slate-900">{{ number_format($donor->donations_count ?? 0) }}</td>
                                    <td class="py-3.5 px-4 text-right font-black text-emerald-700">Rp {{ number_format($donor->donations_sum_amount ?: 0, 0, ',', '.') }}</td>
                                    <td class="py-3.5 px-4 text-center font-mono text-slate-600">{{ $donor->created_at ? $donor->created_at->format('Y-m-d') : '-' }}</td>
                                    <td class="py-3.5 px-4 text-center font-mono text-slate-600">{{ $donor->created_at ? $donor->created_at->format('Y-m-d H:i') : '-' }}</td>
                                    
                                    {{-- ACTION COLUMN WITH BOTH WHATSAPP & PRINT RECEIPT ICONS --}}
                                    <td class="py-3.5 px-4 text-center bg-slate-50">
                                        <div class="flex items-center justify-center gap-2" @click.stop>
                                            {{-- 1. WhatsApp Direct Chat Icon --}}
                                            @if($waUrl)
                                                <a href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer"
                                                   aria-label="Kirim pesan WhatsApp ke {{ $donor->name }}"
                                                   class="inline-flex items-center justify-center w-11 h-11 bg-emerald-700 hover:bg-emerald-800 text-white rounded-full shadow-sm transition-colors" 
                                                   title="Kirim Pesan WhatsApp">
                                                    <i class="fa-brands fa-whatsapp text-sm" aria-hidden="true"></i>
                                                </a>
                                            @else
                                                <span class="inline-flex items-center justify-center w-11 h-11 bg-slate-200 text-slate-600 rounded-full cursor-not-allowed" title="No WA Tidak Tersedia">
                                                    <i class="fa-brands fa-whatsapp text-sm" aria-hidden="true"></i>
                                                </span>
                                            @endif

                                            {{-- 2. Print Receipt Icon --}}
                                            <a href="{{ route('admin.donors.receipt', $donor->id) }}" target="_blank" rel="noopener noreferrer"
                                               aria-label="Cetak bukti donasi {{ $donor->name }}"
                                               class="inline-flex items-center justify-center w-11 h-11 bg-sky-50 hover:bg-sky-100 text-sky-700 border border-slate-700 rounded-lg shadow-sm transition-colors" 
                                               title="Cetak Bukti Donasi">
                                                <i class="fa-solid fa-print text-xs" aria-hidden="true"></i>
                                            </a>
                                        </div>
                                    </td>

                                    <td class="py-3.5 px-4 text-slate-600">{{ $donor->picProspect ? $donor->picProspect->name : '-' }}</td>
                                    <td class="py-3.5 px-4 text-slate-600">{{ $donor->source_info ?: 'WEB' }}</td>
                                    <td class="py-3.5 px-4 text-center font-mono text-slate-600">
                                        {{ $donor->latestDonation ? ($donor->latestDonation->donation_date ? \Carbon\Carbon::parse($donor->latestDonation->donation_date)->format('Y-m-d H:i') : $donor->latestDonation->created_at->format('Y-m-d H:i')) : '-' }}
                                    </td>
                                    <td class="py-3.5 px-4 text-slate-800 font-medium">
                                        {{ $donor->latestDonation && $donor->latestDonation->campaign ? $donor->latestDonation->campaign->title : '-' }}
                                    </td>
                                    <td class="py-3.5 px-4 text-right font-black text-slate-900">
                                        {{ $donor->latestDonation ? 'Rp ' . number_format($donor->latestDonation->amount, 0, ',', '.') : '-' }}
                                    </td>
                                    <td class="py-3.5 px-4 text-slate-600">
                                        {{ $donor->latestDonation ? ($donor->latestDonation->paymentVia ? $donor->latestDonation->paymentVia->name : ($donor->latestDonation->payment_method ?: '-')) : '-' }}
                                    </td>
                                    <td class="py-3.5 px-4 text-center text-slate-600">
                                        {{ $donor->prospect_date ? \Carbon\Carbon::parse($donor->prospect_date)->format('Y-m-d') : '-' }}
                                    </td>
                                    <td class="py-3.5 px-4 text-slate-600">
                                        {{ $donor->lastProspectMedia ? $donor->lastProspectMedia->name : '-' }}
                                    </td>
                                    <td class="py-3.5 px-4 text-slate-600">
                                        {{ $donor->latestConvertedProspect && $donor->latestConvertedProspect->masterResponse ? $donor->latestConvertedProspect->masterResponse->name : '-' }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ Auth::user()->isAdmin() ? 28 : 27 }}" class="py-12 text-center text-slate-600 font-bold">Belum ada data donatur. Silakan klik + Add untuk menambah data baru.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($donors->hasPages())
                    <div class="p-4 border-t border-slate-100 bg-slate-50/50">
                        {{ $donors->links() }}
                    </div>
                @endif
            </div>

        </div>
    </div>

    {{-- Modal Add Donatur --}}
    <div x-show="showAddModal" x-cloak @keydown.escape.window="showAddModal = false" role="dialog" aria-modal="true" aria-labelledby="add-donor-title" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60" @click="showAddModal = false"></div>
        <div class="relative z-10 bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl space-y-5">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h2 id="add-donor-title" class="text-base font-black text-slate-900 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-user-plus text-emerald-700"></i> Tambah Data Donatur Baru
                </h2>
                <button type="button" @click="showAddModal = false" aria-label="Tutup modal tambah donatur" class="w-11 h-11 inline-flex items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 text-lg"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form action="{{ route('admin.donors.store') }}" method="POST" class="space-y-4 text-xs font-semibold text-slate-700">
                @csrf
                <div class="space-y-1">
                    <label for="add_donor_name">Nama Lengkap Donatur <span class="text-rose-700">*</span></label>
                    <input id="add_donor_name" type="text" name="name" required class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="add_donor_phone">No HP / WA</label>
                        <input id="add_donor_phone" type="text" name="phone" placeholder="Contoh: 08123456789" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                    <div class="space-y-1">
                        <label for="add_donor_gender">Jenis Kelamin</label>
                        <select id="add_donor_gender" name="gender" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Jenis Kelamin</option>
                            <option value="L">Laki-Laki</option>
                            <option value="P">Perempuan</option>
                        </select>
                    </div>
                </div>
                <div class="space-y-1">
                    <label for="add_donor_email">Email Donatur</label>
                    <input id="add_donor_email" type="email" name="email" placeholder="Kosongkan jika tidak ada" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="add_donor_office">Kantor Layanan</label>
                        <select id="add_donor_office" name="office_id" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Kantor Layanan</option>
                            @foreach($offices as $ofc)
                                <option value="{{ $ofc->id }}">{{ $ofc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="add_donor_segment">Segmen</label>
                        <input id="add_donor_segment" type="text" name="segment" placeholder="Digital/Web" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="add_donor_pic">PIC Prospek</label>
                        <select id="add_donor_pic" name="pic_prospect_id" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih PIC Prospek</option>
                            @foreach($picUsers as $pic)
                                <option value="{{ $pic->id }}">{{ $pic->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="add_donor_source">Sumber Informasi</label>
                        <input id="add_donor_source" type="text" name="source_info" placeholder="Contoh: WEB, Meta Ads" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                </div>
                <div class="space-y-1">
                    <label for="add_donor_address">Alamat Lengkap</label>
                    <textarea id="add_donor_address" name="address" rows="2" class="w-full border border-slate-300 rounded-xl p-3 focus:border-primary-600"></textarea>
                </div>
                <div class="flex justify-end gap-3 pt-3">
                    <button type="button" @click="showAddModal = false" class="px-5 py-2.5 min-h-[44px] rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 font-bold">Batal</button>
                    <button type="submit" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-[#063f5c] hover:bg-[#04324a] text-white font-bold shadow-xs">Simpan Donatur</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Edit Donatur --}}
    <div x-show="showEditModal" x-cloak @keydown.escape.window="showEditModal = false" role="dialog" aria-modal="true" aria-labelledby="edit-donor-title" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60" @click="showEditModal = false"></div>
        <div class="relative z-10 bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl space-y-5">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h2 id="edit-donor-title" class="text-base font-black text-slate-900 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-pen-to-square text-primary-600"></i> Edit Data Donatur
                </h2>
                <button type="button" @click="showEditModal = false" aria-label="Tutup modal edit donatur" class="w-11 h-11 inline-flex items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 text-lg"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form :action="'{{ url('admin/donors') }}/' + editData.id + '/update'" method="POST" class="space-y-4 text-xs font-semibold text-slate-700">
                @csrf
                @method('PUT')
                <div class="space-y-1">
                    <label for="edit_donor_name">Nama Lengkap Donatur <span class="text-rose-700">*</span></label>
                    <input id="edit_donor_name" type="text" name="name" x-model="editData.name" required class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="edit_donor_phone">No HP / WA</label>
                        <input id="edit_donor_phone" type="text" name="phone" x-model="editData.phone" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                    <div class="space-y-1">
                        <label for="edit_donor_gender">Jenis Kelamin</label>
                        <select id="edit_donor_gender" name="gender" x-model="editData.gender" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Jenis Kelamin</option>
                            <option value="L">Laki-Laki</option>
                            <option value="P">Perempuan</option>
                        </select>
                    </div>
                </div>
                <div class="space-y-1">
                    <label for="edit_donor_email">Email Donatur</label>
                    <input id="edit_donor_email" type="email" name="email" x-model="editData.email" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="edit_donor_office">Kantor Layanan</label>
                        <select id="edit_donor_office" name="office_id" x-model="editData.office_id" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Kantor Layanan</option>
                            @foreach($offices as $ofc)
                                <option value="{{ $ofc->id }}">{{ $ofc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="edit_donor_segment">Segmen</label>
                        <input id="edit_donor_segment" type="text" name="segment" x-model="editData.segment" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="space-y-1">
                        <label for="edit_donor_pic">PIC Prospek</label>
                        <select id="edit_donor_pic" name="pic_prospect_id" x-model="editData.pic_prospect_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih PIC Prospek</option>
                            @foreach($picUsers as $pic)
                                <option value="{{ $pic->id }}">{{ $pic->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="edit_donor_source">Sumber Informasi</label>
                        <input id="edit_donor_source" type="text" name="source_info" x-model="editData.source_info" placeholder="WEB / Meta Ads" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                    <div class="space-y-1">
                        <label for="edit_donor_prospect_date">Tgl Prospek</label>
                        <input id="edit_donor_prospect_date" type="date" name="prospect_date" x-model="editData.prospect_date" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                </div>
                <div class="space-y-1">
                    <label for="edit_donor_address">Alamat Lengkap</label>
                    <textarea id="edit_donor_address" name="address" x-model="editData.address" rows="2" class="w-full border border-slate-300 rounded-xl p-3 focus:border-primary-600"></textarea>
                </div>
                <div class="flex justify-end gap-3 pt-3">
                    <button type="button" @click="showEditModal = false" class="px-5 py-2.5 min-h-[44px] rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 font-bold">Batal</button>
                    <button type="submit" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-[#063f5c] hover:bg-[#04324a] text-white font-bold shadow-xs">Perbarui Donatur</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Delete Donatur --}}
    <div x-show="showDeleteModal" x-cloak @keydown.escape.window="showDeleteModal = false" role="dialog" aria-modal="true" aria-labelledby="delete-donor-title" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60" @click="showDeleteModal = false"></div>
        <div class="relative z-10 bg-white rounded-3xl max-w-sm w-full p-6 shadow-2xl space-y-4 text-center">
            <div class="w-14 h-14 bg-rose-50 text-rose-700 rounded-full flex items-center justify-center text-2xl mx-auto">
                <i class="fa-solid fa-trash-can"></i>
            </div>
            <div class="space-y-1">
                <h2 id="delete-donor-title" class="text-base font-black text-slate-900">Konfirmasi Hapus</h2>
                <p class="text-xs text-slate-600 font-medium">Apakah Anda yakin ingin menghapus data donatur <span class="font-bold text-slate-900" x-text="selectedName"></span>?</p>
            </div>
            <form :action="'{{ url('admin/donors') }}/' + selectedId + '/delete'" method="POST" class="flex justify-center gap-3 pt-2">
                @csrf
                @method('DELETE')
                <button type="button" @click="showDeleteModal = false" class="px-5 py-2.5 min-h-[44px] rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 font-bold text-xs">Batal</button>
                <button type="submit" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-rose-700 hover:bg-rose-800 text-white font-bold text-xs shadow-md">Ya, Hapus Data</button>
            </form>
        </div>
    </div>

    @if(Auth::user()->isAdmin())
    {{-- Modal Hapus Massal Donatur (Khusus Super Admin) --}}
    <div x-show="showBulkDeleteModal" x-cloak @keydown.escape.window="if (!bulkRunning) showBulkDeleteModal = false" role="dialog" aria-modal="true" aria-labelledby="bulk-delete-donor-title" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60" @click="if (!bulkRunning) showBulkDeleteModal = false"></div>
        <div class="relative z-10 bg-white border border-slate-200 rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-3">
                <div class="flex items-center gap-2.5">
                    <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-700 flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-trash-can-arrow-up" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h2 id="bulk-delete-donor-title" class="text-sm font-montserrat font-black text-slate-900 uppercase tracking-wider">Hapus Massal Donatur</h2>
                        <p class="text-xs text-slate-600 font-medium">Akses khusus Super Admin</p>
                    </div>
                </div>
                <button type="button" @click="if (!bulkRunning) showBulkDeleteModal = false" aria-label="Tutup modal hapus massal donatur" class="w-11 h-11 inline-flex items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 text-lg cursor-pointer">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>

            <div class="space-y-2.5 text-xs">
                <label class="flex items-start gap-3 p-3 rounded-xl border cursor-pointer transition-colors" :class="bulkMode === 'selected' ? 'bg-rose-50/70 border-rose-300' : 'bg-slate-50 border-slate-200 hover:bg-slate-100'">
                    <input type="radio" name="bulk_delete_donor_mode" value="selected" x-model="bulkMode" :disabled="bulkRunning || selectedIds.length === 0" class="mt-0.5 text-rose-700 focus:ring-rose-700">
                    <div>
                        <span class="font-bold text-slate-900 block">Hapus Baris Terpilih (<span class="font-mono" x-text="selectedIds.length"></span> donatur)</span>
                        <span class="text-slate-600">Menghapus akun donatur yang Anda centang pada halaman tabel saat ini.</span>
                    </div>
                </label>

                <label class="flex items-start gap-3 p-3 rounded-xl border cursor-pointer transition-colors" :class="bulkMode === 'filtered' ? 'bg-rose-50/70 border-rose-300' : 'bg-slate-50 border-slate-200 hover:bg-slate-100'">
                    <input type="radio" name="bulk_delete_donor_mode" value="filtered" x-model="bulkMode" :disabled="bulkRunning" class="mt-0.5 text-rose-700 focus:ring-rose-700">
                    <div>
                        <span class="font-bold text-slate-900 block">Hapus Semua Hasil Filter/Pencarian (<span class="font-mono" x-text="bulkFilterTotal.toLocaleString('id-ID')"></span> donatur)</span>
                        <span class="text-slate-600">Menghapus bertahap seluruh data donatur yang cocok dengan filter aktif (per 1.500 baris agar bebas timeout).</span>
                    </div>
                </label>
            </div>

            <p class="text-[11px] text-slate-600 leading-relaxed bg-slate-50 border border-slate-200 rounded-xl px-3 py-2">
                Catatan: Riwayat nominal di <span class="font-bold text-slate-800">List Transaksi</span> tetap aman tersimpan dan tidak ikut terhapus otomatis.
            </p>

            <div x-show="bulkMode === 'filtered'" class="space-y-1.5">
                <label for="bulk_delete_donor_confirm_input" class="block text-xs font-bold text-slate-700">
                    Ketik <span class="font-mono text-rose-700">HAPUS</span> untuk melanjutkan:
                </label>
                <input id="bulk_delete_donor_confirm_input" type="text" x-model="bulkConfirmText" :disabled="bulkRunning" autocomplete="off" placeholder="Ketik HAPUS" class="w-full min-h-[44px] border border-slate-300 rounded-xl px-4 py-2 text-xs font-bold text-slate-900 focus:border-rose-600 focus:ring-1 focus:ring-rose-600 outline-none">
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

    @if(Auth::user()->isAdmin())
    {{-- Modal Sinkronkan Data Harpa (POST khusus Super Admin, chunked anti-504 timeout) --}}
    <div x-show="showSyncHarpaModal" x-cloak @keydown.escape.window="if (!syncHarpaRunning) showSyncHarpaModal = false" role="dialog" aria-modal="true" aria-labelledby="sync-harpa-title" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60" @click="if (!syncHarpaRunning) showSyncHarpaModal = false"></div>
        <div class="relative z-10 bg-white border border-slate-200 rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-3">
                <div class="flex items-center gap-2.5">
                    <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-700 border border-amber-200 flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-arrows-rotate" :class="syncHarpaRunning ? 'animate-spin' : ''" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h2 id="sync-harpa-title" class="text-sm font-montserrat font-black text-slate-900 uppercase tracking-wider">Sinkronkan Data Harpa</h2>
                        <p class="text-xs text-slate-600 font-medium">Khusus Super Admin (POST bertahap per 1.500 baris)</p>
                    </div>
                </div>
                <button type="button" @click="if (!syncHarpaRunning) showSyncHarpaModal = false" aria-label="Tutup modal sinkronisasi Harpa" class="w-11 h-11 inline-flex items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 text-lg cursor-pointer">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>

            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-700 leading-relaxed space-y-1.5">
                <p>Sistem akan menyinkronkan data dari <strong class="text-[#063f5c]">Sistem Data Harpa</strong> ke List Donatur dengan aturan aman:</p>
                <ul class="list-disc list-inside space-y-0.5 text-slate-600">
                    <li>Tidak membuat akun login donatur dan tidak muncul di Kelola Pengguna.</li>
                    <li>Mengecualikan penanda sistem (<code>TANPA-NOMOR</code> &amp; <code>DNR-ERR</code>).</li>
                    <li>Tidak membuat duplikat dan tidak menimpa data yang sudah diubah tim.</li>
                    <li>Menampilkan ringkasan ditambah, diperbarui, dan dilewati setelah selesai.</li>
                </ul>
            </div>

            <div x-show="syncHarpaRunning" x-cloak class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                <div class="flex items-center justify-between text-xs">
                    <span class="font-bold text-slate-800" x-text="syncHarpaStatusText"></span>
                    <span class="font-mono font-bold text-[#063f5c] tabular-nums" x-text="syncHarpaProgressPct + '%'"></span>
                </div>
                <div class="w-full bg-slate-200 rounded-md h-2.5 overflow-hidden">
                    <div class="bg-[#063f5c] h-2.5 transition-all duration-200" :style="'width: ' + syncHarpaProgressPct + '%'"></div>
                </div>
            </div>

            <div x-show="syncHarpaError" x-cloak role="alert" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold" x-text="syncHarpaError"></div>

            <div class="flex justify-end gap-2.5 pt-2">
                <button type="button" @click="if (!syncHarpaRunning) showSyncHarpaModal = false" :disabled="syncHarpaRunning" class="px-5 py-2.5 min-h-[44px] rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 disabled:opacity-50 font-bold text-xs cursor-pointer">Batal</button>
                <button type="button" @click="executeSyncHarpa()" :disabled="syncHarpaRunning" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-[#063f5c] hover:bg-[#04324a] disabled:opacity-60 disabled:cursor-not-allowed text-white font-bold text-xs shadow-sm cursor-pointer">Ya, Jalankan Sinkronisasi</button>
            </div>
        </div>
    </div>
    @endif

    {{-- Modal Import CSV --}}
    <div x-show="showImportModal" x-cloak @keydown.escape.window="showImportModal = false" role="dialog" aria-modal="true" aria-labelledby="import-donor-title" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60" @click="showImportModal = false"></div>
        <div class="relative z-10 bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h2 id="import-donor-title" class="text-base font-black text-slate-900 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-file-import text-primary-600"></i> Import Data Donatur
                </h2>
                <button type="button" @click="showImportModal = false" aria-label="Tutup modal import donatur" class="w-11 h-11 inline-flex items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 text-lg"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form action="{{ route('admin.donors.import') }}" method="POST" enctype="multipart/form-data" class="space-y-4 text-xs font-semibold text-slate-700">
                @csrf
                <div class="space-y-1">
                    <label for="import_donor_file">Pilih File Spreadsheet (.xlsx, .xls, .csv)</label>
                    <input id="import_donor_file" type="file" name="file" accept=".xlsx,.xls,.csv,.txt" required class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px]">
                </div>
                <div class="p-3.5 bg-slate-50 border border-slate-200 rounded-xl space-y-1.5 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-slate-800">Format Kolom:</span>
                        <a href="{{ route('admin.donors.template') }}" class="text-[#063f5c] hover:underline font-bold inline-flex items-center gap-1">
                            <i class="fa-solid fa-download"></i> Unduh Format Template
                        </a>
                    </div>
                    <p class="text-slate-600 leading-relaxed">Nama Lengkap, Jenis Kelamin (L/P), No. HP / WhatsApp, Email, Kantor Layanan, Segmen Donatur, PIC Prospek, Sumber Informasi, Alamat</p>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" @click="showImportModal = false" class="px-5 py-2.5 min-h-[44px] rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 font-bold">Batal</button>
                    <button type="submit" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-[#063f5c] hover:bg-[#04324a] text-white font-bold shadow-xs">Upload &amp; Import</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Detail Data --}}
    <div x-show="showDetailModal" x-cloak @keydown.escape.window="showDetailModal = false" role="dialog" aria-modal="true" aria-labelledby="detail-donor-title" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60" @click="showDetailModal = false"></div>
        <div class="relative z-10 bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl space-y-4" x-if="selectedItem">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h2 id="detail-donor-title" class="text-base font-black text-slate-900 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-circle-info text-sky-700"></i> Detail Data Donatur
                </h2>
                <button type="button" @click="showDetailModal = false" aria-label="Tutup modal detail donatur" class="w-11 h-11 inline-flex items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 text-lg"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div class="space-y-2 text-xs font-semibold text-slate-700 divide-y divide-slate-100">
                <div class="py-2 flex justify-between"><span class="text-slate-600">ID Donatur:</span><span class="font-bold font-mono text-primary-700" x-text="'022607' + String(selectedItem.id).padStart(8, '0')"></span></div>
                <div class="py-2 flex justify-between"><span class="text-slate-600">Nama Lengkap:</span><span class="font-bold text-slate-900" x-text="selectedItem.name"></span></div>
                <div class="py-2 flex justify-between"><span class="text-slate-600">Jenis Kelamin:</span><span x-text="selectedItem.gender === 'L' ? 'Laki-Laki' : (selectedItem.gender === 'P' ? 'Perempuan' : '-')"></span></div>
                <div class="py-2 flex justify-between"><span class="text-slate-600">No HP / WA:</span><span class="font-mono" x-text="selectedItem.phone || '-'"></span></div>
                <div class="py-2 flex justify-between"><span class="text-slate-600">Email:</span><span x-text="selectedItem.email || '-'"></span></div>
                <div class="py-2 flex justify-between"><span class="text-slate-600">Segmen:</span><span x-text="selectedItem.segment || '-'"></span></div>
                <div class="py-2 flex justify-between"><span class="text-slate-600">RFM All Time:</span><span class="font-bold text-primary-700" x-text="selectedItem.rfm_alltime || '-'"></span></div>
            </div>
            <div class="flex justify-end gap-3 pt-2">
                <a :href="'/admin/donors/' + selectedItem.id + '/receipt'" target="_blank" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-sky-700 hover:bg-sky-800 text-white font-bold inline-flex items-center gap-2 text-xs">
                    <i class="fa-solid fa-print"></i> Cetak Bukti Donasi
                </a>
                <button type="button" @click="showDetailModal = false" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs">Tutup</button>
            </div>
        </div>
    </div>

</div>
@endsection
