@extends('layouts.app')

@section('content')
<section class="max-w-7xl mx-auto px-6 py-12">
    <div class="grid grid-cols-1 lg:grid-cols-4 gap-8">
        
        <!-- Sidebar Menu -->
        <div class="hidden lg:block lg:col-span-1 space-y-6">
            @include('admin.sidebar', ['active' => 'attendance'])
        </div>

        <!-- Dashboard Content -->
        <div class="lg:col-span-3 space-y-6">

            @if(session('success'))
                <div role="status" class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-5 py-3.5 rounded-2xl text-sm font-semibold flex items-center gap-3">
                    <i class="fa-solid fa-circle-check text-emerald-700" aria-hidden="true"></i>
                    <span>{{ session('success') }}</span>
                </div>
            @endif
            @if(session('error'))
                <div role="alert" class="bg-rose-50 border border-rose-200 text-rose-800 px-5 py-3.5 rounded-2xl text-sm font-semibold flex items-center gap-3">
                    <i class="fa-solid fa-circle-exclamation text-rose-700" aria-hidden="true"></i>
                    <span>{{ session('error') }}</span>
                </div>
            @endif
            @if($errors->any())
                <div role="alert" class="bg-rose-50 border border-rose-200 text-rose-800 px-5 py-3.5 rounded-2xl text-sm font-semibold">
                    <ul class="list-disc list-inside space-y-1">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Real-time WITA Clock Widget --}}
            <x-live-clock variant="card" />

            {{-- Personal Absensi GPS Card --}}
            <div x-data="{
                showAbsenForm: {{ $errors->any() ? 'true' : 'false' }},
                photoPreview: null,
                photoInfo: null,
                photoError: null,
                isCompressing: false,
                compressPhoto(e) {
                    const file = e.target.files[0];
                    this.photoError = null;
                    this.photoInfo = null;
                    if (!file) {
                        this.photoPreview = null;
                        if (this.$refs.base64Input) this.$refs.base64Input.value = '';
                        return;
                    }
                    if (file.size > 25 * 1024 * 1024) {
                        this.photoError = 'Ukuran file (' + (file.size / (1024 * 1024)).toFixed(1) + ' MB) melebihi batas maksimal 25 MB. Pilih foto lain.';
                        this.clearPhoto();
                        return;
                    }
                    const origMb = (file.size / (1024 * 1024)).toFixed(1);
                    this.isCompressing = true;
                    const reader = new FileReader();
                    reader.onload = (event) => {
                        const img = new Image();
                        img.onload = () => {
                            const canvas = document.createElement('canvas');
                            const maxDim = 1280;
                            let w = img.width;
                            let h = img.height;
                            if (w > h) {
                                if (w > maxDim) {
                                    h = Math.round((h * maxDim) / w);
                                    w = maxDim;
                                }
                            } else {
                                if (h > maxDim) {
                                    w = Math.round((w * maxDim) / h);
                                    h = maxDim;
                                }
                            }
                            canvas.width = w;
                            canvas.height = h;
                            const ctx = canvas.getContext('2d');
                            ctx.drawImage(img, 0, 0, w, h);
                            const compressed = canvas.toDataURL('image/jpeg', 0.82);
                            this.photoPreview = compressed;
                            if (this.$refs.base64Input) this.$refs.base64Input.value = compressed;
                            this.photoInfo = 'Foto siap (' + (origMb > 0.5 ? origMb + ' MB dioptimalkan' : 'ukuran pas') + ')';
                            this.isCompressing = false;
                        };
                        img.onerror = () => {
                            this.photoPreview = event.target.result;
                            if (this.$refs.base64Input) this.$refs.base64Input.value = event.target.result;
                            this.isCompressing = false;
                        };
                        img.src = event.target.result;
                    };
                    reader.readAsDataURL(file);
                },
                clearPhoto() {
                    this.photoPreview = null;
                    this.photoInfo = null;
                    this.photoError = null;
                    if (this.$refs.base64Input) this.$refs.base64Input.value = '';
                    if (this.$refs.fileInput) this.$refs.fileInput.value = '';
                }
            }" class="bg-white border border-slate-200 rounded-3xl p-6 sm:p-8 shadow-sm space-y-5">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="font-montserrat font-black text-slate-900 uppercase tracking-tight italic text-sm">
                            Absensi <span class="text-primary-600">GPS Saya Hari Ini</span>
                        </h2>
                        <p class="text-xs text-slate-600 font-bold uppercase tracking-widest mt-0.5">{{ now(\App\Models\Attendance::WITA_TIMEZONE)->locale('id')->translatedFormat('l, d F Y') }}</p>
                    </div>
                    <button type="button" @click="showAbsenForm = !showAbsenForm" :aria-expanded="showAbsenForm ? 'true' : 'false'"
                        class="min-h-[44px] px-4 py-2.5 bg-primary-600 hover:bg-primary-700 text-white rounded-xl text-xs font-black uppercase tracking-wider flex items-center gap-2 shadow-sm transition-colors">
                        <i class="fa-solid fa-stamp" aria-hidden="true"></i> Catat Absensi
                    </button>
                </div>

                {{-- Status hari ini --}}
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    @php
                        $myCheckIn   = $todayAttendance->where('type', 'check_in')->first();
                        $hasCheckIn  = $myCheckIn !== null;
                        $myCheckInLate = $hasCheckIn && $myCheckIn->isLate($attendanceLateTime ?? '08:00');
                        $hasCheckOut = $todayAttendance->where('type', 'check_out')->isNotEmpty();
                        $hasSakit    = $todayAttendance->where('type', 'sakit')->isNotEmpty();
                        $hasIzin     = $todayAttendance->where('type', 'izin')->isNotEmpty();
                    @endphp
                    <div class="flex items-center gap-2.5 p-3 rounded-2xl border {{ $hasCheckIn ? 'bg-white border-slate-300 shadow-xs' : 'bg-slate-50 border-slate-200' }}">
                        <i class="fa-solid fa-right-to-bracket text-sm {{ $hasCheckIn ? ($myCheckInLate ? 'text-rose-700' : 'text-emerald-700') : 'text-slate-500' }}" aria-hidden="true"></i>
                        <div>
                            <p class="text-[11px] font-black uppercase tracking-wider {{ $hasCheckIn ? ($myCheckInLate ? 'text-rose-700' : 'text-emerald-700') : 'text-slate-600' }}">
                                Check In
                                @if($myCheckInLate)
                                    <span class="ml-1 px-1.5 py-0.5 rounded bg-rose-100 text-rose-800 text-[10px]">Terlambat</span>
                                @endif
                            </p>
                            <p class="text-xs font-bold text-slate-800">{{ $hasCheckIn ? $myCheckIn->formatWita('H:i') . ' WITA' : '-' }}</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2.5 p-3 rounded-2xl border {{ $hasCheckOut ? 'bg-white border-slate-300 shadow-xs' : 'bg-slate-50 border-slate-200' }}">
                        <i class="fa-solid fa-right-from-bracket text-sm {{ $hasCheckOut ? 'text-[#063f5c]' : 'text-slate-500' }}" aria-hidden="true"></i>
                        <div>
                            <p class="text-[11px] font-black uppercase tracking-wider {{ $hasCheckOut ? 'text-[#063f5c]' : 'text-slate-600' }}">Check Out</p>
                            <p class="text-xs font-bold text-slate-800">{{ $hasCheckOut ? $todayAttendance->where('type','check_out')->first()->formatWita('H:i') . ' WITA' : '-' }}</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2.5 p-3 rounded-2xl border {{ $hasSakit ? 'bg-white border-slate-300 shadow-xs' : 'bg-slate-50 border-slate-200' }}">
                        <i class="fa-solid fa-kit-medical text-sm {{ $hasSakit ? 'text-amber-800' : 'text-slate-500' }}" aria-hidden="true"></i>
                        <div>
                            <p class="text-[11px] font-black uppercase tracking-wider {{ $hasSakit ? 'text-amber-800' : 'text-slate-600' }}">Sakit</p>
                            <p class="text-xs font-bold text-slate-800">{{ $hasSakit ? 'Tercatat' : '-' }}</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2.5 p-3 rounded-2xl border {{ $hasIzin ? 'bg-white border-slate-300 shadow-xs' : 'bg-slate-50 border-slate-200' }}">
                        <i class="fa-solid fa-file-circle-exclamation text-sm {{ $hasIzin ? 'text-rose-700' : 'text-slate-500' }}" aria-hidden="true"></i>
                        <div>
                            <p class="text-[11px] font-black uppercase tracking-wider {{ $hasIzin ? 'text-rose-700' : 'text-slate-600' }}">Izin</p>
                            <p class="text-xs font-bold text-slate-800">{{ $hasIzin ? 'Tercatat' : '-' }}</p>
                        </div>
                    </div>
                </div>

                {{-- Form Catat Absen --}}
                <div x-show="showAbsenForm" x-transition style="display:none;" class="border-t border-slate-200 pt-5">
                    <form action="{{ route('attendance.store') }}" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        @csrf
                        <input type="hidden" name="latitude" id="admin_lat">
                        <input type="hidden" name="longitude" id="admin_lng">
                        <input type="hidden" name="attachment_base64" x-ref="base64Input">

                        <div>
                            <label for="admin_att_type" class="block text-xs font-black uppercase tracking-wider text-slate-600 mb-1.5">Tipe Absen</label>
                            <select id="admin_att_type" name="type" required class="w-full min-h-[44px] bg-slate-50 border border-slate-300 rounded-2xl px-4 py-3 text-xs font-bold text-slate-800 outline-none focus:border-primary-600">
                                <option value="check_in">Check In (Masuk)</option>
                                <option value="check_out">Check Out (Pulang)</option>
                                <option value="sakit">Sakit</option>
                                <option value="izin">Izin</option>
                            </select>
                        </div>
                        <div>
                            <label for="admin_loc" class="block text-xs font-black uppercase tracking-wider text-slate-600 mb-1.5">Keterangan Lokasi</label>
                            <input type="text" name="location" id="admin_loc" placeholder="Nama kantor / lokasi..." class="w-full min-h-[44px] bg-slate-50 border border-slate-300 rounded-2xl px-4 py-3 text-xs font-bold text-slate-800 outline-none focus:border-primary-600">
                        </div>

                        <div class="sm:col-span-2">
                            <x-gps-detector latId="admin_lat" lngId="admin_lng" statusId="admin-gps-status" locationId="admin_loc" />
                        </div>

                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between">
                                <label for="admin_att_attachment" class="block text-xs font-black uppercase tracking-wider text-slate-600">Foto Selfie Bukti (opsional)</label>
                                <span class="text-[10px] font-bold text-slate-500 bg-slate-100 px-2 py-0.5 rounded-md border border-slate-200">
                                    Maks. 25 MB
                                </span>
                            </div>
                            <input id="admin_att_attachment" type="file" name="attachment" x-ref="fileInput" @change="compressPhoto($event)" accept="image/*" class="w-full bg-slate-50 border border-slate-300 rounded-2xl px-4 py-2 text-xs font-bold text-slate-800 outline-none focus:border-primary-600 file:mr-3 file:py-1 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100">
                            
                            <p class="text-[11px] text-slate-500 font-medium leading-tight">
                                Format: JPG, PNG, WEBP, HEIC (Maksimal 25 MB). Foto kamera ponsel otomatis dioptimalkan agar hemat kuota dan cepat terkirim.
                            </p>

                            <div x-show="photoInfo" style="display: none;" class="text-[11px] font-bold text-emerald-700 flex items-center gap-1.5 mt-1 bg-emerald-50 px-3 py-1.5 rounded-xl border border-emerald-200">
                                <i class="fa-solid fa-circle-check"></i>
                                <span x-text="photoInfo"></span>
                            </div>

                            <div x-show="photoError" style="display: none;" class="text-[11px] font-bold text-rose-700 flex items-center gap-1.5 mt-1 bg-rose-50 px-3 py-1.5 rounded-xl border border-rose-200">
                                <i class="fa-solid fa-triangle-exclamation"></i>
                                <span x-text="photoError"></span>
                            </div>

                            <div x-show="isCompressing" style="display: none;" class="flex items-center gap-2 text-xs font-bold text-amber-700 bg-amber-50 p-2.5 rounded-xl border border-amber-200">
                                <i class="fa-solid fa-spinner fa-spin"></i> Menyiapkan & mengoptimalkan foto...
                            </div>

                            <div x-show="photoPreview" style="display: none;" class="relative inline-block mt-1">
                                <img :src="photoPreview" alt="Preview Selfie Kehadiran" class="h-24 w-24 object-cover rounded-2xl border-2 border-primary-500 shadow-md">
                                <button type="button" @click="clearPhoto()" aria-label="Hapus foto" class="absolute -top-2 -right-2 bg-rose-600 hover:bg-rose-700 text-white w-6 h-6 rounded-full flex items-center justify-center text-xs shadow-md transition-colors" title="Hapus Foto">
                                    <i class="fa-solid fa-xmark"></i>
                                </button>
                            </div>
                        </div>
                        <div class="flex items-end">
                            <button type="submit" :disabled="isCompressing" :class="isCompressing ? 'opacity-50 cursor-not-allowed' : ''" class="w-full min-h-[44px] bg-primary-600 hover:bg-primary-700 text-white font-black text-xs uppercase tracking-wider py-3.5 rounded-2xl shadow-md transition-colors flex items-center justify-center gap-2">
                                <span x-show="!isCompressing" class="inline-flex items-center gap-2">
                                    <i class="fa-solid fa-stamp" aria-hidden="true"></i> Kirim Absensi
                                </span>
                                <span x-show="isCompressing" style="display: none;" class="inline-flex items-center gap-2">
                                    <i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> Memproses Foto...
                                </span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            
            {{-- Header Page Title, Google Drive & Export Button --}}
            <div x-data="{ showAttSettings: false }" class="space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="space-y-1">
                        <h1 class="text-2xl sm:text-3xl font-montserrat font-black text-slate-900 uppercase tracking-tight italic">
                            Log Absensi <span class="text-primary-600">GPS Pegawai</span>
                        </h1>
                        <div class="flex flex-wrap items-center gap-2 pt-1">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-[11px] font-bold">
                                <i class="fa-regular fa-clock text-[#063f5c]" aria-hidden="true"></i>
                                Batas Tepat Waktu: {{ $attendanceLateTime ?? '08:00' }} WITA
                            </span>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200 text-[11px] font-bold">
                                Hari Ini Tepat Waktu: {{ $todayOnTimeCount ?? 0 }}
                            </span>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-rose-50 text-rose-800 border border-rose-200 text-[11px] font-bold">
                                Hari Ini Terlambat: {{ $todayLateCount ?? 0 }}
                            </span>
                        </div>
                    </div>
                    
                    <div class="flex flex-wrap items-center gap-2">
                        @if(!empty($attendanceGdriveUrl))
                            <a href="{{ $attendanceGdriveUrl }}" target="_blank" rel="noopener noreferrer"
                               class="min-h-[44px] px-4 py-2.5 bg-[#063f5c] hover:bg-[#04324a] text-white rounded-xl text-xs font-black uppercase tracking-wider flex items-center justify-center gap-2 shadow-sm transition-colors">
                                <i class="fa-brands fa-google-drive text-sm" aria-hidden="true"></i> Google Drive
                            </a>
                        @endif

                        @if(Auth::user()->isAdmin())
                            <button type="button" @click="showAttSettings = !showAttSettings" :aria-expanded="showAttSettings ? 'true' : 'false'"
                                    class="min-h-[44px] px-4 py-2.5 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 rounded-xl text-xs font-black uppercase tracking-wider flex items-center justify-center gap-2 transition-colors cursor-pointer">
                                <i class="fa-solid fa-gear text-sm" aria-hidden="true"></i> Pengaturan
                            </button>
                        @endif

                        {{-- Export Button (Excel/CSV) --}}
                        <a href="{{ route('admin.attendance.export', request()->all()) }}" class="min-h-[44px] px-5 py-2.5 bg-emerald-700 hover:bg-emerald-800 text-white rounded-xl text-xs font-black uppercase tracking-wider flex items-center justify-center gap-2 shadow-sm transition-colors">
                            <i class="fa-solid fa-file-excel text-sm" aria-hidden="true"></i> Export CSV
                        </a>
                    </div>
                </div>

                @if(Auth::user()->isAdmin())
                    <div x-show="showAttSettings" x-transition style="display:none;" class="bg-white border border-slate-200 rounded-2xl p-5 shadow-sm">
                        <form action="{{ route('admin.attendance.settings') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
                            @csrf
                            <div>
                                <label for="attendance_late_time" class="block text-xs font-black uppercase tracking-wider text-slate-700 mb-1.5">Batas Jam Masuk (WITA)</label>
                                <input id="attendance_late_time" type="time" name="attendance_late_time" value="{{ $attendanceLateTime ?? '08:00' }}" required
                                       class="w-full min-h-[44px] bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2 text-xs font-bold text-slate-800 outline-none focus:border-primary-600">
                            </div>
                            <div>
                                <label for="attendance_gdrive_url" class="block text-xs font-black uppercase tracking-wider text-slate-700 mb-1.5">Tautan Folder Google Drive Absensi</label>
                                <input id="attendance_gdrive_url" type="url" name="attendance_gdrive_url" value="{{ $attendanceGdriveUrl ?? '' }}" placeholder="https://drive.google.com/drive/folders/..."
                                       class="w-full min-h-[44px] bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2 text-xs font-semibold text-slate-800 outline-none focus:border-primary-600">
                            </div>
                            <div>
                                <button type="submit" class="w-full min-h-[44px] bg-[#063f5c] hover:bg-[#04324a] text-white rounded-xl px-4 py-2.5 text-xs font-black uppercase tracking-wider transition-colors cursor-pointer">
                                    Simpan Pengaturan
                                </button>
                            </div>
                        </form>
                    </div>
                @endif
            </div>

            {{-- Filter Bar sesuai Kolom --}}
            <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-sm space-y-3">
                <form action="{{ route('admin.attendance') }}" method="GET" class="flex flex-wrap items-center gap-3 text-xs font-bold text-slate-700">
                    
                    <div class="flex items-center gap-2">
                        <label for="att_search">Pegawai:</label>
                        <input id="att_search" type="text" name="search" value="{{ request('search') }}" placeholder="Cari Nama / Email..." class="min-h-[40px] border border-slate-300 rounded-xl px-3 py-1.5 text-xs focus:border-primary-600 outline-none w-48">
                    </div>

                    <div class="flex items-center gap-2">
                        <label for="att_type">Tipe Absen:</label>
                        <select id="att_type" name="type" class="min-h-[40px] border border-slate-300 rounded-xl px-3 py-1.5 text-xs focus:border-primary-600 outline-none w-36">
                            <option value="">Semua Tipe</option>
                            <option value="check_in" {{ request('type') == 'check_in' ? 'selected' : '' }}>CHECK IN</option>
                            <option value="check_out" {{ request('type') == 'check_out' ? 'selected' : '' }}>CHECK OUT</option>
                            <option value="sakit" {{ request('type') == 'sakit' ? 'selected' : '' }}>SAKIT</option>
                            <option value="izin" {{ request('type') == 'izin' ? 'selected' : '' }}>IZIN</option>
                        </select>
                    </div>

                    <div class="flex items-center gap-2">
                        <label for="att_start">Dari:</label>
                        <input id="att_start" type="date" name="start_date" value="{{ request('start_date') }}" class="min-h-[40px] border border-slate-300 rounded-xl px-3 py-1.5 text-xs focus:border-primary-600 outline-none">
                    </div>

                    <div class="flex items-center gap-2">
                        <label for="att_end">Sampai:</label>
                        <input id="att_end" type="date" name="end_date" value="{{ request('end_date') }}" class="min-h-[40px] border border-slate-300 rounded-xl px-3 py-1.5 text-xs focus:border-primary-600 outline-none">
                    </div>

                    <button type="submit" class="min-h-[40px] bg-primary-600 hover:bg-primary-700 text-white px-4 py-1.5 rounded-xl text-xs flex items-center gap-1.5 transition-colors">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Filter
                    </button>
                    
                    @if(request()->anyFilled(['search', 'type', 'start_date', 'end_date']))
                        <a href="{{ route('admin.attendance') }}" class="min-h-[40px] inline-flex items-center bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-1.5 rounded-xl text-xs">Reset</a>
                    @endif

                </form>
            </div>

            <!-- Table of Attendance Logs -->
            <div class="bg-white border border-slate-200 rounded-3xl p-6 sm:p-8 space-y-6 shadow-sm">
                @if($attendances->count() > 0)
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="border-b border-slate-200 text-xs font-black uppercase tracking-wider text-slate-600">
                                    <th class="pb-4">Pegawai</th>
                                    <th class="pb-4">Tipe Absen</th>
                                    <th class="pb-4">Ketepatan</th>
                                    <th class="pb-4">Tanggal &amp; Waktu</th>
                                    <th class="pb-4">Lokasi / Keterangan</th>
                                    <th class="pb-4">Koordinat GPS</th>
                                    <th class="pb-4 text-right">Selfie Bukti</th>
                                </tr>
                            </thead>
                            <tbody class="text-xs font-semibold text-slate-700 uppercase tracking-wide">
                                @foreach($attendances as $att)
                                    @php
                                        $isLateRow = $att->isLate($attendanceLateTime ?? '08:00');
                                    @endphp
                                    <tr class="border-b border-slate-100 last:border-0 hover:bg-slate-50 transition-colors">
                                        <td class="py-4 pr-4">
                                            <span class="block text-slate-800 font-bold">{{ $att->user->name ?? 'Unknown User' }}</span>
                                            <span class="block text-xs text-slate-600 font-bold uppercase tracking-wider mt-0.5">{{ $att->user->email ?? '-' }}</span>
                                        </td>
                                        <td class="py-4 pr-4 whitespace-nowrap">
                                            @if($att->type === 'check_in')
                                                <span class="inline-block whitespace-nowrap text-xs font-black uppercase tracking-wider text-emerald-700">Check In</span>
                                            @elseif($att->type === 'check_out')
                                                <span class="inline-block whitespace-nowrap text-xs font-black uppercase tracking-wider text-[#063f5c]">Check Out</span>
                                            @elseif($att->type === 'sakit')
                                                <span class="inline-block whitespace-nowrap text-xs font-black uppercase tracking-wider text-amber-800">Sakit</span>
                                            @else
                                                <span class="inline-block whitespace-nowrap text-xs font-black uppercase tracking-wider text-rose-700">Izin</span>
                                            @endif
                                        </td>
                                        <td class="py-4 pr-4 whitespace-nowrap">
                                            @if($att->type === 'check_in')
                                                @if($isLateRow)
                                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-rose-50 text-rose-800 border border-rose-200 text-[11px] font-black uppercase tracking-wider">Terlambat</span>
                                                @else
                                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 text-[11px] font-black uppercase tracking-wider">Tepat Waktu</span>
                                                @endif
                                            @else
                                                <span class="text-slate-600 font-bold">-</span>
                                            @endif
                                        </td>
                                        <td class="py-4 pr-4 whitespace-nowrap text-slate-800 font-mono">{{ $att->formatWita('d M Y, H:i') }} <span class="text-xs font-sans font-bold text-primary-700">WITA</span></td>
                                        <td class="py-4 text-slate-700">{{ $att->location ?? '-' }}</td>
                                        <td class="py-4 text-slate-600 font-mono text-xs">
                                            @if($att->latitude && $att->longitude)
                                                <a href="https://www.google.com/maps/search/?api=1&query={{ $att->latitude }},{{ $att->longitude }}" target="_blank" rel="noopener noreferrer" class="text-primary-700 hover:underline inline-flex items-center gap-1">
                                                    <i class="fa-solid fa-map-location-dot" aria-hidden="true"></i> {{ $att->latitude }}, {{ $att->longitude }}
                                                </a>
                                            @else
                                                -
                                            @endif
                                        </td>
                                        <td class="py-4 text-right">
                                            @if($att->attachment)
                                                <a href="{{ \Illuminate\Support\Str::startsWith($att->attachment, ['http://', 'https://', 'data:']) ? $att->attachment : asset($att->attachment) }}" target="_blank" rel="noopener noreferrer" class="min-h-[38px] bg-slate-100 hover:bg-slate-200 text-slate-700 font-black text-xs uppercase tracking-wider px-3.5 py-2 rounded-xl border border-slate-300 inline-flex items-center justify-center gap-1.5 w-fit ml-auto">
                                                    <i class="fa-solid fa-image" aria-hidden="true"></i> Lihat Foto
                                                </a>
                                            @else
                                                <span class="text-slate-600 font-bold">-</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="pt-4">
                        {{ $attendances->links() }}
                    </div>
                @else
                    <div class="py-16 text-center text-slate-600 font-bold uppercase tracking-wider">
                        <i class="fa-solid fa-user-clock text-slate-500 text-4xl mb-3 block" aria-hidden="true"></i>
                        Belum ada data absensi pegawai lapangan yang tercatat.
                    </div>
                @endif
            </div>
        </div>

    </div>
</section>
@endsection
