@extends('layouts.app')

@section('content')
<div class="container max-w-7xl mx-auto px-4 py-8" x-data="{
    showAdvanceSearch: true,
    showAddModal: false,
    showEditModal: false,
    showDeleteModal: false,
    showImportModal: false,
    selectedItem: null,
    selectedId: null,
    selectedName: '',
    editData: {
        id: null,
        name: '',
        phone: '',
        email: '',
        office_id: '',
        pic_id: '',
        fundraiser_id: '',
        media_id: '',
        method_id: '',
        type_id: '',
        response_id: '',
        program_group_id: '',
        campaign_id: '',
        segment: '',
        potential_amount: '',
        prospect_date: '',
        address: '',
        notes: ''
    },
    openEdit(item) {
        this.editData = {
            id: item.id,
            name: item.name ?? '',
            phone: item.phone ?? '',
            email: item.email ?? '',
            office_id: item.office_id ?? '',
            pic_id: item.pic_id ?? '',
            fundraiser_id: item.fundraiser_id ?? '',
            media_id: item.media_id ?? '',
            method_id: item.method_id ?? '',
            type_id: item.type_id ?? '',
            response_id: item.response_id ?? '',
            program_group_id: item.program_group_id ?? '',
            campaign_id: item.campaign_id ?? '',
            segment: item.segment ?? '',
            potential_amount: item.potential_amount ?? 0,
            prospect_date: item.prospect_date ? String(item.prospect_date).slice(0, 10) : '',
            address: item.address ?? '',
            notes: item.notes ?? ''
        };
        this.showEditModal = true;
    },
    openDelete(id, name) {
        this.selectedId = id;
        this.selectedName = name;
        this.showDeleteModal = true;
    }
}">

    <div class="grid grid-cols-1 lg:grid-cols-[280px_1fr] gap-8 items-start min-w-0">

        {{-- Sidebar --}}
        <aside class="hidden lg:block space-y-5">
            @include('admin.sidebar', ['active' => 'prospects_list'])
        </aside>

        {{-- Main Content Column (Locked min-w-0 to prevent page-wide horizontal scrolling) --}}
        <div class="space-y-6 min-w-0 overflow-hidden">

            {{-- Header Page Title & Subnav --}}
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="space-y-1">
                    <h1 class="text-2xl sm:text-3xl font-montserrat font-black text-slate-900 uppercase tracking-tight italic">
                        Daftar <span class="text-primary-600">Prospek Donatur</span>
                    </h1>
                    <div class="w-12 h-1 bg-primary-500 rounded-full"></div>
                </div>

                {{-- Segmented Pills Subnav --}}
                @include('admin.partials.transactions_subnav', ['active' => 'prospects_list'])
            </div>

            {{-- Flash Messages --}}
            @if(session('success'))
                <div role="status" class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-5 py-3.5 rounded-2xl text-sm font-semibold flex items-center gap-3">
                    <i class="fa-solid fa-circle-check text-emerald-700"></i>
                    {{ session('success') }}
                </div>
            @endif
            @if(session('error'))
                <div role="alert" class="bg-rose-50 border border-rose-200 text-rose-800 px-5 py-3.5 rounded-2xl text-sm font-semibold flex items-center gap-3">
                    <i class="fa-solid fa-circle-exclamation text-rose-700"></i>
                    {{ session('error') }}
                </div>
            @endif
            @if($errors->any())
                <div role="alert" class="bg-rose-50 border border-rose-200 text-rose-800 px-5 py-3.5 rounded-2xl text-sm font-semibold flex items-start gap-3">
                    <i class="fa-solid fa-circle-exclamation text-rose-700 mt-0.5"></i>
                    <ul class="list-disc list-inside space-y-1">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Dashboard Summary Header Box --}}
            <div class="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
                <div class="bg-slate-50 px-4 py-2.5 border-b border-slate-200 text-xs font-bold text-slate-600 flex items-center gap-2">
                    <i class="fa-solid fa-bullhorn text-primary-600"></i> Informasi Prospek
                </div>
                <div class="p-6 text-center text-sm font-bold text-slate-600">
                    @if(count($prospects) > 0)
                        Total Prospek Terdaftar: <span class="text-[#063f5c] font-black text-xl font-mono">{{ $totalProspects }}</span> Data
                    @else
                        Data Tidak Ditemukan
                    @endif
                </div>
            </div>

            {{-- Filter Container & Search Bar (Presisi Form Screenshot User) --}}
            <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-sm space-y-4">
                
                <form action="{{ route('admin.prospects_list') }}" method="GET" class="space-y-4">
                    
                    {{-- Row 1: Search Bar, Tgl Prospek, Target Prospek --}}
                    <div class="flex flex-wrap items-center gap-3">
                        <label for="pl_search" class="text-xs font-bold text-slate-700">Search :</label>
                        <input id="pl_search" type="text" name="search" value="{{ request('search') }}" 
                               placeholder="Nama Lengkap/ID/No HP/Email" 
                               class="flex-1 min-h-[44px] border border-slate-300 rounded-xl px-4 py-2 text-xs font-medium focus:border-primary-600 focus:ring-1 focus:ring-primary-600 min-w-[240px]">
                        
                        <label for="pl_start_date" class="text-xs font-bold text-slate-700">Tgl Prospek :</label>
                        <input id="pl_start_date" type="date" name="start_date" value="{{ request('start_date') }}" class="min-h-[44px] border border-slate-300 rounded-xl px-3 py-1.5 text-xs">
                        <span class="text-xs text-slate-600 font-semibold">s/d</span>
                        <input aria-label="Tanggal prospek akhir" type="date" name="end_date" value="{{ request('end_date') }}" class="min-h-[44px] border border-slate-300 rounded-xl px-3 py-1.5 text-xs">

                        <label for="pl_target" class="text-xs font-bold text-slate-700">Target Prospek :</label>
                        <select id="pl_target" name="target_prospect" class="min-h-[44px] border border-slate-300 rounded-xl px-3 py-1.5 text-xs">
                            <option value="All" {{ request('target_prospect', 'All') === 'All' ? 'selected' : '' }}>All</option>
                            <option value="Calon Donatur" {{ request('target_prospect') === 'Calon Donatur' ? 'selected' : '' }}>Calon Donatur</option>
                            <option value="Donatur Resmi" {{ request('target_prospect') === 'Donatur Resmi' ? 'selected' : '' }}>Donatur Resmi</option>
                        </select>

                        <button type="submit" class="min-h-[44px] bg-white hover:border-[#063f5c] text-slate-800 hover:text-[#063f5c] border border-slate-300 font-bold px-4 py-2 rounded-xl text-xs inline-flex items-center gap-1.5 transition-colors">
                            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Search
                        </button>
                        
                        <button type="button" @click="showAdvanceSearch = !showAdvanceSearch" 
                                :aria-expanded="showAdvanceSearch"
                                class="min-h-[44px] bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 font-bold px-4 py-2 rounded-xl text-xs inline-flex items-center gap-1.5 transition-colors">
                            <i class="fa-solid fa-sliders" aria-hidden="true"></i> Advance Search
                        </button>
                    </div>

                    {{-- Advance Search Drawer (3 Rows of 3 Columns) --}}
                    <div x-show="showAdvanceSearch" x-collapse class="bg-slate-50 border border-slate-200 p-4 rounded-xl space-y-3 text-xs text-slate-700">
                        
                        {{-- Row 1 --}}
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-center">
                            <div class="flex items-center gap-2">
                                <span class="w-28 text-xs font-semibold">Fundraiser</span> :
                                <select aria-label="Filter fundraiser" name="fundraiser" class="w-full min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs">
                                    <option value="">Pilih Fundraiser</option>
                                    @foreach($fundraisers as $fr)
                                        <option value="{{ $fr->id }}" {{ request('fundraiser') == $fr->id ? 'selected' : '' }}>{{ $fr->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="w-28 text-xs font-semibold">Media</span> :
                                <select aria-label="Filter media prospek" name="media_id" class="w-full min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs">
                                    <option value="">Pilih Media</option>
                                    @foreach($prospectMedia as $pm)
                                        <option value="{{ $pm->id }}" {{ request('media_id') == $pm->id ? 'selected' : '' }}>{{ $pm->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="w-28 text-xs font-semibold">Metode</span> :
                                <select aria-label="Filter metode prospek" name="method_id" class="w-full min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs">
                                    <option value="">Pilih Metode</option>
                                    @foreach($prospectMethods as $pmt)
                                        <option value="{{ $pmt->id }}" {{ request('method_id') == $pmt->id ? 'selected' : '' }}>{{ $pmt->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        {{-- Row 2 --}}
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-center">
                            <div class="flex items-center gap-2">
                                <span class="w-28 text-xs font-semibold">Jenis</span> :
                                <select aria-label="Filter jenis prospek" name="type_id" class="w-full min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs">
                                    <option value="">Pilih Jenis</option>
                                    @foreach($prospectTypes as $pt)
                                        <option value="{{ $pt->id }}" {{ request('type_id') == $pt->id ? 'selected' : '' }}>{{ $pt->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="w-28 text-xs font-semibold">Rumpun Program</span> :
                                <select aria-label="Filter rumpun program" name="program_group_id" class="w-full min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs">
                                    <option value="">Pilih Rumpun Program</option>
                                    @foreach($programGroups as $pg)
                                        <option value="{{ $pg->id }}" {{ request('program_group_id') == $pg->id ? 'selected' : '' }}>{{ $pg->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="w-28 text-xs font-semibold">Campaign</span> :
                                <select aria-label="Filter campaign" name="program_id" class="w-full min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs">
                                    <option value="">Pilih Campaign</option>
                                    @foreach($programs as $prg)
                                        <option value="{{ $prg->id }}" {{ request('program_id') == $prg->id ? 'selected' : '' }}>{{ $prg->title }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        {{-- Row 3 --}}
                        {{-- Row 3 --}}
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-3 items-center">
                            <div class="md:col-span-1 lg:col-span-3 flex items-center gap-2 min-w-0">
                                <span class="w-20 shrink-0 text-xs font-semibold whitespace-nowrap">Respon</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <select aria-label="Filter respon prospek" name="response_id" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                    <option value="">Pilih Respon</option>
                                    @foreach($prospectResponses as $pr)
                                        <option value="{{ $pr->id }}" {{ request('response_id') == $pr->id ? 'selected' : '' }}>{{ $pr->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="md:col-span-2 lg:col-span-5 flex items-center gap-2 min-w-0">
                                <span class="w-24 shrink-0 text-xs font-semibold whitespace-nowrap">Potensi Donasi</span>
                                <span class="shrink-0 text-slate-600 font-bold">:</span>
                                <input aria-label="Potensi donasi minimum" type="number" name="min_potential" value="{{ request('min_potential') }}" placeholder="Min Rp" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                                <span class="shrink-0 text-slate-600 font-medium text-xs">s/d</span>
                                <input aria-label="Potensi donasi maksimum" type="number" name="max_potential" value="{{ request('max_potential') }}" placeholder="Maks Rp" class="flex-1 min-w-0 min-h-[44px] bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs focus:border-primary-600 focus:ring-1 focus:ring-primary-600">
                            </div>
                            <div class="md:col-span-1 lg:col-span-4 flex items-center gap-2 min-w-0">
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

                    </div>
                </form>

            </div>

            {{-- Action Toolbar: Add, Edit, Delete, Export, Import --}}
            <div class="flex flex-wrap items-center gap-2 pt-1 pb-1">
                <button type="button" @click="showAddModal = true" class="bg-[#063f5c] hover:bg-[#04324a] text-white font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 shadow-xs transition-colors">
                    <i class="fa-solid fa-circle-plus"></i> Tambah Prospek
                </button>

                <button type="button" 
                        @click="if(selectedItem) { openEdit(selectedItem); } else { alert('Pilih data prospek dari tabel terlebih dahulu.'); }" 
                        class="bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 transition-colors">
                    <i class="fa-solid fa-pen-to-square"></i> Edit
                </button>

                <button type="button" 
                        @click="if(selectedId) { openDelete(selectedId, selectedName); } else { alert('Pilih data prospek dari tabel terlebih dahulu.'); }" 
                        class="bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 transition-colors">
                    <i class="fa-solid fa-trash-can"></i> Hapus
                </button>

                <a href="{{ route('admin.prospects.export', request()->query()) }}" class="bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 shadow-xs transition-colors">
                    <i class="fa-solid fa-file-excel text-emerald-700"></i> Export Excel
                </a>

                <button type="button" @click="showImportModal = true" class="bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 font-bold px-4 py-2.5 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 shadow-xs transition-colors">
                    <i class="fa-solid fa-file-import text-primary-600"></i> Import Data
                </button>
            </div>

            {{-- Table Prospek Container --}}
            <div class="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs w-full">
                
                {{-- Horizontal Scrollable Wrapper --}}
                <div class="w-full overflow-x-auto overflow-y-hidden scrollbar-thin scrollbar-thumb-slate-300 scrollbar-track-slate-100">
                    <table class="w-full text-left border-collapse whitespace-nowrap min-w-[2200px]">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-slate-700 text-xs font-bold uppercase tracking-wider">
                                <th class="py-3.5 px-4 text-center">No</th>
                                <th class="py-3.5 px-4">ID Prospek</th>
                                <th class="py-3.5 px-4">ID Donatur</th>
                                <th class="py-3.5 px-4 text-center">Tgl Prospek</th>
                                <th class="py-3.5 px-4">Nama Lengkap</th>
                                <th class="py-3.5 px-4">No HP</th>
                                <th class="py-3.5 px-4">Email</th>
                                <th class="py-3.5 px-4">Kantor Layanan</th>
                                <th class="py-3.5 px-4">Segmen</th>
                                <th class="py-3.5 px-4">Fundraiser</th>
                                <th class="py-3.5 px-4">Media</th>
                                <th class="py-3.5 px-4">Metode</th>
                                <th class="py-3.5 px-4">Jenis</th>
                                <th class="py-3.5 px-4">Rumpun Program</th>
                                <th class="py-3.5 px-4">Campaign</th>
                                <th class="py-3.5 px-4">Respon</th>
                                <th class="py-3.5 px-4">Keterangan</th>
                                <th class="py-3.5 px-4 text-right">Potensi Donasi</th>
                                <th class="py-3.5 px-4">PIC Prospek</th>
                            </tr>
                        </thead>
                        <tbody class="text-xs font-semibold text-slate-700 divide-y divide-slate-100">
                            @forelse($prospects as $index => $psp)
                                @php
                                    $lastResp = $psp->latestResponse ?: ($psp->responses ? $psp->responses->last() : null);
                                    $donorCode = $psp->convertedUser
                                        ? ($psp->convertedUser->donor_id ?: ('DNR-' . str_pad($psp->convertedUser->id, 5, '0', STR_PAD_LEFT)))
                                        : '-';
                                    $tglProspek = $psp->prospect_date
                                        ? $psp->prospect_date->format('Y-m-d')
                                        : ($psp->created_at ? $psp->created_at->format('Y-m-d') : '-');
                                    $responLabel = $psp->masterResponse?->name ?: ($lastResp ? $lastResp->status : 'Belum Diprospek');
                                    $ketLabel = $psp->notes ?: ($lastResp && $lastResp->response ? $lastResp->response : '-');
                                @endphp
                                <tr @click="selectedItem = {{ \Illuminate\Support\Js::from($psp) }}; selectedId = {{ $psp->id }}; selectedName = {{ \Illuminate\Support\Js::from($psp->name) }}" 
                                    :class="selectedId === {{ $psp->id }} ? 'bg-primary-50/80 border-l-4 border-[#063f5c]' : 'hover:bg-slate-50/80'"
                                    class="cursor-pointer transition-colors">
                                    <td class="py-3.5 px-4 text-center font-mono text-slate-600">{{ $prospects->firstItem() + $index }}</td>
                                    <td class="py-3.5 px-4 font-mono font-bold text-primary-700">{{ $psp->id }}</td>
                                    <td class="py-3.5 px-4 font-mono text-slate-600">{{ $donorCode }}</td>
                                    <td class="py-3.5 px-4 text-center font-mono text-slate-600">{{ $tglProspek }}</td>
                                    <td class="py-3.5 px-4 font-bold text-slate-900">{{ $psp->name ?: '-' }}</td>
                                    <td class="py-3.5 px-4 font-mono text-slate-600">{{ $psp->phone ?: '-' }}</td>
                                    <td class="py-3.5 px-4 text-slate-600">{{ $psp->email ?: '-' }}</td>
                                    <td class="py-3.5 px-4 text-slate-800">{{ $psp->office?->name ?? '-' }}</td>
                                    <td class="py-3.5 px-4 text-slate-600">{{ $psp->segment ?: '-' }}</td>
                                    <td class="py-3.5 px-4 text-slate-600">{{ $psp->fundraiser?->name ?? '-' }}</td>
                                    <td class="py-3.5 px-4 font-bold text-emerald-700">{{ $psp->media?->name ?? '-' }}</td>
                                    <td class="py-3.5 px-4 text-slate-700">{{ $psp->method?->name ?? '-' }}</td>
                                    <td class="py-3.5 px-4 font-bold text-sky-700">{{ $psp->type?->name ?? '-' }}</td>
                                    <td class="py-3.5 px-4 text-slate-800">{{ $psp->programGroup?->name ?? '-' }}</td>
                                    <td class="py-3.5 px-4 text-slate-900 font-medium">{{ $psp->campaign?->title ?? '-' }}</td>
                                    <td class="py-3.5 px-4 whitespace-nowrap">
                                        <span class="inline-block whitespace-nowrap {{ ($psp->masterResponse || $lastResp) ? 'text-emerald-700' : 'text-slate-600' }} text-xs font-bold">
                                            {{ $responLabel }}
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-4 text-slate-600 italic max-w-xs truncate">{{ $ketLabel }}</td>
                                    <td class="py-3.5 px-4 text-right font-black text-emerald-700 font-mono">
                                        {{ ($psp->potential_amount ?? 0) > 0 ? 'Rp ' . number_format($psp->potential_amount, 0, ',', '.') : '-' }}
                                    </td>
                                    <td class="py-3.5 px-4 font-bold text-slate-900">{{ $psp->pic?->name ?? '-' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="19" class="py-12 text-center text-slate-600 font-bold">Belum ada data prospek. Silakan klik + Add untuk menambah prospek baru.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($prospects->hasPages())
                    <div class="p-4 border-t border-slate-100 bg-slate-50/50">
                        {{ $prospects->links() }}
                    </div>
                @endif
            </div>

        </div>
    </div>

    {{-- Modal Add Prospek --}}
    <div x-show="showAddModal" x-cloak @keydown.escape.window="showAddModal = false" role="dialog" aria-modal="true" aria-labelledby="add-prospect-title" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60" @click="showAddModal = false"></div>
        <div class="relative z-10 bg-white rounded-3xl max-w-2xl w-full p-6 shadow-2xl space-y-5 max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h2 id="add-prospect-title" class="text-base font-black text-slate-900 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-circle-plus text-emerald-700"></i> Tambah Data Prospek Baru
                </h2>
                <button type="button" @click="showAddModal = false" aria-label="Tutup modal tambah prospek" class="w-11 h-11 inline-flex items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 text-lg"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form action="{{ route('admin.prospects.store') }}" method="POST" class="space-y-4 text-xs font-semibold text-slate-700">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="add_psp_name">Nama Lengkap <span class="text-rose-700">*</span></label>
                        <input id="add_psp_name" type="text" name="name" required placeholder="Contoh: Nama Calon Donatur" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                    <div class="space-y-1">
                        <label for="add_psp_date">Tgl Prospek</label>
                        <input id="add_psp_date" type="date" name="prospect_date" value="{{ date('Y-m-d') }}" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="add_psp_phone">No HP / WA</label>
                        <input id="add_psp_phone" type="text" name="phone" placeholder="Contoh: 08123456789" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                    <div class="space-y-1">
                        <label for="add_psp_email">Email Prospek</label>
                        <input id="add_psp_email" type="email" name="email" placeholder="Contoh: calon@email.com" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="space-y-1">
                        <label for="add_psp_pic">PIC Prospek</label>
                        <select id="add_psp_pic" name="pic_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            @foreach($picUsers as $pic)
                                <option value="{{ $pic->id }}" {{ Auth::id() === $pic->id ? 'selected' : '' }}>{{ $pic->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="add_psp_office">Kantor Layanan</label>
                        <select id="add_psp_office" name="office_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Kantor</option>
                            @foreach($offices as $ofc)
                                <option value="{{ $ofc->id }}">{{ $ofc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="add_psp_fundraiser">Fundraiser</label>
                        <select id="add_psp_fundraiser" name="fundraiser_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Fundraiser</option>
                            @foreach($fundraisers as $fr)
                                <option value="{{ $fr->id }}">{{ $fr->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="space-y-1">
                        <label for="add_psp_media">Media Prospek</label>
                        <select id="add_psp_media" name="media_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Media</option>
                            @foreach($prospectMedia as $pm)
                                <option value="{{ $pm->id }}">{{ $pm->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="add_psp_method">Metode Prospek</label>
                        <select id="add_psp_method" name="method_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Metode</option>
                            @foreach($prospectMethods as $pmt)
                                <option value="{{ $pmt->id }}">{{ $pmt->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="add_psp_type">Jenis Prospek</label>
                        <select id="add_psp_type" name="type_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Jenis</option>
                            @foreach($prospectTypes as $pt)
                                <option value="{{ $pt->id }}">{{ $pt->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="space-y-1">
                        <label for="add_psp_group">Rumpun Program</label>
                        <select id="add_psp_group" name="program_group_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Rumpun</option>
                            @foreach($programGroups as $pg)
                                <option value="{{ $pg->id }}">{{ $pg->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="add_psp_campaign">Campaign Tujuan</label>
                        <select id="add_psp_campaign" name="campaign_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Campaign</option>
                            @foreach($programs as $prg)
                                <option value="{{ $prg->id }}">{{ $prg->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="add_psp_response">Respon Terakhir</label>
                        <select id="add_psp_response" name="response_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Respon</option>
                            @foreach($prospectResponses as $pr)
                                <option value="{{ $pr->id }}">{{ $pr->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="add_psp_segment">Segmen</label>
                        <input id="add_psp_segment" type="text" name="segment" placeholder="Contoh: Digital/Web" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                    <div class="space-y-1">
                        <label for="add_psp_potential">Potensi Donasi (Rp)</label>
                        <input id="add_psp_potential" type="number" name="potential_amount" min="0" value="0" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                </div>
                <div class="space-y-1">
                    <label for="add_psp_address">Alamat</label>
                    <input id="add_psp_address" type="text" name="address" placeholder="Alamat domisili prospek..." class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                </div>
                <div class="space-y-1">
                    <label for="add_psp_notes">Keterangan Follow Up</label>
                    <textarea id="add_psp_notes" name="notes" rows="2" placeholder="Follow up via WA..." class="w-full border border-slate-300 rounded-xl p-3 focus:border-primary-600"></textarea>
                </div>
                <div class="flex justify-end gap-3 pt-3">
                    <button type="button" @click="showAddModal = false" class="px-5 py-2.5 min-h-[44px] rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 font-bold">Batal</button>
                    <button type="submit" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-[#063f5c] hover:bg-[#04324a] text-white font-bold shadow-xs">Simpan Prospek</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Edit Prospek --}}
    <div x-show="showEditModal" x-cloak @keydown.escape.window="showEditModal = false" role="dialog" aria-modal="true" aria-labelledby="edit-prospect-title" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60" @click="showEditModal = false"></div>
        <div class="relative z-10 bg-white rounded-3xl max-w-2xl w-full p-6 shadow-2xl space-y-5 max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h2 id="edit-prospect-title" class="text-base font-black text-slate-900 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-pen-to-square text-primary-600"></i> Edit Data Prospek
                </h2>
                <button type="button" @click="showEditModal = false" aria-label="Tutup modal edit prospek" class="w-11 h-11 inline-flex items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 text-lg"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form :action="'{{ url('admin/prospects') }}/' + editData.id + '/update'" method="POST" class="space-y-4 text-xs font-semibold text-slate-700">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="edit_psp_name">Nama Lengkap <span class="text-rose-700">*</span></label>
                        <input id="edit_psp_name" type="text" name="name" x-model="editData.name" required class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                    <div class="space-y-1">
                        <label for="edit_psp_date">Tgl Prospek</label>
                        <input id="edit_psp_date" type="date" name="prospect_date" x-model="editData.prospect_date" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="edit_psp_phone">No HP / WA</label>
                        <input id="edit_psp_phone" type="text" name="phone" x-model="editData.phone" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                    <div class="space-y-1">
                        <label for="edit_psp_email">Email Prospek</label>
                        <input id="edit_psp_email" type="email" name="email" x-model="editData.email" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="space-y-1">
                        <label for="edit_psp_pic">PIC Prospek</label>
                        <select id="edit_psp_pic" name="pic_id" x-model="editData.pic_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih PIC</option>
                            @foreach($picUsers as $pic)
                                <option value="{{ $pic->id }}">{{ $pic->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="edit_psp_office">Kantor Layanan</label>
                        <select id="edit_psp_office" name="office_id" x-model="editData.office_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Kantor</option>
                            @foreach($offices as $ofc)
                                <option value="{{ $ofc->id }}">{{ $ofc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="edit_psp_fundraiser">Fundraiser</label>
                        <select id="edit_psp_fundraiser" name="fundraiser_id" x-model="editData.fundraiser_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Fundraiser</option>
                            @foreach($fundraisers as $fr)
                                <option value="{{ $fr->id }}">{{ $fr->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="space-y-1">
                        <label for="edit_psp_media">Media Prospek</label>
                        <select id="edit_psp_media" name="media_id" x-model="editData.media_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Media</option>
                            @foreach($prospectMedia as $pm)
                                <option value="{{ $pm->id }}">{{ $pm->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="edit_psp_method">Metode Prospek</label>
                        <select id="edit_psp_method" name="method_id" x-model="editData.method_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Metode</option>
                            @foreach($prospectMethods as $pmt)
                                <option value="{{ $pmt->id }}">{{ $pmt->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="edit_psp_type">Jenis Prospek</label>
                        <select id="edit_psp_type" name="type_id" x-model="editData.type_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Jenis</option>
                            @foreach($prospectTypes as $pt)
                                <option value="{{ $pt->id }}">{{ $pt->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="space-y-1">
                        <label for="edit_psp_group">Rumpun Program</label>
                        <select id="edit_psp_group" name="program_group_id" x-model="editData.program_group_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Rumpun</option>
                            @foreach($programGroups as $pg)
                                <option value="{{ $pg->id }}">{{ $pg->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="edit_psp_campaign">Campaign Tujuan</label>
                        <select id="edit_psp_campaign" name="campaign_id" x-model="editData.campaign_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Campaign</option>
                            @foreach($programs as $prg)
                                <option value="{{ $prg->id }}">{{ $prg->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="edit_psp_response">Respon Terakhir</label>
                        <select id="edit_psp_response" name="response_id" x-model="editData.response_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 min-h-[44px] focus:border-primary-600">
                            <option value="">Pilih Respon</option>
                            @foreach($prospectResponses as $pr)
                                <option value="{{ $pr->id }}">{{ $pr->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="edit_psp_segment">Segmen</label>
                        <input id="edit_psp_segment" type="text" name="segment" x-model="editData.segment" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                    <div class="space-y-1">
                        <label for="edit_psp_potential">Potensi Donasi (Rp)</label>
                        <input id="edit_psp_potential" type="number" name="potential_amount" min="0" x-model="editData.potential_amount" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                    </div>
                </div>
                <div class="space-y-1">
                    <label for="edit_psp_address">Alamat</label>
                    <input id="edit_psp_address" type="text" name="address" x-model="editData.address" class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px] focus:border-primary-600">
                </div>
                <div class="space-y-1">
                    <label for="edit_psp_notes">Keterangan Follow Up</label>
                    <textarea id="edit_psp_notes" name="notes" x-model="editData.notes" rows="2" class="w-full border border-slate-300 rounded-xl p-3 focus:border-primary-600"></textarea>
                </div>
                <div class="flex justify-end gap-3 pt-3">
                    <button type="button" @click="showEditModal = false" class="px-5 py-2.5 min-h-[44px] rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 font-bold">Batal</button>
                    <button type="submit" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-[#063f5c] hover:bg-[#04324a] text-white font-bold shadow-xs">Perbarui Prospek</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Delete Prospek --}}
    <div x-show="showDeleteModal" x-cloak @keydown.escape.window="showDeleteModal = false" role="dialog" aria-modal="true" aria-labelledby="delete-prospect-title" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60" @click="showDeleteModal = false"></div>
        <div class="relative z-10 bg-white rounded-3xl max-w-sm w-full p-6 shadow-2xl space-y-4 text-center">
            <div class="w-14 h-14 bg-rose-50 text-rose-700 rounded-full flex items-center justify-center text-2xl mx-auto">
                <i class="fa-solid fa-trash-can"></i>
            </div>
            <div class="space-y-1">
                <h2 id="delete-prospect-title" class="text-base font-black text-slate-900">Konfirmasi Hapus</h2>
                <p class="text-xs text-slate-600 font-medium">Apakah Anda yakin ingin menghapus data prospek <span class="font-bold text-slate-900" x-text="selectedName"></span>?</p>
            </div>
            <form :action="'{{ url('admin/prospects') }}/' + selectedId + '/delete'" method="POST" class="flex justify-center gap-3 pt-2">
                @csrf
                @method('DELETE')
                <button type="button" @click="showDeleteModal = false" class="px-5 py-2.5 min-h-[44px] rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 font-bold text-xs">Batal</button>
                <button type="submit" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-rose-700 hover:bg-rose-800 text-white font-bold text-xs shadow-md">Ya, Hapus Data</button>
            </form>
        </div>
    </div>

    {{-- Modal Import CSV --}}
    <div x-show="showImportModal" x-cloak @keydown.escape.window="showImportModal = false" role="dialog" aria-modal="true" aria-labelledby="import-prospect-title" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60" @click="showImportModal = false"></div>
        <div class="relative z-10 bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h2 id="import-prospect-title" class="text-base font-black text-slate-900 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-file-import text-primary-600"></i> Import Data Prospek
                </h2>
                <button type="button" @click="showImportModal = false" aria-label="Tutup modal import prospek" class="w-11 h-11 inline-flex items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 text-lg"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form action="{{ route('admin.prospects.import') }}" method="POST" enctype="multipart/form-data" class="space-y-4 text-xs font-semibold text-slate-700">
                @csrf
                <div class="space-y-1">
                    <label for="import_psp_file">Pilih File Spreadsheet (.xlsx, .xls, .csv)</label>
                    <input id="import_psp_file" type="file" name="file" accept=".xlsx,.xls,.csv,.txt" required class="w-full border border-slate-300 rounded-xl px-4 py-2.5 min-h-[44px]">
                </div>
                <div class="p-3.5 bg-slate-50 border border-slate-200 rounded-xl space-y-1.5 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-slate-800">Format Kolom:</span>
                        <a href="{{ route('admin.prospects.template') }}" class="text-[#063f5c] hover:underline font-bold inline-flex items-center gap-1">
                            <i class="fa-solid fa-download"></i> Unduh Format Template
                        </a>
                    </div>
                    <p class="text-slate-600 leading-relaxed">Tgl Prospek, Nama Lengkap, No HP, Email, Kantor Layanan, Segmen, Fundraiser, Media, Metode, Jenis, Rumpun Program, Campaign, Respon, Keterangan, Potensi Donasi, PIC Prospek</p>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" @click="showImportModal = false" class="px-5 py-2.5 min-h-[44px] rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 font-bold">Batal</button>
                    <button type="submit" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-[#063f5c] hover:bg-[#04324a] text-white font-bold shadow-xs">Upload &amp; Import</button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
