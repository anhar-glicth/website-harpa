@extends('layouts.app')

@section('content')
<div class="container max-w-7xl mx-auto px-4 py-8">

    <div class="grid grid-cols-1 lg:grid-cols-[280px_1fr] gap-8 items-start min-w-0">

        {{-- Sidebar --}}
        <aside class="hidden lg:block space-y-5">
            @include('admin.sidebar', ['active' => 'prospects_dashboard'])
        </aside>

        {{-- Main Content Column --}}
        <div class="space-y-6 min-w-0 overflow-hidden">

            {{-- Header Page Title & Subnav --}}
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="space-y-1">
                    <h1 class="text-2xl sm:text-3xl font-montserrat font-black text-slate-900 uppercase tracking-tight italic">
                        Dashboard <span class="text-primary-600">Prospek Donatur</span>
                    </h1>
                    <div class="w-12 h-1 bg-primary-500 rounded-full"></div>
                </div>

                {{-- Segmented Pills Subnav --}}
                @include('admin.partials.transactions_subnav', ['active' => 'prospects_dashboard'])
            </div>

            {{-- Filter Form Controls --}}
            <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-sm space-y-3 text-xs font-semibold text-slate-700">
                <form action="{{ route('admin.prospects_dashboard') }}" method="GET" class="space-y-3">
                    
                    {{-- Row 1 --}}
                    <div class="flex flex-wrap items-center gap-4">
                        <div class="flex items-center gap-2">
                            <label for="psp_dash_start">Tgl Prospek :</label>
                            <input id="psp_dash_start" type="date" name="start_date" value="{{ request('start_date') }}" class="border border-slate-300 rounded-xl px-3 py-2 min-h-[44px] text-xs focus:border-primary-600">
                            <span>s/d</span>
                            <input id="psp_dash_end" type="date" name="end_date" aria-label="Tanggal akhir prospek" value="{{ request('end_date') }}" class="border border-slate-300 rounded-xl px-3 py-2 min-h-[44px] text-xs focus:border-primary-600">
                        </div>
                        <div class="flex items-center gap-2">
                            <label for="psp_dash_target">Target :</label>
                            <select id="psp_dash_target" name="target" class="border border-slate-300 rounded-xl px-3 py-2 min-h-[44px] text-xs focus:border-primary-600 min-w-[120px]">
                                <option value="All" {{ request('target', 'All') === 'All' ? 'selected' : '' }}>All</option>
                                <option value="Calon Donatur" {{ request('target') === 'Calon Donatur' ? 'selected' : '' }}>Calon Donatur</option>
                                <option value="Donatur Resmi" {{ request('target') === 'Donatur Resmi' ? 'selected' : '' }}>Donatur Resmi</option>
                            </select>
                        </div>
                        <div class="flex items-center gap-2">
                            <label for="psp_dash_media">Media :</label>
                            <select id="psp_dash_media" name="media_id" class="border border-slate-300 rounded-xl px-3 py-2 min-h-[44px] text-xs focus:border-primary-600 min-w-[140px]">
                                <option value="">Semua Media</option>
                                @foreach($prospectMedia as $pm)
                                    <option value="{{ $pm->id }}" {{ request('media_id') == $pm->id ? 'selected' : '' }}>{{ $pm->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex items-center gap-2">
                            <label for="psp_dash_response">Respon :</label>
                            <select id="psp_dash_response" name="response_id" class="border border-slate-300 rounded-xl px-3 py-2 min-h-[44px] text-xs focus:border-primary-600 min-w-[140px]">
                                <option value="">Semua Respon</option>
                                @foreach($prospectResponses as $pr)
                                    <option value="{{ $pr->id }}" {{ request('response_id') == $pr->id ? 'selected' : '' }}>{{ $pr->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="bg-white hover:border-[#063f5c] text-slate-800 hover:text-[#063f5c] border border-slate-300 font-bold px-4 py-2 min-h-[44px] rounded-xl text-xs inline-flex items-center gap-1.5 transition-colors">
                            <i class="fa-solid fa-magnifying-glass"></i> Show
                        </button>
                    </div>

                    {{-- Row 2 --}}
                    <div class="flex flex-wrap items-center gap-4 pt-1">
                        <div class="flex items-center gap-2">
                            <label for="psp_dash_potensi">Potensi Dana :</label>
                            <select id="psp_dash_potensi" name="potensi_dana" class="border border-slate-300 rounded-xl px-3 py-2 min-h-[44px] text-xs focus:border-primary-600 min-w-[100px]">
                                <option value="All" {{ request('potensi_dana', 'All') === 'All' ? 'selected' : '' }}>All</option>
                                <option value=">0" {{ request('potensi_dana') === '>0' ? 'selected' : '' }}>Ada Potensi</option>
                            </select>
                        </div>
                        <div class="flex items-center gap-2">
                            <label for="psp_dash_method">Metode :</label>
                            <select id="psp_dash_method" name="method_id" class="border border-slate-300 rounded-xl px-3 py-2 min-h-[44px] text-xs focus:border-primary-600 min-w-[140px]">
                                <option value="">Semua Metode</option>
                                @foreach($prospectMethods as $pmt)
                                    <option value="{{ $pmt->id }}" {{ request('method_id') == $pmt->id ? 'selected' : '' }}>{{ $pmt->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex items-center gap-2">
                            <label for="psp_dash_type">Jenis :</label>
                            <select id="psp_dash_type" name="type_id" class="border border-slate-300 rounded-xl px-3 py-2 min-h-[44px] text-xs focus:border-primary-600 min-w-[120px]">
                                <option value="">Semua Jenis</option>
                                @foreach($prospectTypes as $pt)
                                    <option value="{{ $pt->id }}" {{ request('type_id') == $pt->id ? 'selected' : '' }}>{{ $pt->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex items-center gap-2">
                            <label for="psp_dash_group">Rumpun Program :</label>
                            <select id="psp_dash_group" name="program_group_id" class="border border-slate-300 rounded-xl px-3 py-2 min-h-[44px] text-xs focus:border-primary-600 min-w-[140px]">
                                <option value="">Semua Rumpun</option>
                                @foreach($programGroups as $pg)
                                    <option value="{{ $pg->id }}" {{ request('program_group_id') == $pg->id ? 'selected' : '' }}>{{ $pg->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex items-center gap-2">
                            <label for="psp_dash_campaign">Campaign :</label>
                            <select id="psp_dash_campaign" name="program_id" class="border border-slate-300 rounded-xl px-3 py-2 min-h-[44px] text-xs focus:border-primary-600 min-w-[140px]">
                                <option value="">Semua Campaign</option>
                                @foreach($programs as $prg)
                                    <option value="{{ $prg->id }}" {{ request('program_id') == $prg->id ? 'selected' : '' }}>{{ $prg->title }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    {{-- Row 3 --}}
                    <div class="flex flex-wrap items-center gap-4 pt-1">
                        <div class="flex items-center gap-2">
                            <label for="psp_dash_pic">PIC Prospek :</label>
                            <select id="psp_dash_pic" name="pic_prospect" class="border border-slate-300 rounded-xl px-3 py-2 min-h-[44px] text-xs focus:border-primary-600 min-w-[180px]">
                                <option value="">Semua PIC</option>
                                @foreach($picUsers as $pic)
                                    <option value="{{ $pic->name }}" {{ request('pic_prospect') == $pic->name ? 'selected' : '' }}>{{ $pic->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex items-center gap-2">
                            <label for="psp_dash_office">Kantor :</label>
                            <select id="psp_dash_office" name="office_id" class="border border-slate-300 rounded-xl px-3 py-2 min-h-[44px] text-xs focus:border-primary-600 min-w-[180px]">
                                <option value="">Pilih Kantor</option>
                                @foreach($offices as $ofc)
                                    <option value="{{ $ofc->id }}" {{ request('office_id') == $ofc->id ? 'selected' : '' }}>{{ $ofc->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                </form>
            </div>

            {{-- 4 Summary Card Headers --}}
            <div class="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-100 text-center">
                    
                    {{-- All Prospek --}}
                    <div class="p-5 space-y-1">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500 block mb-1">Total Prospek</span>
                        <p class="text-2xl font-black text-slate-900 font-mono">{{ number_format($totalAllProspects) }}</p>
                    </div>

                    {{-- Prospek Donatur --}}
                    <div class="p-5 space-y-1">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500 block mb-1">Prospek Donatur</span>
                        <p class="text-2xl font-black text-slate-900 font-mono">{{ number_format($prospectDonors) }}</p>
                    </div>

                    {{-- Prospek Calon Donatur --}}
                    <div class="p-5 space-y-1">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500 block mb-1">Prospek Calon Donatur</span>
                        <p class="text-2xl font-black text-slate-900 font-mono">{{ number_format($prospectCalonDonors) }}</p>
                    </div>

                    {{-- Potensi Dana --}}
                    <div class="p-5 space-y-1">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500 block mb-1">Total Potensi Dana</span>
                        <p class="text-2xl font-black text-[#063f5c] font-mono">Rp {{ number_format($totalPotensiDana, 0, ',', '.') }}</p>
                    </div>

                </div>
            </div>

            {{-- Highcharts Analytics Container --}}
            <div class="space-y-6">

                {{-- Hint Notification --}}
                <div class="bg-slate-900 border border-slate-800 rounded-2xl px-5 py-3 text-xs text-sky-400 font-semibold flex items-center justify-between shadow-md">
                    <span class="flex items-center gap-2">
                        <i class="fa-solid fa-magnifying-glass-plus text-sky-400 text-sm"></i>
                        <span><strong>Fitur Zoom & Pan Grafik Active:</strong> Klik & drag pada area grafik untuk memperbesar (Zoom-In) tanggal/kategori prospek.</span>
                    </span>
                </div>

                {{-- Chart 1: Dashboard Prospek Per Tanggal (Potensi Dana) --}}
                <div class="bg-[#0f172a] rounded-2xl p-5 border border-slate-800 shadow-xl">
                    <div id="chartProspekPotensiPerTanggal" class="w-full h-80"></div>
                </div>

                {{-- Chart 2: Dashboard Prospek Per Tanggal (Total) --}}
                <div class="bg-[#0f172a] rounded-2xl p-5 border border-slate-800 shadow-xl">
                    <div id="chartProspekTotalPerTanggal" class="w-full h-80"></div>
                </div>

                {{-- Row 1 Pie Charts --}}
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div class="bg-[#0f172a] rounded-2xl p-5 border border-slate-800 shadow-xl">
                        <div id="chartDistribusiTarget" class="w-full h-80"></div>
                    </div>
                    <div class="bg-[#0f172a] rounded-2xl p-5 border border-slate-800 shadow-xl">
                        <div id="chartDistribusiRespon" class="w-full h-80"></div>
                    </div>
                </div>

                {{-- Row 2 Pie Charts --}}
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div class="bg-[#0f172a] rounded-2xl p-5 border border-slate-800 shadow-xl">
                        <div id="chartDistribusiMedia" class="w-full h-80"></div>
                    </div>
                    <div class="bg-[#0f172a] rounded-2xl p-5 border border-slate-800 shadow-xl">
                        <div id="chartDistribusiMetode" class="w-full h-80"></div>
                    </div>
                </div>

                {{-- Row 3 Pie Charts --}}
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div class="bg-[#0f172a] rounded-2xl p-5 border border-slate-800 shadow-xl">
                        <div id="chartDistribusiJenis" class="w-full h-80"></div>
                    </div>
                    <div class="bg-[#0f172a] rounded-2xl p-5 border border-slate-800 shadow-xl">
                        <div id="chartDistribusiFundraiser" class="w-full h-80"></div>
                    </div>
                </div>

                {{-- Row 4 Pie Charts --}}
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div class="bg-[#0f172a] rounded-2xl p-5 border border-slate-800 shadow-xl">
                        <div id="chartDistribusiRumpun" class="w-full h-80"></div>
                    </div>
                    <div class="bg-[#0f172a] rounded-2xl p-5 border border-slate-800 shadow-xl">
                        <div id="chartDistribusiCampaign" class="w-full h-80"></div>
                    </div>
                </div>

                {{-- Row 5 Column Charts (Presisi Screenshot User Terbaru) --}}
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div class="bg-[#0f172a] rounded-2xl p-5 border border-slate-800 shadow-xl">
                        <div id="chartTotalByPicProspek" class="w-full h-80"></div>
                    </div>
                    <div class="bg-[#0f172a] rounded-2xl p-5 border border-slate-800 shadow-xl">
                        <div id="chartTotalByKantorProspek" class="w-full h-80"></div>
                    </div>
                </div>

            </div>

            {{-- Resume Tables Section (Presisi Screenshot User Terbaru) --}}
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 pt-4">

                {{-- Table 1: Resume Prospek PIC Prospek (Col 6) --}}
                <div class="lg:col-span-6 bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-sm">
                    <div class="bg-[#063f5c] text-white px-4 py-2.5 flex items-center justify-between">
                        <span class="font-black text-xs uppercase tracking-wider">Resume Prospek PIC Prospek</span>
                        <a href="{{ route('admin.prospects.export', request()->query()) }}" aria-label="Export Resume Prospek PIC" class="text-emerald-100 hover:text-white text-xs"><i class="fa-solid fa-file-excel"></i></a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs font-medium text-slate-700 divide-y divide-slate-100">
                            <thead class="bg-slate-50 text-xs font-bold text-slate-900 border-b border-slate-200">
                                <tr>
                                    <th class="py-2.5 px-3 text-center">No</th>
                                    <th class="py-2.5 px-3">PIC Prospek</th>
                                    <th class="py-2.5 px-3 text-center">Total Prospek</th>
                                    <th class="py-2.5 px-3 text-right">Potensi Dana</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($resumeProspekPic as $idx => $rPic)
                                    <tr class="hover:bg-slate-50">
                                        <td class="py-2 px-3 text-center text-slate-600 font-mono">{{ $idx + 1 }}</td>
                                        <td class="py-2 px-3 font-semibold text-slate-900">{{ $rPic['name'] }}</td>
                                        <td class="py-2 px-3 text-center font-mono font-bold text-slate-800">{{ number_format($rPic['total']) }}</td>
                                        <td class="py-2 px-3 text-right font-mono font-bold text-emerald-700">{{ number_format($rPic['potensi'], 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Table 2: Resume Prospek Per Kantor (Col 6) --}}
                <div class="lg:col-span-6 bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-sm">
                    <div class="bg-[#063f5c] text-white px-4 py-2.5 flex items-center justify-between">
                        <span class="font-black text-xs uppercase tracking-wider">Resume Prospek Per Kantor</span>
                        <a href="{{ route('admin.prospects.export', request()->query()) }}" aria-label="Export Resume Prospek Per Kantor" class="text-emerald-100 hover:text-white text-xs"><i class="fa-solid fa-file-excel"></i></a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs font-medium text-slate-700 divide-y divide-slate-100">
                            <thead class="bg-slate-50 text-xs font-bold text-slate-900 border-b border-slate-200">
                                <tr>
                                    <th class="py-2.5 px-3 text-center">No</th>
                                    <th class="py-2.5 px-3">Kantor</th>
                                    <th class="py-2.5 px-3 text-center">Total Prospek</th>
                                    <th class="py-2.5 px-3 text-right">Potensi Dana</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($resumeProspekOffice as $idx => $rOfc)
                                    <tr class="hover:bg-slate-50">
                                        <td class="py-2 px-3 text-center text-slate-600 font-mono">{{ $idx + 1 }}</td>
                                        <td class="py-2 px-3 font-semibold text-slate-900">{{ $rOfc['name'] }}</td>
                                        <td class="py-2 px-3 text-center font-mono font-bold text-slate-800">{{ number_format($rOfc['total']) }}</td>
                                        <td class="py-2 px-3 text-right font-mono font-bold text-emerald-700">{{ number_format($rOfc['potensi'], 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>

            {{-- Table 3: Top 20 Prospek Donatur Base On Potensi Dana --}}
            <div class="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-sm">
                <div class="bg-[#063f5c] text-white px-5 py-3 flex items-center justify-between">
                    <span class="font-black text-xs uppercase tracking-wider">Top 20 Prospek Donatur Base On Potensi Dana</span>
                    <a href="{{ route('admin.prospects.export', array_merge(request()->query(), ['target_prospect' => 'Donatur Resmi'])) }}" aria-label="Export Top 20 Prospek" class="text-emerald-100 hover:text-white text-xs"><i class="fa-solid fa-file-excel"></i></a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs font-medium text-slate-700 divide-y divide-slate-100 whitespace-nowrap">
                        <thead class="bg-[#063f5c] text-white text-xs font-bold uppercase">
                            <tr>
                                <th class="py-3 px-4 text-center">No</th>
                                <th class="py-3 px-4">Nama Donatur</th>
                                <th class="py-3 px-4">ID Donatur</th>
                                <th class="py-3 px-4">Kantor</th>
                                <th class="py-3 px-4">Segmen</th>
                                <th class="py-3 px-4">Profil</th>
                                <th class="py-3 px-4">PIC Prospek</th>
                                <th class="py-3 px-4 text-center">Total Prospek</th>
                                <th class="py-3 px-4 text-right">Potensi Dana</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($topProspekDonors as $idx => $tpd)
                                <tr class="hover:bg-slate-50">
                                    <td class="py-3 px-4 text-center text-slate-600 font-mono">{{ $idx + 1 }}</td>
                                    <td class="py-3 px-4 font-bold text-slate-900">{{ $tpd['name'] }}</td>
                                    <td class="py-3 px-4 font-mono text-emerald-700 font-bold">{{ $tpd['id_donatur'] }}</td>
                                    <td class="py-3 px-4 text-slate-700">{{ $tpd['office'] }}</td>
                                    <td class="py-3 px-4 text-slate-800">{{ $tpd['segment'] }}</td>
                                    <td class="py-3 px-4 text-slate-700">{{ $tpd['profile'] }}</td>
                                    <td class="py-3 px-4 font-bold text-slate-800">{{ $tpd['pic'] }}</td>
                                    <td class="py-3 px-4 text-center font-mono font-bold text-slate-800">{{ number_format($tpd['total']) }}</td>
                                    <td class="py-3 px-4 text-right font-mono font-black text-emerald-700">{{ number_format($tpd['potensi'], 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="py-6 text-center text-slate-600 font-bold">Tidak ada data prospek donatur.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Table 4: Top 20 Prospek Calon Donatur Base On Potensi Dana --}}
            <div class="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-sm">
                <div class="bg-[#063f5c] text-white px-5 py-3 flex items-center justify-between">
                    <span class="font-black text-xs uppercase tracking-wider">Top 20 Prospek Calon Donatur Base On Potensi Dana</span>
                    <a href="{{ route('admin.prospects.export', array_merge(request()->query(), ['target_prospect' => 'Calon Donatur'])) }}" aria-label="Export Top 20 Prospek Calon Donatur" class="text-emerald-100 hover:text-white text-xs"><i class="fa-solid fa-file-excel"></i></a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs font-medium text-slate-700 divide-y divide-slate-100 whitespace-nowrap">
                        <thead class="bg-[#063f5c] text-white text-xs font-bold uppercase">
                            <tr>
                                <th class="py-3 px-4 text-center">No</th>
                                <th class="py-3 px-4">Nama Donatur</th>
                                <th class="py-3 px-4">No HP</th>
                                <th class="py-3 px-4">Email</th>
                                <th class="py-3 px-4">PIC Prospek</th>
                                <th class="py-3 px-4 text-center">Total Prospek</th>
                                <th class="py-3 px-4 text-right">Potensi Dana</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($topProspekCalonDonors as $idx => $tpcd)
                                <tr class="hover:bg-slate-50">
                                    <td class="py-3 px-4 text-center text-slate-600 font-mono">{{ $idx + 1 }}</td>
                                    <td class="py-3 px-4 font-bold text-slate-900">{{ $tpcd['name'] }}</td>
                                    <td class="py-3 px-4 font-mono text-slate-600">{{ $tpcd['phone'] }}</td>
                                    <td class="py-3 px-4 text-slate-600">{{ $tpcd['email'] }}</td>
                                    <td class="py-3 px-4 font-bold text-slate-800">{{ $tpcd['pic'] }}</td>
                                    <td class="py-3 px-4 text-center font-mono font-bold text-slate-800">{{ number_format($tpcd['total']) }}</td>
                                    <td class="py-3 px-4 text-right font-mono font-black text-emerald-700">{{ number_format($tpcd['potensi'], 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="py-6 text-center text-slate-600 font-bold">Tidak ada data prospek calon donatur.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>

</div>

{{-- Include Highcharts JS Library --}}
<script src="https://code.highcharts.com/highcharts.js"></script>
<script src="https://code.highcharts.com/modules/exporting.js"></script>

<script>
    document.addEventListener("DOMContentLoaded", function () {

        const darkTheme = {
            chart: { 
                backgroundColor: '#0f172a', 
                style: { fontFamily: 'Plus Jakarta Sans, sans-serif' },
                zoomType: 'x',
                panning: { enabled: true, type: 'x' },
                panKey: 'shift',
                resetZoomButton: {
                    position: { align: 'right', x: -10, y: 10 },
                    theme: { fill: '#1e293b', stroke: '#38bdf8', r: 6, states: { hover: { fill: '#0e567d', style: { color: '#ffffff' } } }, style: { color: '#7dd3fc', fontWeight: 'bold', fontSize: '11px' } }
                }
            },
            title: { style: { color: '#ffffff', fontWeight: 'bold', fontSize: '15px' } },
            xAxis: { labels: { style: { color: '#94a3b8', fontSize: '11px' } }, lineColor: '#334155' },
            yAxis: { labels: { style: { color: '#94a3b8', fontSize: '11px' } }, gridLineColor: '#1e293b', title: { style: { color: '#94a3b8' } } },
            legend: { itemStyle: { color: '#cbd5e1' } },
            credits: { enabled: false }
        };

        // 1. Chart Prospek Per Tanggal (Potensi Dana)
        Highcharts.chart('chartProspekPotensiPerTanggal', Highcharts.merge(darkTheme, {
            chart: { type: 'line' },
            title: { text: 'Dashboard Prospek Per Tanggal (Potensi Dana)' },
            xAxis: { categories: @json($chartProspekDates) },
            yAxis: { title: { text: 'Nominal Potensi Dana' } },
            series: [{ name: 'Total Nominal', data: @json($chartProspekPotensiValues), color: '#0e567d' }]
        }));

        // 2. Chart Prospek Per Tanggal (Total)
        Highcharts.chart('chartProspekTotalPerTanggal', Highcharts.merge(darkTheme, {
            chart: { type: 'line' },
            title: { text: 'Dashboard Prospek Per Tanggal (Total)' },
            xAxis: { categories: @json($chartProspekDates) },
            yAxis: { title: { text: 'Total Prospek' } },
            series: [{ name: 'Total Prospek', data: @json($chartProspekCounts), color: '#0e567d' }]
        }));

        // 3. Chart Distribusi Target (Pie)
        Highcharts.chart('chartDistribusiTarget', Highcharts.merge(darkTheme, {
            chart: { type: 'pie' },
            title: { text: 'Distribusi Target' },
            plotOptions: { pie: { allowPointSelect: true, cursor: 'pointer', dataLabels: { enabled: true, format: '{point.name}: {point.percentage:.1f} %', style: { color: '#cbd5e1', fontSize: '9px' } } } },
            series: [{ name: 'Persentase', data: @json($chartDistribusiTargetData) }]
        }));

        // 4. Chart Distribusi Respon (Pie)
        Highcharts.chart('chartDistribusiRespon', Highcharts.merge(darkTheme, {
            chart: { type: 'pie' },
            title: { text: 'Distribusi Respon' },
            plotOptions: { pie: { allowPointSelect: true, cursor: 'pointer', dataLabels: { enabled: true, format: '{point.name}: {point.percentage:.1f} %', style: { color: '#cbd5e1', fontSize: '9px' } } } },
            series: [{ name: 'Persentase', data: @json($chartRespData) }]
        }));

        // 5. Chart Distribusi Media (Pie)
        Highcharts.chart('chartDistribusiMedia', Highcharts.merge(darkTheme, {
            chart: { type: 'pie' },
            title: { text: 'Distribusi Media' },
            plotOptions: { pie: { allowPointSelect: true, cursor: 'pointer', dataLabels: { enabled: true, format: '{point.name}: {point.percentage:.1f} %', style: { color: '#cbd5e1', fontSize: '9px' } } } },
            series: [{ name: 'Persentase', data: @json($chartDistribusiMediaData) }]
        }));

        // 6. Chart Distribusi Metode (Pie)
        Highcharts.chart('chartDistribusiMetode', Highcharts.merge(darkTheme, {
            chart: { type: 'pie' },
            title: { text: 'Distribusi Metode' },
            plotOptions: { pie: { allowPointSelect: true, cursor: 'pointer', dataLabels: { enabled: true, format: '{point.name}: {point.percentage:.1f} %', style: { color: '#cbd5e1', fontSize: '9px' } } } },
            series: [{ name: 'Persentase', data: @json($chartDistribusiMetodeData) }]
        }));

        // 7. Chart Distribusi Jenis (Pie)
        Highcharts.chart('chartDistribusiJenis', Highcharts.merge(darkTheme, {
            chart: { type: 'pie' },
            title: { text: 'Distribusi Jenis' },
            plotOptions: { pie: { allowPointSelect: true, cursor: 'pointer', dataLabels: { enabled: true, format: '{point.name}: {point.percentage:.1f} %', style: { color: '#cbd5e1', fontSize: '9px' } } } },
            series: [{ name: 'Persentase', data: @json($chartDistribusiJenisData) }]
        }));

        // 8. Chart Distribusi Fundraiser (Pie)
        Highcharts.chart('chartDistribusiFundraiser', Highcharts.merge(darkTheme, {
            chart: { type: 'pie' },
            title: { text: 'Distribusi Fundraiser' },
            plotOptions: { pie: { allowPointSelect: true, cursor: 'pointer', dataLabels: { enabled: true, format: '{point.name}: {point.percentage:.1f} %', style: { color: '#cbd5e1', fontSize: '9px' } } } },
            series: [{ name: 'Persentase', data: @json($chartDistribusiFundraiserData) }]
        }));

        // 9. Chart Distribusi Rumpun Program (Pie)
        Highcharts.chart('chartDistribusiRumpun', Highcharts.merge(darkTheme, {
            chart: { type: 'pie' },
            title: { text: 'Distribusi Rumpun Program' },
            plotOptions: { pie: { allowPointSelect: true, cursor: 'pointer', dataLabels: { enabled: true, format: '{point.name}: {point.percentage:.1f} %', style: { color: '#cbd5e1', fontSize: '9px' } } } },
            series: [{ name: 'Persentase', data: @json($chartDistribusiRumpunData) }]
        }));

        // 10. Chart Distribusi Campaign (Pie)
        Highcharts.chart('chartDistribusiCampaign', Highcharts.merge(darkTheme, {
            chart: { type: 'pie' },
            title: { text: 'Distribusi Campaign' },
            plotOptions: { pie: { allowPointSelect: true, cursor: 'pointer', dataLabels: { enabled: true, format: '{point.name}: {point.percentage:.1f} %', style: { color: '#cbd5e1', fontSize: '9px' } } } },
            series: [{ name: 'Persentase', data: @json($chartDistribusiCampaignData) }]
        }));

        // 11. Chart Total Prospek Berdasarkan PIC Prospek (Column)
        Highcharts.chart('chartTotalByPicProspek', Highcharts.merge(darkTheme, {
            chart: { type: 'column' },
            title: { text: 'Total Prospek Berdasarkan PIC Prospek' },
            xAxis: { categories: @json($chartPicCategories) },
            yAxis: { title: { text: 'Total Data' } },
            series: [{ name: 'Total Prospek', data: @json($chartPicValues), color: '#0e567d' }]
        }));

        // 12. Chart Total Data Berdasarkan Kantor (Column)
        Highcharts.chart('chartTotalByKantorProspek', Highcharts.merge(darkTheme, {
            chart: { type: 'column' },
            title: { text: 'Total Data Berdasarkan Kantor' },
            xAxis: { categories: @json($chartOfficeCategories) },
            yAxis: { title: { text: 'Total Data' } },
            series: [{ name: 'Total Data', data: @json($chartOfficeValues), color: '#0e567d' }]
        }));

    });
</script>
@endsection
