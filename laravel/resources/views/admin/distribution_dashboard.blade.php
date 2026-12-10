@extends('layouts.app')

@section('content')
{{-- ApexCharts & Leaflet CDN for interactive charts & distribution map --}}
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>

<section class="max-w-7xl mx-auto px-6 py-20">

    <div class="grid grid-cols-1 lg:grid-cols-[280px_1fr] gap-8 items-start">

        {{-- Sidebar --}}
        <aside class="hidden lg:block space-y-5">
            @include('admin.sidebar', ['active' => 'distribution_dashboard'])
        </aside>

        {{-- Main Content --}}
        <div class="space-y-6">

            {{-- Page Header --}}
            <div class="bg-white border border-slate-100 rounded-3xl p-6 sm:p-8 shadow-sm flex flex-wrap items-center justify-between gap-4">
                <div class="space-y-1">
                    <h1 class="text-2xl font-black text-slate-900 tracking-tight">Dashboard Penyaluran</h1>
                    <p class="text-xs font-semibold text-slate-600 uppercase tracking-widest">Distribusi Management / Dashboard Analytics & Grafik Penyaluran</p>
                </div>
                <div class="flex items-center gap-3">
                    <a href="{{ route('admin.distributions') }}" class="inline-flex items-center gap-2 px-4 py-2.5 min-h-[44px] bg-[#063f5c] hover:bg-[#04324a] text-white rounded-xl text-xs font-bold uppercase tracking-wider shadow-xs transition-colors">
                        <i class="fa-solid fa-truck-ramp-box text-xs"></i>
                        <span>Input & List Penyaluran</span>
                    </a>
                    <div class="w-12 h-12 rounded-2xl bg-primary-50 flex items-center justify-center text-[#063f5c] shadow-xs">
                        <i class="fa-solid fa-chart-line text-lg"></i>
                    </div>
                </div>
            </div>

            {{-- Filter Bar --}}
            <div class="bg-white border border-slate-100 rounded-3xl p-6 sm:p-8 shadow-sm space-y-4">
                <form method="GET" action="{{ route('admin.distribution_dashboard') }}" class="space-y-4">

                    {{-- Row 1: Tgl Penyaluran, Program Penyaluran, Nama Program, Asnaf --}}
                    <div class="flex flex-wrap items-center gap-3 text-xs font-bold text-slate-700">

                        {{-- Tgl Penyaluran Range --}}
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <label for="dist_start_date" class="text-slate-600 font-bold whitespace-nowrap">Tgl Penyaluran :</label>
                            <input id="dist_start_date" type="date"
                                   name="start_date"
                                   value="{{ request('start_date', $startDate) }}"
                                   class="px-3 py-2 min-h-[44px] bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500">
                            <span class="text-slate-600 font-bold">s/d</span>
                            <input id="dist_end_date" type="date"
                                   name="end_date"
                                   aria-label="Tanggal akhir penyaluran"
                                   value="{{ request('end_date', $endDate) }}"
                                   class="px-3 py-2 min-h-[44px] bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500">
                        </div>

                        {{-- Program Penyaluran (Group) --}}
                        <div class="flex items-center gap-1.5">
                            <label for="dist_group" class="text-slate-600 font-bold whitespace-nowrap">Program Penyaluran :</label>
                            <select id="dist_group" name="program_group_id" class="px-3 py-2 min-h-[44px] bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold text-slate-800 max-w-[180px]">
                                <option value="">All</option>
                                @foreach($programGroups as $pg)
                                    <option value="{{ $pg->id }}" {{ request('program_group_id') == $pg->id ? 'selected' : '' }}>
                                        {{ $pg->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        {{-- Nama Program --}}
                        <div class="flex items-center gap-1.5">
                            <label for="dist_program" class="text-slate-600 font-bold whitespace-nowrap">Nama Program :</label>
                            <select id="dist_program" name="program_id" class="px-3 py-2 min-h-[44px] bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold text-slate-800 max-w-[200px]">
                                <option value="">All</option>
                                @foreach($programs as $p)
                                    <option value="{{ $p->id }}" {{ request('program_id') == $p->id ? 'selected' : '' }}>
                                        {{ Str::limit($p->name ?? $p->title, 25) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        {{-- Asnaf --}}
                        <div class="flex items-center gap-1.5">
                            <label for="dist_asnaf" class="text-slate-600 font-bold whitespace-nowrap">Asnaf :</label>
                            <select id="dist_asnaf" name="asnaf" class="px-3 py-2 min-h-[44px] bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold text-slate-800 min-w-[100px]">
                                <option value="All">All</option>
                                <option value="Fakir" {{ request('asnaf') === 'Fakir' ? 'selected' : '' }}>Fakir</option>
                                <option value="Miskin" {{ request('asnaf') === 'Miskin' ? 'selected' : '' }}>Miskin</option>
                                <option value="Fisabilillah" {{ request('asnaf') === 'Fisabilillah' ? 'selected' : '' }}>Fisabilillah</option>
                                <option value="Mualaf" {{ request('asnaf') === 'Mualaf' ? 'selected' : '' }}>Mualaf</option>
                                <option value="Ibnusabil" {{ request('asnaf') === 'Ibnusabil' ? 'selected' : '' }}>Ibnusabil</option>
                                <option value="Yatim" {{ request('asnaf') === 'Yatim' ? 'selected' : '' }}>Yatim</option>
                                <option value="Non Asnaf" {{ request('asnaf') === 'Non Asnaf' ? 'selected' : '' }}>Non Asnaf</option>
                            </select>
                        </div>

                    </div>

                    {{-- Row 2: Kota/Kab, Provinsi, Sumber Dana, Action Buttons --}}
                    <div class="flex flex-wrap items-center gap-3 text-xs font-bold text-slate-700">

                        {{-- Kota / Kab --}}
                        <div class="flex items-center gap-1.5">
                            <label for="dist_city" class="text-slate-600 font-bold whitespace-nowrap">Kota / Kab :</label>
                            <select id="dist_city" name="city" class="px-3 py-2 min-h-[44px] bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold text-slate-800 min-w-[140px]">
                                <option value="All">All</option>
                                @foreach($cities as $c)
                                    <option value="{{ $c }}" {{ request('city') === $c ? 'selected' : '' }}>{{ $c }}</option>
                                @endforeach
                            </select>
                        </div>

                        {{-- Provinsi --}}
                        <div class="flex items-center gap-1.5">
                            <label for="dist_province" class="text-slate-600 font-bold whitespace-nowrap">Provinsi :</label>
                            <select id="dist_province" name="province" class="px-3 py-2 min-h-[44px] bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold text-slate-800 min-w-[160px]">
                                <option value="All">All</option>
                                @foreach($provinces as $pr)
                                    <option value="{{ $pr }}" {{ request('province') === $pr ? 'selected' : '' }}>{{ $pr }}</option>
                                @endforeach
                            </select>
                        </div>

                        {{-- Sumber Dana --}}
                        <div class="flex items-center gap-1.5">
                            <label for="dist_source" class="text-slate-600 font-bold whitespace-nowrap">Sumber Dana :</label>
                            <select id="dist_source" name="source_of_fund" class="px-3 py-2 min-h-[44px] bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold text-slate-800 min-w-[140px]">
                                <option value="All">All</option>
                                @foreach($sourceList as $s)
                                    <option value="{{ $s }}" {{ request('source_of_fund') === $s ? 'selected' : '' }}>{{ $s }}</option>
                                @endforeach
                            </select>
                        </div>

                        {{-- Action Buttons --}}
                        <div class="flex items-center gap-2 ml-auto">
                            <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 min-h-[44px] bg-slate-900 hover:bg-slate-950 text-white rounded-xl text-xs font-bold transition-colors shadow-sm">
                                <i class="fa-solid fa-magnifying-glass text-xs"></i> Show
                            </button>
                            <a href="{{ route('admin.distribution_dashboard') }}" aria-label="Reset Filter" class="w-11 h-11 inline-flex items-center justify-center bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl transition-colors" title="Reset Filter">
                                <i class="fa-solid fa-rotate text-xs"></i>
                            </a>
                        </div>

                    </div>

                </form>
            </div>

            {{-- Summary Banner Bar --}}
            <div class="bg-white border border-slate-200 rounded-3xl overflow-hidden shadow-xs">
                <div class="grid grid-cols-2 sm:grid-cols-5 text-center divide-x divide-slate-200 bg-white">

                    {{-- Total Quantity --}}
                    <div class="p-5 space-y-1">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500 block">Jumlah Quantity</span>
                        <p class="text-2xl font-bold font-montserrat text-slate-900">{{ number_format($sumQuantity) }}</p>
                    </div>

                    {{-- Total Kota --}}
                    <div class="p-5 space-y-1">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500 block">Jumlah Kota</span>
                        <p class="text-2xl font-bold font-montserrat text-slate-900">{{ number_format($sumKota) }}</p>
                    </div>

                    {{-- Total Provinsi --}}
                    <div class="p-5 space-y-1">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500 block">Jumlah Provinsi</span>
                        <p class="text-2xl font-bold font-montserrat text-slate-900">{{ number_format($sumProvinsi) }}</p>
                    </div>

                    {{-- Total Penerima Manfaat --}}
                    <div class="p-5 space-y-1">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500 block">Penerima Manfaat</span>
                        <p class="text-2xl font-bold font-montserrat text-slate-900">{{ number_format($sumPM) }}</p>
                    </div>

                    {{-- Total Dana Penyaluran --}}
                    <div class="p-5 space-y-1 col-span-2 sm:col-span-1 bg-slate-50">
                        <span class="text-xs font-bold uppercase tracking-wider text-[#063f5c] block">Dana Penyaluran</span>
                        <p class="text-2xl font-black font-montserrat text-[#063f5c]">
                            Rp {{ number_format($sumDana, 0, ',', '.') }}
                        </p>
                    </div>

                </div>
            </div>

            {{-- Peta Interaktif Sebaran Penyaluran --}}
            <div class="bg-white border border-slate-200 rounded-3xl p-6 sm:p-8 shadow-sm space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                    <div>
                        <h2 class="text-sm font-black text-slate-900 uppercase tracking-wider flex items-center gap-2">
                            <i class="fa-solid fa-map-location-dot text-[#063f5c]" aria-hidden="true"></i>
                            Peta Interaktif Sebaran Penyaluran
                        </h2>
                        <p class="text-xs text-slate-600 font-semibold mt-0.5">
                            Klik pin lokasi untuk melihat rincian program, jumlah penerima manfaat, dan nominal penyaluran.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-xs font-bold">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-100 text-slate-700 border border-slate-200">
                            <i class="fa-solid fa-location-dot text-[#063f5c]" aria-hidden="true"></i>
                            {{ count($mapPoints ?? []) }} Titik Lokasi Terpetakan
                        </span>
                    </div>
                </div>

                @if(empty($mapPoints))
                    <div class="py-12 text-center bg-slate-50 rounded-2xl border border-dashed border-slate-300 space-y-2">
                        <i class="fa-solid fa-map-pin text-3xl text-slate-400 block" aria-hidden="true"></i>
                        <p class="text-xs font-bold text-slate-700">Belum ada titik lokasi penyaluran yang dapat dipetakan pada rentang tanggal ini.</p>
                        <p class="text-xs text-slate-600">Isi Kota/Provinsi atau koordinat Latitude &amp; Longitude pada menu Input &amp; List Penyaluran.</p>
                    </div>
                @else
                    <div id="distributionMap" class="w-full h-[380px] rounded-2xl border border-slate-200 relative z-0" aria-label="Peta interaktif lokasi penyaluran bantuan"></div>
                @endif
            </div>

            {{-- Charts Container --}}
            <div class="space-y-6">

                {{-- Chart 1: Dashboard Dana Penyaluran Per Tanggal --}}
                <div class="bg-white border border-slate-100 rounded-3xl p-6 sm:p-8 shadow-sm space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-4">
                        <h2 class="text-sm font-black text-slate-900 uppercase tracking-wider flex items-center gap-2">
                            <i class="fa-solid fa-chart-area text-sky-700"></i>
                            Dashboard Dana Penyaluran Per Tanggal
                        </h2>
                        <span class="text-xs font-bold text-slate-600 bg-slate-100 px-3 py-1 rounded-xl">
                            <i class="fa-solid fa-download mr-1 text-sky-700"></i> Klik Menu di Atas Kanan Grafik untuk Download PNG/SVG/CSV
                        </span>
                    </div>
                    <div id="chartDailyNominal" class="w-full h-[320px]"></div>
                </div>

                {{-- Chart 2: Dashboard Jumlah PM Per Tanggal --}}
                <div class="bg-white border border-slate-100 rounded-3xl p-6 sm:p-8 shadow-sm space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-4">
                        <h2 class="text-sm font-black text-slate-900 uppercase tracking-wider flex items-center gap-2">
                            <i class="fa-solid fa-users text-sky-700"></i>
                            Dashboard Jumlah PM Per Tanggal
                        </h2>
                        <span class="text-xs font-bold text-slate-600 bg-slate-100 px-3 py-1 rounded-xl">
                            <i class="fa-solid fa-download mr-1 text-sky-700"></i> Klik Menu di Atas Kanan Grafik untuk Download PNG/SVG/CSV
                        </span>
                    </div>
                    <div id="chartDailyPM" class="w-full h-[320px]"></div>
                </div>

                {{-- Monthly Charts Row --}}
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

                    {{-- Chart 3: Dashboard Dana Penyaluran Per Bulan --}}
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 sm:p-8 shadow-sm space-y-4">
                        <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                            <h2 class="text-xs font-black text-slate-900 uppercase tracking-wider">
                                Dashboard Dana Penyaluran Per Bulan
                            </h2>
                        </div>
                        <div id="chartMonthlyNominal" class="w-full h-[300px]"></div>
                    </div>

                    {{-- Chart 4: Dashboard Jumlah PM Per Bulan --}}
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 sm:p-8 shadow-sm space-y-4">
                        <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                            <h2 class="text-xs font-black text-slate-900 uppercase tracking-wider">
                                Dashboard Jumlah PM Per Bulan
                            </h2>
                        </div>
                        <div id="chartMonthlyPM" class="w-full h-[300px]"></div>
                    </div>

                </div>

                {{-- Asnaf & Source of Fund Pie Charts Row --}}
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

                    {{-- Chart 5: Distribusi Asnaf --}}
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 sm:p-8 shadow-sm space-y-4">
                        <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                            <h2 class="text-xs font-black text-slate-900 uppercase tracking-wider">
                                Distribusi Asnaf
                            </h2>
                        </div>
                        <div id="chartAsnafPie" class="w-full h-[320px] flex items-center justify-center"></div>
                    </div>

                    {{-- Chart 6: Distribusi Sumber Dana --}}
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 sm:p-8 shadow-sm space-y-4">
                        <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                            <h2 class="text-xs font-black text-slate-900 uppercase tracking-wider">
                                Distribusi Sumber Dana
                            </h2>
                        </div>
                        <div id="chartSourcePie" class="w-full h-[320px] flex items-center justify-center"></div>
                    </div>

                </div>

                {{-- Program Group & Program Name Pie Charts Row --}}
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

                    {{-- Chart 7: Distribusi Program Penyaluran --}}
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 sm:p-8 shadow-sm space-y-4">
                        <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                            <h2 class="text-xs font-black text-slate-900 uppercase tracking-wider">
                                Distribusi Program Penyaluran
                            </h2>
                        </div>
                        <div id="chartProgramGroupPie" class="w-full h-[320px] flex items-center justify-center"></div>
                    </div>

                    {{-- Chart 8: Distribusi Nama Program --}}
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 sm:p-8 shadow-sm space-y-4">
                        <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                            <h2 class="text-xs font-black text-slate-900 uppercase tracking-wider">
                                Distribusi Nama Program
                            </h2>
                        </div>
                        <div id="chartProgramNamePie" class="w-full h-[320px] flex items-center justify-center"></div>
                    </div>

                </div>

            </div>

            {{-- 4 Resume Tables --}}
            <div class="space-y-6 pt-4">

                {{-- 1. Resume Penyaluran By Asnaf --}}
                <div class="bg-white border border-slate-100 rounded-3xl overflow-hidden shadow-sm">
                    <div class="bg-[#063f5c] px-6 py-3 text-white flex items-center justify-between">
                        <span class="text-xs font-black uppercase tracking-wider">Resume Penyaluran By Asnaf</span>
                        <a href="{{ route('admin.distributions.export', array_merge(request()->query(), ['export_type' => 'asnaf'])) }}" aria-label="Export Data Resume Asnaf Excel" class="w-9 h-9 inline-flex items-center justify-center text-emerald-100 hover:text-white transition-colors" title="Export Data Resume Asnaf Excel">
                            <i class="fa-solid fa-file-excel text-base"></i>
                        </a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-xs font-black uppercase tracking-wider text-slate-700">
                                    <th class="py-3 px-6">Asnaf</th>
                                    <th class="py-3 px-4 text-center">Jumlah Penyaluran</th>
                                    <th class="py-3 px-4 text-center">Total PM</th>
                                    <th class="py-3 px-4 text-right">Nominal Penyaluran</th>
                                    <th class="py-3 px-6 text-right">% Dana Penyaluran</th>
                                </tr>
                            </thead>
                            <tbody class="text-xs font-semibold text-slate-700 divide-y divide-slate-50">
                                @forelse($resumeAsnaf as $item)
                                    @php $pct = $denomDana > 0 ? ($item->total_amount / $denomDana) * 100 : 0; @endphp
                                    <tr class="hover:bg-slate-50/80 transition-colors">
                                        <td class="py-3 px-6 font-bold text-slate-900">{{ $item->asnaf_name }}</td>
                                        <td class="py-3 px-4 text-center font-mono">{{ number_format($item->total_count) }}</td>
                                        <td class="py-3 px-4 text-center font-mono">{{ number_format($item->total_pm) }}</td>
                                        <td class="py-3 px-4 text-right font-black text-slate-900">Rp {{ number_format($item->total_amount, 0, ',', '.') }}</td>
                                        <td class="py-3 px-6 text-right font-mono font-bold text-emerald-700">{{ number_format($pct, 1) }}%</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="py-6 text-center text-slate-600 font-semibold text-xs">Belum ada data penyaluran pada periode ini.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- 2. Resume Penyaluran By Kota --}}
                <div class="bg-white border border-slate-100 rounded-3xl overflow-hidden shadow-sm">
                    <div class="bg-[#063f5c] px-6 py-3 text-white flex items-center justify-between">
                        <span class="text-xs font-black uppercase tracking-wider">Resume Penyaluran By Kota</span>
                        <a href="{{ route('admin.distributions.export', array_merge(request()->query(), ['export_type' => 'kota'])) }}" aria-label="Export Data Resume Kota Excel" class="w-9 h-9 inline-flex items-center justify-center text-emerald-100 hover:text-white transition-colors" title="Export Data Resume Kota Excel">
                            <i class="fa-solid fa-file-excel text-base"></i>
                        </a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-xs font-black uppercase tracking-wider text-slate-700">
                                    <th class="py-3 px-6">Kota</th>
                                    <th class="py-3 px-4">Provinsi</th>
                                    <th class="py-3 px-4 text-center">Jumlah Penyaluran</th>
                                    <th class="py-3 px-4 text-center">Total PM</th>
                                    <th class="py-3 px-4 text-right">Nominal Penyaluran</th>
                                    <th class="py-3 px-6 text-right">% Dana Penyaluran</th>
                                </tr>
                            </thead>
                            <tbody class="text-xs font-semibold text-slate-700 divide-y divide-slate-50">
                                @forelse($resumeKota as $item)
                                    @php $pct = $denomDana > 0 ? ($item->total_amount / $denomDana) * 100 : 0; @endphp
                                    <tr class="hover:bg-slate-50/80 transition-colors">
                                        <td class="py-3 px-6 font-bold text-slate-900">{{ $item->city_name }}</td>
                                        <td class="py-3 px-4 text-slate-600">{{ $item->province_name }}</td>
                                        <td class="py-3 px-4 text-center font-mono">{{ number_format($item->total_count) }}</td>
                                        <td class="py-3 px-4 text-center font-mono">{{ number_format($item->total_pm) }}</td>
                                        <td class="py-3 px-4 text-right font-black text-slate-900">Rp {{ number_format($item->total_amount, 0, ',', '.') }}</td>
                                        <td class="py-3 px-6 text-right font-mono font-bold text-emerald-700">{{ number_format($pct, 1) }}%</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="py-6 text-center text-slate-600 font-semibold text-xs">Belum ada data penyaluran pada periode ini.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- 3. Resume Penyaluran By Kategori Program --}}
                <div class="bg-white border border-slate-100 rounded-3xl overflow-hidden shadow-sm">
                    <div class="bg-[#063f5c] px-6 py-3 text-white flex items-center justify-between">
                        <span class="text-xs font-black uppercase tracking-wider">Resume Penyaluran By Kategori Program</span>
                        <a href="{{ route('admin.distributions.export', array_merge(request()->query(), ['export_type' => 'kategori'])) }}" aria-label="Export Data Resume Kategori Excel" class="w-9 h-9 inline-flex items-center justify-center text-emerald-100 hover:text-white transition-colors" title="Export Data Resume Kategori Excel">
                            <i class="fa-solid fa-file-excel text-base"></i>
                        </a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-xs font-black uppercase tracking-wider text-slate-700">
                                    <th class="py-3 px-6">Kategori Program</th>
                                    <th class="py-3 px-4 text-center">Jumlah Penyaluran</th>
                                    <th class="py-3 px-4 text-center">Total PM</th>
                                    <th class="py-3 px-4 text-right">Nominal Penyaluran</th>
                                    <th class="py-3 px-6 text-right">% Dana Penyaluran</th>
                                </tr>
                            </thead>
                            <tbody class="text-xs font-semibold text-slate-700 divide-y divide-slate-50">
                                @forelse($resumeKategori as $item)
                                    @php $pct = $denomDana > 0 ? ($item->total_amount / $denomDana) * 100 : 0; @endphp
                                    <tr class="hover:bg-slate-50/80 transition-colors">
                                        <td class="py-3 px-6 font-bold text-slate-900">{{ $item->category_name }}</td>
                                        <td class="py-3 px-4 text-center font-mono">{{ number_format($item->total_count) }}</td>
                                        <td class="py-3 px-4 text-center font-mono">{{ number_format($item->total_pm) }}</td>
                                        <td class="py-3 px-4 text-right font-black text-slate-900">Rp {{ number_format($item->total_amount, 0, ',', '.') }}</td>
                                        <td class="py-3 px-6 text-right font-mono font-bold text-emerald-700">{{ number_format($pct, 1) }}%</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="py-6 text-center text-slate-600 font-semibold text-xs">Belum ada data penyaluran pada periode ini.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- 4. Resume Penyaluran By Program --}}
                <div class="bg-white border border-slate-100 rounded-3xl overflow-hidden shadow-sm">
                    <div class="bg-[#063f5c] px-6 py-3 text-white flex items-center justify-between">
                        <span class="text-xs font-black uppercase tracking-wider">Resume Penyaluran By Program</span>
                        <a href="{{ route('admin.distributions.export', array_merge(request()->query(), ['export_type' => 'program'])) }}" aria-label="Export Data Resume Program Excel" class="w-9 h-9 inline-flex items-center justify-center text-emerald-100 hover:text-white transition-colors" title="Export Data Resume Program Excel">
                            <i class="fa-solid fa-file-excel text-base"></i>
                        </a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-xs font-black uppercase tracking-wider text-slate-700">
                                    <th class="py-3 px-6">Nama Program</th>
                                    <th class="py-3 px-4 text-center">Jumlah Penyaluran</th>
                                    <th class="py-3 px-4 text-center">Total PM</th>
                                    <th class="py-3 px-4 text-right">Nominal Penyaluran</th>
                                    <th class="py-3 px-6 text-right">% Dana Penyaluran</th>
                                </tr>
                            </thead>
                            <tbody class="text-xs font-semibold text-slate-700 divide-y divide-slate-50">
                                @forelse($resumeProgram as $item)
                                    @php $pct = $denomDana > 0 ? ($item->total_amount / $denomDana) * 100 : 0; @endphp
                                    <tr class="hover:bg-slate-50/80 transition-colors">
                                        <td class="py-3 px-6 font-bold text-slate-900">{{ $item->program_title }}</td>
                                        <td class="py-3 px-4 text-center font-mono">{{ number_format($item->total_count) }}</td>
                                        <td class="py-3 px-4 text-center font-mono">{{ number_format($item->total_pm) }}</td>
                                        <td class="py-3 px-4 text-right font-black text-slate-900">Rp {{ number_format($item->total_amount, 0, ',', '.') }}</td>
                                        <td class="py-3 px-6 text-right font-mono font-bold text-emerald-700">{{ number_format($pct, 1) }}%</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="py-6 text-center text-slate-600 font-semibold text-xs">Belum ada data penyaluran pada periode ini.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>

        </div>{{-- end main --}}

    </div>{{-- end grid --}}

