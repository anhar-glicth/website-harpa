@props([
    'todos' => collect(),
    'workers' => collect(),
    'canAssign' => false,
    'storeRoute' => route('todo.store'),
    'showViewToggle' => true,
    'tableRoute' => null,
    'paginatedTodos' => null,
    'archivedTodos' => null,
    'archivedCount' => 0,
])

@php
    $todosCollection = collect($todos);
    $pendingTodos = $todosCollection->where('status', 'pending');
    $inProgressTodos = $todosCollection->where('status', 'in_progress');
    $completedTodos = $todosCollection->where('status', 'completed');
    $totalCount = $todosCollection->count();
    $completedCount = $completedTodos->count();
    $progressPercent = $totalCount > 0 ? round(($completedCount / $totalCount) * 100) : 0;
    $archivedTodosList = $archivedTodos ?? collect();
@endphp

<!-- SortableJS for smooth drag & drop -->
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>

<div x-data="trelloBoardData()" x-init="initBoard()" class="space-y-6">

    <!-- Toast Notification -->
    <div x-show="toast.show" 
         role="status"
         aria-live="polite"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 transform translate-y-4"
         x-transition:enter-end="opacity-100 transform translate-y-0"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100 transform translate-y-0"
         x-transition:leave-end="opacity-0 transform translate-y-4"
         style="display: none;"
         class="fixed bottom-6 right-6 z-[300] max-w-sm px-5 py-3.5 rounded-2xl shadow-xl flex items-center gap-3 border text-xs font-bold"
         :class="toast.type === 'success' ? 'bg-emerald-700 text-white border-emerald-600 shadow-emerald-700/20' : 'bg-rose-700 text-white border-rose-600 shadow-rose-700/20'">
        <i class="fa-solid" :class="toast.type === 'success' ? 'fa-circle-check text-base' : 'fa-circle-exclamation text-base'"></i>
        <span x-text="toast.message"></span>
    </div>

    <!-- Trello Top Toolbar -->
    <div class="bg-white border border-slate-200 rounded-2xl p-4 sm:p-5 shadow-xs space-y-4">
        
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            
            <!-- Left: View Switcher (Clean Segmented Control) -->
            @if($showViewToggle)
            <div class="bg-slate-100 border border-slate-200/80 p-1 rounded-xl inline-flex items-center gap-1 text-xs font-bold text-slate-600 self-start sm:self-auto">
                <button type="button" @click="setView('kanban')" 
                        :aria-pressed="currentView === 'kanban'"
                        :class="currentView === 'kanban' ? 'bg-white text-slate-900 shadow-xs font-black' : 'text-slate-600 hover:text-slate-900 font-bold'"
                        class="px-3.5 py-2 min-h-[40px] rounded-lg transition-all inline-flex items-center gap-1.5 text-xs uppercase tracking-wider">
                    <i class="fa-solid fa-table-columns text-xs" :class="currentView === 'kanban' ? 'text-primary-700' : 'text-slate-500'" aria-hidden="true"></i>
                    <span>Papan Kanban</span>
                </button>
                <button type="button" @click="setView('table')" 
                        :aria-pressed="currentView === 'table'"
                        :class="currentView === 'table' ? 'bg-white text-slate-900 shadow-xs font-black' : 'text-slate-600 hover:text-slate-900 font-bold'"
                        class="px-3.5 py-2 min-h-[40px] rounded-lg transition-all inline-flex items-center gap-1.5 text-xs uppercase tracking-wider">
                    <i class="fa-solid fa-list-check text-xs" :class="currentView === 'table' ? 'text-primary-700' : 'text-slate-500'" aria-hidden="true"></i>
                    <span>Tabel List</span>
                </button>
                <button type="button" @click="setView('archive')" 
                        :aria-pressed="currentView === 'archive'"
                        :class="currentView === 'archive' ? 'bg-white text-slate-900 shadow-xs font-black' : 'text-slate-600 hover:text-slate-900 font-bold'"
                        class="px-3.5 py-2 min-h-[40px] rounded-lg transition-all inline-flex items-center gap-1.5 text-xs uppercase tracking-wider">
                    <i class="fa-solid fa-box-archive text-xs" :class="currentView === 'archive' ? 'text-primary-700' : 'text-slate-500'" aria-hidden="true"></i>
                    <span>Arsip ({{ $archivedCount }})</span>
                </button>
            </div>
            @endif

            <!-- Right: Completion Progress -->
            <div class="flex items-center gap-3">
                <div class="text-left sm:text-right">
                    <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider block">Penyelesaian Tugas</span>
                    <span class="text-xs font-black text-slate-800">
                        <span x-text="counts.completed">{{ $completedCount }}</span> / <span x-text="counts.total">{{ $totalCount }}</span> Selesai (<span x-text="progressPercent">{{ $progressPercent }}</span>%)
                    </span>
                </div>
                <div class="w-24 sm:w-32 h-2 bg-slate-100 rounded-full overflow-hidden border border-slate-200 shrink-0">
                    <div class="h-full bg-primary-600 rounded-full transition-all duration-500"
                         :style="'width: ' + progressPercent + '%'"></div>
                </div>
            </div>

        </div>

        <!-- Filter Bar -->
        <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center gap-3 text-xs">
            
            <!-- Real-time Search Box -->
            <div class="relative flex-1 min-w-[200px]">
                <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-500 text-xs" aria-hidden="true"></i>
                <input type="text" 
                       aria-label="Cari kartu tugas atau nama staf"
                       x-model="searchQuery" 
                       @input="filterCards()" 
                       placeholder="Cari kartu tugas atau nama staf..." 
                       class="w-full bg-slate-50 border border-slate-300 rounded-xl pl-9 pr-4 py-2 min-h-[44px] text-xs font-medium text-slate-800 placeholder:text-slate-500 focus:border-primary-500 focus:bg-white transition-colors">
            </div>

            @if($workers->count() > 0)
            @php
                $roleFilterOptions = $workers->mapWithKeys(fn($w) => [$w->role => $w->role_label])->filter();
            @endphp
            <!-- Role Filter -->
            <div class="flex items-center gap-2">
                <label for="trello_filter_role" class="text-xs font-bold text-slate-600 uppercase tracking-wider hidden sm:inline shrink-0">Role:</label>
                <select id="trello_filter_role" x-model="selectedRole"
                        @change="filterCards()"
                        class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 min-h-[44px] text-xs font-bold text-slate-700 focus:border-primary-500 cursor-pointer">
                    <option value="">Semua Role</option>
                    @foreach($roleFilterOptions as $rKey => $rLabel)
                        <option value="{{ $rKey }}">{{ $rLabel }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Assignee Filter -->
            <div class="flex items-center gap-2">
                <label for="trello_filter_assignee" class="text-xs font-bold text-slate-600 uppercase tracking-wider hidden sm:inline shrink-0">Pegawai:</label>
                <select id="trello_filter_assignee" x-model="selectedAssignee" 
                        @change="filterCards()" 
                        class="bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 min-h-[44px] text-xs font-bold text-slate-700 focus:border-primary-500 cursor-pointer">
                    <option value="">Semua Pegawai</option>
                    @foreach($workers as $w)
                        <option value="{{ $w->id }}">{{ $w->name }} ({{ $w->role_label }})</option>
                    @endforeach
                </select>
            </div>
            @endif

            <button type="button" x-show="searchQuery || selectedAssignee || selectedRole" 
                    @click="resetFilters()" 
                    style="display: none;"
                    class="min-h-[44px] text-xs font-bold text-rose-700 hover:text-rose-800 underline px-2 cursor-pointer">
                Reset Filter
            </button>
        </div>
    </div>

    <!-- View 1: Trello Kanban Board -->
    <div x-show="currentView === 'kanban'" x-transition class="space-y-4">
        
        <!-- Kanban Columns Grid (3 Lanes) -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-5 items-start">
            
            <!-- Lane 1: To Do (Belum Dikerjakan) -->
            <div class="bg-slate-100 border border-slate-200 rounded-2xl p-4 flex flex-col shadow-xs">
                
                <!-- Lane Header -->
                <div class="flex items-center justify-between pb-3 mb-3 border-b border-slate-200">
                    <div class="flex items-baseline gap-2">
                        <h3 class="font-montserrat font-black text-slate-800 text-xs sm:text-sm uppercase tracking-wider">
                            To Do
                        </h3>
                        <span id="badge-pending" 
                              class="text-xs font-bold text-slate-600 tabular-nums">
                            {{ $pendingTodos->count() }}
                        </span>
                    </div>

                    <button type="button" @click="openCreateModal('pending')" 
                            aria-label="Tambah Kartu di Kolom To Do"
                            class="w-11 h-11 rounded-xl bg-white border border-slate-200 hover:bg-slate-200 text-slate-600 hover:text-slate-900 flex items-center justify-center transition-colors shadow-xs" 
                            title="Tambah Kartu di Kolom Ini">
                        <i class="fa-solid fa-plus text-xs" aria-hidden="true"></i>
                    </button>
                </div>

                <!-- Cards Dropzone -->
                <div id="lane-pending" 
                     data-status="pending" 
                     class="trello-lane space-y-3 min-h-[320px] max-h-[600px] overflow-y-auto pr-1 transition-colors p-0.5 rounded-xl">
                    @forelse($pendingTodos as $item)
                        @include('components.trello-card', ['todo' => $item])
                    @empty
                        <div class="empty-lane-placeholder py-12 text-center text-slate-600 text-xs font-bold space-y-1">
                            <i class="fa-regular fa-clipboard text-slate-500 text-2xl block mb-1" aria-hidden="true"></i>
                            <p>Tidak ada tugas pending</p>
                            <p class="text-xs font-normal text-slate-600">Tarik kartu ke sini atau buat baru</p>
                        </div>
                    @endforelse
                </div>

                <!-- Quick Add Card at Lane Footer -->
                <div class="mt-3 pt-3 border-t border-slate-200">
                    <button type="button" @click="openCreateModal('pending')" 
                            class="w-full py-2.5 px-3 min-h-[44px] rounded-xl bg-white border border-slate-200 text-slate-700 hover:text-[#063f5c] hover:border-primary-400 text-xs font-bold transition-colors flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-plus text-xs" aria-hidden="true"></i> Tambah Kartu Baru
                    </button>
                </div>
            </div>

            <!-- Lane 2: In Progress (Sedang Berjalan) -->
            <div class="bg-slate-100 border border-slate-200 rounded-2xl p-4 flex flex-col shadow-xs">
                
                <!-- Lane Header -->
                <div class="flex items-center justify-between pb-3 mb-3 border-b border-slate-200">
                    <div class="flex items-baseline gap-2">
                        <h3 class="font-montserrat font-black text-slate-900 text-xs sm:text-sm uppercase tracking-wider">
                            In Progress
                        </h3>
                        <span id="badge-in_progress" 
                              class="text-xs font-bold text-[#063f5c] tabular-nums">
                            {{ $inProgressTodos->count() }}
                        </span>
                    </div>

                    <button type="button" @click="openCreateModal('in_progress')" 
                            aria-label="Tambah Kartu di Kolom In Progress"
                            class="w-11 h-11 rounded-xl bg-white border border-slate-200 hover:bg-slate-200 text-slate-600 hover:text-slate-900 flex items-center justify-center transition-colors shadow-xs" 
                            title="Tambah Kartu di Kolom Ini">
                        <i class="fa-solid fa-plus text-xs" aria-hidden="true"></i>
                    </button>
                </div>

                <!-- Cards Dropzone -->
                <div id="lane-in_progress" 
                     data-status="in_progress" 
                     class="trello-lane space-y-3 min-h-[320px] max-h-[600px] overflow-y-auto pr-1 transition-colors p-0.5 rounded-xl">
                    @forelse($inProgressTodos as $item)
                        @include('components.trello-card', ['todo' => $item])
                    @empty
                        <div class="empty-lane-placeholder py-12 text-center text-slate-600 text-xs font-bold space-y-1">
                            <i class="fa-solid fa-hourglass-half text-slate-500 text-2xl block mb-1" aria-hidden="true"></i>
                            <p>Belum ada yang dikerjakan</p>
                            <p class="text-xs font-normal text-slate-600">Tarik tugas ke sini untuk mulai pengerjaan</p>
                        </div>
                    @endforelse
                </div>

                <!-- Quick Add Card at Lane Footer -->
                <div class="mt-3 pt-3 border-t border-slate-200">
                    <button type="button" @click="openCreateModal('in_progress')" 
                            class="w-full py-2.5 px-3 min-h-[44px] rounded-xl bg-white border border-slate-200 text-slate-700 hover:text-[#063f5c] hover:border-primary-400 text-xs font-bold transition-colors flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-plus text-xs" aria-hidden="true"></i> Tambah Kartu Baru
                    </button>
                </div>
            </div>

            <!-- Lane 3: Done (Selesai) -->
            <div class="bg-slate-100 border border-slate-200 rounded-2xl p-4 flex flex-col shadow-xs">
                
                <!-- Lane Header -->
                <div class="flex items-center justify-between pb-3 mb-3 border-b border-slate-200">
                    <div class="flex items-baseline gap-2">
                        <h3 class="font-montserrat font-black text-slate-900 text-xs sm:text-sm uppercase tracking-wider">
                            Selesai (Done)
                        </h3>
                        <span id="badge-completed" 
                              class="text-xs font-bold text-emerald-700 tabular-nums">
                            {{ $completedTodos->count() }}
                        </span>
                    </div>

                    <div class="flex items-center gap-1.5">
                        @if($completedTodos->count() > 0)
                        <button type="button" @click="archiveCompleted()" 
                                class="px-2.5 py-1 text-xs font-bold text-slate-700 hover:text-slate-900 bg-white border border-slate-300 hover:bg-slate-50 rounded-lg transition-colors inline-flex items-center gap-1 shadow-2xs" 
                                title="Arsipkan semua tugas selesai dari papan agar kembali bersih">
                            <i class="fa-solid fa-box-archive text-xs text-slate-500" aria-hidden="true"></i>
                            <span>Arsipkan</span>
                        </button>
                        @endif

                        <button type="button" @click="openCreateModal('completed')" 
                                aria-label="Tambah Kartu di Kolom Selesai"
                                class="w-11 h-11 rounded-xl bg-white border border-slate-200 hover:bg-slate-200 text-slate-600 hover:text-slate-900 flex items-center justify-center transition-colors shadow-xs" 
                                title="Tambah Kartu di Kolom Ini">
                            <i class="fa-solid fa-plus text-xs" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <!-- Cards Dropzone -->
                <div id="lane-completed" 
                     data-status="completed" 
                     class="trello-lane space-y-3 min-h-[320px] max-h-[600px] overflow-y-auto pr-1 transition-colors p-0.5 rounded-xl">
                    @php
                        $displayedCompletedTodos = $completedTodos->take(15);
                        $remainingCompletedCount = $completedTodos->count() - $displayedCompletedTodos->count();
                    @endphp
                    @forelse($displayedCompletedTodos as $item)
                        @include('components.trello-card', ['todo' => $item])
                    @empty
                        <div class="empty-lane-placeholder py-12 text-center text-slate-600 text-xs font-bold space-y-1">
                            <i class="fa-regular fa-circle-check text-slate-500 text-2xl block mb-1" aria-hidden="true"></i>
                            <p>Belum ada tugas selesai</p>
                            <p class="text-xs font-normal text-slate-600">Tarik tugas yang sudah tuntas ke sini</p>
                        </div>
                    @endforelse

                    @if($remainingCompletedCount > 0)
                        <div class="p-3 bg-white border border-slate-200 rounded-xl text-center text-xs text-slate-600 space-y-1 shadow-xs">
                            <p class="font-semibold">+{{ $remainingCompletedCount }} tugas selesai lainnya.</p>
                            <button type="button" @click="archiveCompleted()" class="text-primary-700 hover:text-primary-800 font-bold block mx-auto underline text-xs">
                                Arsipkan semua untuk merapikan papan
                            </button>
                        </div>
                    @endif
                </div>

                <!-- Quick Add Card at Lane Footer -->
                <div class="mt-3 pt-3 border-t border-slate-200">
                    <button type="button" @click="openCreateModal('completed')" 
                            class="w-full py-2.5 px-3 min-h-[44px] rounded-xl bg-white border border-slate-200 text-slate-700 hover:text-[#063f5c] hover:border-primary-400 text-xs font-bold transition-colors flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-plus text-xs" aria-hidden="true"></i> Tambah Kartu Selesai
                    </button>
                </div>
            </div>

        </div>
    </div>

    <!-- View 2: Classic Table View (Active Tasks) -->
    @if($showViewToggle)
    <div x-show="currentView === 'table'" x-transition style="display: none;" class="space-y-4">
        <div class="bg-white border border-slate-200 rounded-3xl p-6 shadow-xs overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-100">
                <div>
                    <h3 class="font-montserrat font-black text-slate-800 text-sm uppercase tracking-wider">
                        Daftar Tabel Tugas Aktif
                    </h3>
                    @if($paginatedTodos && method_exists($paginatedTodos, 'total'))
                        <p class="text-xs text-slate-500 font-medium mt-0.5">
                            Menampilkan {{ $paginatedTodos->count() }} tugas aktif per halaman (Total: {{ $paginatedTodos->total() }} tugas)
                        </p>
                    @endif
                </div>
                @if($tableRoute)
                    <a href="{{ $tableRoute }}" class="px-3.5 py-2 min-h-[44px] bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 rounded-xl text-xs font-bold uppercase tracking-wider inline-flex items-center gap-2 shadow-xs transition-colors">
                        <i class="fa-solid fa-file-excel text-emerald-700"></i>
                        <span>Export Data</span>
                    </a>
                @endif
            </div>

            <div class="overflow-x-auto mt-4">
                <table class="w-full text-left text-xs text-slate-700">
                    <thead class="bg-slate-50 text-xs font-black uppercase tracking-wider text-slate-600 border-b border-slate-100">
                        <tr>
                            <th scope="col" class="py-3 px-4">Tugas</th>
                            <th scope="col" class="py-3 px-4">Pegawai (Untuk)</th>
                            <th scope="col" class="py-3 px-4">Pemberi Tugas</th>
                            <th scope="col" class="py-3 px-4">Status</th>
                            <th scope="col" class="py-3 px-4">Persetujuan</th>
                            <th scope="col" class="py-3 px-4">Deadline</th>
                            <th scope="col" class="py-3 px-4 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-semibold">
                        @forelse(($paginatedTodos ?? $todos) as $t)
                        <tr class="trello-table-row hover:bg-slate-50 transition-colors"
                            data-assignee-id="{{ $t->user_id }}"
                            data-role="{{ $t->user?->role ?? '' }}">
                            <td class="py-3 px-4">
                                <span class="font-bold text-slate-900">{{ $t->task }}</span>
                                @if($t->description)
                                    <p class="text-xs text-slate-600 max-w-sm break-words">{{ $t->description }}</p>
                                @endif
                            </td>
                            <td class="py-3 px-4">
                                <span class="text-[#063f5c] font-bold">{{ $t->user->name ?? '-' }}</span>
                            </td>
                            <td class="py-3 px-4 text-slate-600">
                                {{ $t->assigner->name ?? 'Sistem' }}
                            </td>
                            <td class="py-3 px-4">
                                @if($t->status === 'completed')
                                    <span class="text-xs font-bold text-emerald-700">Selesai</span>
                                @elseif($t->status === 'in_progress')
                                    <span class="text-xs font-bold text-[#063f5c]">In Progress</span>
                                @else
                                    <span class="text-xs font-semibold text-slate-600">To Do</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                @php $apv = $t->approval_status ?? 'pending'; @endphp
                                @if($apv === 'approved')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 text-[11px] font-bold">Disetujui</span>
                                @elseif($apv === 'rejected')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-rose-50 text-rose-800 border border-rose-200 text-[11px] font-bold">Perlu Revisi</span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200 text-[11px] font-bold">Menunggu</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-xs font-mono">
                                {{ $t->deadline ? $t->deadline->format('d M Y H:i') : '-' }}
                            </td>
                            <td class="py-3 px-4 text-center">
                                <button type="button" @click="openDetailModal({{ $t->toJson() }})" aria-label="Buka Detail Tugas {{ $t->task }}"
                                        class="w-9 h-9 inline-flex items-center justify-center text-primary-700 hover:bg-primary-50 rounded-xl transition-colors" title="Buka Detail">
                                    <i class="fa-solid fa-up-right-from-square text-xs" aria-hidden="true"></i>
                                </button>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="text-center py-8 text-slate-600 font-bold">Belum ada tugas aktif yang tercatat.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($paginatedTodos && method_exists($paginatedTodos, 'links'))
                <div class="mt-4 pt-4 border-t border-slate-100">
                    {{ $paginatedTodos->links() }}
                </div>
            @endif
        </div>
    </div>

    <!-- View 3: Archive View (Tugas Diarsipkan) -->
    <div x-show="currentView === 'archive'" x-transition style="display: none;" class="space-y-4">
        <div class="bg-white border border-slate-200 rounded-3xl p-6 shadow-xs overflow-hidden">
            
            <!-- Archive Informative Banner -->
            <div class="p-4 bg-slate-50 border border-slate-200 rounded-2xl flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 text-xs mb-5 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-[#063f5c] text-white flex items-center justify-center shrink-0 shadow-xs">
                        <i class="fa-solid fa-box-archive text-base" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h3 class="font-montserrat font-black text-slate-900 text-sm uppercase tracking-wider">
                            Kotak Arsip Tugas Selesai ({{ $archivedCount }})
                        </h3>
                        <p class="text-slate-600 font-medium mt-0.5">
                            Tugas di bawah ini telah diselesaikan dan disimpan dalam arsip agar papan Kanban tetap rapi. Anda dapat memulihkannya kembali ke papan aktif sewaktu-waktu jika diperlukan.
                        </p>
                    </div>
                </div>
                <button type="button" @click="setView('kanban')" class="px-4 py-2 min-h-[44px] bg-white border border-slate-300 hover:bg-slate-100 text-slate-800 rounded-xl font-bold uppercase tracking-wider text-xs transition-colors inline-flex items-center gap-2 shrink-0">
                    <i class="fa-solid fa-arrow-left text-xs" aria-hidden="true"></i>
                    <span>Kembali ke Papan</span>
                </button>
            </div>

            <!-- Archived Table -->
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-700">
                    <thead class="bg-slate-50 text-xs font-black uppercase tracking-wider text-slate-600 border-b border-slate-100">
                        <tr>
                            <th scope="col" class="py-3 px-4">Tugas</th>
                            <th scope="col" class="py-3 px-4">Pegawai (Untuk)</th>
                            <th scope="col" class="py-3 px-4">Pemberi Tugas</th>
                            <th scope="col" class="py-3 px-4">Status</th>
                            <th scope="col" class="py-3 px-4">Diarsipkan Pada</th>
                            <th scope="col" class="py-3 px-4 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-semibold">
                        @forelse($archivedTodosList as $t)
                        <tr class="hover:bg-slate-50 transition-colors">
                            <td class="py-3 px-4">
                                <span class="font-bold text-slate-900">{{ $t->task }}</span>
                                @if($t->description)
                                    <p class="text-xs text-slate-600 max-w-sm break-words">{{ $t->description }}</p>
                                @endif
                            </td>
                            <td class="py-3 px-4">
                                <span class="text-[#063f5c] font-bold">{{ $t->user->name ?? '-' }}</span>
                            </td>
                            <td class="py-3 px-4 text-slate-600">
                                {{ $t->assigner->name ?? 'Sistem' }}
                            </td>
                            <td class="py-3 px-4">
                                <span class="text-xs font-bold text-slate-700 uppercase tracking-wider bg-slate-100 px-2.5 py-1 rounded-md border border-slate-200 inline-flex items-center gap-1.5">
                                    <i class="fa-solid fa-box-archive text-[10px] text-slate-500" aria-hidden="true"></i>
                                    Diarsipkan
                                </span>
                            </td>
                            <td class="py-3 px-4 text-xs font-mono text-slate-600">
                                {{ $t->updated_at ? $t->updated_at->format('d M Y H:i') : '-' }}
                            </td>
                            <td class="py-3 px-4 text-center">
                                <div class="inline-flex items-center gap-1.5 justify-center">
                                    @if(auth()->user()?->isAdmin() || (int) $t->user_id === (int) auth()->id())
                                        <button type="button" @click="restoreCard({{ $t->id }})" aria-label="Pulihkan tugas {{ $t->task }} ke papan aktif"
                                                class="px-2.5 py-1.5 min-h-[36px] inline-flex items-center gap-1.5 text-emerald-800 bg-emerald-50 hover:bg-emerald-100 rounded-xl transition-colors border border-emerald-200 text-xs font-bold" title="Pulihkan tugas ini ke papan aktif">
                                            <i class="fa-solid fa-rotate-left text-xs" aria-hidden="true"></i>
                                            <span>Pulihkan</span>
                                        </button>
                                    @endif
                                    <button type="button" @click="openDetailModal({{ $t->toJson() }})" aria-label="Buka detail tugas {{ $t->task }}"
                                            class="w-9 h-9 inline-flex items-center justify-center text-primary-700 hover:bg-primary-50 rounded-xl transition-colors" title="Buka Detail">
                                        <i class="fa-solid fa-up-right-from-square text-xs" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="text-center py-10 text-slate-500 font-bold">
                                <div class="flex flex-col items-center justify-center gap-2">
                                    <i class="fa-solid fa-box-archive text-slate-500 text-3xl" aria-hidden="true"></i>
                                    <p>Belum ada tugas yang diarsipkan.</p>
                                </div>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($archivedTodos && method_exists($archivedTodos, 'links'))
                <div class="mt-4 pt-4 border-t border-slate-100">
                    {{ $archivedTodos->links() }}
                </div>
            @endif
        </div>
    </div>
    @endif

    <!-- Modal 1: Trello Card Detail Modal -->
    <div x-show="detailModal.open" 
         x-cloak
         @keydown.escape.window="detailModal.open = false"
         role="dialog"
         aria-modal="true"
         aria-labelledby="trello-detail-title"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         style="display: none;" 
         class="fixed inset-0 z-[250] flex items-center justify-center p-4 overflow-y-auto">
        <div class="fixed inset-0 bg-slate-950/60" @click="detailModal.open = false"></div>
        
        <div class="relative z-10 bg-white border border-slate-100 w-full max-w-xl rounded-3xl p-6 sm:p-8 shadow-2xl space-y-6 my-8">
            
            <button type="button" @click="detailModal.open = false" aria-label="Tutup modal detail tugas"
                    class="w-11 h-11 inline-flex items-center justify-center rounded-xl absolute top-4 right-4 text-slate-600 hover:text-slate-900 hover:bg-slate-100 transition-colors">
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>

            <!-- Modal Header -->
            <div class="space-y-2 pr-10">
                <div class="flex items-center gap-2">
                    <span class="text-xs font-black uppercase tracking-wider"
                          :class="detailModal.data.status === 'completed' ? 'text-emerald-700' : (detailModal.data.status === 'in_progress' ? 'text-[#063f5c]' : 'text-slate-600')"
                          x-text="detailModal.data.status === 'completed' ? 'Selesai (Done)' : (detailModal.data.status === 'in_progress' ? 'In Progress' : 'To Do')"></span>
                    <span class="text-xs text-slate-500 font-bold" x-text="'#' + detailModal.data.id"></span>
                </div>
                <h2 id="trello-detail-title" class="text-lg sm:text-xl font-montserrat font-black text-slate-900 tracking-tight" 
                    x-text="detailModal.data.task"></h2>
            </div>

            <!-- Modal Metadata Grid -->
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 p-4 bg-slate-50 border border-slate-100 rounded-2xl text-xs">
                <div>
                    <span class="block text-xs font-bold uppercase tracking-wider text-slate-600">Pegawai (Untuk)</span>
                    <span class="font-bold text-slate-800" x-text="detailModal.data.user ? detailModal.data.user.name : '-'"></span>
                </div>
                <div>
                    <span class="block text-xs font-bold uppercase tracking-wider text-slate-600">Pemberi Tugas</span>
                    <span class="font-bold text-slate-800" x-text="detailModal.data.assigner ? detailModal.data.assigner.name : 'Sistem'"></span>
                </div>
                <div>
                    <span class="block text-xs font-bold uppercase tracking-wider text-slate-600">Batas Waktu</span>
                    <span class="font-bold text-red-700" x-text="formatDate(detailModal.data.deadline)"></span>
                </div>
            </div>

            <!-- Deskripsi -->
            <div class="space-y-1.5">
                <span class="text-xs font-black uppercase tracking-wider text-slate-600">Deskripsi / Rincian Penugasan</span>
                <div class="p-3.5 bg-slate-50 border border-slate-100 rounded-2xl text-xs text-slate-700 leading-relaxed min-h-[60px]"
                     x-text="detailModal.data.description || 'Tidak ada catatan deskripsi tambahan.'">
                </div>
            </div>

            <!-- Ubah Status Cepat -->
            <div class="space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-black uppercase tracking-wider text-slate-600">Pindahkan Status Kartu:</span>
                    <template x-if="!canManageDetail">
                        <span class="text-xs font-bold text-amber-800 bg-amber-50 border border-amber-200 px-2.5 py-0.5 rounded-md inline-flex items-center gap-1">
                            <i class="fa-solid fa-lock text-[10px]" aria-hidden="true"></i> Terkunci (Milik Staf Lain)
                        </span>
                    </template>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <button type="button" @click="changeStatusInModal('pending')" 
                            :disabled="!canManageDetail"
                            :class="[detailModal.data.status === 'pending' ? 'bg-[#063f5c] text-white border-[#063f5c] shadow-xs' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50', !canManageDetail ? 'opacity-50 cursor-not-allowed' : '']"
                            class="py-2.5 px-2 min-h-[44px] border rounded-xl text-xs font-black uppercase tracking-wider transition-colors flex items-center justify-center gap-1.5">
                        <i class="fa-regular fa-clipboard" aria-hidden="true"></i> To Do
                    </button>
                    <button type="button" @click="changeStatusInModal('in_progress')" 
                            :disabled="!canManageDetail"
                            :class="[detailModal.data.status === 'in_progress' ? 'bg-[#063f5c] text-white border-[#063f5c] shadow-xs' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50', !canManageDetail ? 'opacity-50 cursor-not-allowed' : '']"
                            class="py-2.5 px-2 min-h-[44px] border rounded-xl text-xs font-black uppercase tracking-wider transition-colors flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-hourglass-half" aria-hidden="true"></i> In Progress
                    </button>
                    <button type="button" @click="changeStatusInModal('completed')" 
                            :disabled="!canManageDetail"
                            :class="[detailModal.data.status === 'completed' ? 'bg-[#063f5c] text-white border-[#063f5c] shadow-xs' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50', !canManageDetail ? 'opacity-50 cursor-not-allowed' : '']"
                            class="py-2.5 px-2 min-h-[44px] border rounded-xl text-xs font-black uppercase tracking-wider transition-colors flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-check" aria-hidden="true"></i> Selesai
                    </button>
                </div>
                <template x-if="!canManageDetail">
                    <p class="text-xs text-slate-600 bg-slate-50 border border-slate-200 rounded-xl px-3 py-2">
                        Hanya pemilik tugas ini atau Super Admin yang dapat memindahkan status atau mengarsipkan kartu ini. Penghapusan dan persetujuan hanya dapat dilakukan oleh Super Admin.
                    </p>
                </template>
            </div>

            <!-- Persetujuan Super Admin -->
            <div class="p-4 bg-slate-50 border border-slate-200 rounded-2xl space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-black uppercase tracking-wider text-slate-700">Status Persetujuan Admin</span>
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold border"
                          :class="(detailModal.data.approval_status === 'approved')
                              ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                              : ((detailModal.data.approval_status === 'rejected')
                                  ? 'bg-rose-50 text-rose-800 border-rose-200'
                                  : 'bg-amber-50 text-amber-800 border-amber-200')"
                          x-text="detailModal.data.approval_status === 'approved' ? 'Disetujui Admin' : (detailModal.data.approval_status === 'rejected' ? 'Perlu Revisi' : 'Menunggu Persetujuan')">
                    </span>
                </div>
                <template x-if="detailModal.data.approver && detailModal.data.approved_at">
                    <p class="text-xs text-slate-600">
                        Diputuskan oleh <strong x-text="detailModal.data.approver.name"></strong> pada <span x-text="formatDate(detailModal.data.approved_at)"></span>.
                    </p>
                </template>
                <div x-show="isAdmin" class="flex flex-wrap items-center gap-2 pt-1">
                    <button type="button" @click="approveCard(detailModal.data.id, 'approved')"
                            class="min-h-[40px] px-3.5 py-2 bg-emerald-700 hover:bg-emerald-800 text-white rounded-xl text-xs font-bold transition-colors inline-flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-circle-check" aria-hidden="true"></i> Setujui Tugas
                    </button>
                    <button type="button" @click="approveCard(detailModal.data.id, 'rejected')"
                            class="min-h-[40px] px-3.5 py-2 bg-white hover:bg-rose-50 text-rose-700 border border-rose-300 rounded-xl text-xs font-bold transition-colors inline-flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Minta Revisi
                    </button>
                </div>
            </div>

            <!-- Bukti & Laporan Hasil (Upload / View) -->
            <div class="border-t border-slate-100 pt-4 space-y-4">
                <span class="text-xs font-black uppercase tracking-wider text-slate-600 block">Laporan &amp; Bukti Hasil Kerja</span>
                
                <!-- Existing Proof Image -->
                <template x-if="detailModal.data.result_attachment">
                    <div class="p-3 bg-slate-50 border border-slate-200 rounded-2xl space-y-2">
                        <span class="text-xs font-bold text-slate-600 uppercase tracking-wider block">Foto Bukti Terlampir:</span>
                        <a :href="detailModal.data.result_attachment" target="_blank" class="block group relative overflow-hidden rounded-xl border border-slate-200 max-h-48">
                            <img :src="detailModal.data.result_attachment" class="w-full object-cover" alt="Bukti Pelaksanaan">
                            <div class="absolute inset-0 bg-slate-900/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center text-white text-xs font-bold gap-2">
                                <i class="fa-solid fa-magnifying-glass-plus"></i> Lihat Ukuran Asli
                            </div>
                        </a>
                    </div>
                </template>

                <!-- Existing / Update Note (Hanya pemilik kartu atau Super Admin) -->
                <form x-show="canManageDetail" :action="'{{ url('todo') }}/' + detailModal.data.id + '/update'" method="POST" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    <input type="hidden" name="status" :value="detailModal.data.status">
                    
                    <div>
                        <label for="trello_detail_note" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1">Catatan Hasil Pelaksanaan:</label>
                        <textarea id="trello_detail_note" name="result_note" rows="2" 
                                  x-model="detailModal.data.result_note"
                                  placeholder="Tuliskan keterangan penyelesaian tugas lapangan..." 
                                  class="w-full bg-slate-50 border border-slate-300 rounded-2xl p-3 text-xs font-semibold text-slate-800 focus:border-primary-500"></textarea>
                    </div>

                    <div>
                        <label for="trello_detail_attachment" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1">Unggah / Ganti Foto Bukti:</label>
                        <input id="trello_detail_attachment" type="file" name="result_attachment" accept="image/*" class="w-full bg-slate-50 border border-slate-300 rounded-2xl p-2.5 min-h-[44px] text-xs text-slate-700">
                    </div>

                    <div class="flex items-center justify-between gap-3 pt-2">
                        <div class="flex items-center gap-2">
                            <!-- Delete Card Button (Super Admin Only) -->
                            <button type="button"
                                    x-show="isAdmin"
                                    @click="deleteCard(detailModal.data.id)"
                                    class="px-3.5 py-2.5 min-h-[44px] text-rose-700 hover:bg-rose-50 rounded-xl text-xs font-bold transition-colors flex items-center gap-1.5 cursor-pointer">
                                <i class="fa-regular fa-trash-can" aria-hidden="true"></i> Hapus
                            </button>

                            <!-- Archive Single Card Button -->
                            <button type="button" 
                                    x-show="detailModal.data.status === 'completed'"
                                    @click="archiveCard(detailModal.data.id)"
                                    class="px-3.5 py-2.5 min-h-[44px] text-slate-700 hover:bg-slate-100 rounded-xl text-xs font-bold transition-colors flex items-center gap-1.5"
                                    title="Arsipkan kartu ini dari papan">
                                <i class="fa-solid fa-box-archive text-xs"></i> Arsipkan
                            </button>
                        </div>

                        <button type="submit" 
                                class="px-5 py-2.5 min-h-[44px] bg-primary-600 hover:bg-primary-700 text-white rounded-xl text-xs font-black uppercase tracking-wider transition-colors shadow-sm">
                            Simpan Laporan
                        </button>
                    </div>
                </form>
            </div>

        </div>
    </div>

    <!-- Modal 2: Create New Task Modal -->
    <div x-show="createModal.open" 
         x-cloak
         @keydown.escape.window="createModal.open = false"
         role="dialog"
         aria-modal="true"
         aria-labelledby="trello-create-title"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         style="display: none;" 
         class="fixed inset-0 z-[250] flex items-center justify-center p-4 overflow-y-auto">
        <div class="fixed inset-0 bg-slate-950/60" @click="createModal.open = false"></div>
        
        <div class="relative z-10 bg-white border border-slate-100 w-full max-w-lg rounded-3xl p-6 sm:p-8 shadow-2xl space-y-6 my-8">
            
            <button type="button" @click="createModal.open = false" aria-label="Tutup modal tambah tugas"
                    class="w-11 h-11 inline-flex items-center justify-center rounded-xl absolute top-4 right-4 text-slate-600 hover:text-slate-900 hover:bg-slate-100 transition-colors">
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>

            <!-- Modal Header -->
            <div class="space-y-1 pr-10">
                <h2 id="trello-create-title" class="text-lg font-montserrat font-black text-slate-900 uppercase tracking-tight italic">
                    Tambah <span class="text-primary-600">Tugas Baru</span>
                </h2>
                <p class="text-xs text-slate-600 font-bold uppercase tracking-wider">
                    Buat kartu tugas baru untuk kolom <span class="text-primary-700 uppercase" x-text="createModal.targetStatus"></span>
                </p>
            </div>

            <!-- Form -->
            <form action="{{ $storeRoute }}" method="POST" class="space-y-4">
                @csrf
                <input type="hidden" name="status" :value="createModal.targetStatus">

                @if($canAssign && $workers->count() > 0)
                <div>
                    <label for="trello_create_user" class="block text-xs font-black uppercase tracking-wider text-slate-600 mb-1.5">Pilih Pegawai / Staf Pelaksana:</label>
                    <select id="trello_create_user" name="user_id" required class="w-full bg-slate-50 border border-slate-300 rounded-2xl px-4 py-3 min-h-[44px] text-xs font-bold text-slate-800 focus:border-primary-500">
                        <option value="" disabled selected>Pilih salah satu staf...</option>
                        @foreach($workers as $w)
                            <option value="{{ $w->id }}">{{ $w->name }} ({{ $w->role_label }})</option>
                        @endforeach
                    </select>
                </div>
                @else
                <input type="hidden" name="user_id" value="{{ Auth::id() }}">
                @endif

                <div>
                    <label for="trello_create_task" class="block text-xs font-black uppercase tracking-wider text-slate-600 mb-1.5">Judul Tugas:</label>
                    <input id="trello_create_task" type="text" name="task" required placeholder="Contoh: Distribusi sembako di Posko A..." 
                           class="w-full bg-slate-50 border border-slate-300 rounded-2xl px-4 py-3 min-h-[44px] text-xs font-bold text-slate-800 focus:border-primary-500">
                </div>

                <div>
                    <label for="trello_create_desc" class="block text-xs font-black uppercase tracking-wider text-slate-600 mb-1.5">Deskripsi Detail:</label>
                    <textarea id="trello_create_desc" name="description" rows="3" placeholder="Rincian arahan, PIC lapangan, atau catatan khusus..." 
                              class="w-full bg-slate-50 border border-slate-300 rounded-2xl p-3 text-xs font-semibold text-slate-800 focus:border-primary-500"></textarea>
                </div>

                <div>
                    <label for="trello_create_deadline" class="block text-xs font-black uppercase tracking-wider text-slate-600 mb-1.5">Batas Waktu (Deadline):</label>
                    <input id="trello_create_deadline" type="datetime-local" name="deadline" 
                           class="w-full bg-slate-50 border border-slate-300 rounded-2xl px-4 py-3 min-h-[44px] text-xs font-bold text-slate-800 focus:border-primary-500">
                </div>

                <div class="pt-2">
                    <button type="submit" 
                            class="w-full min-h-[44px] bg-primary-600 hover:bg-primary-700 text-white font-black text-xs uppercase tracking-wider py-3.5 rounded-2xl shadow-lg shadow-primary-600/10 transition-colors">
                        Simpan &amp; Buat Kartu Tugas
                    </button>
                </div>
            </form>

        </div>
    </div>

</div>

<!-- Component Logic -->
<script>
function trelloBoardData() {
    return {
        currentView: (() => {
            const params = new URLSearchParams(window.location.search);
            if (params.get('status') === 'archived' || params.get('view') === 'archive') return 'archive';
            if (params.get('view') === 'table') return 'table';
            return 'kanban';
        })(),
        searchQuery: '',
        selectedAssignee: '',
        selectedRole: '',
        toast: {
            show: false,
            message: '',
            type: 'success'
        },
        counts: {
            pending: {{ $pendingTodos->count() }},
            in_progress: {{ $inProgressTodos->count() }},
            completed: {{ $completedTodos->count() }},
            total: {{ $totalCount }}
        },
        isAdmin: {{ auth()->user()?->isAdmin() ? 'true' : 'false' }},
        currentUserId: {{ (int) auth()->id() }},
        detailModal: {
            open: false,
            data: {}
        },
        createModal: {
            open: false,
            targetStatus: 'pending'
        },
        get canManageDetail() {
            return this.isAdmin || Number(this.detailModal.data.user_id) === this.currentUserId;
        },
        get progressPercent() {
            return this.counts.total > 0 ? Math.round((this.counts.completed / this.counts.total) * 100) : 0;
        },
        setView(view) {
            this.currentView = view;
            const url = new URL(window.location.href);
            if (view === 'archive') {
                url.searchParams.set('status', 'archived');
                url.searchParams.delete('view');
            } else if (view === 'table') {
                url.searchParams.set('view', 'table');
                url.searchParams.delete('status');
            } else {
                url.searchParams.delete('status');
                url.searchParams.delete('view');
            }
            window.history.replaceState({}, '', url);
        },
        showToast(msg, type = 'success') {
            this.toast.message = msg;
            this.toast.type = type;
            this.toast.show = true;
            setTimeout(() => { this.toast.show = false; }, 3500);
        },
        formatDate(dateStr) {
            if (!dateStr) return '-';
            try {
                const d = new Date(dateStr);
                return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
            } catch(e) {
                return dateStr;
            }
        },
        openCreateModal(status = 'pending') {
            this.createModal.targetStatus = status;
            this.createModal.open = true;
        },
        openDetailModal(item) {
            this.detailModal.data = Object.assign({}, item);
            this.detailModal.open = true;
        },
        changeStatusInModal(newStatus) {
            if (!this.canManageDetail) {
                this.showToast('Hanya pemilik tugas atau Super Admin yang dapat memindahkan kartu ini.', 'error');
                return;
            }
            const cardId = this.detailModal.data.id;
            this.detailModal.data.status = newStatus;
            
            // Move card visually
            const cardEl = document.querySelector(`.trello-card[data-id="${cardId}"]`);
            const targetLane = document.getElementById('lane-' + newStatus);
            if (cardEl && targetLane) {
                targetLane.appendChild(cardEl);
                this.updateCounts();
            }

            // Sync with server
            fetch('{{ url("todo") }}/' + cardId + '/move', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ status: newStatus })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    this.showToast('Status berhasil diubah ke ' + (newStatus === 'completed' ? 'Selesai' : (newStatus === 'in_progress' ? 'In Progress' : 'To Do')), 'success');
                } else {
                    this.showToast(data.message || 'Gagal mengubah status.', 'error');
                }
            })
            .catch(() => {
                this.showToast('Koneksi terganggu.', 'error');
            });
        },
        deleteCard(cardId) {
            if (!this.isAdmin) {
                this.showToast('Hanya Super Admin yang dapat menghapus item To Do List.', 'error');
                return;
            }
            if (!confirm('Apakah Anda yakin ingin menghapus kartu tugas ini?')) return;
            
            fetch('{{ url("todo") }}/' + cardId + '/delete', {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const cardEl = document.querySelector(`.trello-card[data-id="${cardId}"]`);
                    if (cardEl) cardEl.remove();
                    this.detailModal.open = false;
                    this.updateCounts();
                    this.showToast('Tugas berhasil dihapus.', 'success');
                } else {
                    this.showToast(data.message || 'Gagal menghapus tugas.', 'error');
                }
            })
            .catch(() => {
                this.showToast('Koneksi terganggu.', 'error');
            });
        },
        approveCard(cardId, approvalStatus = 'approved') {
            if (!this.isAdmin) {
                this.showToast('Hanya Super Admin yang dapat menyetujui item To Do List.', 'error');
                return;
            }

            fetch('{{ url("todo") }}/' + cardId + '/approve', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ approval_status: approvalStatus })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if (data.todo) {
                        this.detailModal.data = Object.assign({}, data.todo);
                    } else {
                        this.detailModal.data.approval_status = approvalStatus;
                    }
                    this.showToast(data.message || 'Status persetujuan tugas berhasil diperbarui.', 'success');
                    setTimeout(() => window.location.reload(), 900);
                } else {
                    this.showToast(data.message || 'Gagal memperbarui persetujuan tugas.', 'error');
                }
            })
            .catch(() => {
                this.showToast('Koneksi terganggu.', 'error');
            });
        },
        archiveCompleted() {
            if (!confirm('Arsipkan semua tugas yang sudah selesai? Kartu akan dibersihkan dari papan Kanban, namun riwayat pekerjaan tetap tersimpan aman di database dan tabel list.')) return;

            fetch('{{ route("admin.tasks.archive_completed") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    user_id: this.selectedAssignee || null
                })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const lane = document.getElementById('lane-completed');
                    if (lane) {
                        lane.querySelectorAll('.trello-card').forEach(el => el.remove());
                        const existingPlaceholder = lane.querySelector('.empty-lane-placeholder');
                        if (!existingPlaceholder) {
                            lane.insertAdjacentHTML('beforeend', `
                                <div class="empty-lane-placeholder py-12 text-center text-slate-600 text-xs font-bold space-y-1">
                                    <i class="fa-regular fa-circle-check text-slate-500 text-2xl block mb-1" aria-hidden="true"></i>
                                    <p>Papan tugas telah diarsipkan & bersih</p>
                                    <p class="text-xs font-normal text-slate-600">Tarik tugas yang tuntas berikutnya ke sini</p>
                                </div>
                            `);
                        }
                    }
                    this.updateCounts();
                    this.showToast(data.message || 'Tugas selesai berhasil diarsipkan.', 'success');
                    setTimeout(() => window.location.reload(), 1200);
                } else {
                    this.showToast(data.message || 'Gagal mengarsipkan tugas.', 'error');
                }
            })
            .catch(() => {
                this.showToast('Koneksi terganggu.', 'error');
            });
        },
        archiveCard(cardId) {
            if (!confirm('Arsipkan kartu tugas ini dari papan?')) return;

            fetch('{{ url("todo") }}/' + cardId + '/archive', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const cardEl = document.querySelector(`.trello-card[data-id="${cardId}"]`);
                    if (cardEl) cardEl.remove();
                    this.detailModal.open = false;
                    this.updateCounts();
                    this.showToast('Kartu berhasil diarsipkan.', 'success');
                } else {
                    this.showToast(data.message || 'Gagal mengarsipkan kartu.', 'error');
                }
            })
            .catch(() => {
                this.showToast('Koneksi terganggu.', 'error');
            });
        },
        restoreCard(cardId) {
            if (!confirm('Kembalikan tugas ini ke papan tugas aktif?')) return;

            fetch('{{ url("todo") }}/' + cardId + '/restore', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    this.showToast(data.message || 'Tugas berhasil dipulihkan ke papan aktif.', 'success');
                    setTimeout(() => window.location.reload(), 800);
                } else {
                    this.showToast(data.message || 'Gagal memulihkan tugas.', 'error');
                }
            })
            .catch(() => {
                this.showToast('Koneksi terganggu.', 'error');
            });
        },
        filterCards() {
            const q = this.searchQuery.toLowerCase().trim();
            const assignee = this.selectedAssignee;
            const role = this.selectedRole;
            const matchElement = (el) => {
                const text = el.textContent.toLowerCase();
                const elAssignee = el.getAttribute('data-assignee-id');
                const elRole = el.getAttribute('data-role') || '';
                const matchesSearch = !q || text.includes(q);
                const matchesAssignee = !assignee || elAssignee === assignee;
                const matchesRole = !role || elRole === role;
                el.style.display = (matchesSearch && matchesAssignee && matchesRole) ? '' : 'none';
            };

            document.querySelectorAll('.trello-card').forEach(matchElement);
            document.querySelectorAll('.trello-table-row').forEach(matchElement);
        },
        resetFilters() {
            this.searchQuery = '';
            this.selectedAssignee = '';
            this.selectedRole = '';
            this.filterCards();
        },
        updateCounts() {
            const pCount = document.querySelectorAll('#lane-pending .trello-card').length;
            const ipCount = document.querySelectorAll('#lane-in_progress .trello-card').length;
            const cCount = document.querySelectorAll('#lane-completed .trello-card').length;

            this.counts.pending = pCount;
            this.counts.in_progress = ipCount;
            this.counts.completed = cCount;
            this.counts.total = pCount + ipCount + cCount;

            const bP = document.getElementById('badge-pending');
            const bIP = document.getElementById('badge-in_progress');
            const bC = document.getElementById('badge-completed');
            if (bP) bP.textContent = pCount;
            if (bIP) bIP.textContent = ipCount;
            if (bC) bC.textContent = cCount;
        },
        initBoard() {
            const self = this;

            // Global listener to open create task modal from page header CTA
            window.addEventListener('open-create-task-modal', (e) => {
                const target = (e && e.detail && e.detail.status) ? e.detail.status : 'pending';
                self.openCreateModal(target);
            });

            const lanes = ['pending', 'in_progress', 'completed'];

            lanes.forEach(status => {
                const el = document.getElementById('lane-' + status);
                if (!el) return;

                new Sortable(el, {
                    group: 'trello-kanban-board',
                    animation: 250,
                    ghostClass: 'opacity-30',
                    chosenClass: 'scale-[1.02]',
                    dragClass: 'shadow-2xl',
                    draggable: '.trello-card:not(.trello-locked)',
                    filter: '.empty-lane-placeholder, .trello-locked',
                    preventOnFilter: true,
                    onEnd: function(evt) {
                        const itemEl = evt.item;
                        const cardId = itemEl.getAttribute('data-id');
                        const fromStatus = evt.from.getAttribute('data-status');
                        const toStatus = evt.to.getAttribute('data-status');

                        if (!cardId || fromStatus === toStatus) return;

                        self.updateCounts();

                        // Call AJAX to persist
                        fetch('{{ url("todo") }}/' + cardId + '/move', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({ status: toStatus })
                        })
                        .then(res => res.json())
                        .then(data => {
                            if (data.success) {
                                const label = toStatus === 'completed' ? 'Selesai' : (toStatus === 'in_progress' ? 'In Progress' : 'To Do');
                                self.showToast('Status dipindahkan ke: ' + label, 'success');
                            } else {
                                // Revert
                                evt.from.appendChild(itemEl);
                                self.updateCounts();
                                self.showToast(data.message || 'Gagal memindahkan kartu.', 'error');
                            }
                        })
                        .catch(() => {
                            evt.from.appendChild(itemEl);
                            self.updateCounts();
                            self.showToast('Gagal terhubung ke server.', 'error');
                        });
                    }
                });
            });
        }
    };
}
</script>

