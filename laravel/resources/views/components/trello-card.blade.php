@props(['todo'])

@php
    $isCompleted = $todo->status === 'completed';
    $isOverdue = !$isCompleted && $todo->deadline && $todo->deadline->isPast();
    $isDueSoon = !$isCompleted && $todo->deadline && $todo->deadline->isToday();
    $canManageCard = auth()->user()?->isAdmin() || (int) $todo->user_id === (int) auth()->id();
    $approvalStatus = $todo->approval_status ?? 'pending';
@endphp

<div data-id="{{ $todo->id }}" 
     data-assignee-id="{{ $todo->user_id }}"
     data-role="{{ $todo->user?->role ?? '' }}"
     data-can-move="{{ $canManageCard ? '1' : '0' }}"
     role="button"
     tabindex="0"
     @click="openDetailModal({{ $todo->toJson() }})"
     @keydown.enter.prevent="openDetailModal({{ $todo->toJson() }})"
     @keydown.space.prevent="openDetailModal({{ $todo->toJson() }})"
     class="trello-card bg-white rounded-2xl p-4 border border-slate-200 shadow-xs hover:shadow-md transition-colors space-y-3 group select-none relative hover:border-primary-400 {{ $canManageCard ? 'trello-draggable cursor-grab active:cursor-grabbing' : 'trello-locked cursor-pointer opacity-90' }}">
    
    <!-- Card Top Header: Status & Proof Indicators -->
    <div class="flex items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-1.5">
            @if($isCompleted)
                <span class="text-xs font-bold text-emerald-700">Selesai</span>
            @elseif($isOverdue)
                <span class="text-xs font-bold text-rose-700">Terlambat ({{ $todo->deadline->format('d M') }})</span>
            @elseif($isDueSoon)
                <span class="text-xs font-bold text-amber-800">Hari ini ({{ $todo->deadline->format('d M') }})</span>
            @elseif($todo->deadline)
                <span class="text-xs font-medium text-slate-600">{{ $todo->deadline->format('d M Y') }}</span>
            @else
                <span class="text-xs font-medium text-slate-500">Tugas</span>
            @endif

            @if($approvalStatus === 'approved')
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-bold">
                    <i class="fa-solid fa-circle-check text-[9px]" aria-hidden="true"></i> Disetujui
                </span>
            @elseif($approvalStatus === 'rejected')
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-50 text-rose-800 border border-rose-200 text-[10px] font-bold">
                    <i class="fa-solid fa-rotate-left text-[9px]" aria-hidden="true"></i> Revisi
                </span>
            @else
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-bold">
                    Menunggu Approval
                </span>
            @endif
        </div>

        <div class="flex items-center gap-2 shrink-0">
            @if(!$canManageCard)
                <span class="text-slate-500 inline-flex items-center gap-1 text-[11px]" title="Terkunci: hanya pemilik kartu atau Super Admin yang dapat memindahkan">
                    <i class="fa-solid fa-lock text-[11px]" aria-hidden="true"></i>
                    <span class="sr-only">Terkunci</span>
                </span>
            @endif
            @if($todo->result_attachment)
                <span class="text-emerald-700 inline-flex items-center gap-1" title="Ada Foto Bukti">
                    <i class="fa-solid fa-paperclip text-xs" aria-hidden="true"></i>
                    <span class="sr-only">Ada Foto Bukti</span>
                </span>
            @endif

            @if($todo->result_note)
                <span class="text-slate-600 inline-flex items-center gap-1" title="Ada Catatan Hasil">
                    <i class="fa-regular fa-comment-dots text-xs" aria-hidden="true"></i>
                    <span class="sr-only">Ada Catatan Hasil</span>
                </span>
            @endif
        </div>
    </div>

    <!-- Task Title & Description -->
    <div class="space-y-1">
        <h3 class="text-sm font-bold text-slate-900 group-hover:text-primary-700 transition-colors leading-snug break-words {{ $isCompleted ? 'line-through text-slate-600' : '' }}">
            {{ $todo->task }}
        </h3>
        @if($todo->description)
            <p class="text-xs text-slate-600 leading-relaxed font-normal break-words">
                {{ $todo->description }}
            </p>
        @endif
    </div>

    <!-- Card Footer: Full Assignee & Assigner -->
    <div class="pt-2.5 border-t border-slate-200 space-y-1 text-xs">
        @if($todo->user)
            <div class="flex items-center gap-2">
                <div class="w-6 h-6 rounded-lg bg-[#063f5c] text-white font-black text-xs flex items-center justify-center uppercase shrink-0" aria-hidden="true">
                    {{ strtoupper(substr($todo->user->name, 0, 1)) }}
                </div>
                <span class="font-bold text-slate-800 leading-snug break-words">{{ $todo->user->name }}</span>
            </div>
        @endif
        @if($todo->assigner)
            <p class="text-xs text-slate-600 font-medium leading-snug break-words {{ $todo->user ? 'pl-8' : '' }}">
                Oleh: {{ $todo->assigner->name }}
            </p>
        @endif
    </div>

</div>

