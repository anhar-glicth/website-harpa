@extends('layouts.app')

@section('content')
<section class="max-w-7xl mx-auto px-6 py-20" x-data="{
    showAddModal: false,
    showEditModal: false,
    showDeleteModal: false,
    selectedId: null,
    selectedName: '',
    editData: {
        id: null,
        name: '',
        min_amount: 0,
        min_transactions: 0,
        icon: 'fa-solid fa-medal',
        color: 'slate',
        description: '',
        sort_order: 1,
        status: 'Aktif',
    },
    openEdit(item) {
        this.editData = {
            id: item.id,
            name: item.name ?? '',
            min_amount: item.min_amount ?? 0,
            min_transactions: item.min_transactions ?? 0,
            icon: item.icon ?? 'fa-solid fa-medal',
            color: item.color ?? 'slate',
            description: item.description ?? '',
            sort_order: item.sort_order ?? 1,
            status: item.status ?? 'Aktif',
        };
        this.showEditModal = true;
    },
    openDelete(id, name) {
        this.selectedId = id;
        this.selectedName = name;
        this.showDeleteModal = true;
    }
}">

    <div class="grid grid-cols-1 lg:grid-cols-[280px_1fr] gap-8 items-start">

        {{-- Sidebar --}}
        <aside class="hidden lg:block space-y-5">
            @include('admin.sidebar', ['active' => 'donor_badges'])
        </aside>

        {{-- Main Content --}}
        <div class="space-y-6 min-w-0">

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="space-y-2">
                    <h1 class="text-2xl sm:text-3xl font-montserrat font-black text-slate-900 uppercase tracking-tight italic">
                        Master <span class="text-primary-600">Badge Penghargaan</span>
                    </h1>
                    <div class="w-12 h-1 bg-primary-500 rounded-full"></div>
                    <p class="text-xs text-slate-600 font-semibold">Atur tier penghargaan donatur secara dinamis berdasarkan total donasi dan jumlah transaksi.</p>
                </div>
            </div>

            {{-- Alerts --}}
            @if(session('success'))
                <div role="status" class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-5 py-3.5 rounded-2xl text-sm font-semibold flex items-center gap-3">
                    <i class="fa-solid fa-circle-check text-emerald-700" aria-hidden="true"></i>
                    {{ session('success') }}
                </div>
            @endif
            @if(session('error'))
                <div role="alert" class="bg-rose-50 border border-rose-200 text-rose-800 px-5 py-3.5 rounded-2xl text-sm font-semibold flex items-center gap-3">
                    <i class="fa-solid fa-triangle-exclamation text-rose-700" aria-hidden="true"></i>
                    {{ session('error') }}
                </div>
            @endif
            @if($errors->any())
                <div role="alert" class="bg-rose-50 border border-rose-200 text-rose-800 px-5 py-3.5 rounded-2xl text-sm font-semibold flex items-start gap-3">
                    <i class="fa-solid fa-circle-exclamation text-rose-700 mt-0.5" aria-hidden="true"></i>
                    <ul class="list-disc list-inside space-y-1">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Filter & Table Card --}}
            <div class="bg-white border border-slate-200 rounded-3xl p-6 sm:p-8 shadow-sm space-y-6">

                <form method="GET" action="{{ route('admin.donor_badges') }}" class="flex flex-wrap items-center gap-3 text-xs font-bold text-slate-700 pb-5 border-b border-slate-200">
                    <div class="flex items-center gap-1.5 min-w-[220px] flex-1 sm:flex-none">
                        <label for="badge_filter_keyword" class="text-slate-600 font-bold whitespace-nowrap">Keyword :</label>
                        <input id="badge_filter_keyword" type="text" name="keyword" value="{{ request('keyword') }}" placeholder="Nama atau deskripsi..."
                               class="w-full min-h-[44px] px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold text-slate-800 focus:border-primary-600">
                    </div>
                    <div class="flex items-center gap-1.5 min-w-[140px]">
                        <label for="badge_filter_status" class="text-slate-600 font-bold whitespace-nowrap">Status :</label>
                        <select id="badge_filter_status" name="status" class="w-full min-h-[44px] px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold text-slate-800 focus:border-primary-600">
                            <option value="">Semua</option>
                            <option value="Aktif" {{ request('status') === 'Aktif' ? 'selected' : '' }}>Aktif</option>
                            <option value="Non-Aktif" {{ request('status') === 'Non-Aktif' ? 'selected' : '' }}>Non-Aktif</option>
                        </select>
                    </div>
                    <div class="flex items-center gap-2 ml-auto">
                        <button type="submit" class="inline-flex items-center gap-1.5 min-h-[44px] px-4 py-2 bg-slate-900 hover:bg-slate-950 text-white rounded-xl text-xs font-bold transition-colors shadow-sm">
                            <i class="fa-solid fa-magnifying-glass text-xs" aria-hidden="true"></i> Search
                        </button>
                        <a href="{{ route('admin.donor_badges') }}" aria-label="Reset filter" class="w-11 h-11 inline-flex items-center justify-center bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 rounded-xl transition-colors" title="Reset Filter">
                            <i class="fa-solid fa-rotate text-xs" aria-hidden="true"></i>
                        </a>
                    </div>
                </form>

                <div class="flex items-center justify-between gap-4">
                    <button type="button" @click="showAddModal = true"
                            class="inline-flex items-center gap-2 min-h-[44px] px-5 py-2.5 bg-[#063f5c] hover:bg-[#04324a] text-white rounded-2xl text-xs font-black uppercase tracking-wider shadow-xs transition-colors">
                        <i class="fa-solid fa-plus text-xs" aria-hidden="true"></i> Tambah Badge
                    </button>
                    <div class="text-xs font-semibold text-slate-600">
                        Total: <span class="font-bold text-slate-900">{{ $badges->total() }}</span> Tier Badge
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse whitespace-nowrap">
                        <thead>
                            <tr class="border-b border-slate-200 text-xs font-black uppercase tracking-wider text-slate-600">
                                <th class="py-3 px-4">#</th>
                                <th class="py-3 px-4">Preview Badge</th>
                                <th class="py-3 px-4 text-right">Min. Total Donasi</th>
                                <th class="py-3 px-4 text-center">Min. Transaksi</th>
                                <th class="py-3 px-4">Keterangan</th>
                                <th class="py-3 px-4 text-center">Status</th>
                                <th class="py-3 px-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="text-xs font-semibold text-slate-700 divide-y divide-slate-100">
                            @forelse($badges as $index => $item)
                                <tr class="hover:bg-slate-50/70 transition-colors">
                                    <td class="py-3.5 px-4 font-mono text-slate-600">{{ $badges->firstItem() + $index }}</td>
                                    <td class="py-3.5 px-4">
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full border text-xs font-black uppercase tracking-wider {{ $item->pillClasses() }}">
                                            <i class="{{ $item->icon ?: 'fa-solid fa-medal' }}" aria-hidden="true"></i>
                                            {{ $item->name }}
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-4 text-right font-mono font-black text-slate-900">
                                        Rp {{ number_format($item->min_amount, 0, ',', '.') }}
                                    </td>
                                    <td class="py-3.5 px-4 text-center font-mono">
                                        {{ number_format($item->min_transactions) }}x
                                    </td>
                                    <td class="py-3.5 px-4 text-slate-600 max-w-xs truncate">{{ $item->description ?: '-' }}</td>
                                    <td class="py-3.5 px-4 text-center">
                                        @if($item->status === 'Aktif')
                                            <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-bold">Aktif</span>
                                        @else
                                            <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 border border-slate-200 text-[11px] font-bold">Non-Aktif</span>
                                        @endif
                                    </td>
                                    <td class="py-3.5 px-4 text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button type="button" @click="openEdit({{ json_encode($item) }})" aria-label="Edit badge {{ $item->name }}"
                                                    class="w-11 h-11 inline-flex items-center justify-center rounded-xl text-amber-700 hover:bg-amber-50 transition-colors" title="Edit Badge">
                                                <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                                            </button>
                                            <button type="button" @click="openDelete({{ $item->id }}, '{{ addslashes($item->name) }}')" aria-label="Hapus badge {{ $item->name }}"
                                                    class="w-11 h-11 inline-flex items-center justify-center rounded-xl text-rose-700 hover:bg-rose-50 transition-colors" title="Hapus Badge">
                                                <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="py-12 text-center text-slate-600 font-bold">Belum ada data badge penghargaan.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($badges->hasPages())
                    <div class="pt-2">{{ $badges->links() }}</div>
                @endif
            </div>
        </div>
    </div>

    {{-- Modal: Tambah Badge --}}
    <div x-show="showAddModal" x-cloak @keydown.escape.window="showAddModal = false" role="dialog" aria-modal="true" aria-labelledby="add-badge-title" class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto">
        <div class="fixed inset-0 bg-slate-900/65" @click="showAddModal = false"></div>
        <div class="relative bg-white rounded-3xl shadow-2xl w-full max-w-lg p-6 sm:p-8 space-y-5 z-10">
            <div class="flex items-center justify-between">
                <div>
                    <h2 id="add-badge-title" class="text-lg font-black text-slate-900">Tambah Badge Penghargaan</h2>
                    <p class="text-xs text-slate-600 font-semibold mt-0.5">Tentukan nama tier serta syarat pencapaian donatur</p>
                </div>
                <button type="button" @click="showAddModal = false" aria-label="Tutup modal tambah badge" class="min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-xl hover:bg-slate-100 text-slate-600">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
            <form method="POST" action="{{ route('admin.donor_badges.store') }}" class="space-y-4 text-xs font-semibold text-slate-700">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="add_badge_name" class="block font-black uppercase tracking-wider">Nama Badge <span class="text-rose-700">*</span></label>
                        <input id="add_badge_name" type="text" name="name" required placeholder="Misal: DIAMOND" class="w-full min-h-[44px] px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl uppercase">
                    </div>
                    <div class="space-y-1">
                        <label for="add_badge_order" class="block font-black uppercase tracking-wider">Urutan Tier</label>
                        <input id="add_badge_order" type="number" name="sort_order" value="4" min="0" class="w-full min-h-[44px] px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="add_badge_min_amount" class="block font-black uppercase tracking-wider">Min. Total Donasi (Rp) <span class="text-rose-700">*</span></label>
                        <input id="add_badge_min_amount" type="number" name="min_amount" required min="0" step="any" value="0" class="w-full min-h-[44px] px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                    </div>
                    <div class="space-y-1">
                        <label for="add_badge_min_trx" class="block font-black uppercase tracking-wider">Min. Jumlah Transaksi</label>
                        <input id="add_badge_min_trx" type="number" name="min_transactions" min="0" value="0" class="w-full min-h-[44px] px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="space-y-1">
                        <label for="add_badge_color" class="block font-black uppercase tracking-wider">Warna</label>
                        <select id="add_badge_color" name="color" class="w-full min-h-[44px] px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                            <option value="slate">Silver / Slate</option>
                            <option value="amber">Gold / Amber</option>
                            <option value="sky">Platinum / Biru</option>
                            <option value="emerald">Emerald</option>
                            <option value="indigo">Diamond / Indigo</option>
                            <option value="rose">Ruby / Rose</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="add_badge_icon" class="block font-black uppercase tracking-wider">Ikon</label>
                        <select id="add_badge_icon" name="icon" class="w-full min-h-[44px] px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                            <option value="fa-solid fa-medal">Medal</option>
                            <option value="fa-solid fa-award">Award</option>
                            <option value="fa-solid fa-crown">Crown</option>
                            <option value="fa-solid fa-gem">Diamond / Gem</option>
                            <option value="fa-solid fa-star">Star</option>
                            <option value="fa-solid fa-trophy">Trophy</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="add_badge_status" class="block font-black uppercase tracking-wider">Status</label>
                        <select id="add_badge_status" name="status" class="w-full min-h-[44px] px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                            <option value="Aktif">Aktif</option>
                            <option value="Non-Aktif">Non-Aktif</option>
                        </select>
                    </div>
                </div>
                <div class="space-y-1">
                    <label for="add_badge_desc" class="block font-black uppercase tracking-wider">Deskripsi</label>
                    <input id="add_badge_desc" type="text" name="description" placeholder="Keterangan singkat badge..." class="w-full min-h-[44px] px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                </div>
                <div class="flex gap-3 pt-2">
                    <button type="button" @click="showAddModal = false" class="flex-1 min-h-[44px] py-3 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-2xl font-bold">Batal</button>
                    <button type="submit" class="flex-1 min-h-[44px] py-3 bg-[#063f5c] hover:bg-[#04324a] text-white rounded-2xl font-black">Simpan Badge</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal: Edit Badge --}}
    <div x-show="showEditModal" x-cloak @keydown.escape.window="showEditModal = false" role="dialog" aria-modal="true" aria-labelledby="edit-badge-title" class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto">
        <div class="fixed inset-0 bg-slate-900/65" @click="showEditModal = false"></div>
        <div class="relative bg-white rounded-3xl shadow-2xl w-full max-w-lg p-6 sm:p-8 space-y-5 z-10">
            <div class="flex items-center justify-between">
                <div>
                    <h2 id="edit-badge-title" class="text-lg font-black text-slate-900">Edit Badge Penghargaan</h2>
                    <p class="text-xs text-slate-600 font-semibold mt-0.5">Perbarui syarat dan tampilan badge donatur</p>
                </div>
                <button type="button" @click="showEditModal = false" aria-label="Tutup modal edit badge" class="min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-xl hover:bg-slate-100 text-slate-600">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
            <form method="POST" :action="`{{ url('admin/donor-badges') }}/${editData.id}/update`" class="space-y-4 text-xs font-semibold text-slate-700">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="edit_badge_name" class="block font-black uppercase tracking-wider">Nama Badge <span class="text-rose-700">*</span></label>
                        <input id="edit_badge_name" type="text" name="name" x-model="editData.name" required class="w-full min-h-[44px] px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl uppercase">
                    </div>
                    <div class="space-y-1">
                        <label for="edit_badge_order" class="block font-black uppercase tracking-wider">Urutan Tier</label>
                        <input id="edit_badge_order" type="number" name="sort_order" x-model="editData.sort_order" min="0" class="w-full min-h-[44px] px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="edit_badge_min_amount" class="block font-black uppercase tracking-wider">Min. Total Donasi (Rp) <span class="text-rose-700">*</span></label>
                        <input id="edit_badge_min_amount" type="number" name="min_amount" x-model="editData.min_amount" required min="0" step="any" class="w-full min-h-[44px] px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                    </div>
                    <div class="space-y-1">
                        <label for="edit_badge_min_trx" class="block font-black uppercase tracking-wider">Min. Jumlah Transaksi</label>
                        <input id="edit_badge_min_trx" type="number" name="min_transactions" x-model="editData.min_transactions" min="0" class="w-full min-h-[44px] px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="space-y-1">
                        <label for="edit_badge_color" class="block font-black uppercase tracking-wider">Warna</label>
                        <select id="edit_badge_color" name="color" x-model="editData.color" class="w-full min-h-[44px] px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                            <option value="slate">Silver / Slate</option>
                            <option value="amber">Gold / Amber</option>
                            <option value="sky">Platinum / Biru</option>
                            <option value="emerald">Emerald</option>
                            <option value="indigo">Diamond / Indigo</option>
                            <option value="rose">Ruby / Rose</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="edit_badge_icon" class="block font-black uppercase tracking-wider">Ikon</label>
                        <select id="edit_badge_icon" name="icon" x-model="editData.icon" class="w-full min-h-[44px] px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                            <option value="fa-solid fa-medal">Medal</option>
                            <option value="fa-solid fa-award">Award</option>
                            <option value="fa-solid fa-crown">Crown</option>
                            <option value="fa-solid fa-gem">Diamond / Gem</option>
                            <option value="fa-solid fa-star">Star</option>
                            <option value="fa-solid fa-trophy">Trophy</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="edit_badge_status" class="block font-black uppercase tracking-wider">Status</label>
                        <select id="edit_badge_status" name="status" x-model="editData.status" class="w-full min-h-[44px] px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                            <option value="Aktif">Aktif</option>
                            <option value="Non-Aktif">Non-Aktif</option>
                        </select>
                    </div>
                </div>
                <div class="space-y-1">
                    <label for="edit_badge_desc" class="block font-black uppercase tracking-wider">Deskripsi</label>
                    <input id="edit_badge_desc" type="text" name="description" x-model="editData.description" class="w-full min-h-[44px] px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                </div>
                <div class="flex gap-3 pt-2">
                    <button type="button" @click="showEditModal = false" class="flex-1 min-h-[44px] py-3 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-2xl font-bold">Batal</button>
                    <button type="submit" class="flex-1 min-h-[44px] py-3 bg-[#063f5c] hover:bg-[#04324a] text-white rounded-2xl font-black">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal: Hapus Badge --}}
    <div x-show="showDeleteModal" x-cloak @keydown.escape.window="showDeleteModal = false" role="dialog" aria-modal="true" aria-labelledby="delete-badge-title" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/65" @click="showDeleteModal = false"></div>
        <div class="relative bg-white rounded-3xl shadow-2xl w-full max-w-sm p-8 text-center space-y-5 z-10">
            <div class="w-16 h-16 bg-rose-50 text-rose-700 rounded-2xl flex items-center justify-center text-2xl mx-auto">
                <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
            </div>
            <div class="space-y-1">
                <h2 id="delete-badge-title" class="text-lg font-black text-slate-900">Hapus Badge Penghargaan?</h2>
                <p class="text-xs text-slate-600 font-semibold leading-relaxed">
                    Badge <span class="text-slate-900 font-black" x-text="selectedName"></span> akan dihapus permanen.
                </p>
            </div>
            <form method="POST" :action="`{{ url('admin/donor-badges') }}/${selectedId}/delete`" class="flex gap-3 pt-1">
                @csrf
                @method('DELETE')
                <button type="button" @click="showDeleteModal = false" class="flex-1 min-h-[44px] py-3 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-2xl text-sm font-bold">Batal</button>
                <button type="submit" class="flex-1 min-h-[44px] py-3 bg-rose-700 hover:bg-rose-800 text-white rounded-2xl text-sm font-black">Ya, Hapus</button>
            </form>
        </div>
    </div>

</section>
@endsection