</section>

{{-- ApexCharts Initialization & Configuration --}}
<script>
document.addEventListener("DOMContentLoaded", function () {

    // Common Light Theme Configuration
    const themeOptions = {
        theme: { mode: 'light' },
        chart: {
            fontFamily: 'Plus Jakarta Sans, Inter, sans-serif',
            background: 'transparent',
            toolbar: {
                show: true,
                tools: {
                    download: '<i class="fa-solid fa-bars text-slate-600 text-lg hover:text-slate-900 transition-colors cursor-pointer" title="Download Graphic / CSV"></i>',
                    selection: false,
                    zoom: true,
                    zoomin: true,
                    zoomout: true,
                    pan: true,
                    reset: true
                },
                export: {
                    csv: { filename: 'Data_Grafik_Penyaluran' },
                    svg: { filename: 'Grafik_Penyaluran' },
                    png: { filename: 'Grafik_Penyaluran' }
                }
            }
        },
        colors: ['#063f5c', '#047857', '#b45309', '#be185d', '#6d28d9', '#0369a1', '#f7ad1a'],
        grid: { borderColor: '#f1f5f9' },
        noData: {
            text: 'Belum ada data penyaluran',
            align: 'center',
            verticalAlign: 'middle',
            style: {
                color: '#475569',
                fontSize: '13px',
                fontFamily: 'Plus Jakarta Sans, Inter, sans-serif'
            }
        }
    };

    // 1. Chart Daily Nominal (Line Chart)
    const dailyNominalOptions = {
        ...themeOptions,
        series: [{
            name: 'Nominal Penyaluran (Rp)',
            data: @json($dailyNominalData)
        }],
        chart: { ...themeOptions.chart, type: 'line', height: 320 },
        stroke: { curve: 'smooth', width: 3 },
        colors: ['#063f5c'],
        markers: { size: 5, hover: { size: 7 } },
        xaxis: { categories: @json($dailyDates), labels: { style: { colors: '#64748b', fontWeight: 600 } } },
        yaxis: {
            labels: {
                style: { colors: '#64748b', fontWeight: 600 },
                formatter: (val) => val >= 1000000 ? (val / 1000000).toFixed(0) + 'M' : val
            }
        },
        tooltip: {
            y: { formatter: (val) => 'Rp ' + new Intl.NumberFormat('id-ID').format(val) }
        }
    };
    new ApexCharts(document.querySelector("#chartDailyNominal"), dailyNominalOptions).render();

    // 2. Chart Daily PM (Line Chart)
    const dailyPMOptions = {
        ...themeOptions,
        series: [{
            name: 'Jumlah PM',
            data: @json($dailyPMData)
        }],
        chart: { ...themeOptions.chart, type: 'line', height: 320 },
        stroke: { curve: 'smooth', width: 3 },
        colors: ['#063f5c'],
        markers: { size: 5, hover: { size: 7 } },
        xaxis: { categories: @json($dailyDates), labels: { style: { colors: '#64748b', fontWeight: 600 } } },
        yaxis: {
            labels: {
                style: { colors: '#64748b', fontWeight: 600 },
                formatter: (val) => val >= 1000 ? (val / 1000).toFixed(0) + 'k' : val
            }
        },
        tooltip: {
            y: { formatter: (val) => new Intl.NumberFormat('id-ID').format(val) + ' PM' }
        }
    };
    new ApexCharts(document.querySelector("#chartDailyPM"), dailyPMOptions).render();

    // 3. Chart Monthly Nominal (Line Chart with Data Labels)
    const monthlyNominalOptions = {
        ...themeOptions,
        series: [{
            name: 'Total Nominal (Rp)',
            data: @json($monthlyNominalData)
        }],
        chart: { ...themeOptions.chart, type: 'line', height: 300 },
        stroke: { curve: 'smooth', width: 3 },
        colors: ['#063f5c'],
        markers: { size: 6 },
        dataLabels: {
            enabled: true,
            formatter: (val) => new Intl.NumberFormat('id-ID').format(val),
            style: { fontSize: '10px', colors: ['#0f172a'], fontWeight: 'bold' }
        },
        xaxis: { categories: @json($monthlyLabels), labels: { style: { colors: '#64748b', fontWeight: 600 } } },
        yaxis: { labels: { style: { colors: '#64748b', fontWeight: 600 } } }
    };
    new ApexCharts(document.querySelector("#chartMonthlyNominal"), monthlyNominalOptions).render();

    // 4. Chart Monthly PM (Line Chart with Data Labels)
    const monthlyPMOptions = {
        ...themeOptions,
        series: [{
            name: 'Total PM',
            data: @json($monthlyPMData)
        }],
        chart: { ...themeOptions.chart, type: 'line', height: 300 },
        stroke: { curve: 'smooth', width: 3 },
        colors: ['#063f5c'],
        markers: { size: 6 },
        dataLabels: {
            enabled: true,
            formatter: (val) => new Intl.NumberFormat('id-ID').format(val),
            style: { fontSize: '10px', colors: ['#0f172a'], fontWeight: 'bold' }
        },
        xaxis: { categories: @json($monthlyLabels), labels: { style: { colors: '#64748b', fontWeight: 600 } } },
        yaxis: { labels: { style: { colors: '#64748b', fontWeight: 600 } } }
    };
    new ApexCharts(document.querySelector("#chartMonthlyPM"), monthlyPMOptions).render();

    // 5. Chart Asnaf Pie
    const asnafPieOptions = {
        ...themeOptions,
        series: @json($asnafValues),
        labels: @json($asnafLabels),
        chart: { ...themeOptions.chart, type: 'pie', height: 320 },
        colors: ['#0e567d', '#10b981', '#f59e0b', '#f7ad1a', '#a855f7', '#ec4899', '#c084fc'],
        legend: { position: 'right', labels: { colors: '#334155' } },
        tooltip: {
            y: { formatter: (val) => 'Rp ' + new Intl.NumberFormat('id-ID').format(val) }
        }
    };
    new ApexCharts(document.querySelector("#chartAsnafPie"), asnafPieOptions).render();

    // 6. Chart Source Pie
    const sourcePieOptions = {
        ...themeOptions,
        series: @json($sourceValues),
        labels: @json($sourceLabels),
        chart: { ...themeOptions.chart, type: 'pie', height: 320 },
        colors: ['#063f5c', '#10b981', '#f59e0b', '#f7ad1a'],
        legend: { position: 'right', labels: { colors: '#334155' } },
        tooltip: {
            y: { formatter: (val) => 'Rp ' + new Intl.NumberFormat('id-ID').format(val) }
        }
    };
    new ApexCharts(document.querySelector("#chartSourcePie"), sourcePieOptions).render();

    // 7. Chart Program Group Pie
    const programGroupPieOptions = {
        ...themeOptions,
        series: @json($programGroupValues),
        labels: @json($programGroupLabels),
        chart: { ...themeOptions.chart, type: 'pie', height: 320 },
        colors: ['#f7ad1a', '#063f5c', '#10b981', '#eab308', '#ec4899', '#8b5cf6'],
        legend: { position: 'right', labels: { colors: '#334155' } },
        tooltip: {
            y: { formatter: (val) => 'Rp ' + new Intl.NumberFormat('id-ID').format(val) }
        }
    };
    new ApexCharts(document.querySelector("#chartProgramGroupPie"), programGroupPieOptions).render();

    // 8. Chart Program Name Pie
    const programNamePieOptions = {
        ...themeOptions,
        series: @json($programNameValues),
        labels: @json($programNameLabels),
        chart: { ...themeOptions.chart, type: 'pie', height: 320 },
        colors: ['#063f5c', '#10b981', '#f59e0b', '#ec4899', '#8b5cf6', '#06b6d4', '#f7ad1a', '#a855f7'],
        legend: { position: 'right', labels: { colors: '#334155' } },
        tooltip: {
            y: { formatter: (val) => 'Rp ' + new Intl.NumberFormat('id-ID').format(val) }
        }
    };
    new ApexCharts(document.querySelector("#chartProgramNamePie"), programNamePieOptions).render();

    // 9. Peta Interaktif Penyaluran (Leaflet)
    const mapPoints = @json($mapPoints ?? []);
    const mapEl = document.getElementById('distributionMap');
    if (mapEl && typeof L !== 'undefined' && mapPoints.length > 0) {
        const distMap = L.map('distributionMap', { scrollWheelZoom: false }).setView([-2.5489, 118.0149], 5);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 18,
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(distMap);

        const bounds = [];
        const fmtRp = (v) => 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(v || 0));
        const escHtml = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

        mapPoints.forEach((pt) => {
            const lat = Number(pt.lat);
            const lng = Number(pt.lng);
            if (Number.isNaN(lat) || Number.isNaN(lng)) return;
            bounds.push([lat, lng]);

            const marker = L.circleMarker([lat, lng], {
                radius: Math.min(18, Math.max(8, 6 + Math.sqrt(pt.count || 1) * 3)),
                fillColor: pt.exact ? '#063f5c' : '#f7ad1a',
                color: '#ffffff',
                weight: 2,
                opacity: 1,
                fillOpacity: 0.9
            }).addTo(distMap);

            const progs = (pt.programs || []).map((p) => `<li>${escHtml(p)}</li>`).join('');
            const badge = pt.exact
                ? '<span style="color:#065f46;font-weight:700;">Koordinat GPS Akurat</span>'
                : '<span style="color:#92400e;font-weight:700;">Titik Wilayah (Kota/Provinsi)</span>';

            marker.bindPopup(`
                <div style="font-family:inherit;min-width:210px;font-size:12px;line-height:1.45;color:#0f172a;">
                    <div style="font-weight:800;font-size:13px;color:#063f5c;margin-bottom:4px;">${escHtml(pt.location)}</div>
                    <div style="font-size:11px;margin-bottom:6px;">${badge}</div>
                    <div><strong>Total Penyaluran:</strong> ${pt.count} kegiatan</div>
                    <div><strong>Total Dana:</strong> ${fmtRp(pt.total_amount)}</div>
                    <div><strong>Penerima Manfaat:</strong> ${new Intl.NumberFormat('id-ID').format(pt.total_pm || 0)} jiwa</div>
                    <div><strong>Terbaru:</strong> ${escHtml(pt.latest_date)}</div>
                    ${progs ? `<div style="margin-top:6px;"><strong>Program:</strong><ul style="margin:2px 0 0 16px;padding:0;">${progs}</ul></div>` : ''}
                </div>
            `);
        });

        if (bounds.length === 1) {
            distMap.setView(bounds[0], 11);
        } else if (bounds.length > 1) {
            distMap.fitBounds(bounds, { padding: [36, 36], maxZoom: 12 });
        }
    }

});
</script>
@endsection
