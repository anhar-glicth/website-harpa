<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\Donation;
use App\Models\Distribution;
use App\Models\User;
use App\Models\SiteSetting;
use App\Models\Volunteer;
use App\Models\ContactMessage;
use App\Models\Zakat;
use App\Models\Prospect;
use App\Models\ProspectResponse;
use App\Models\Karyawan;
use App\Models\Office;
use App\Models\DonorChannel;
use App\Models\ProgramGroup;
use App\Models\Program;
use App\Models\PaymentVia;
use App\Models\ProspectMedia;
use App\Models\ProspectMethod;
use App\Models\ProspectType;
use App\Models\Fundraiser;
use App\Models\MasterProspectResponse;
use App\Models\MasterTarget;
use App\Models\DonorBadge;
use App\Models\Target;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class AdminController extends Controller
{
    public function dashboard()
    {
        $totalDonationAmount = Donation::where('payment_status', 'Success')->sum('amount');
        $totalZakatAmount = Zakat::where('payment_status', 'Success')->sum('amount');
        $activeCampaigns = Campaign::where('status', 'approved')->count();
        $pendingCampaigns = Campaign::where('status', 'pending')->count();
        $totalDonors = User::where('role', 'user')->count();
        $pendingDonations = Donation::where('payment_status', 'Pending')->whereNotNull('proof_image')->count();

        // Data for Charts
        // 1. Monthly Donation Chart
        $successfulDonations = Donation::where('payment_status', 'Success')->get();
        $monthlyData = $successfulDonations->groupBy(function($d) {
            $date = $d->donation_date ? \Carbon\Carbon::parse($d->donation_date) : ($d->created_at ? \Carbon\Carbon::parse($d->created_at) : null);
            return $date ? (int)$date->format('n') : 1;
        })->map(function($items, $m) {
            return (object)[
                'month' => $m,
                'total' => $items->sum('amount'),
            ];
        })->sortBy('month')->values();

        // 2. Category Donation Chart
        $categoryData = DB::table('donations')
            ->join('campaigns', 'donations.campaign_id', '=', 'campaigns.id')
            ->where('donations.payment_status', 'Success')
            ->select('campaigns.category', DB::raw('SUM(donations.amount) as total'))
            ->groupBy('campaigns.category')
            ->get();

        $recentTransactions = Donation::with('campaign')->latest()->take(5)->get();

        // 1. Analisa Pegawai & Kegiatan
        $totalStaff = User::whereIn('role', ['admin', 'operator', 'finance', 'program_manager', 'crm_staff', 'marketing', 'media', 'field_worker'])->count();
        $totalTasks = \App\Models\TodoList::count();
        $completedTasks = \App\Models\TodoList::whereIn('status', ['completed', 'archived'])->count();
        $presentToday = \App\Models\Attendance::where('type', 'check_in')
            ->forTodayWita()
            ->distinct('user_id')
            ->count('user_id');

        // 2. Analisa Berita
        $totalNews = \App\Models\News::count();

        // 3. Analisa Penyaluran
        $totalDistributionsCount = Distribution::count();
        $totalFundsDistributed = Distribution::sum('amount');

        // 4. Analisa Pegawai Chart Data (Kinerja/Efektivitas Tugas)
        $workers = User::whereIn('role', ['admin', 'operator', 'finance', 'program_manager', 'crm_staff', 'marketing', 'media', 'field_worker'])->get();
        $staffChartData = [];
        foreach ($workers as $worker) {
            $totalWTasks = \App\Models\TodoList::where('user_id', $worker->id)->count();
            $completedWTasks = \App\Models\TodoList::where('user_id', $worker->id)->whereIn('status', ['completed', 'archived'])->count();
            $eff = $totalWTasks > 0 ? round(($completedWTasks / $totalWTasks) * 100) : 0;
            $staffChartData[] = [
                'name' => $worker->name,
                'effectiveness' => $eff
            ];
        }

        // 5. Personal Attendance & Todos for logged in user
        $userId = auth()->id();
        $todayAttendance = \App\Models\Attendance::where('user_id', $userId)
            ->forTodayWita()
            ->get();
        $todos = \App\Models\TodoList::where('user_id', $userId)->latest()->get();

        return view('admin.dashboard', compact(
            'totalDonationAmount',
            'totalZakatAmount',
            'activeCampaigns',
            'pendingCampaigns',
            'totalDonors',
            'pendingDonations',
            'monthlyData',
            'categoryData',
            'recentTransactions',
            'totalStaff',
            'totalTasks',
            'completedTasks',
            'presentToday',
            'totalNews',
            'totalDistributionsCount',
            'totalFundsDistributed',
            'staffChartData',
            'todayAttendance',
            'todos'
        ));
    }

    public function campaigns(Request $request)
    {
        if (!Auth::user()->canAccessMenu('campaigns')) {
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengelola kampanye.');
        }

        try {
            $query = Campaign::with(['author']);
            if (\Illuminate\Support\Facades\Schema::hasColumn('campaigns', 'group_id') && \Illuminate\Support\Facades\Schema::hasTable('program_groups')) {
                $query->with('group');
            }
            $query->withCount('donations');

            if ($request->filled('search')) {
                $search = trim($request->search);
                $query->where(function($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%")
                      ->orWhere('category', 'like', "%{$search}%");
                });
            }

            if ($request->filled('status') && $request->status !== 'all') {
                $query->where('status', $request->status);
            }

            if ($request->filled('category') && $request->category !== 'all') {
                $query->where('category', $request->category);
            }

            $campaigns = $query->latest()->paginate(10)->withQueryString();
            $categories = Campaign::distinct()->pluck('category')->filter()->values();
            $programGroups = \Illuminate\Support\Facades\Schema::hasTable('program_groups') ? ProgramGroup::orderBy('name')->get() : collect([]);

            $totalCampaigns = Campaign::count();
            $approvedCampaigns = Campaign::where('status', 'approved')->count();
            $pendingCampaigns = Campaign::where('status', 'pending')->count();
            $rejectedCampaigns = Campaign::where('status', 'rejected')->count();
            $totalCollected = Campaign::sum('current_amount');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error loading admin campaigns: ' . $e->getMessage());
            $campaigns = Campaign::latest()->paginate(10);
            $categories = collect([]);
            $programGroups = collect([]);
            $totalCampaigns = Campaign::count();
            $approvedCampaigns = Campaign::where('status', 'approved')->count();
            $pendingCampaigns = 0;
            $rejectedCampaigns = 0;
            $totalCollected = Campaign::sum('current_amount');
        }

        return view('admin.campaigns', compact(
            'campaigns',
            'categories',
            'programGroups',
            'totalCampaigns',
            'approvedCampaigns',
            'pendingCampaigns',
            'rejectedCampaigns',
            'totalCollected'
        ));
    }

    public function storeCampaign(Request $request)
    {
        if (!Auth::user()->canAccessMenu('campaigns')) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
            }
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengelola kampanye.');
        }

        $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'required|string|max:100',
            'target_amount' => 'required|numeric|min:1000',
            'description' => 'required|string',
            'status' => 'required|in:pending,approved,rejected',
            'foto' => 'nullable|image|max:3072',
        ]);

        try {
            $data = $request->only(['title', 'category', 'target_amount', 'description', 'status']);
            $data['author_id'] = Auth::id();
            $data['current_amount'] = 0;
            if (\Illuminate\Support\Facades\Schema::hasColumn('campaigns', 'is_internal')) {
                $data['is_internal'] = $request->boolean('is_internal');
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('program_groups') && \Illuminate\Support\Facades\Schema::hasColumn('campaigns', 'group_id')) {
                $group = ProgramGroup::where('name', $request->category)->first();
                if ($group) {
                    $data['group_id'] = $group->id;
                }
            }

            if ($request->hasFile('foto')) {
                $path = $request->file('foto')->store('campaigns', 'public');
                $data['foto'] = '/storage/' . $path;
            }

            $campaign = Campaign::create($data);

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Kampanye baru berhasil dibuat.',
                    'campaign' => $campaign
                ]);
            }

            return redirect()->route('admin.campaigns')->with('success', 'Kampanye baru berhasil dibuat dan disimpan.');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error creating campaign: ' . $e->getMessage());
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Gagal membuat kampanye: ' . $e->getMessage()], 500);
            }
            return redirect()->back()->withInput()->with('error', 'Gagal membuat kampanye: ' . $e->getMessage());
        }
    }

    public function updateCampaign(Request $request, $id)
    {
        if (!Auth::user()->canAccessMenu('campaigns')) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
            }
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengelola kampanye.');
        }

        $campaign = Campaign::findOrFail($id);

        $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'required|string|max:100',
            'target_amount' => 'required|numeric|min:1000',
            'description' => 'required|string',
            'status' => 'required|in:pending,approved,rejected',
            'foto' => 'nullable|image|max:3072',
        ]);

        try {
            $data = $request->only(['title', 'category', 'target_amount', 'description', 'status']);
            if (\Illuminate\Support\Facades\Schema::hasColumn('campaigns', 'is_internal')) {
                $data['is_internal'] = $request->boolean('is_internal');
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('program_groups') && \Illuminate\Support\Facades\Schema::hasColumn('campaigns', 'group_id')) {
                $group = ProgramGroup::where('name', $request->category)->first();
                $data['group_id'] = $group ? $group->id : null;
            }

            if ($request->hasFile('foto')) {
                if ($campaign->foto && str_starts_with($campaign->foto, '/storage/campaigns/')) {
                    $oldPath = str_replace('/storage/', '', $campaign->foto);
                    Storage::disk('public')->delete($oldPath);
                }
                $path = $request->file('foto')->store('campaigns', 'public');
                $data['foto'] = '/storage/' . $path;
            }

            $campaign->update($data);

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Data kampanye berhasil diperbarui.',
                    'campaign' => $campaign
                ]);
            }

            return redirect()->route('admin.campaigns')->with('success', 'Data kampanye berhasil diperbarui.');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error updating campaign: ' . $e->getMessage());
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Gagal memperbarui kampanye: ' . $e->getMessage()], 500);
            }
            return redirect()->back()->withInput()->with('error', 'Gagal memperbarui kampanye: ' . $e->getMessage());
        }
    }

    public function deleteCampaign(Request $request, $id)
    {
        if (!Auth::user()->isAdmin() && !Auth::user()->isProgramManager()) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak: Hanya Super Admin dan Manager Program yang berhak menghapus kampanye.'], 403);
            }
            return redirect()->back()->with('error', 'Akses ditolak: Hanya Super Admin dan Manager Program yang berhak menghapus kampanye.');
        }

        try {
            DB::beginTransaction();
            $campaign = Campaign::findOrFail($id);

            if ($campaign->foto && str_starts_with($campaign->foto, '/storage/campaigns/')) {
                $oldPath = str_replace('/storage/', '', $campaign->foto);
                Storage::disk('public')->delete($oldPath);
            }

            // Hapus data transaksi/donasi dan update terkait
            $campaign->donations()->delete();
            $campaign->updates()->delete();

            // Nullify atau hapus referensi foreign key di modul lain agar tidak memicu integrity violation
            if (\Illuminate\Support\Facades\Schema::hasTable('distributions')) {
                DB::table('distributions')->where('program_id', $id)->update(['program_id' => null]);
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('targets')) {
                DB::table('targets')->where('program_id', $id)->delete();
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('transaksi_donasi')) {
                DB::table('transaksi_donasi')->where('campaign_id', $id)->update(['campaign_id' => null]);
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('marketing_ads_data')) {
                DB::table('marketing_ads_data')->where('campaign_id', $id)->update(['campaign_id' => null]);
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('ref_campaign_alias')) {
                DB::table('ref_campaign_alias')->where('campaign_id', $id)->update(['campaign_id' => null]);
            }

            $campaign->delete();
            DB::commit();

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Kampanye berhasil dihapus.'
                ]);
            }

            return redirect()->route('admin.campaigns')->with('success', 'Kampanye berhasil dihapus.');
        } catch (\Throwable $e) {
            DB::rollBack();
            \Illuminate\Support\Facades\Log::error('Error deleting campaign: ' . $e->getMessage());
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Gagal menghapus kampanye: ' . $e->getMessage()], 500);
            }
            return redirect()->back()->with('error', 'Gagal menghapus kampanye: ' . $e->getMessage());
        }
    }

    public function approveCampaign($id)
    {
        if (!Auth::user()->isAdmin() && !Auth::user()->isProgramManager()) {
            if (request()->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak: Hanya Manager Program dan Super Admin yang berhak menyetujui kampanye.'], 403);
            }
            return redirect()->back()->with('error', 'Akses ditolak: Hanya Manager Program dan Super Admin yang berhak menyetujui kampanye.');
        }

        $campaign = Campaign::findOrFail($id);
        $campaign->update(['status' => 'approved']);

        if (request()->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Kampanye berhasil disetujui.']);
        }
        return redirect()->back()->with('success', 'Kampanye berhasil disetujui.');
    }

    public function rejectCampaign($id)
    {
        if (!Auth::user()->isAdmin() && !Auth::user()->isProgramManager()) {
            if (request()->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak: Hanya Manager Program dan Super Admin yang berhak menolak kampanye.'], 403);
            }
            return redirect()->back()->with('error', 'Akses ditolak: Hanya Manager Program dan Super Admin yang berhak menolak kampanye.');
        }

        $campaign = Campaign::findOrFail($id);
        $campaign->update(['status' => 'rejected']);

        if (request()->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Kampanye ditolak.']);
        }
        return redirect()->back()->with('success', 'Kampanye ditolak.');
    }

    public function donations()
    {
        if (!Auth::user()->canAccessMenu('donations')) {
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk memverifikasi donasi.');
        }

        // Kecualikan transaksi hasil impor Sistem Data Harpa dari antrean Verifikasi Donasi
        $query = Donation::with(['campaign', 'paymentVia'])
            ->where(function ($q) {
                $q->whereNull('notes')
                    ->orWhere('notes', 'not like', 'Impor Data Harpa%');
            });
        if (\Illuminate\Support\Facades\Schema::hasColumn('donations', 'is_imported')) {
            $query->where(function ($q) {
                $q->where('is_imported', false)->orWhereNull('is_imported');
            });
        }

        $donations = $query->latest()->paginate(15);
        return view('admin.donations', compact('donations'));
    }

    public function verifyDonation(Request $request, $id)
    {
        if (!Auth::user()->isAdmin() && !Auth::user()->isFinance()) {
            return redirect()->back()->with('error', 'Akses ditolak: Hanya Staff Keuangan dan Super Admin yang berhak memverifikasi donasi.');
        }

        $request->validate([
            'status' => 'required|in:Success,Failed',
            'admin_note' => 'nullable|string',
        ]);

        $donation = Donation::findOrFail($id);
        $oldStatus = $donation->payment_status;

        $donation->update([
            'payment_status' => $request->status,
            'admin_note' => $request->admin_note,
        ]);

        // If verified successfully, update the campaign current_amount
        if ($request->status === 'Success' && $oldStatus !== 'Success') {
            $campaign = $donation->campaign;
            $campaign->increment('current_amount', $donation->amount);
        }

        return redirect()->back()->with('success', 'Verifikasi donasi berhasil disimpan.');
    }

    public function distributionDashboard(Request $request)
    {
        if (!Auth::user()->canAccessMenu('distribution_dashboard')) {
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak: Anda tidak memiliki izin mengakses dashboard penyaluran.');
        }

        $query = Distribution::query();

        // Filter: Date Range
        $startDate = $request->input('start_date');
        $endDate   = $request->input('end_date');

        if ($request->filled('start_date')) {
            $query->whereDate('distribution_date', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('distribution_date', '<=', $request->end_date);
        }

        if ($request->filled('program_group_id')) {
            $query->where(function ($gq) use ($request) {
                $gq->whereHas('program', function ($pq) use ($request) {
                    $pq->where('program_group_id', $request->program_group_id);
                })->orWhereHas('campaign', function ($cq) use ($request) {
                    $cq->where('group_id', $request->program_group_id);
                });
            });
        }

        if ($request->filled('program_id')) {
            $query->where('program_id', $request->program_id);
        }

        if ($request->filled('asnaf') && $request->asnaf !== 'All') {
            $query->where('asnaf', $request->asnaf);
        }

        if ($request->filled('city') && $request->city !== 'All') {
            $query->where('city', $request->city);
        }

        if ($request->filled('province') && $request->province !== 'All') {
            $query->where('province', $request->province);
        }

        if ($request->filled('source_of_fund') && $request->source_of_fund !== 'All') {
            $query->where('source_of_fund', $request->source_of_fund);
        }

        // Summary Bar Metrics (Matches Screenshot 1)
        $sumQuantity = (clone $query)->count();
        $sumKota     = (clone $query)->whereNotNull('city')->where('city', '!=', '')->distinct('city')->count('city');
        $sumProvinsi = (clone $query)->whereNotNull('province')->where('province', '!=', '')->distinct('province')->count('province');
        $sumPM       = (clone $query)->sum('pm_count');
        $sumDana     = (clone $query)->sum('amount');

        // 1 & 2. Daily Charts Data (Nominal & PM per Tanggal)
        $allDistributions = (clone $query)->get();

        $dailyGrouped = $allDistributions->groupBy(function($d) {
            $date = $d->distribution_date ?: $d->created_at;
            return $date ? \Carbon\Carbon::parse($date)->format('Y-m-d') : null;
        })->filter()->sortKeys();

        $dailyDates        = $dailyGrouped->keys()->toArray();
        $dailyNominalData  = $dailyGrouped->map(fn($g) => (float)$g->sum('amount'))->values()->toArray();
        $dailyPMData       = $dailyGrouped->map(fn($g) => (int)$g->sum('pm_count'))->values()->toArray();

        // 3 & 4. Monthly Charts Data (Nominal & PM per Bulan)
        $monthlyGrouped = $allDistributions->groupBy(function($d) {
            $date = $d->distribution_date ?: $d->created_at;
            return $date ? \Carbon\Carbon::parse($date)->format('Y-m') : null;
        })->filter()->sortKeys();

        $monthlyLabels      = $monthlyGrouped->keys()->map(fn($ym) => \Carbon\Carbon::createFromFormat('Y-m', $ym)->translatedFormat('M Y'))->toArray();
        $monthlyNominalData = $monthlyGrouped->map(fn($g) => (float)$g->sum('amount'))->values()->toArray();
        $monthlyPMData      = $monthlyGrouped->map(fn($g) => (int)$g->sum('pm_count'))->values()->toArray();

        // 5. Distribusi Asnaf Pie Chart Data
        $asnafPie = (clone $query)
            ->select(DB::raw("COALESCE(NULLIF(asnaf, ''), 'Non Asnaf') as label_asnaf"), DB::raw('SUM(amount) as total_nominal'))
            ->groupBy('label_asnaf')
            ->orderBy('total_nominal', 'desc')
            ->get();

        $asnafLabels = $asnafPie->pluck('label_asnaf')->toArray();
        $asnafValues = array_map('floatval', $asnafPie->pluck('total_nominal')->toArray());

        if (empty($asnafLabels) || count(array_filter($asnafValues)) === 0) {
            $asnafLabels = [];
            $asnafValues = [];
        }

        // 6. Distribusi Sumber Dana Pie Chart Data
        $sourcePie = (clone $query)
            ->select(DB::raw("COALESCE(NULLIF(source_of_fund, ''), 'Infak/Shodaqoh') as label_source"), DB::raw('SUM(amount) as total_nominal'))
            ->groupBy('label_source')
            ->orderBy('total_nominal', 'desc')
            ->get();

        $sourceLabels = $sourcePie->pluck('label_source')->toArray();
        $sourceValues = array_map('floatval', $sourcePie->pluck('total_nominal')->toArray());

        if (empty($sourceLabels) || count(array_filter($sourceValues)) === 0) {
            $sourceLabels = [];
            $sourceValues = [];
        }

        // Fetch all matching distributions with relationships for PHP collection processing (100% safe against MySQL strict mode)
        $distributionRecords = (clone $query)->with(['program.programGroup', 'campaign.group'])->get();

        // 7. Distribusi Program Penyaluran Pie Chart Data
        $programGroupPie = $distributionRecords->groupBy(function($item) {
            if ($item->program && $item->program->programGroup && !empty($item->program->programGroup->name)) {
                return $item->program->programGroup->name;
            }
            if ($item->campaign && $item->campaign->group && !empty($item->campaign->group->name)) {
                return $item->campaign->group->name;
            }
            if ($item->campaign && !empty($item->campaign->category)) {
                return $item->campaign->category;
            }
            if (!empty($item->category_name)) {
                return $item->category_name;
            }
            return 'Insidental Kemanusiaan';
        })->map(function($items, $key) {
            return (object)[
                'label_group' => $key,
                'total_nominal' => (float)$items->sum('amount')
            ];
        })->sortByDesc('total_nominal')->values();

        $programGroupLabels = $programGroupPie->pluck('label_group')->toArray();
        $programGroupValues = array_map('floatval', $programGroupPie->pluck('total_nominal')->toArray());

        if (empty($programGroupLabels) || count(array_filter($programGroupValues)) === 0) {
            $programGroupLabels = [];
            $programGroupValues = [];
        }

        // 8. Distribusi Nama Program Pie Chart Data
        $programNamePie = $distributionRecords->groupBy(function($item) {
            if ($item->program && !empty($item->program->name)) {
                return $item->program->name;
            }
            if ($item->campaign && !empty($item->campaign->title)) {
                return $item->campaign->title;
            }
            if (!empty($item->title)) {
                return $item->title;
            }
            return 'Program Penyaluran Ummat';
        })->map(function($items, $key) {
            return (object)[
                'label_program' => $key,
                'total_nominal' => (float)$items->sum('amount')
            ];
        })->sortByDesc('total_nominal')->values();

        $programNameLabels = $programNamePie->pluck('label_program')->toArray();
        $programNameValues = array_map('floatval', $programNamePie->pluck('total_nominal')->toArray());

        if (empty($programNameLabels) || count(array_filter($programNameValues)) === 0) {
            $programNameLabels = [];
            $programNameValues = [];
        }

        // Resume Tables Aggregation
        $denomDana = $sumDana > 0 ? $sumDana : 1;

        // 1. Resume Penyaluran By Asnaf
        $resumeAsnaf = $distributionRecords->groupBy(function($item) {
            return !empty($item->asnaf) ? $item->asnaf : 'Non Asnaf';
        })->map(function($items, $key) {
            return (object)[
                'asnaf_name'   => $key,
                'total_count'  => $items->count(),
                'total_pm'     => (int)$items->sum('pm_count'),
                'total_amount' => (float)$items->sum('amount')
            ];
        })->sortByDesc('total_amount')->values();

        // 2. Resume Penyaluran By Kota
        $resumeKota = $distributionRecords->groupBy(function($item) {
            $c = !empty($item->city) ? $item->city : 'Kota Mataram';
            $p = !empty($item->province) ? $item->province : 'Nusa Tenggara Barat';
            return $c . '|' . $p;
        })->map(function($items, $key) {
            $parts = explode('|', $key);
            return (object)[
                'city_name'     => $parts[0] ?? 'Kota Mataram',
                'province_name' => $parts[1] ?? 'Nusa Tenggara Barat',
                'total_count'   => $items->count(),
                'total_pm'      => (int)$items->sum('pm_count'),
                'total_amount'  => (float)$items->sum('amount')
            ];
        })->sortByDesc('total_amount')->values();

        // 3. Resume Penyaluran By Kategori Program
        $resumeKategori = $distributionRecords->groupBy(function($item) {
            if ($item->program && $item->program->programGroup && !empty($item->program->programGroup->name)) {
                return $item->program->programGroup->name;
            }
            if ($item->campaign && $item->campaign->group && !empty($item->campaign->group->name)) {
                return $item->campaign->group->name;
            }
            if ($item->campaign && !empty($item->campaign->category)) {
                return $item->campaign->category;
            }
            if (!empty($item->category_name)) {
                return $item->category_name;
            }
            return 'Insidental Kemanusiaan';
        })->map(function($items, $key) {
            return (object)[
                'category_name' => $key,
                'total_count'   => $items->count(),
                'total_pm'      => (int)$items->sum('pm_count'),
                'total_amount'  => (float)$items->sum('amount')
            ];
        })->sortByDesc('total_amount')->values();

        // 4. Resume Penyaluran By Program
        $resumeProgram = $distributionRecords->groupBy(function($item) {
            if ($item->program && !empty($item->program->name)) {
                return $item->program->name;
            }
            if ($item->campaign && !empty($item->campaign->title)) {
                return $item->campaign->title;
            }
            if (!empty($item->title)) {
                return $item->title;
            }
            return 'Program Penyaluran Ummat';
        })->map(function($items, $key) {
            return (object)[
                'program_title' => $key,
                'total_count'   => $items->count(),
                'total_pm'      => (int)$items->sum('pm_count'),
                'total_amount'  => (float)$items->sum('amount')
            ];
        })->sortByDesc('total_amount')->values();

        // 5. Titik Lokasi untuk Peta Interaktif Penyaluran
        $regionCoords = [
            'gaza'                 => [31.5017, 34.4668],
            'palestina'            => [31.9522, 35.2332],
            'palestine'            => [31.9522, 35.2332],
            'mataram'              => [-8.5833, 116.1167],
            'lombok barat'         => [-8.6939, 116.1186],
            'lombok tengah'        => [-8.7050, 116.2719],
            'lombok timur'         => [-8.5322, 116.5333],
            'lombok utara'         => [-8.3521, 116.1544],
            'lombok'               => [-8.5833, 116.1167],
            'sumbawa'              => [-8.4932, 117.4203],
            'bima'                 => [-8.4606, 118.7267],
            'dompu'                => [-8.5364, 118.4633],
            'nusa tenggara barat'  => [-8.5833, 116.1167],
            'ntb'                  => [-8.5833, 116.1167],
            'ende'                 => [-8.8432, 121.6623],
            'kupang'               => [-10.1772, 123.6070],
            'nusa tenggara timur'  => [-8.6574, 121.0794],
            'ntt'                  => [-8.6574, 121.0794],
            'bali'                 => [-8.4095, 115.1889],
            'denpasar'             => [-8.6705, 115.2126],
            'jakarta'              => [-6.2088, 106.8456],
            'dki jakarta'          => [-6.2088, 106.8456],
            'bandung'              => [-6.9175, 107.6191],
            'jawa barat'           => [-6.9175, 107.6191],
            'semarang'             => [-6.9667, 110.4167],
            'jawa tengah'          => [-7.1510, 110.1403],
            'yogyakarta'           => [-7.7956, 110.3695],
            'surabaya'             => [-7.2575, 112.7521],
            'jawa timur'           => [-7.5361, 112.2384],
            'banten'               => [-6.4058, 106.0640],
            'makassar'             => [-5.1477, 119.4327],
            'sulawesi selatan'     => [-5.1477, 119.4327],
            'sulawesi tengah'      => [-1.4300, 121.4456],
            'sulawesi utara'       => [1.4748, 124.8421],
            'kalimantan timur'     => [-0.5022, 117.1536],
            'kalimantan selatan'   => [-3.3194, 114.5908],
            'kalimantan barat'     => [-0.0263, 109.3425],
            'sumatera utara'       => [3.5952, 98.6722],
            'medan'                => [3.5952, 98.6722],
            'sumatera barat'       => [-0.9471, 100.4172],
            'sumatera selatan'     => [-2.9761, 104.7754],
            'aceh'                 => [5.5483, 95.3238],
            'riau'                 => [0.5071, 101.4478],
            'lampung'              => [-5.4292, 105.2610],
            'maluku'               => [-3.6954, 128.1814],
            'papua'                => [-2.5337, 140.7181],
        ];

        $mapBuckets = [];
        foreach ($distributionRecords as $item) {
            $lat = is_numeric($item->latitude) ? (float) $item->latitude : null;
            $lng = is_numeric($item->longitude) ? (float) $item->longitude : null;
            $isExact = ($lat !== null && $lng !== null && ($lat != 0.0 || $lng != 0.0));

            if (!$isExact) {
                $haystack = strtolower(trim(($item->city ?? '') . ' ' . ($item->province ?? '') . ' ' . ($item->location_name ?? '')));
                foreach ($regionCoords as $keyword => $coords) {
                    if ($haystack !== '' && str_contains($haystack, $keyword)) {
                        $lat = $coords[0];
                        $lng = $coords[1];
                        break;
                    }
                }
            }

            if ($lat === null || $lng === null) {
                continue;
            }

            $locLabel = trim(collect([$item->location_name, $item->city, $item->province])->filter()->unique()->implode(', '));
            if ($locLabel === '') {
                $locLabel = 'Lokasi Penyaluran';
            }
            $bucketKey = round($lat, 4) . ',' . round($lng, 4);
            $progTitle = $item->program->name ?? ($item->campaign->title ?? ($item->title ?: 'Program Penyaluran'));

            if (!isset($mapBuckets[$bucketKey])) {
                $mapBuckets[$bucketKey] = [
                    'lat'          => $lat,
                    'lng'          => $lng,
                    'location'     => $locLabel,
                    'exact'        => $isExact,
                    'count'        => 0,
                    'total_amount' => 0.0,
                    'total_pm'     => 0,
                    'programs'     => [],
                    'latest_date'  => $item->distribution_date ? $item->distribution_date->format('d/m/Y') : '-',
                ];
            }

            $mapBuckets[$bucketKey]['count']++;
            $mapBuckets[$bucketKey]['total_amount'] += (float) $item->amount;
            $mapBuckets[$bucketKey]['total_pm'] += (int) $item->pm_count;
            if (!in_array($progTitle, $mapBuckets[$bucketKey]['programs'], true) && count($mapBuckets[$bucketKey]['programs']) < 4) {
                $mapBuckets[$bucketKey]['programs'][] = $progTitle;
            }
        }
        $mapPoints = array_values($mapBuckets);

        // Filter Dropdown Lists
        $programGroups = ProgramGroup::all();
        $programs      = Program::where('status', 'Aktif')->orderBy('name')->get();
        $asnafList     = Distribution::whereNotNull('asnaf')->where('asnaf', '!=', '')->distinct()->pluck('asnaf');
        $cities        = Distribution::whereNotNull('city')->where('city', '!=', '')->distinct()->pluck('city');
        $provinces     = Distribution::whereNotNull('province')->where('province', '!=', '')->distinct()->pluck('province');
        $sourceList    = Distribution::whereNotNull('source_of_fund')->where('source_of_fund', '!=', '')->distinct()->pluck('source_of_fund');

        return view('admin.distribution_dashboard', [
            'startDate'          => $startDate,
            'endDate'            => $endDate,
            'sumQuantity'        => $sumQuantity,
            'sumKota'            => $sumKota,
            'sumProvinsi'        => $sumProvinsi,
            'sumPM'              => $sumPM,
            'sumDana'            => $sumDana,
            'denomDana'          => $denomDana,
            'mapPoints'          => $mapPoints,

            'dailyDates'         => $dailyDates,
            'dailyNominalData'   => $dailyNominalData,
            'dailyPMData'        => $dailyPMData,

            'monthlyLabels'      => $monthlyLabels,
            'monthlyNominalData' => $monthlyNominalData,
            'monthlyPMData'      => $monthlyPMData,

            'asnafLabels'        => $asnafLabels,
            'asnafValues'        => $asnafValues,

            'sourceLabels'       => $sourceLabels,
            'sourceValues'       => $sourceValues,

            'programGroupLabels' => $programGroupLabels,
            'programGroupValues' => $programGroupValues,

            'programNameLabels'  => $programNameLabels,
            'programNameValues'  => $programNameValues,

            'resumeAsnaf'        => $resumeAsnaf,
            'resumeKota'         => $resumeKota,
            'resumeKategori'     => $resumeKategori,
            'resumeProgram'      => $resumeProgram,

            'programGroups'      => $programGroups,
            'programs'           => $programs,
            'asnafList'          => $asnafList,
            'cities'             => $cities,
            'provinces'          => $provinces,
            'sourceList'         => $sourceList,
            'active'             => 'distribution_dashboard',
        ]);
    }

    public function distributions(Request $request)
    {
        if (!Auth::user()->canAccessMenu('distributions')) {
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak: Anda tidak memiliki izin mengakses modul penyaluran.');
        }

        $query = Distribution::with(['program.programGroup', 'campaign']);

        // Search: ID Penyaluran / Nama / Kontak PIC / Program / Alamat / City / Province
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('distribution_code', 'like', "%{$search}%")
                  ->orWhere('pic_name', 'like', "%{$search}%")
                  ->orWhere('pic_phone', 'like', "%{$search}%")
                  ->orWhere('recipient_name', 'like', "%{$search}%")
                  ->orWhere('location_name', 'like', "%{$search}%")
                  ->orWhere('city', 'like', "%{$search}%")
                  ->orWhere('province', 'like', "%{$search}%")
                  ->orWhereHas('program', function ($pq) use ($search) {
                      $pq->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('campaign', function ($cq) use ($search) {
                      $cq->where('title', 'like', "%{$search}%");
                  });
            });
        }

        // Tgl Penyaluran range
        if ($request->filled('start_date')) {
            $query->whereDate('distribution_date', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('distribution_date', '<=', $request->end_date);
        }

        // Advance search extra filters
        if ($request->filled('program_id')) {
            $query->where('program_id', $request->program_id);
        }
        if ($request->filled('city')) {
            $query->where('city', 'like', "%{$request->city}%");
        }
        if ($request->filled('province')) {
            $query->where('province', 'like', "%{$request->province}%");
        }
        if ($request->filled('asnaf')) {
            $query->where('asnaf', $request->asnaf);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $totalFilteredAmount = (clone $query)->sum('amount');
        $distributions = $query->orderBy('distribution_date', 'desc')->paginate(10)->withQueryString();
        $programs = Program::with('programGroup')->where('status', 'Aktif')->orderBy('name')->get();
        $campaigns = Campaign::where('status', 'approved')->get();

        return view('admin.distributions', [
            'distributions'       => $distributions,
            'programs'            => $programs,
            'campaigns'           => $campaigns,
            'totalFilteredAmount' => $totalFilteredAmount,
            'active'              => 'distributions',
        ]);
    }

    public function storeDistribution(Request $request)
    {
        if (!Auth::user()->isAdmin() && !Auth::user()->isProgramManager()) {
            return redirect()->back()->with('error', 'Akses ditolak: Hanya Manager Program dan Super Admin yang berhak mencatat distribusi bantuan.');
        }

        if (empty($request->program_id)) {
            $request->merge(['program_id' => null]);
        }
        if (empty($request->campaign_id)) {
            $request->merge(['campaign_id' => null]);
        }

        $name = $request->input('pic_name') ?: $request->input('recipient_name');
        if ($name) {
            $request->merge([
                'pic_name' => $name,
                'recipient_name' => $name,
            ]);
        }

        $request->validate([
            'distribution_code' => 'nullable|string|max:50',
            'program_id'        => 'nullable|exists:programs,id',
            'campaign_id'       => 'nullable|exists:campaigns,id',
            'recipient_name'    => 'nullable|string|max:255',
            'pic_name'          => 'required|string|max:255',
            'pic_phone'         => 'nullable|string|max:50',
            'amount'            => 'required|numeric|min:1000',
            'distribution_date' => 'required|date',
            'notes'             => 'nullable|string',
            'asnaf'             => 'nullable|string',
            'source_of_fund'    => 'nullable|string',
            'pm_count'          => 'nullable|numeric|min:0',
            'city'              => 'nullable|string',
            'province'          => 'nullable|string',
            'location_name'     => 'nullable|string|max:255',
            'latitude'          => 'nullable|numeric|between:-90,90',
            'longitude'         => 'nullable|numeric|between:-180,180',
            'status'            => 'nullable|in:Draf,Final,Proses,Tersalur',
        ]);

        $data = $request->only([
            'distribution_code',
            'program_id',
            'campaign_id',
            'recipient_name',
            'pic_name',
            'pic_phone',
            'amount',
            'distribution_date',
            'notes',
            'asnaf',
            'source_of_fund',
            'pm_count',
            'city',
            'province',
            'location_name',
            'latitude',
            'longitude',
            'status',
        ]);
        if (empty($data['distribution_code'])) {
            $data['distribution_code'] = 'DIS-' . date('Ym') . '-' . rand(100, 999);
        }
        if (empty($data['recipient_name'])) {
            $data['recipient_name'] = $data['pic_name'] ?? 'Penerima Manfaat';
        }
        if (empty($data['pic_name'])) {
            $data['pic_name'] = $data['recipient_name'];
        }
        if (empty($data['program_id'])) {
            $data['program_id'] = null;
        }
        if (!isset($data['pm_count']) || $data['pm_count'] === '') {
            $data['pm_count'] = 1;
        }
        if (empty($data['status'])) {
            $data['status'] = 'Draf';
        }

        Distribution::create($data);

        return redirect()->back()->with('success', 'Distribusi bantuan berhasil dicatat.');
    }

    public function updateDistribution(Request $request, $id)
    {
        if (!Auth::user()->isAdmin() && !Auth::user()->isProgramManager()) {
            return redirect()->back()->with('error', 'Akses ditolak: Hanya Manager Program dan Super Admin yang berhak memperbarui data penyaluran.');
        }

        $dis = Distribution::findOrFail($id);

        if (empty($request->program_id)) {
            $request->merge(['program_id' => null]);
        }
        if (empty($request->campaign_id)) {
            $request->merge(['campaign_id' => null]);
        }

        $name = $request->input('pic_name') ?: $request->input('recipient_name');
        if ($name && !$request->filled('recipient_name')) {
            $request->merge(['recipient_name' => $name]);
        }
        if ($name && !$request->filled('pic_name')) {
            $request->merge(['pic_name' => $name]);
        }

        $request->validate([
            'distribution_code' => 'nullable|string|max:50',
            'program_id'        => 'nullable|exists:programs,id',
            'campaign_id'       => 'nullable|exists:campaigns,id',
            'recipient_name'    => 'nullable|string|max:255',
            'pic_name'          => 'required|string|max:255',
            'pic_phone'         => 'nullable|string|max:50',
            'amount'            => 'required|numeric|min:1000',
            'distribution_date' => 'required|date',
            'notes'             => 'nullable|string',
            'asnaf'             => 'nullable|string',
            'source_of_fund'    => 'nullable|string',
            'pm_count'          => 'nullable|numeric|min:0',
            'city'              => 'nullable|string',
            'province'          => 'nullable|string',
            'location_name'     => 'nullable|string|max:255',
            'latitude'          => 'nullable|numeric|between:-90,90',
            'longitude'         => 'nullable|numeric|between:-180,180',
            'status'            => 'nullable|in:Draf,Final,Proses,Tersalur',
        ]);

        $data = $request->only([
            'distribution_code',
            'program_id',
            'campaign_id',
            'recipient_name',
            'pic_name',
            'pic_phone',
            'amount',
            'distribution_date',
            'notes',
            'asnaf',
            'source_of_fund',
            'pm_count',
            'city',
            'province',
            'location_name',
            'latitude',
            'longitude',
            'status',
        ]);
        if (empty($data['distribution_code'])) {
            $data['distribution_code'] = $dis->distribution_code ?: ('DIS-' . $dis->id);
        }
        if (empty($data['recipient_name'])) {
            $data['recipient_name'] = $data['pic_name'] ?? $dis->recipient_name;
        }
        if (empty($data['pic_name'])) {
            $data['pic_name'] = $data['recipient_name'];
        }
        if (empty($data['program_id'])) {
            $data['program_id'] = null;
        }
        if (empty($data['campaign_id'])) {
            $data['campaign_id'] = null;
        }
        $data['pm_count'] = ($data['pm_count'] ?? '') !== '' ? (int) $data['pm_count'] : ($dis->pm_count ?? 1);
        $data['status'] = !empty($data['status']) ? $data['status'] : ($dis->status ?: 'Tersalur');

        $dis->update($data);

        return redirect()->back()->with('success', 'Data penyaluran berhasil diperbarui.');
    }

    public function deleteDistribution($id)
    {
        if (!Auth::user()->isAdmin() && !Auth::user()->isProgramManager()) {
            return redirect()->back()->with('error', 'Akses ditolak: Hanya Manager Program dan Super Admin yang berhak menghapus data penyaluran.');
        }

        $dis = Distribution::findOrFail($id);
        $dis->delete();

        return redirect()->back()->with('success', 'Data penyaluran berhasil dihapus.');
    }

    public function exportDistributions(Request $request)
    {
        $query = Distribution::with(['program', 'campaign']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('distribution_code', 'like', "%{$search}%")
                  ->orWhere('pic_name', 'like', "%{$search}%")
                  ->orWhere('pic_phone', 'like', "%{$search}%")
                  ->orWhere('recipient_name', 'like', "%{$search}%")
                  ->orWhere('city', 'like', "%{$search}%")
                  ->orWhere('province', 'like', "%{$search}%");
            });
        }
        if ($request->filled('start_date')) {
            $query->whereDate('distribution_date', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('distribution_date', '<=', $request->end_date);
        }

        $distributions = $query->orderBy('distribution_date', 'desc')->get();

        $filename = 'List_Penyaluran_' . date('Y-m-d_H-i') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () use ($distributions) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($file, [
                'No', 'ID Penyaluran', 'Tgl Penyaluran', 'Program', 'Nominal', 'Nama PIC', 'Kontak PIC', 'Tgl Insert', 'Kota/Kab', 'Provinsi', 'Status'
            ]);

            $total = 0;
            foreach ($distributions as $index => $row) {
                $total += $row->amount;
                fputcsv($file, [
                    $index + 1,
                    $row->distribution_code ?: ('DIS-' . $row->id),
                    $row->distribution_date ? $row->distribution_date->format('Y-m-d') : '',
                    $row->program ? $row->program->name : ($row->campaign ? $row->campaign->title : 'Program Umum'),
                    $row->amount,
                    $row->pic_name ?: $row->recipient_name,
                    $row->pic_phone ?: '-',
                    $row->created_at ? $row->created_at->format('Y-m-d H:i') : '',
                    $row->city ?: '-',
                    $row->province ?: '-',
                    $row->status ?: 'Proses',
                ]);
            }

            fputcsv($file, ['TOTAL', '', '', '', $total, '', '', '', '', '', '']);

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function downloadDistributionsTemplate()
    {
        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="Template_Impor_Penyaluran_Distribusi.csv"',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM

            fputcsv($file, [
                'ID Penyaluran',
                'Tgl Penyaluran',
                'Program',
                'Nominal',
                'Nama PIC',
                'Kontak PIC',
                'Asnaf',
                'Sumber Dana',
                'Jumlah PM',
                'Kota/Kab',
                'Provinsi',
                'Status',
                'Keterangan',
            ]);

            fputcsv($file, [
                'DIS-' . date('Ym') . '-001',
                date('Y-m-d'),
                'Bantuan Pangan Darurat',
                '5000000',
                'Ahmad Relawan',
                '081234567890',
                'Fakir',
                'Infak/Shodaqoh',
                '150',
                'Kota Bandung',
                'Jawa Barat',
                'Tersalur',
                'Distribusi paket sembako tahap 1',
            ]);

            fputcsv($file, [
                'DIS-' . date('Ym') . '-002',
                date('Y-m-d'),
                'Santunan Anak Yatim',
                '3500000',
                'Siti Koordinator',
                '089876543210',
                'Non Asnaf',
                'Program',
                '45',
                'Jakarta Timur',
                'DKI Jakarta',
                'Proses',
                'Penyaluran santunan bulanan',
            ]);

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function importDistributions(Request $request)
    {
        if (!Auth::user()->isAdmin() && !Auth::user()->isProgramManager()) {
            return redirect()->back()->with('error', 'Akses ditolak: Hanya Manager Program dan Super Admin yang berhak mengimpor data penyaluran.');
        }

        $request->validate([
            'file' => 'required|file|max:51200',
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        if (!in_array($ext, ['csv', 'txt', 'xlsx', 'xls'])) {
            return redirect()->back()->with('error', 'Format file tidak didukung. Harap unggah file berformat .csv atau .xlsx / .xls.');
        }

        try {
            $dataEngine = app(\App\Services\Harpa\HarpaDataEngineService::class);
            $parsed = $dataEngine->readFile($file->getRealPath(), $ext);

            $headers = $parsed['headers'] ?? [];
            $rows = $parsed['rows'] ?? [];
            if (empty($rows)) {
                return redirect()->back()->with('error', 'File yang diunggah kosong atau tidak memiliki data.');
            }

            $hMap = $this->normalizeHeaderMap($headers);
            $programs = Program::all(['id', 'name']);
            $defaultProgramId = $programs->firstWhere('status', 'Aktif')?->id;

            $importedCount = 0;

            foreach ($rows as $row) {
                if (empty($row) || count($row) < 2) continue;

                // Support header-based mapping and legacy 10-column template [No, ID Penyaluran, Tgl Penyaluran, Program, Nominal, Nama PIC, Kontak PIC, Tgl Insert, Kota/Kab, Provinsi]
                $rawCode = $this->rowVal($row, $hMap, ['id_penyaluran', 'kode_penyaluran', 'distribution_code', 'kode', 'id'])
                    ?? (empty($hMap) ? trim((string) ($row[1] ?? '')) : null);
                $code = !empty($rawCode) ? $rawCode : ('DIS-' . date('Ym') . '-' . rand(100, 999));

                if (in_array(strtoupper($code), ['TOTAL', 'NO', 'ID PENYALURAN'], true)) continue;

                $rawTgl = $this->rowVal($row, $hMap, ['tgl_penyaluran', 'tanggal_penyaluran', 'distribution_date', 'tanggal', 'tgl'])
                    ?? (empty($hMap) ? trim((string) ($row[2] ?? '')) : null);
                $tgl = $this->parseFlexibleDateString($rawTgl, date('Y-m-d'));

                $progName = $this->rowVal($row, $hMap, ['program', 'master_program', 'nama_program', 'program_id'])
                    ?? (empty($hMap) ? trim((string) ($row[3] ?? '')) : null);
                $programId = $this->resolveLookupId($programs, $progName, 'name');
                if ($programId === null && !empty($progName) && is_numeric($progName) && $programs->contains('id', (int) $progName)) {
                    $programId = (int) $progName;
                }
                if ($programId === null && empty($progName)) {
                    $programId = $defaultProgramId;
                }

                $rawNom = $this->rowVal($row, $hMap, ['nominal', 'rilis_nominal', 'amount', 'jumlah', 'nilai'])
                    ?? (empty($hMap) ? trim((string) ($row[4] ?? '')) : null);
                $nom = $this->parseAmountValue($rawNom, 100000);

                $pic = $this->rowVal($row, $hMap, ['nama_pic', 'pic_name', 'pic', 'nama_penerima', 'penerima'])
                    ?? (empty($hMap) ? trim((string) ($row[5] ?? '')) : null)
                    ?? 'PIC Penyaluran';
                $recipient = $this->rowVal($row, $hMap, ['nama_penerima', 'recipient_name']) ?? $pic;

                $phone = $this->rowVal($row, $hMap, ['kontak_pic', 'pic_phone', 'no_hp', 'whatsapp', 'hp', 'telepon'])
                    ?? (empty($hMap) ? trim((string) ($row[6] ?? '')) : null)
                    ?? '-';

                $asnaf = $this->rowVal($row, $hMap, ['asnaf', 'kategori_asnaf']) ?? 'Non Asnaf';
                $sourceFund = $this->rowVal($row, $hMap, ['sumber_dana', 'source_of_fund', 'sumber']) ?? 'Infak/Shodaqoh';
                $rawPm = $this->rowVal($row, $hMap, ['jumlah_pm', 'jumlah_pm_jiwa', 'pm_count', 'penerima_manfaat', 'pm']);
                $pmCount = ($rawPm !== null && is_numeric(preg_replace('/[^0-9]/', '', $rawPm)))
                    ? max(0, (int) preg_replace('/[^0-9]/', '', $rawPm))
                    : 1;

                $city = $this->rowVal($row, $hMap, ['kota_kab', 'kota_kabupaten', 'kota', 'kabupaten', 'city'])
                    ?? (empty($hMap) ? trim((string) ($row[8] ?? '')) : null)
                    ?? '-';
                $prov = $this->rowVal($row, $hMap, ['provinsi', 'province', 'propinsi'])
                    ?? (empty($hMap) ? trim((string) ($row[9] ?? '')) : null)
                    ?? '-';

                $rawStatus = $this->rowVal($row, $hMap, ['status', 'status_penyaluran']);
                $status = ($rawStatus && strcasecmp($rawStatus, 'Proses') === 0) ? 'Proses' : 'Tersalur';
                $notes = $this->rowVal($row, $hMap, ['keterangan', 'keterangan_notes', 'notes', 'catatan']);

                Distribution::create([
                    'distribution_code' => $code,
                    'program_id'        => $programId,
                    'recipient_name'    => $recipient,
                    'pic_name'          => $pic,
                    'pic_phone'         => $phone,
                    'amount'            => $nom,
                    'distribution_date' => $tgl,
                    'asnaf'             => $asnaf,
                    'source_of_fund'    => $sourceFund,
                    'pm_count'          => $pmCount,
                    'city'              => $city,
                    'province'          => $prov,
                    'status'            => $status,
                    'notes'             => $notes,
                ]);

                $importedCount++;
            }

            return redirect()->back()->with('success', "Berhasil mengimpor {$importedCount} data penyaluran.");
        } catch (\Throwable $e) {
            \Log::error('Error importing distributions: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Terjadi kesalahan saat memproses file penyaluran: ' . $e->getMessage());
        }
    }

    public function users(Request $request)
    {
        // Kelola Pengguna hanya menampilkan akun login (staf & pengguna web), bukan donatur dummy hasil impor
        $query = User::with('office')
            ->where(function ($q) {
                $q->where('role', '!=', User::ROLE_USER)
                    ->orWhere(function ($u) {
                        $u->where('email', 'not like', 'donor_%@donor.harpa.id')
                            ->where('email', 'not like', '%@donor.local');
                        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'can_login')) {
                            $u->where('can_login', true);
                        }
                    });
            });

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        } else {
            // Default tampilan Kelola Pengguna adalah akun staf (tidak bercampur dengan donatur)
            $query->where('role', '!=', User::ROLE_USER);
        }

        if ($request->filled('office_id')) {
            $query->where('office_id', $request->office_id);
        }

        $users = $query->latest()->paginate(10)->withQueryString();
        $offices = Office::orderBy('name')->get();

        return view('admin.users', compact('users', 'offices'));
    }

    public function storeUser(Request $request)
    {
        $request->validate([
            'name'                => 'required|string|max:255',
            'email'               => 'required|email|max:255|unique:users,email',
            'password'            => 'required|string|min:6',
            'role'                => 'required|in:admin,operator,finance,program_manager,crm_staff,cs_web,data_analyst,marketing,media,field_worker,user',
            'phone'               => 'nullable|string|max:20',
            'office_id'           => 'nullable|exists:offices,id',
            'can_upload_donors'   => 'nullable|in:default,1,0',
            'can_download_donors' => 'nullable|in:default,1,0',
        ]);

        $payload = [
            'name'      => $request->name,
            'email'     => $request->email,
            'password'  => \Illuminate\Support\Facades\Hash::make($request->password),
            'role'      => $request->role,
            'phone'     => $request->phone,
            'office_id' => $request->office_id,
        ];

        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'can_login')) {
            $payload['can_login'] = true;
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'can_upload_donors')) {
            $up = $request->input('can_upload_donors', 'default');
            $payload['can_upload_donors'] = ($up === 'default' || $up === null || $up === '') ? null : ($up === '1');
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'can_download_donors')) {
            $dl = $request->input('can_download_donors', 'default');
            $payload['can_download_donors'] = ($dl === 'default' || $dl === null || $dl === '') ? null : ($dl === '1');
        }

        User::create($payload);

        return redirect()->route('admin.users')->with('success', 'Pengguna baru berhasil ditambahkan.');
    }

    public function updateUser(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $request->validate([
            'name'                => 'required|string|max:255',
            'email'               => 'required|email|max:255|unique:users,email,' . $id,
            'role'                => 'required|in:admin,operator,finance,program_manager,crm_staff,cs_web,data_analyst,marketing,media,field_worker,user',
            'phone'               => 'nullable|string|max:20',
            'office_id'           => 'nullable|exists:offices,id',
            'password'            => 'nullable|string|min:6',
            'can_upload_donors'   => 'nullable|in:default,1,0',
            'can_download_donors' => 'nullable|in:default,1,0',
        ]);

        $data = [
            'name'      => $request->name,
            'email'     => $request->email,
            'role'      => $request->role,
            'phone'     => $request->phone,
            'office_id' => $request->office_id,
        ];

        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'can_upload_donors')) {
            $up = $request->input('can_upload_donors', 'default');
            $data['can_upload_donors'] = ($up === 'default' || $up === null || $up === '') ? null : ($up === '1');
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'can_download_donors')) {
            $dl = $request->input('can_download_donors', 'default');
            $data['can_download_donors'] = ($dl === 'default' || $dl === null || $dl === '') ? null : ($dl === '1');
        }

        if ($request->filled('password')) {
            $data['password'] = \Illuminate\Support\Facades\Hash::make($request->password);
        }

        $user->update($data);

        return redirect()->route('admin.users')->with('success', 'Data pengguna berhasil diperbarui.');
    }

    public function deleteUser($id)
    {
        if (!Auth::user()->isAdmin()) {
            return redirect()->back()->with('error', 'Akses ditolak: Hanya Super Admin yang berhak menghapus akun pengguna.');
        }

        $user = User::findOrFail($id);

        if (auth()->id() == $user->id) {
            return redirect()->back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        try {
            // Bersihkan relasi tugas & absensi jika ada
            \App\Models\TodoList::where('user_id', $user->id)->orWhere('assigned_by', $user->id)->delete();
            \App\Models\Attendance::where('user_id', $user->id)->delete();

            $user->delete();

            return redirect()->route('admin.users')->with('success', 'Pengguna berhasil dihapus.');
        } catch (\Throwable $e) {
            \Log::error('Error deleting user: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Gagal menghapus pengguna karena memiliki keterkaitan data: ' . $e->getMessage());
        }
    }

    public function exportUsers(Request $request)
    {
        $query = User::with('office');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        if ($request->filled('office_id')) {
            $query->where('office_id', $request->office_id);
        }

        $users = $query->latest()->get();
        $filename = "kelola_pengguna_" . date('Y-m-d_H-i-s') . ".csv";

        $headers = [
            "Content-type"        => "text/csv",
            "Content-Disposition" => "attachment; filename=$filename",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        ];

        $callback = function() use($users) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['ID User', 'Nama Lengkap', 'Email', 'Hak Akses', 'No. HP', 'Kantor / Cabang', 'Tanggal Terdaftar']);

            foreach ($users as $u) {
                $roleLabel = $u->role_label;
                fputcsv($file, [
                    $u->id,
                    $u->name,
                    $u->email,
                    $roleLabel,
                    $u->phone ?? '-',
                    $u->office ? $u->office->name : '-',
                    $u->created_at->format('Y-m-d H:i:s'),
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function downloadUsersTemplate()
    {
        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="Template_Impor_Pengguna.csv"',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM

            // Header standar
            fputcsv($file, [
                'Nama Lengkap',
                'Email',
                'Peran / Hak Akses',
                'Password',
                'No. Telp',
                'Kantor / Cabang',
            ]);

            // Sample rows
            fputcsv($file, [
                'Ahmad Fadli',
                'ahmad.fadli@example.com',
                'marketing',
                'rahasia123',
                '081234567890',
                'Kantor Pusat',
            ]);
            fputcsv($file, [
                'Siti Rahmah',
                'siti.rahmah@example.com',
                'finance',
                'password123',
                '081298765432',
                'Kantor Cabang Jakarta',
            ]);
            fputcsv($file, [
                'Budi Santoso',
                'budi.santoso@example.com',
                'field_worker',
                'password123',
                '085712345678',
                'Kantor Cabang Bandung',
            ]);
            fputcsv($file, [
                'Donatur Teladan',
                'donatur.teladan@example.com',
                'user',
                '',
                '082155556666',
                '',
            ]);

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function importUsers(Request $request)
    {
        $request->validate([
            'file' => 'required|file|max:51200',
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        if (!in_array($ext, ['csv', 'txt', 'xlsx', 'xls'])) {
            return redirect()->back()->with('error', 'Format file tidak didukung. Harap unggah file berformat .csv atau .xlsx / .xls.');
        }

        try {
            ini_set('max_execution_time', '300');
            ini_set('memory_limit', '512M');

            $dataEngine = app(\App\Services\Harpa\HarpaDataEngineService::class);
            $parsed = $dataEngine->readFile($file->getRealPath(), $ext);

            $headers = $parsed['headers'] ?? [];
            $rows = $parsed['rows'] ?? [];

            if (empty($headers) || empty($rows)) {
                return redirect()->back()->with('error', 'File yang diunggah kosong atau tidak memiliki data.');
            }

            // Normalisasi nama kolom header
            $colMap = [];
            foreach ($headers as $idx => $headerName) {
                $clean = strtolower(trim((string)$headerName));
                $clean = preg_replace('/[^a-z0-9]/', '', $clean);

                if (str_contains($clean, 'nama') || $clean === 'name') {
                    $colMap['name'] = $idx;
                } elseif (str_contains($clean, 'email') || str_contains($clean, 'surel')) {
                    $colMap['email'] = $idx;
                } elseif (str_contains($clean, 'role') || str_contains($clean, 'peran') || str_contains($clean, 'hakakses') || str_contains($clean, 'jabatan')) {
                    $colMap['role'] = $idx;
                } elseif (str_contains($clean, 'password') || str_contains($clean, 'sandi')) {
                    $colMap['password'] = $idx;
                } elseif (str_contains($clean, 'telp') || str_contains($clean, 'phone') || str_contains($clean, 'hp') || str_contains($clean, 'wa') || str_contains($clean, 'whatsapp')) {
                    $colMap['phone'] = $idx;
                } elseif (str_contains($clean, 'kantor') || str_contains($clean, 'cabang') || str_contains($clean, 'office')) {
                    $colMap['office'] = $idx;
                }
            }

            $nameIdx = $colMap['name'] ?? 0;
            $emailIdx = $colMap['email'] ?? 1;
            $roleIdx = $colMap['role'] ?? 2;
            $passIdx = $colMap['password'] ?? 3;
            $phoneIdx = $colMap['phone'] ?? 4;
            $officeIdx = $colMap['office'] ?? 5;

            $validRoles = ['admin', 'operator', 'finance', 'program_manager', 'crm_staff', 'marketing', 'media', 'field_worker', 'user'];
            $roleAliases = [
                'super admin' => 'admin',
                'superadmin' => 'admin',
                'admin' => 'admin',
                'marketing' => 'marketing',
                'staff marketing' => 'marketing',
                'meta ads' => 'marketing',
                'media' => 'media',
                'staff media' => 'media',
                'media konten' => 'media',
                'humas' => 'media',
                'operator' => 'operator',
                'data entry' => 'operator',
                'admin data entry' => 'operator',
                'keuangan' => 'finance',
                'staff keuangan' => 'finance',
                'finance' => 'finance',
                'manager program' => 'program_manager',
                'program manager' => 'program_manager',
                'program' => 'program_manager',
                'crm' => 'crm_staff',
                'staff crm' => 'crm_staff',
                'telemarketing' => 'crm_staff',
                'petugas lapangan' => 'field_worker',
                'lapangan' => 'field_worker',
                'field worker' => 'field_worker',
                'donatur' => 'user',
                'user' => 'user',
            ];

            $offices = Office::all();

            $createdCount = 0;
            $updatedCount = 0;
            $skippedCount = 0;

            foreach ($rows as $row) {
                if (empty($row) || !is_array($row)) {
                    continue;
                }

                $name = trim((string)($row[$nameIdx] ?? ''));
                $email = strtolower(trim((string)($row[$emailIdx] ?? '')));

                if (empty($name) || empty($email) || $name === 'Nama Lengkap' || $email === 'email') {
                    continue;
                }

                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $skippedCount++;
                    continue;
                }

                $rawRole = strtolower(trim((string)($row[$roleIdx] ?? 'user')));
                $role = $roleAliases[$rawRole] ?? (in_array($rawRole, $validRoles) ? $rawRole : 'user');

                $rawPass = trim((string)($row[$passIdx] ?? ''));
                $password = !empty($rawPass) ? $rawPass : 'password123';

                $phone = trim((string)($row[$phoneIdx] ?? ''));
                $phone = !empty($phone) && $phone !== '-' ? preg_replace('/[^0-9+]/', '', $phone) : null;

                $officeStr = trim((string)($row[$officeIdx] ?? ''));
                $officeId = null;
                if (!empty($officeStr) && $officeStr !== '-') {
                    if (is_numeric($officeStr)) {
                        $matchedOffice = $offices->firstWhere('id', (int)$officeStr);
                    } else {
                        $matchedOffice = $offices->first(fn($o) => stripos($o->name, $officeStr) !== false);
                    }
                    if ($matchedOffice) {
                        $officeId = $matchedOffice->id;
                    }
                }

                $existingUser = User::where('email', $email)->first();
                if ($existingUser) {
                    $updatePayload = [
                        'name' => $name,
                        'role' => $role,
                    ];
                    if ($phone) {
                        $updatePayload['phone'] = $phone;
                    }
                    if ($officeId) {
                        $updatePayload['office_id'] = $officeId;
                    }
                    if (!empty($rawPass)) {
                        $updatePayload['password'] = \Illuminate\Support\Facades\Hash::make($rawPass);
                    }
                    $existingUser->update($updatePayload);
                    $updatedCount++;
                } else {
                    User::create([
                        'name' => $name,
                        'email' => $email,
                        'password' => \Illuminate\Support\Facades\Hash::make($password),
                        'role' => $role,
                        'phone' => $phone,
                        'office_id' => $officeId,
                    ]);
                    $createdCount++;
                }
            }

            $totalProcessed = $createdCount + $updatedCount;
            if ($totalProcessed === 0 && $skippedCount > 0) {
                return redirect()->route('admin.users')->with('error', "Gagal mengimpor data. Sebanyak {$skippedCount} baris memiliki format email yang tidak valid.");
            }

            $msg = "Import berhasil: {$createdCount} pengguna baru ditambahkan";
            if ($updatedCount > 0) {
                $msg .= ", {$updatedCount} data pengguna diperbarui";
            }
            if ($skippedCount > 0) {
                $msg .= " ({$skippedCount} baris dilewati karena email tidak valid)";
            }
            $msg .= '.';

            return redirect()->route('admin.users')->with('success', $msg);
        } catch (\Throwable $e) {
            \Log::error('Error importing users: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Terjadi kesalahan saat memproses file import: ' . $e->getMessage());
        }
    }

    public function settings()
    {
        if (!Auth::user()->canAccessMenu('settings')) {
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak: Anda tidak memiliki izin mengelola pengaturan web.');
        }

        $settings = SiteSetting::first();
        return view('admin.settings', compact('settings'));
    }

    public function updateSettings(Request $request)
    {
        if (!Auth::user()->canAccessMenu('settings')) {
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak: Anda tidak memiliki izin mengubah pengaturan web.');
        }
        $request->validate([
            'hero_title' => 'required|string',
            'hero_subtitle' => 'required|string',
            'about_mission' => 'required|string',
            'impact_title' => 'required|string',
            'hero_image' => 'nullable|image|max:2048',
            'about_image' => 'nullable|image|max:2048',
            'impact_image' => 'nullable|image|max:2048',
            'stats_beneficiaries' => 'nullable|string|max:100',
            'stats_projects' => 'nullable|string|max:100',
            'stats_volunteers' => 'nullable|string|max:100',
        ]);

        $settings = SiteSetting::first() ?? new SiteSetting();
        $settings->hero_title = $request->hero_title;
        $settings->hero_subtitle = $request->hero_subtitle;
        $settings->about_mission = $request->about_mission;
        $settings->impact_title = $request->impact_title;
        $settings->stats_beneficiaries = $request->stats_beneficiaries;
        $settings->stats_projects = $request->stats_projects;
        $settings->stats_volunteers = $request->stats_volunteers;

        if ($request->hasFile('hero_image')) {
            $path = $request->file('hero_image')->store('settings', 'public');
            $settings->hero_image = '/storage/' . $path;
        }
        if ($request->hasFile('about_image')) {
            $path = $request->file('about_image')->store('settings', 'public');
            $settings->about_image = '/storage/' . $path;
        }
        if ($request->hasFile('impact_image')) {
            $path = $request->file('impact_image')->store('settings', 'public');
            $settings->impact_image = '/storage/' . $path;
        }

        $settings->save();

        return redirect()->back()->with('success', 'Pengaturan tampilan berhasil diperbarui.');
    }

    public function userMonitoring($id)
    {
        $user = User::findOrFail($id);
        
        if (!$user->isStaff()) {
            return redirect()->route('admin.users')->with('error', 'Hanya akun staf / pegawai yang dapat dipantau kinerjanya.');
        }

        $attendances = \App\Models\Attendance::where('user_id', $id)->latest()->paginate(10, ['*'], 'attendance_page');
        $todos = \App\Models\TodoList::where('user_id', $id)->latest()->paginate(10, ['*'], 'todo_page');
        $myCampaigns = Campaign::where('author_id', $id)->latest()->get();
        $myDistributions = Distribution::with('campaign')->where('worker_id', $id)->latest()->get();

        $totalCampaigns = $myCampaigns->count();
        $totalFunds = $myCampaigns->sum('current_amount');
        $presentDays = \App\Models\Attendance::where('user_id', $id)->where('type', 'check_in')->count();
        $totalTasks = \App\Models\TodoList::where('user_id', $id)->count();
        $completedTasks = \App\Models\TodoList::where('user_id', $id)->whereIn('status', ['completed', 'archived'])->count();
        $effectiveness = $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100) : 0;

        $stats = [
            'totalCampaigns' => $totalCampaigns,
            'totalFunds' => $totalFunds,
            'presentDays' => $presentDays,
            'totalTasks' => $totalTasks,
            'completedTasks' => $completedTasks,
            'effectiveness' => $effectiveness
        ];

        return view('admin.monitoring', compact('user', 'attendances', 'todos', 'myCampaigns', 'myDistributions', 'stats'));
    }

    public function assignTask(Request $request, $id)
    {
        $request->validate([
            'task' => 'required|string|max:255',
            'description' => 'nullable|string',
            'deadline' => 'nullable|date',
        ]);

        $user = User::findOrFail($id);

        \App\Models\TodoList::create([
            'user_id' => $user->id,
            'assigned_by' => auth()->id(),
            'task' => $request->task,
            'description' => $request->description,
            'deadline' => $request->deadline,
            'status' => 'pending',
        ]);

        return redirect()->back()->with('success', 'Tugas berhasil diberikan kepada petugas.');
    }

    protected function getAttendanceConfig(): array
    {
        $site = SiteSetting::first();
        $lateTime = $site->attendance_late_time ?? '08:00';
        if (!preg_match('/^\d{2}:\d{2}$/', (string) $lateTime)) {
            $lateTime = '08:00';
        }

        return [
            'late_time'  => $lateTime,
            'gdrive_url' => $site->attendance_gdrive_url ?? null,
        ];
    }

    public function updateAttendanceSettings(Request $request)
    {
        if (!Auth::user()->isAdmin()) {
            return redirect()->back()->with('error', 'Akses ditolak: Hanya Super Admin yang dapat mengubah pengaturan absensi.');
        }

        $validated = $request->validate([
            'attendance_late_time'  => 'required|date_format:H:i',
            'attendance_gdrive_url' => 'nullable|url|max:500',
        ], [
            'attendance_late_time.date_format' => 'Format jam batas terlambat harus JJ:MM (contoh: 08:00).',
            'attendance_gdrive_url.url'        => 'Tautan folder Google Drive harus berupa URL yang valid (https://...).',
        ]);

        $site = SiteSetting::first() ?? new SiteSetting();
        $site->attendance_late_time = $validated['attendance_late_time'];
        $site->attendance_gdrive_url = $validated['attendance_gdrive_url'] ?: null;
        $site->save();

        return redirect()->back()->with('success', 'Pengaturan jam keterlambatan & tautan Google Drive absensi berhasil disimpan.');
    }

    public function attendanceList(Request $request)
    {
        $attConfig = $this->getAttendanceConfig();
        $attendanceLateTime = $attConfig['late_time'];
        $attendanceGdriveUrl = $attConfig['gdrive_url'];

        $query = \App\Models\Attendance::with('user');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->whereHas('user', fn($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                  ->orWhere('location', 'like', "%{$search}%");
            });
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        $attendances = $query->latest()->paginate(15)->withQueryString();
        $workers = User::whereIn('role', ['admin', 'operator', 'finance', 'program_manager', 'crm_staff', 'field_worker'])
            ->orderBy('name')
            ->get();
        $todayAttendance = \App\Models\Attendance::where('user_id', auth()->id())
            ->forTodayWita()
            ->get();

        $todayCheckIns = \App\Models\Attendance::where('type', 'check_in')->forTodayWita()->get();
        $todayLateCount = $todayCheckIns->filter(fn($a) => $a->isLate($attendanceLateTime))->count();
        $todayOnTimeCount = $todayCheckIns->count() - $todayLateCount;

        return view('admin.attendance', compact(
            'attendances',
            'workers',
            'todayAttendance',
            'attendanceLateTime',
            'attendanceGdriveUrl',
            'todayLateCount',
            'todayOnTimeCount'
        ));
    }

    public function exportAttendance(Request $request)
    {
        $attConfig = $this->getAttendanceConfig();
        $attendanceLateTime = $attConfig['late_time'];

        $query = \App\Models\Attendance::with('user');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->whereHas('user', fn($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                  ->orWhere('location', 'like', "%{$search}%");
            });
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        $attendances = $query->latest()->get();
        $filename = "log_absensi_pegawai_" . now(\App\Models\Attendance::WITA_TIMEZONE)->format('Y-m-d_H-i-s') . ".csv";

        $headers = [
            "Content-type"        => "text/csv",
            "Content-Disposition" => "attachment; filename=$filename",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        ];

        $callback = function() use($attendances, $attendanceLateTime) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['ID Absen', 'Nama Pegawai', 'Email Pegawai', 'Tipe Absen', 'Status Ketepatan', 'Tanggal & Waktu (WITA)', 'Lokasi / Keterangan', 'Koordinat GPS', 'URL Selfie Bukti']);

            foreach ($attendances as $att) {
                $coords = ($att->latitude && $att->longitude) ? "{$att->latitude}, {$att->longitude}" : "-";
                fputcsv($file, [
                    $att->id,
                    $att->user->name ?? 'Unknown User',
                    $att->user->email ?? '-',
                    strtoupper(str_replace('_', ' ', $att->type)),
                    $att->ketepatanLabel($attendanceLateTime),
                    $att->formatWita('Y-m-d H:i:s') . ' WITA',
                    $att->location ?? '-',
                    $coords,
                    $att->attachment ? url($att->attachment) : '-',
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function taskList(Request $request)
    {
        $query = \App\Models\TodoList::with(['user', 'assigner', 'approver']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('task', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%")
                  ->orWhereHas('user', fn($u) => $u->where('name', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        // 1. Active Tasks (Exclude archived)
        $activeQuery = (clone $query)->where('status', '!=', 'archived');
        if ($request->filled('status') && !in_array($request->status, ['all', 'archived'])) {
            $activeQuery->where('status', $request->status);
        }

        $allTodos = (clone $activeQuery)->latest()->get();
        $todos = $activeQuery->latest()->paginate(15)->withQueryString();

        // 2. Archived Tasks
        $archivedQuery = (clone $query)->where('status', 'archived');
        $archivedTodos = $archivedQuery->latest()->paginate(15, ['*'], 'archive_page')->withQueryString();
        $archivedCount = \App\Models\TodoList::where('status', 'archived')->count();

        $workers = User::whereIn('role', ['admin', 'operator', 'finance', 'program_manager', 'crm_staff', 'cs_web', 'data_analyst', 'marketing', 'media', 'field_worker'])
            ->orderBy('name')
            ->get();
        $myTodos = \App\Models\TodoList::where('user_id', auth()->id())->latest()->get();

        return view('admin.tasks', compact('todos', 'allTodos', 'archivedTodos', 'workers', 'myTodos', 'archivedCount'));
    }

    public function exportTasks(Request $request)
    {
        $query = \App\Models\TodoList::with(['user', 'assigner']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('task', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%")
                  ->orWhereHas('user', fn($u) => $u->where('name', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        $todos = $query->latest()->get();
        $filename = "laporan_tugas_lapangan_" . date('Y-m-d_H-i-s') . ".csv";

        $headers = [
            "Content-type"        => "text/csv",
            "Content-Disposition" => "attachment; filename=$filename",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        ];

        $callback = function() use($todos) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['ID Tugas', 'Nama Pegawai', 'Email Pegawai', 'Diberikan Oleh', 'Judul Tugas', 'Deskripsi Detail', 'Deadline', 'Tanggal Diberikan', 'Status', 'Catatan Bukti Laporan', 'URL Foto Bukti']);

            foreach ($todos as $t) {
                fputcsv($file, [
                    $t->id,
                    $t->user->name ?? 'Unknown User',
                    $t->user->email ?? '-',
                    $t->assigner->name ?? 'Admin',
                    $t->task,
                    $t->description ?? '-',
                    $t->deadline ? $t->deadline->format('Y-m-d H:i:s') : '-',
                    $t->created_at->format('Y-m-d H:i:s'),
                    strtoupper($t->status),
                    $t->result_note ?? '-',
                    $t->result_attachment ? url($t->result_attachment) : '-',
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function storeTask(Request $request)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'task' => 'required|string|max:255',
            'description' => 'nullable|string',
            'deadline' => 'nullable|date',
            'status' => 'nullable|in:pending,in_progress,completed',
        ]);

        $targetUser = User::find($request->user_id);
        if (!$targetUser || $targetUser->isUser()) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Tugas hanya dapat diberikan kepada staf atau pegawai.'], 422);
            }
            return redirect()->back()->with('error', 'Tugas hanya dapat diberikan kepada staf atau pegawai.');
        }

        $status = $request->status ?? 'pending';

        $todo = \App\Models\TodoList::create([
            'user_id' => $request->user_id,
            'assigned_by' => auth()->id(),
            'task' => $request->task,
            'description' => $request->description,
            'deadline' => $request->deadline,
            'status' => $status,
            'completed_at' => $status === 'completed' ? now() : null,
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Tugas berhasil diberikan.',
                'todo' => $todo->load(['user', 'assigner'])
            ]);
        }

        return redirect()->back()->with('success', 'Tugas berhasil diberikan.');
    }

    public function moveTask(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:pending,in_progress,completed',
            'result_note' => 'nullable|string',
        ]);

        $todo = \App\Models\TodoList::findOrFail($id);
        $user = auth()->user();

        if (!$user->isAdmin() && (int) $todo->user_id !== (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak: Anda hanya dapat memindahkan tugas milik Anda sendiri. Hanya Super Admin yang dapat memindahkan tugas staf lain.'
            ], 403);
        }

        $todo->status = $request->status;
        if ($request->status === 'completed') {
            $todo->completed_at = now();
            if ($request->filled('result_note')) {
                $todo->result_note = $request->result_note;
            }
        } else {
            $todo->completed_at = null;
        }
        $todo->save();

        return response()->json([
            'success' => true,
            'message' => 'Status tugas berhasil diubah ke ' . ($request->status === 'completed' ? 'Selesai' : ($request->status === 'in_progress' ? 'In Progress' : 'To Do')),
            'todo' => $todo->load(['user', 'assigner'])
        ]);
    }

    public function deleteTask($id)
    {
        $todo = \App\Models\TodoList::findOrFail($id);
        $user = auth()->user();

        if (!$user->isAdmin()) {
            $msg = 'Akses ditolak: Hanya Super Admin yang dapat menghapus item To Do List.';
            if (request()->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 403);
            }
            return redirect()->back()->with('error', $msg);
        }

        $todo->delete();

        if (request()->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Tugas berhasil dihapus.']);
        }

        return redirect()->back()->with('success', 'Tugas berhasil dihapus.');
    }

    public function approveTask(Request $request, $id)
    {
        $user = auth()->user();
        if (!$user->isAdmin()) {
            $msg = 'Akses ditolak: Hanya Super Admin yang dapat menyetujui atau menolak item To Do List.';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 403);
            }
            return redirect()->back()->with('error', $msg);
        }

        $validated = $request->validate([
            'approval_status' => 'nullable|in:approved,rejected,pending',
        ]);

        $todo = \App\Models\TodoList::findOrFail($id);
        $newStatus = $validated['approval_status'] ?? 'approved';
        $todo->approval_status = $newStatus;
        if ($newStatus === 'pending') {
            $todo->approved_by = null;
            $todo->approved_at = null;
        } else {
            $todo->approved_by = $user->id;
            $todo->approved_at = now();
        }
        $todo->save();
        $todo->load(['user', 'assigner', 'approver']);

        $label = match ($newStatus) {
            'approved' => 'disetujui oleh Super Admin',
            'rejected' => 'ditandai perlu revisi oleh Super Admin',
            default    => 'dikembalikan ke status menunggu persetujuan',
        };

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Tugas berhasil {$label}.",
                'todo'    => $todo,
            ]);
        }

        return redirect()->back()->with('success', "Tugas berhasil {$label}.");
    }

    public function archiveCompletedTasks(Request $request)
    {
        $user = auth()->user();
        $query = \App\Models\TodoList::where('status', 'completed');

        if (!$user->isAdmin()) {
            $query->where('user_id', $user->id);
        } elseif ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        $count = $query->count();
        $query->update(['status' => 'archived']);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'count' => $count,
                'message' => "{$count} tugas selesai berhasil diarsipkan dari papan."
            ]);
        }

        return redirect()->back()->with('success', "{$count} tugas selesai berhasil diarsipkan dari papan.");
    }

    public function archiveTask($id)
    {
        $todo = \App\Models\TodoList::findOrFail($id);
        $user = auth()->user();

        if (!$user->isAdmin() && (int) $todo->user_id !== (int) $user->id) {
            if (request()->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak: Hanya pemilik tugas atau Super Admin yang dapat mengarsipkan kartu ini.'], 403);
            }
            return redirect()->back()->with('error', 'Akses ditolak: Hanya pemilik tugas atau Super Admin yang dapat mengarsipkan kartu ini.');
        }

        $todo->status = 'archived';
        $todo->save();

        if (request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Kartu tugas berhasil diarsipkan.'
            ]);
        }

        return redirect()->back()->with('success', 'Kartu tugas berhasil diarsipkan.');
    }

    public function restoreTask($id)
    {
        $todo = \App\Models\TodoList::findOrFail($id);
        $user = auth()->user();

        if (!$user->isAdmin() && (int) $todo->user_id !== (int) $user->id) {
            if (request()->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak: Hanya pemilik tugas atau Super Admin yang dapat memulihkan kartu ini.'], 403);
            }
            return redirect()->back()->with('error', 'Akses ditolak: Hanya pemilik tugas atau Super Admin yang dapat memulihkan kartu ini.');
        }

        $todo->status = 'completed';
        $todo->save();

        if (request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Tugas berhasil dikembalikan ke papan aktif.'
            ]);
        }

        return redirect()->back()->with('success', 'Tugas berhasil dikembalikan ke papan aktif.');
    }

    public function performanceList(Request $request)
    {
        $staffRoles = [
            'field_worker',
            'marketing',
            'media',
            'crm_staff',
            'cs_web',
            'data_analyst',
            'finance',
            'program_manager',
            'operator',
            'admin',
        ];

        $roleLabels = [
            'all' => 'Semua Divisi',
            'field_worker' => 'Petugas Lapangan',
            'marketing' => 'Staff Marketing',
            'media' => 'Staff Media & Konten',
            'crm_staff' => 'Staff CRM & WA',
            'cs_web' => 'CS Web',
            'data_analyst' => 'Data Analyst',
            'finance' => 'Staff Keuangan',
            'program_manager' => 'Manager Program',
            'operator' => 'Operator Data Entry',
            'admin' => 'Super Admin',
        ];

        $roleCounts = [
            'all' => User::whereIn('role', $staffRoles)->count(),
        ];
        foreach ($staffRoles as $r) {
            $roleCounts[$r] = User::where('role', $r)->count();
        }

        $query = User::whereIn('role', $staffRoles);

        $selectedRole = $request->query('role', 'all');
        if ($selectedRole !== 'all' && in_array($selectedRole, $staffRoles)) {
            $query->where('role', $selectedRole);
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $workers = $query->orderBy('name')->get();
        
        $workerPerformance = [];
        foreach ($workers as $worker) {
            $myCampaigns = Campaign::where('author_id', $worker->id)->latest()->get();
            $myDistributions = Distribution::where('worker_id', $worker->id)->latest()->get();
            $todos = \App\Models\TodoList::where('user_id', $worker->id)->get();
            
            $totalCampaigns = $myCampaigns->count();
            $totalFunds = $myCampaigns->sum('current_amount');
            $presentDays = \App\Models\Attendance::where('user_id', $worker->id)->where('type', 'check_in')->count();
            $totalTasks = $todos->count();
            $completedTasks = $todos->whereIn('status', ['completed', 'archived'])->count();
            $effectiveness = $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100) : 0;
            
            $workerPerformance[] = [
                'worker' => $worker,
                'totalCampaigns' => $totalCampaigns,
                'totalFunds' => $totalFunds,
                'presentDays' => $presentDays,
                'totalTasks' => $totalTasks,
                'completedTasks' => $completedTasks,
                'effectiveness' => $effectiveness,
                'latest_attendance' => \App\Models\Attendance::where('user_id', $worker->id)->latest()->first()
            ];
        }

        return view('admin.performance', compact('workerPerformance', 'roleCounts', 'roleLabels', 'staffRoles', 'selectedRole'));
    }

    public function analytics()
    {
        @set_time_limit(120);

        // 1. RFM KPI & Segmentation Statistics (single aggregate pass over users)
        $userAgg = DB::table('users')
            ->where('role', 'user')
            ->selectRaw("
                COUNT(*) as total_donors,
                SUM(CASE WHEN gender = 'L' THEN 1 ELSE 0 END) as male_donors,
                SUM(CASE WHEN gender = 'P' THEN 1 ELSE 0 END) as female_donors
            ")
            ->first();

        $totalDonors   = (int) ($userAgg->total_donors ?? 0);
        $maleDonors    = (int) ($userAgg->male_donors ?? 0);
        $femaleDonors  = (int) ($userAgg->female_donors ?? 0);
        $unknownDonors = max(0, $totalDonors - $maleDonors - $femaleDonors);

        // RFM All Time Segmentation Chart Data
        $rfmSegmentCounts = DB::table('users')
            ->where('role', 'user')
            ->select('rfm_alltime', DB::raw('count(*) as count'))
            ->whereNotNull('rfm_alltime')
            ->groupBy('rfm_alltime')
            ->get();

        // Top 20 Donors via single GROUP BY on donations (avoids O(users * donations) correlated subquery timeout)
        $topAgg = DB::table('donations')
            ->join('users', 'donations.user_id', '=', 'users.id')
            ->where('users.role', 'user')
            ->where('donations.payment_status', 'Success')
            ->whereNotNull('donations.user_id')
            ->groupBy('donations.user_id')
            ->selectRaw('donations.user_id, SUM(donations.amount) as donations_sum_amount, COUNT(*) as donations_count')
            ->orderByDesc('donations_sum_amount')
            ->limit(20)
            ->get();

        $topUsersById = $topAgg->isNotEmpty()
            ? User::whereIn('id', $topAgg->pluck('user_id')->all())->get()->keyBy('id')
            : collect();

        $top20Donors = $topAgg->map(function ($row) use ($topUsersById) {
            $u = $topUsersById->get($row->user_id);
            if ($u) {
                $u->donations_sum_amount = (float) $row->donations_sum_amount;
                $u->donations_count = (int) $row->donations_count;
            }
            return $u;
        })->filter()->values();

        // Calculate global totals for donor contribution percentages
        $totalGlobalDonations = (float) Donation::where('payment_status', 'Success')->sum('amount');

        // 2. CRM Prospects Statistics (real DB values; guard columns for pre-migration safety)
        $hasProspectCrmCols = \Illuminate\Support\Facades\Schema::hasColumn('prospects', 'potential_amount');
        $totalProspects = Prospect::count();
        $convertedProspects = $hasProspectCrmCols
            ? Prospect::where(function ($q) {
                $q->whereNotNull('converted_user_id')
                  ->orWhereHas('responses', fn($rq) => $rq->where('status', 'Tertarik'));
            })->count()
            : DB::table('prospect_responses')->where('status', 'Tertarik')->distinct()->count('prospect_id');
        $followUpProspects = DB::table('prospect_responses')
            ->where('status', 'Follow Up')
            ->distinct()
            ->count('prospect_id');

        $totalPotentialFunds = $hasProspectCrmCols ? (float) Prospect::sum('potential_amount') : 0.0;

        // Retrieve prospects log list
        $recentProspectResponses = ProspectResponse::with('prospect')
            ->latest()
            ->take(15)
            ->get();

        // Top 20 prospects
        $top20Prospects = Prospect::with('responses')->latest()->take(20)->get();

        // 3. Distributions and Campaigns Analytics
        $totalDistributions = (float) Distribution::sum('amount');
        $distributionCount = Distribution::count();
        $recentDistributions = Distribution::with('campaign')->latest()->take(10)->get();

        return view('admin.analytics', compact(
            'totalDonors', 'maleDonors', 'femaleDonors', 'unknownDonors', 'rfmSegmentCounts', 'top20Donors', 'totalGlobalDonations',
            'totalProspects', 'convertedProspects', 'followUpProspects', 'totalPotentialFunds', 'recentProspectResponses', 'top20Prospects',
            'totalDistributions', 'distributionCount', 'recentDistributions'
        ));
    }

    // Master Karyawan Management

    public function karyawanList(Request $request)
    {
        $query = Karyawan::with(['office', 'parent']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('karyawan_code', 'like', "%{$search}%")
                  ->orWhere('nama_lengkap', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('jabatan', 'like', "%{$search}%");
            });
        }

        if ($request->filled('office_id')) {
            $query->where('office_id', $request->office_id);
        }

        if ($request->filled('parent_id')) {
            $query->where('parent_id', $request->parent_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $karyawans = $query->latest()->paginate(10)->withQueryString();
        $offices = Office::orderBy('name')->get();
        $parentOptions = Karyawan::orderBy('nama_lengkap')->get();

        return view('admin.karyawan', compact('karyawans', 'offices', 'parentOptions'));
    }

    public function storeKaryawan(Request $request)
    {
        $request->validate([
            'karyawan_code' => 'required|string|max:50|unique:karyawans,karyawan_code',
            'nama_lengkap' => 'required|string|max:255',
            'jabatan' => 'required|string|max:255',
            'no_hp' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:255',
            'alamat' => 'nullable|string',
            'status' => 'required|in:Aktif,Nonaktif',
            'office_id' => 'nullable|exists:offices,id',
            'parent_id' => 'nullable|exists:karyawans,id',
        ]);

        Karyawan::create($request->all());

        return redirect()->back()->with('success', 'Data Karyawan berhasil ditambahkan.');
    }

    public function updateKaryawan(Request $request, $id)
    {
        $karyawan = Karyawan::findOrFail($id);

        $request->validate([
            'karyawan_code' => 'required|string|max:50|unique:karyawans,karyawan_code,' . $id,
            'nama_lengkap' => 'required|string|max:255',
            'jabatan' => 'required|string|max:255',
            'no_hp' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:255',
            'alamat' => 'nullable|string',
            'status' => 'required|in:Aktif,Nonaktif',
            'office_id' => 'nullable|exists:offices,id',
            'parent_id' => 'nullable|exists:karyawans,id',
        ]);

        $karyawan->update($request->all());

        return redirect()->back()->with('success', 'Data Karyawan berhasil diperbarui.');
    }

    public function deleteKaryawan($id)
    {
        $karyawan = Karyawan::findOrFail($id);
        $karyawan->delete();

        return redirect()->back()->with('success', 'Data Karyawan berhasil dihapus.');
    }

    public function exportKaryawan(Request $request)
    {
        $query = Karyawan::with(['office', 'parent']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('karyawan_code', 'like', "%{$search}%")
                  ->orWhere('nama_lengkap', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('jabatan', 'like', "%{$search}%");
            });
        }

        if ($request->filled('office_id')) {
            $query->where('office_id', $request->office_id);
        }

        if ($request->filled('parent_id')) {
            $query->where('parent_id', $request->parent_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $karyawans = $query->latest()->get();

        $fileName = 'data_karyawan_' . date('Ymd_His') . '.csv';

        $headers = [
            "Content-type" => "text/csv; charset=UTF-8",
            "Content-Disposition" => "attachment; filename=$fileName",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ];

        $columns = ['ID Karyawan', 'Nama Lengkap', 'Jabatan', 'No. HP', 'Email', 'Alamat', 'Kantor/Kota', 'Karyawan Parent (Atasan)', 'Status', 'Tanggal Input'];

        $callback = function () use ($karyawans, $columns) {
            $file = fopen('php://output', 'w');
            // UTF-8 BOM for Microsoft Excel
            fputs($file, "\xEF\xBB\xBF");
            fputcsv($file, $columns);

            foreach ($karyawans as $item) {
                fputcsv($file, [
                    $item->karyawan_code,
                    $item->nama_lengkap,
                    $item->jabatan,
                    $item->no_hp ?? '-',
                    $item->email ?? '-',
                    $item->alamat ?? '-',
                    $item->office ? $item->office->name : '-',
                    $item->parent ? $item->parent->nama_lengkap : '-',
                    $item->status,
                    $item->created_at ? $item->created_at->format('Y-m-d H:i') : '-'
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    // Master Channel Donasi Management

    public function donorChannelsList(Request $request)
    {
        if (!Auth::user()->canAccessMenu('donor_channels')) {
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak: Anda tidak memiliki izin mengakses Channel Donasi.');
        }

        $query = DonorChannel::query();

        if ($request->filled('keyword')) {
            $keyword = $request->keyword;
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', "%{$keyword}%")
                  ->orWhere('code', 'like', "%{$keyword}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $perPage = $request->input('per_page', 10);
        $channels = $query->orderBy('id', 'asc')->paginate($perPage)->withQueryString();

        return view('admin.donor_channels', compact('channels'));
    }

    public function storeDonorChannel(Request $request)
    {
        if (!Auth::user()->canAccessMenu('donor_channels')) {
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak: Anda tidak memiliki izin mengelola Channel Donasi.');
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50',
            'status' => 'required|in:Aktif,Non-Aktif',
        ]);

        DonorChannel::create($request->all());

        return redirect()->back()->with('success', 'Channel Donasi berhasil ditambahkan.');
    }

    public function updateDonorChannel(Request $request, $id)
    {
        if (!Auth::user()->canAccessMenu('donor_channels')) {
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak: Anda tidak memiliki izin mengelola Channel Donasi.');
        }

        $channel = DonorChannel::findOrFail($id);

        $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50',
            'status' => 'required|in:Aktif,Non-Aktif',
        ]);

        $channel->update($request->all());

        return redirect()->back()->with('success', 'Channel Donasi berhasil diperbarui.');
    }

    public function deleteDonorChannel($id)
    {
        if (!Auth::user()->canAccessMenu('donor_channels')) {
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak: Anda tidak memiliki izin menghapus Channel Donasi.');
        }

        $channel = DonorChannel::findOrFail($id);
        $channel->delete();

        return redirect()->back()->with('success', 'Channel Donasi berhasil dihapus.');
    }

    // Master Rumpun Program

    public function programGroupsList(Request $request)
    {
        $query = ProgramGroup::query();

        if ($request->filled('keyword')) {
            $keyword = $request->keyword;
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', "%{$keyword}%")
                  ->orWhere('code', 'like', "%{$keyword}%")
                  ->orWhere('description', 'like', "%{$keyword}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $programGroups = $query->latest()->paginate(10)->withQueryString();

        return view('admin.program_groups', [
            'programGroups' => $programGroups,
            'active' => 'program_groups',
        ]);
    }

    public function storeProgramGroup(Request $request)
    {
        $request->validate([
            'name'        => 'required|string|max:255',
            'code'        => 'nullable|string|max:50|unique:program_groups,code',
            'description' => 'nullable|string|max:500',
            'status'      => 'required|in:Aktif,Non-Aktif',
        ]);

        ProgramGroup::create($request->only('name', 'code', 'description', 'status'));

        return redirect()->back()->with('success', 'Rumpun Program berhasil ditambahkan.');
    }

    public function updateProgramGroup(Request $request, $id)
    {
        $group = ProgramGroup::findOrFail($id);

        $request->validate([
            'name'        => 'required|string|max:255',
            'code'        => 'nullable|string|max:50|unique:program_groups,code,' . $id,
            'description' => 'nullable|string|max:500',
            'status'      => 'required|in:Aktif,Non-Aktif',
        ]);

        $group->update($request->only('name', 'code', 'description', 'status'));

        return redirect()->back()->with('success', 'Rumpun Program berhasil diperbarui.');
    }

    public function deleteProgramGroup($id)
    {
        if (!Auth::user()->isAdmin() && !Auth::user()->isProgramManager()) {
            return redirect()->back()->with('error', 'Akses ditolak: Hanya Manager Program dan Super Admin yang berhak menghapus Rumpun Program.');
        }

        $group = ProgramGroup::findOrFail($id);
        $group->delete();

        return redirect()->back()->with('success', 'Rumpun Program berhasil dihapus.');
    }

    // Master Program

    public function programList(Request $request)
    {
        $query = Program::with('programGroup');

        if ($request->filled('keyword')) {
            $keyword = $request->keyword;
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', "%{$keyword}%")
                  ->orWhere('description', 'like', "%{$keyword}%")
                  ->orWhereHas('programGroup', fn($g) => $g->where('name', 'like', "%{$keyword}%"));
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('program_group_id')) {
            $query->where('program_group_id', $request->program_group_id);
        }

        $programs      = $query->latest()->paginate(10)->withQueryString();
        $programGroups = ProgramGroup::orderBy('name')->get();

        return view('admin.programs', [
            'programs'      => $programs,
            'programGroups' => $programGroups,
            'active'        => 'programs',
        ]);
    }

    public function storeProgram(Request $request)
    {
        $request->validate([
            'code'             => 'nullable|string|max:40',
            'name'             => 'required|string|max:255',
            'program_group_id' => 'nullable|exists:program_groups,id',
            'wilayah'          => 'nullable|string|max:120',
            'jenis_bantuan'    => 'nullable|string|max:120',
            'jenis_dana'       => 'nullable|string|max:120',
            'penerima'         => 'nullable|string|max:120',
            'momen'            => 'nullable|string|max:120',
            'description'      => 'nullable|string|max:500',
            'status'           => 'required|in:Aktif,Non-Aktif',
        ]);

        $fields = ['name', 'program_group_id', 'description', 'status'];
        foreach (['code', 'wilayah', 'jenis_bantuan', 'jenis_dana', 'penerima', 'momen'] as $col) {
            if (\Illuminate\Support\Facades\Schema::hasColumn('programs', $col)) {
                $fields[] = $col;
            }
        }
        Program::create($request->only($fields));

        return redirect()->back()->with('success', 'Program berhasil ditambahkan.');
    }

    public function updateProgram(Request $request, $id)
    {
        $program = Program::findOrFail($id);

        $request->validate([
            'code'             => 'nullable|string|max:40',
            'name'             => 'required|string|max:255',
            'program_group_id' => 'nullable|exists:program_groups,id',
            'wilayah'          => 'nullable|string|max:120',
            'jenis_bantuan'    => 'nullable|string|max:120',
            'jenis_dana'       => 'nullable|string|max:120',
            'penerima'         => 'nullable|string|max:120',
            'momen'            => 'nullable|string|max:120',
            'description'      => 'nullable|string|max:500',
            'status'           => 'required|in:Aktif,Non-Aktif',
        ]);

        $fields = ['name', 'program_group_id', 'description', 'status'];
        foreach (['code', 'wilayah', 'jenis_bantuan', 'jenis_dana', 'penerima', 'momen'] as $col) {
            if (\Illuminate\Support\Facades\Schema::hasColumn('programs', $col)) {
                $fields[] = $col;
            }
        }
        $program->update($request->only($fields));

        return redirect()->back()->with('success', 'Program berhasil diperbarui.');
    }

    public function deleteProgram($id)
    {
        if (!Auth::user()->isAdmin() && !Auth::user()->isProgramManager()) {
            return redirect()->back()->with('error', 'Akses ditolak: Hanya Manager Program dan Super Admin yang berhak menghapus Program.');
        }

        $program = Program::findOrFail($id);
        $program->delete();

        return redirect()->back()->with('success', 'Program berhasil dihapus.');
    }

    // Master Via Bayar

    public function paymentViaList(Request $request)
    {
        $query = PaymentVia::query();

        if ($request->filled('keyword')) {
            $keyword = $request->keyword;
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', "%{$keyword}%")
                  ->orWhere('provider', 'like', "%{$keyword}%")
                  ->orWhere('account_no', 'like', "%{$keyword}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $paymentVias = $query->latest()->paginate(10)->withQueryString();

        return view('admin.payment_via', [
            'paymentVias' => $paymentVias,
            'active'      => 'payment_via',
        ]);
    }

    public function storePaymentVia(Request $request)
    {
        $request->validate([
            'name'       => 'required|string|max:255',
            'provider'   => 'nullable|string|max:255',
            'account_no' => 'nullable|string|max:100',
            'status'     => 'required|in:Aktif,Non-Aktif',
        ]);

        PaymentVia::create($request->only('name', 'provider', 'account_no', 'status'));

        return redirect()->back()->with('success', 'Via Bayar berhasil ditambahkan.');
    }

    public function updatePaymentVia(Request $request, $id)
    {
        $via = PaymentVia::findOrFail($id);

        $request->validate([
            'name'       => 'required|string|max:255',
            'provider'   => 'nullable|string|max:255',
            'account_no' => 'nullable|string|max:100',
            'status'     => 'required|in:Aktif,Non-Aktif',
        ]);

        $via->update($request->only('name', 'provider', 'account_no', 'status'));

        return redirect()->back()->with('success', 'Via Bayar berhasil diperbarui.');
    }

    public function deletePaymentVia($id)
    {
        $via = PaymentVia::findOrFail($id);
        $via->delete();

        return redirect()->back()->with('success', 'Via Bayar berhasil dihapus.');
    }

    // Master Media Prospek

    public function prospectMediaList(Request $request)
    {
        if (!Auth::user()->canAccessMenu('prospect_media')) {
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak: Anda tidak memiliki izin mengakses Master Media Prospek.');
        }

        $query = ProspectMedia::query();

        if ($request->filled('keyword')) {
            $keyword = $request->keyword;
            $query->where('name', 'like', "%{$keyword}%");
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $prospectMedia = $query->latest()->paginate(10)->withQueryString();

        return view('admin.prospect_media', [
            'prospectMedia' => $prospectMedia,
            'active'        => 'prospect_media',
        ]);
    }

    public function storeProspectMedia(Request $request)
    {
        if (!Auth::user()->canAccessMenu('prospect_media')) {
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak: Anda tidak memiliki izin mengelola Master Media Prospek.');
        }

        $request->validate([
            'name'   => 'required|string|max:255',
            'status' => 'required|in:Aktif,Non-Aktif',
        ]);

        ProspectMedia::create($request->only('name', 'status'));

        return redirect()->back()->with('success', 'Media Prospek berhasil ditambahkan.');
    }

    public function updateProspectMedia(Request $request, $id)
    {
        if (!Auth::user()->canAccessMenu('prospect_media')) {
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak: Anda tidak memiliki izin mengelola Master Media Prospek.');
        }

        $media = ProspectMedia::findOrFail($id);

        $request->validate([
            'name'   => 'required|string|max:255',
            'status' => 'required|in:Aktif,Non-Aktif',
        ]);

        $media->update($request->only('name', 'status'));

        return redirect()->back()->with('success', 'Media Prospek berhasil diperbarui.');
    }

    public function deleteProspectMedia($id)
    {
        if (!Auth::user()->canAccessMenu('prospect_media')) {
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak: Anda tidak memiliki izin menghapus Master Media Prospek.');
        }

        $media = ProspectMedia::findOrFail($id);
        $media->delete();

        return redirect()->back()->with('success', 'Media Prospek berhasil dihapus.');
    }

    // Master Metode Prospek

    public function prospectMethodsList(Request $request)
    {
        $query = ProspectMethod::query();

        if ($request->filled('keyword')) {
            $keyword = $request->keyword;
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', "%{$keyword}%")
                  ->orWhere('description', 'like', "%{$keyword}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $prospectMethods = $query->latest()->paginate(10)->withQueryString();

        return view('admin.prospect_methods', [
            'prospectMethods' => $prospectMethods,
            'active'          => 'prospect_methods',
        ]);
    }

    public function storeProspectMethod(Request $request)
    {
        $request->validate([
            'name'        => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'status'      => 'required|in:Aktif,Non-Aktif',
        ]);

        ProspectMethod::create($request->only('name', 'description', 'status'));

        return redirect()->back()->with('success', 'Metode Prospek berhasil ditambahkan.');
    }

    public function updateProspectMethod(Request $request, $id)
    {
        $method = ProspectMethod::findOrFail($id);

        $request->validate([
            'name'        => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'status'      => 'required|in:Aktif,Non-Aktif',
        ]);

        $method->update($request->only('name', 'description', 'status'));

        return redirect()->back()->with('success', 'Metode Prospek berhasil diperbarui.');
    }

    public function deleteProspectMethod($id)
    {
        $method = ProspectMethod::findOrFail($id);
        $method->delete();

        return redirect()->back()->with('success', 'Metode Prospek berhasil dihapus.');
    }

    // Master Jenis Prospek

    public function prospectTypesList(Request $request)
    {
        $query = ProspectType::query();

        if ($request->filled('keyword')) {
            $keyword = $request->keyword;
            $query->where('name', 'like', "%{$keyword}%");
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $prospectTypes = $query->latest()->paginate(10)->withQueryString();

        return view('admin.prospect_types', [
            'prospectTypes' => $prospectTypes,
            'active'        => 'prospect_types',
        ]);
    }

    public function storeProspectType(Request $request)
    {
        $request->validate([
            'name'     => 'required|string|max:255',
            'priority' => 'nullable|in:Tinggi,Sedang,Rendah',
            'status'   => 'required|in:Aktif,Non-Aktif',
        ]);

        ProspectType::create($request->only('name', 'priority', 'status'));

        return redirect()->back()->with('success', 'Jenis Prospek berhasil ditambahkan.');
    }

    public function updateProspectType(Request $request, $id)
    {
        $type = ProspectType::findOrFail($id);

        $request->validate([
            'name'     => 'required|string|max:255',
            'priority' => 'nullable|in:Tinggi,Sedang,Rendah',
            'status'   => 'required|in:Aktif,Non-Aktif',
        ]);

        $type->update($request->only('name', 'priority', 'status'));

        return redirect()->back()->with('success', 'Jenis Prospek berhasil diperbarui.');
    }

    public function deleteProspectType($id)
    {
        $type = ProspectType::findOrFail($id);
        $type->delete();

        return redirect()->back()->with('success', 'Jenis Prospek berhasil dihapus.');
    }

    // Master Fundraiser

    public function fundraisersList(Request $request)
    {
        $query = Fundraiser::query();

        if ($request->filled('keyword')) {
            $keyword = $request->keyword;
            $query->where('name', 'like', "%{$keyword}%");
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $fundraisers = $query->latest()->paginate(10)->withQueryString();

        return view('admin.fundraisers', [
            'fundraisers' => $fundraisers,
            'active'      => 'fundraisers',
        ]);
    }

    public function storeFundraiser(Request $request)
    {
        $request->validate([
            'name'   => 'required|string|max:255',
            'status' => 'required|in:Aktif,Non-Aktif',
        ]);

        Fundraiser::create([
            'name'   => $request->name,
            'status' => $request->status,
        ]);

        return redirect()->back()->with('success', 'Fundraiser berhasil ditambahkan.');
    }

    public function updateFundraiser(Request $request, $id)
    {
        $fundraiser = Fundraiser::findOrFail($id);

        $request->validate([
            'name'   => 'required|string|max:255',
            'status' => 'required|in:Aktif,Non-Aktif',
        ]);

        $fundraiser->update([
            'name'   => $request->name,
            'status' => $request->status,
        ]);

        return redirect()->back()->with('success', 'Fundraiser berhasil diperbarui.');
    }

    public function deleteFundraiser($id)
    {
        $fundraiser = Fundraiser::findOrFail($id);
        $fundraiser->delete();

        return redirect()->back()->with('success', 'Fundraiser berhasil dihapus.');
    }

    // Master Respon Prospek

    public function prospectResponsesList(Request $request)
    {
        $query = MasterProspectResponse::query();

        if ($request->filled('keyword')) {
            $keyword = $request->keyword;
            $query->where('name', 'like', "%{$keyword}%");
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $prospectResponses = $query->latest()->paginate(10)->withQueryString();

        return view('admin.prospect_responses', [
            'prospectResponses' => $prospectResponses,
            'active'            => 'prospect_responses',
        ]);
    }

    public function storeProspectResponseMaster(Request $request)
    {
        $request->validate([
            'name'   => 'required|string|max:255',
            'status' => 'required|in:Aktif,Non-Aktif',
        ]);

        MasterProspectResponse::create([
            'name'   => $request->name,
            'status' => $request->status,
        ]);

        return redirect()->back()->with('success', 'Respon Prospek berhasil ditambahkan.');
    }

    public function updateProspectResponseMaster(Request $request, $id)
    {
        $item = MasterProspectResponse::findOrFail($id);

        $request->validate([
            'name'   => 'required|string|max:255',
            'status' => 'required|in:Aktif,Non-Aktif',
        ]);

        $item->update([
            'name'   => $request->name,
            'status' => $request->status,
        ]);

        return redirect()->back()->with('success', 'Respon Prospek berhasil diperbarui.');
    }

    public function deleteProspectResponseMaster($id)
    {
        $item = MasterProspectResponse::findOrFail($id);
        $item->delete();

        return redirect()->back()->with('success', 'Respon Prospek berhasil dihapus.');
    }

    // Master Badge Penghargaan Donatur

    public function donorBadgesList(Request $request)
    {
        if (!Auth::user()->canAccessMenu('donor_badges')) {
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak: Anda tidak memiliki izin mengelola Badge Penghargaan.');
        }

        $query = DonorBadge::query();

        if ($request->filled('keyword')) {
            $keyword = $request->keyword;
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', "%{$keyword}%")
                  ->orWhere('description', 'like', "%{$keyword}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $badges = $query->orderBy('min_amount')->orderBy('sort_order')->paginate(10)->withQueryString();

        return view('admin.donor_badges', [
            'badges' => $badges,
            'active' => 'donor_badges',
        ]);
    }

    public function storeDonorBadge(Request $request)
    {
        if (!Auth::user()->canAccessMenu('donor_badges')) {
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak.');
        }

        $validated = $request->validate([
            'name'             => 'required|string|max:100|unique:donor_badges,name',
            'min_amount'       => 'required|numeric|min:0',
            'min_transactions' => 'nullable|integer|min:0',
            'icon'             => 'nullable|string|max:100',
            'color'            => 'required|in:slate,amber,sky,emerald,indigo,rose',
            'description'      => 'nullable|string|max:255',
            'sort_order'       => 'nullable|integer|min:0',
            'status'           => 'required|in:Aktif,Non-Aktif',
        ]);

        DonorBadge::create([
            'name'             => strtoupper(trim($validated['name'])),
            'min_amount'       => (float) $validated['min_amount'],
            'min_transactions' => (int) ($validated['min_transactions'] ?? 0),
            'icon'             => $validated['icon'] ?: 'fa-solid fa-medal',
            'color'            => $validated['color'],
            'description'      => $validated['description'] ?? null,
            'sort_order'       => (int) ($validated['sort_order'] ?? 0),
            'status'           => $validated['status'],
        ]);

        return redirect()->back()->with('success', 'Badge penghargaan baru berhasil ditambahkan.');
    }

    public function updateDonorBadge(Request $request, $id)
    {
        if (!Auth::user()->canAccessMenu('donor_badges')) {
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak.');
        }

        $badge = DonorBadge::findOrFail($id);

        $validated = $request->validate([
            'name'             => 'required|string|max:100|unique:donor_badges,name,' . $id,
            'min_amount'       => 'required|numeric|min:0',
            'min_transactions' => 'nullable|integer|min:0',
            'icon'             => 'nullable|string|max:100',
            'color'            => 'required|in:slate,amber,sky,emerald,indigo,rose',
            'description'      => 'nullable|string|max:255',
            'sort_order'       => 'nullable|integer|min:0',
            'status'           => 'required|in:Aktif,Non-Aktif',
        ]);

        $badge->update([
            'name'             => strtoupper(trim($validated['name'])),
            'min_amount'       => (float) $validated['min_amount'],
            'min_transactions' => (int) ($validated['min_transactions'] ?? 0),
            'icon'             => $validated['icon'] ?: 'fa-solid fa-medal',
            'color'            => $validated['color'],
            'description'      => $validated['description'] ?? null,
            'sort_order'       => (int) ($validated['sort_order'] ?? 0),
            'status'           => $validated['status'],
        ]);

        return redirect()->back()->with('success', 'Badge penghargaan berhasil diperbarui.');
    }

    public function deleteDonorBadge($id)
    {
        if (!Auth::user()->canAccessMenu('donor_badges')) {
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak.');
        }

        $badge = DonorBadge::findOrFail($id);
        $badge->delete();

        return redirect()->back()->with('success', 'Badge penghargaan berhasil dihapus.');
    }

    // Master Target

    public function targetsList(Request $request)
    {
        $query = MasterTarget::query();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('target_code', 'like', "%{$search}%")
                  ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        if ($request->filled('start_date')) {
            $query->whereDate('target_date', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('target_date', '<=', $request->end_date);
        }

        // Calculate total nominal target for filtered dataset
        $totalNominalTarget = (clone $query)->sum('target_amount');

        $targets = $query->orderBy('target_date', 'desc')->paginate(10)->withQueryString();

        return view('admin.targets', [
            'targets'            => $targets,
            'totalNominalTarget' => $totalNominalTarget,
            'active'             => 'targets',
        ]);
    }

    public function storeTarget(Request $request)
    {
        $request->validate([
            'target_code'   => 'required|string|max:50|unique:master_targets,target_code',
            'target_date'   => 'required|date',
            'target_amount' => 'required|numeric|min:0',
            'notes'         => 'nullable|string|max:500',
        ]);

        MasterTarget::create($request->only('target_code', 'target_date', 'target_amount', 'notes'));

        return redirect()->back()->with('success', 'Master Target berhasil ditambahkan.');
    }

    public function updateTarget(Request $request, $id)
    {
        $target = MasterTarget::findOrFail($id);

        $request->validate([
            'target_code'   => 'required|string|max:50|unique:master_targets,target_code,' . $id,
            'target_date'   => 'required|date',
            'target_amount' => 'required|numeric|min:0',
            'notes'         => 'nullable|string|max:500',
        ]);

        $target->update($request->only('target_code', 'target_date', 'target_amount', 'notes'));

        return redirect()->back()->with('success', 'Master Target berhasil diperbarui.');
    }

    public function deleteTarget($id)
    {
        $target = MasterTarget::findOrFail($id);
        $target->delete();

        return redirect()->back()->with('success', 'Master Target berhasil dihapus.');
    }

    public function exportTargets(Request $request)
    {
        $query = MasterTarget::query();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('target_code', 'like', "%{$search}%")
                  ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        if ($request->filled('start_date')) {
            $query->whereDate('target_date', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('target_date', '<=', $request->end_date);
        }

        $targets = $query->orderBy('target_date', 'desc')->get();

        $filename = 'Master_Target_' . date('Y-m-d_H-i') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () use ($targets) {
            $file = fopen('php://output', 'w');

            // Write BOM for UTF-8 Excel compatibility
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            // Header row
            fputcsv($file, ['No', 'ID Target', 'Bulan Target', 'Nominal Target', 'Keterangan']);

            $totalNominal = 0;
            foreach ($targets as $index => $row) {
                $totalNominal += $row->target_amount;
                fputcsv($file, [
                    $index + 1,
                    $row->target_code,
                    $row->target_date ? $row->target_date->format('Y-m-d') : '',
                    $row->target_amount,
                    $row->notes ?? '-',
                ]);
            }

            // Total summary row
            fputcsv($file, ['TOTAL', '', '', $totalNominal, '']);

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    // Transaction Management Modules

    private function realDonorsBaseQuery()
    {
        static $hasDonorIdCol = null;
        if ($hasDonorIdCol === null) {
            $hasDonorIdCol = \Illuminate\Support\Facades\Schema::hasColumn('users', 'donor_id');
        }

        $query = User::where('role', 'user');
        if ($hasDonorIdCol) {
            $query->where(function ($q) {
                $q->whereNull('donor_id')->orWhereNotIn('donor_id', ['TANPA-NOMOR', 'DNR-ERR']);
            });
        }
        return $query;
    }

    private function buildDonorsQuery(Request $request, bool $withRelations = true)
    {
        $query = $this->realDonorsBaseQuery();
        if ($withRelations) {
            $query->with([
                'office',
                'picProspect',
                'lastProspectMedia',
                'masterDonatur',
                'latestDonation.campaign',
                'latestDonation.paymentVia',
                'latestConvertedProspect.masterResponse',
            ])
                ->withCount('donations')
                ->withCount(['donations as success_donations_count' => function ($q) {
                    $q->where('payment_status', 'Success');
                }])
                ->withSum(['donations' => function($q) {
                    $q->where('payment_status', 'Success');
                }], 'amount');
        }

        // Simple Search
        if ($request->filled('search')) {
            $search = $request->search;
            $hasDonorId = \Illuminate\Support\Facades\Schema::hasColumn('users', 'donor_id');
            $query->where(function($q) use ($search, $hasDonorId) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('id', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
                if ($hasDonorId) {
                    $q->orWhere('donor_id', 'like', "%{$search}%");
                }
            });
        }

        // Advance Search Filters
        if ($request->filled('start_reg_date')) {
            $query->whereDate('created_at', '>=', $request->start_reg_date);
        }
        if ($request->filled('end_reg_date')) {
            $query->whereDate('created_at', '<=', $request->end_reg_date);
        }
        if ($request->filled('gender') && $request->gender !== 'All') {
            $query->where('gender', $request->gender);
        }
        if ($request->filled('segment')) {
            $query->where('segment', 'like', "%{$request->segment}%");
        }
        if ($request->filled('office_id')) {
            $query->where('office_id', $request->office_id);
        }
        if ($request->filled('has_phone')) {
            if ($request->has_phone === 'Ya') {
                $query->whereNotNull('phone')->where('phone', '!=', '');
            } elseif ($request->has_phone === 'Tidak') {
                $query->where(function($q) { $q->whereNull('phone')->orWhere('phone', ''); });
            }
        }
        if ($request->filled('has_email')) {
            if ($request->has_email === 'Ya') {
                $query->whereNotNull('email')->where('email', '!=', '');
            } elseif ($request->has_email === 'Tidak') {
                $query->where(function($q) { $q->whereNull('email')->orWhere('email', ''); });
            }
        }
        if ($request->filled('rfm_alltime') && $request->rfm_alltime !== 'All') {
            $query->where('rfm_alltime', $request->rfm_alltime);
        }
        if ($request->filled('source_info')) {
            $query->where('source_info', 'like', "%{$request->source_info}%");
        }
        if ($request->filled('start_insert_date')) {
            $query->whereDate('created_at', '>=', $request->start_insert_date);
        }
        if ($request->filled('end_insert_date')) {
            $query->whereDate('created_at', '<=', $request->end_insert_date);
        }
        if ($request->filled('start_donation_date')) {
            $query->whereHas('donations', function ($dq) use ($request) {
                $dq->whereDate('donation_date', '>=', $request->start_donation_date);
            });
        }
        if ($request->filled('end_donation_date')) {
            $query->whereHas('donations', function ($dq) use ($request) {
                $dq->whereDate('donation_date', '<=', $request->end_donation_date);
            });
        }
        if ($request->filled('start_prospect_date')) {
            $query->whereDate('prospect_date', '>=', $request->start_prospect_date);
        }
        if ($request->filled('end_prospect_date')) {
            $query->whereDate('prospect_date', '<=', $request->end_prospect_date);
        }
        if ($request->filled('ever_donated') && $request->ever_donated !== 'All') {
            if ($request->ever_donated === 'Ya') {
                $query->whereHas('donations');
            } elseif ($request->ever_donated === 'Tidak') {
                $query->whereDoesntHave('donations');
            }
        }
        if ($request->filled('ever_prospected') && $request->ever_prospected !== 'All') {
            if ($request->ever_prospected === 'Ya') {
                $query->whereNotNull('prospect_date');
            } elseif ($request->ever_prospected === 'Tidak') {
                $query->whereNull('prospect_date');
            }
        }
        if ($request->filled('profile')) {
            $profileNeedle = strtolower(trim((string) $request->profile));
            if ($profileNeedle === 'aktif') {
                $query->whereHas('donations');
            } elseif ($profileNeedle === 'baru') {
                $query->whereDoesntHave('donations');
            } else {
                $query->whereHas('masterDonatur', function ($mq) use ($request) {
                    $mq->where('profil_donatur', 'like', "%{$request->profile}%");
                });
            }
        }
        if ($request->filled('min_nominal')) {
            $query->whereHas('latestDonation', function ($dq) use ($request) {
                $dq->where('amount', '>=', (float) $request->min_nominal);
            });
        }
        if ($request->filled('max_nominal')) {
            $query->whereHas('latestDonation', function ($dq) use ($request) {
                $dq->where('amount', '<=', (float) $request->max_nominal);
            });
        }
        if ($request->filled('last_program')) {
            $query->whereHas('latestDonation', function ($dq) use ($request) {
                $dq->where('campaign_id', $request->last_program);
            });
        }
        if ($request->filled('last_via_bayar')) {
            $query->whereHas('latestDonation', function ($dq) use ($request) {
                $dq->where('payment_via_id', $request->last_via_bayar);
            });
        }
        if ($request->filled('start_time') || $request->filled('end_time')) {
            $timeExpr = DB::connection()->getDriverName() === 'sqlite'
                ? "strftime('%H:%M', donation_date)"
                : "TIME_FORMAT(donation_date, '%H:%i')";
            $query->whereHas('latestDonation', function ($dq) use ($request, $timeExpr) {
                if ($request->filled('start_time')) {
                    $dq->whereRaw("{$timeExpr} >= ?", [substr((string) $request->start_time, 0, 5)]);
                }
                if ($request->filled('end_time')) {
                    $dq->whereRaw("{$timeExpr} <= ?", [substr((string) $request->end_time, 0, 5)]);
                }
            });
        }
        if ($request->filled('last_prospect_media')) {
            $query->where('last_prospect_media_id', $request->last_prospect_media);
        }
        if ($request->filled('last_response')) {
            $query->whereHas('convertedProspects', function ($pq) use ($request) {
                $pq->where('response_id', $request->last_response);
            });
        }
        if ($request->filled('pic_prospect')) {
            $query->where('pic_prospect_id', $request->pic_prospect);
        }
        if ($request->filled('city')) {
            $city = trim((string) $request->city);
            $query->where(function ($cq) use ($city) {
                $cq->where('address', 'like', "%{$city}%")
                   ->orWhereHas('masterDonatur', function ($mq) use ($city) {
                       $mq->where('kota', 'like', "%{$city}%")
                          ->orWhere('provinsi', 'like', "%{$city}%");
                   });
            });
        }
        if ($request->filled('is_active') && $request->is_active !== 'All') {
            if ($request->is_active === 'Ya') {
                $query->where(function ($aq) {
                    $aq->whereHas('masterDonatur', function ($mq) {
                        $mq->where('is_aktif', true);
                    })->orWhereDoesntHave('masterDonatur');
                });
            } elseif ($request->is_active === 'Tidak') {
                $query->whereHas('masterDonatur', function ($mq) {
                    $mq->where('is_aktif', false);
                });
            }
        }
        if ($request->filled('category') && $request->category !== 'All') {
            $query->whereHas('latestDonation.campaign', function ($cq) use ($request) {
                $cq->where('group_id', $request->category);
            });
        }
        if ($request->filled('rfm_last_90') && $request->rfm_last_90 !== 'All') {
            $rfm90 = $request->rfm_last_90;
            $cutoff = now()->subDays(90)->toDateString();
            if (in_array($rfm90, ['At Risk', 'Hibernating', 'Lost'], true)) {
                $query->whereDoesntHave('donations', function ($dq) use ($cutoff) {
                    $dq->where('payment_status', 'Success')->whereDate('donation_date', '>=', $cutoff);
                });
            } else {
                $query->where('rfm_alltime', $rfm90)
                    ->whereHas('donations', function ($dq) use ($cutoff) {
                        $dq->where('payment_status', 'Success')->whereDate('donation_date', '>=', $cutoff);
                    });
            }
        }
        if ($request->filled('badge') && $request->badge !== 'All') {
            DonorBadge::applyFilterToDonorsQuery($query, $request->badge);
        }

        return $query;
    }

    public function donorsList(Request $request)
    {
        app(\App\Services\Harpa\HarpaDataEngineService::class)->ensureNormalizedSchema();
        $query = $this->buildDonorsQuery($request);

        $donors = $query->latest()->paginate(10)->withQueryString();
        $totalDonorsCount = $this->realDonorsBaseQuery()->count();
        $thAktifFreq = (int) \App\Models\Harpa\HarpaSetting::get('threshold_aktif_min_freq', 1);
        $thLoyalFreq = (int) \App\Models\Harpa\HarpaSetting::get('threshold_loyal_min_freq', 3);
        $offices = Office::orderBy('name')->get();
        $donorChannels = DonorChannel::orderBy('name')->get();
        $prospectMedia = ProspectMedia::orderBy('name')->get();

        $officeUsers = User::whereIn('role', ['admin', 'operator', 'crm_staff', 'field_worker'])->orderBy('name')->get();
        $donorBadges = DonorBadge::activeOrdered();
        $campaigns = Campaign::where('status', 'approved')->orderBy('title')->get(['id', 'title']);
        $paymentVias = PaymentVia::orderBy('name')->get(['id', 'name']);
        $programGroups = ProgramGroup::orderBy('name')->get(['id', 'name']);
        $prospectResponses = MasterProspectResponse::orderBy('name')->get(['id', 'name']);

        return view('admin.donors_list', [
            'donors' => $donors,
            'totalDonorsCount' => $totalDonorsCount,
            'offices' => $offices,
            'donorChannels' => $donorChannels,
            'prospectMedia' => $prospectMedia,
            'picUsers' => $officeUsers,
            'donorBadges' => $donorBadges,
            'campaigns' => $campaigns,
            'paymentVias' => $paymentVias,
            'programGroups' => $programGroups,
            'prospectResponses' => $prospectResponses,
            'thAktifFreq' => $thAktifFreq,
            'thLoyalFreq' => $thLoyalFreq,
            'active' => 'donors_list',
        ]);
    }

    public function donorsBatchReceipt(Request $request)
    {
        $query = $this->buildDonorsQuery($request)->whereHas('donations');
        $donors = $query->latest()->take(200)->get();

        $donations = $donors->map(function($donor) {
            $donation = $donor->latestDonation;
            if ($donation) {
                $donation->setRelation('user', $donor);
            }
            return $donation;
        })->filter()->values();

        return view('admin.batch_receipt', [
            'donations'   => $donations,
            'source'      => 'donors',
            'filterCount' => $donations->count(),
        ]);
    }

    public function storeDonor(Request $request)
    {
        if (!Auth::user()->canUploadManageDonorData()) {
            return redirect()->back()->with('error', 'Akses ditolak: Hanya Super Admin, CRM, CS Web, Data Analyst, atau staf yang diberi izin Super Admin yang dapat menambah data donatur.');
        }

        $request->validate([
            'name'            => 'required|string|max:255',
            'email'           => 'nullable|email|max:255|unique:users,email',
            'phone'           => 'nullable|string|max:50',
            'gender'          => 'nullable|in:L,P',
            'office_id'       => 'nullable|exists:offices,id',
            'pic_prospect_id' => 'nullable|exists:users,id',
            'source_info'     => 'nullable|string|max:255',
            'prospect_date'   => 'nullable|date',
            'segment'         => 'nullable|string|max:100',
            'address'         => 'nullable|string',
        ]);

        $email = $request->filled('email')
            ? strtolower(trim((string) $request->email))
            : ('donor_' . time() . '_' . rand(100, 999) . '@donor.local');

        User::create([
            'name'            => $request->name,
            'email'           => $email,
            'password'        => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(16)),
            'role'            => 'user',
            'phone'           => $request->phone ?: null,
            'gender'          => $request->gender ?: null,
            'office_id'       => $request->office_id ?: null,
            'pic_prospect_id' => $request->pic_prospect_id ?: null,
            'source_info'     => $request->source_info ?: null,
            'prospect_date'   => $request->prospect_date ?: null,
            'segment'         => $request->segment ?: null,
            'address'         => $request->address ?: null,
            'rfm_alltime'     => 'Recent Donors',
        ]);

        return redirect()->back()->with('success', 'Data Donatur baru berhasil ditambahkan.');
    }

    public function updateDonor(Request $request, $id)
    {
        if (!Auth::user()->canUploadManageDonorData()) {
            return redirect()->back()->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengubah data donatur.');
        }

        $donor = User::where('role', 'user')->findOrFail($id);

        $request->validate([
            'name'            => 'required|string|max:255',
            'email'           => 'nullable|email|max:255|unique:users,email,' . $id,
            'phone'           => 'nullable|string|max:50',
            'gender'          => 'nullable|in:L,P',
            'office_id'       => 'nullable|exists:offices,id',
            'pic_prospect_id' => 'nullable|exists:users,id',
            'source_info'     => 'nullable|string|max:255',
            'prospect_date'   => 'nullable|date',
            'segment'         => 'nullable|string|max:100',
            'address'         => 'nullable|string',
        ]);

        $data = [
            'name'      => $request->name,
            'email'     => $request->filled('email') ? strtolower(trim((string) $request->email)) : $donor->email,
            'phone'     => $request->has('phone') ? ($request->filled('phone') ? trim((string) $request->phone) : null) : $donor->phone,
            'gender'    => $request->has('gender') ? ($request->filled('gender') ? $request->gender : null) : $donor->gender,
            'office_id' => $request->has('office_id') ? ($request->filled('office_id') ? $request->office_id : null) : $donor->office_id,
            'segment'   => $request->has('segment') ? ($request->filled('segment') ? trim((string) $request->segment) : null) : $donor->segment,
            'address'   => $request->has('address') ? ($request->filled('address') ? trim((string) $request->address) : null) : $donor->address,
        ];

        if ($request->has('pic_prospect_id')) {
            $data['pic_prospect_id'] = $request->filled('pic_prospect_id') ? $request->pic_prospect_id : null;
        }
        if ($request->has('source_info')) {
            $data['source_info'] = $request->filled('source_info') ? trim((string) $request->source_info) : null;
        }
        if ($request->has('prospect_date')) {
            $data['prospect_date'] = $request->filled('prospect_date') ? $request->prospect_date : null;
        }

        $donor->update($data);

        return redirect()->back()->with('success', 'Data Donatur berhasil diperbarui.');
    }

    public function deleteDonor($id)
    {
        if (!Auth::user()->canUploadManageDonorData()) {
            return redirect()->back()->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk menghapus data donatur.');
        }

        $donor = User::where('role', 'user')->findOrFail($id);

        if ($donor->donations()->exists() && !Auth::user()->isAdmin()) {
            return redirect()->back()->with('error', 'Akses ditolak: Donatur ini memiliki riwayat transaksi donasi. Hanya Super Admin yang berhak menghapus.');
        }

        $donor->delete();

        return redirect()->back()->with('success', 'Data Donatur berhasil dihapus.');
    }

    /**
     * Hapus data donatur secara massal (terpilih atau sesuai filter), khusus Super Admin.
     */
    public function bulkDeleteDonors(Request $request)
    {
        $user = Auth::user();
        if (!$user || !$user->isAdmin()) {
            return response()->json([
                'status'  => 'ERROR',
                'message' => 'Akses ditolak: Hanya Super Admin yang berhak menghapus donatur secara massal.',
            ], 403);
        }

        $request->validate([
            'mode'         => 'required|in:selected,filtered',
            'ids'          => 'nullable|array',
            'ids.*'        => 'integer|min:1',
            'confirm_text' => 'nullable|string',
        ]);

        @set_time_limit(180);
        @ini_set('memory_limit', '512M');
        DB::disableQueryLog();

        $mode = $request->input('mode');

        try {
            if ($mode === 'selected') {
                $ids = array_values(array_unique(array_filter(array_map('intval', $request->input('ids', [])))));
                if (empty($ids)) {
                    return response()->json([
                        'status'  => 'ERROR',
                        'message' => 'Pilih minimal 1 donatur untuk dihapus.',
                    ], 422);
                }

                $deletedTotal = 0;
                DB::beginTransaction();
                foreach (array_chunk($ids, 500) as $idChunk) {
                    $deletedTotal += User::where('role', 'user')
                        ->whereIn('id', $idChunk)
                        ->delete();
                }
                DB::commit();

                $msg = "Berhasil menghapus {$deletedTotal} data donatur terpilih secara massal.";
                session()->flash('success', $msg);

                return response()->json([
                    'status'          => 'ALL_DONE',
                    'done'            => true,
                    'deleted_now'     => $deletedTotal,
                    'remaining_count' => 0,
                    'message'         => $msg,
                ]);
            }

            if (strtoupper(trim((string) $request->input('confirm_text'))) !== 'HAPUS') {
                return response()->json([
                    'status'  => 'ERROR',
                    'message' => 'Ketik HAPUS untuk mengonfirmasi penghapusan massal sesuai filter.',
                ], 422);
            }

            $baseQuery = $this->buildDonorsQuery($request, false);
            $chunkIds = (clone $baseQuery)->orderBy('id')->limit(1500)->pluck('id')->all();

            if (empty($chunkIds)) {
                $msg = 'Seluruh data donatur yang sesuai filter telah berhasil dihapus.';
                session()->flash('success', $msg);
                return response()->json([
                    'status'          => 'ALL_DONE',
                    'done'            => true,
                    'deleted_now'     => 0,
                    'remaining_count' => 0,
                    'message'         => $msg,
                ]);
            }

            DB::beginTransaction();
            $deletedNow = User::where('role', 'user')
                ->whereIn('id', $chunkIds)
                ->delete();
            DB::commit();

            $remaining = (clone $baseQuery)->count();
            $isDone = ($remaining === 0);
            $msg = $isDone
                ? 'Seluruh data donatur yang sesuai filter telah berhasil dihapus.'
                : "Menghapus batch {$deletedNow} donatur... Tersisa " . number_format($remaining, 0, ',', '.') . ' data.';

            if ($isDone) {
                session()->flash('success', 'Berhasil menghapus seluruh data donatur sesuai filter secara massal.');
            }

            return response()->json([
                'status'          => $isDone ? 'ALL_DONE' : 'CHUNK_DONE',
                'done'            => $isDone,
                'deleted_now'     => $deletedNow,
                'remaining_count' => $remaining,
                'message'         => $msg,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            \Illuminate\Support\Facades\Log::error('Gagal bulk delete donatur: ' . $e->getMessage());
            return response()->json([
                'status'  => 'ERROR',
                'message' => 'Gagal menghapus donatur massal: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function exportDonors(Request $request)
    {
        if (!Auth::user()->canDownloadDonorData()) {
            return redirect()->route('admin.donors_list')->with('error', 'Akses ditolak: Hanya Super Admin, CRM, CS Web, Data Analyst, atau staf yang diberi izin Super Admin yang berhak mengekspor data donatur.');
        }

        $donors = $this->buildDonorsQuery($request)->latest()->get();
        $donorBadges = DonorBadge::activeOrdered();
        $thAktifFreq = (int) \App\Models\Harpa\HarpaSetting::get('threshold_aktif_min_freq', 1);
        $thLoyalFreq = (int) \App\Models\Harpa\HarpaSetting::get('threshold_loyal_min_freq', 3);

        $filename = 'Data_Donatur_' . date('Y-m-d_H-i') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () use ($donors, $donorBadges, $thAktifFreq, $thLoyalFreq) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($file, [
                'No', 'ID Donatur', 'Nama Lengkap', 'Jenis Kelamin', 'No HP', 'Email', 
                'Kantor Layanan', 'Segmen', 'Profil', 'RFM Last 90 Days', 'RFM All Time', 
                'Kategori', 'Badge', 'Total Transaksi', 'Total Nominal', 'Tgl Regis'
            ]);

            foreach ($donors as $index => $row) {
                $sumAmount = (float) ($row->donations_sum_amount ?? 0);
                $successCnt = (int) ($row->success_donations_count ?? $row->donations_count ?? 0);
                $resolvedBadge = DonorBadge::resolveForStats($sumAmount, $successCnt, $donorBadges);
                $donorCategory = $successCnt >= $thLoyalFreq ? 'LOYAL' : ($successCnt >= $thAktifFreq ? 'AKTIF' : 'BARU');
                $donorProfile = $successCnt >= $thAktifFreq ? 'Aktif' : 'Baru';

                fputcsv($file, [
                    $index + 1,
                    'DNR-' . str_pad($row->id, 5, '0', STR_PAD_LEFT),
                    $row->name,
                    $row->gender === 'L' ? 'Laki-Laki' : ($row->gender === 'P' ? 'Perempuan' : '-'),
                    $row->phone ?: '-',
                    $row->email ?: '-',
                    $row->office ? $row->office->name : 'Kantor Pusat',
                    $row->segment ?: 'Donatur Umum',
                    $donorProfile,
                    $row->rfm_alltime ?: 'Recent Donors',
                    $row->rfm_alltime ?: 'Recent Donors',
                    $donorCategory,
                    $resolvedBadge ? $resolvedBadge->name : '-',
                    $row->donations_count ?? 0,
                    $row->donations_sum_amount ?? 0,
                    $row->created_at ? $row->created_at->format('Y-m-d H:i') : '',
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function downloadDonorsTemplate()
    {
        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="Template_Impor_Donatur.csv"',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM

            fputcsv($file, [
                'Nama Lengkap',
                'Jenis Kelamin (L/P)',
                'No. HP / WhatsApp',
                'Email',
                'Kantor Layanan',
                'Segmen Donatur',
                'PIC Prospek',
                'Sumber Informasi',
                'Alamat',
            ]);

            fputcsv($file, [
                'Ahmad Syahputra',
                'L',
                '081234567890',
                'ahmad.syahputra@example.com',
                'Kantor Pusat',
                'Retail Donors',
                'Super Admin',
                'Meta Ads',
                'Jl. Merdeka No. 45, Bandung',
            ]);

            fputcsv($file, [
                'Dewi Lestari',
                'P',
                '089876543210',
                'dewi.lestari@example.com',
                'Kantor Pusat',
                'Loyal Donors',
                'Super Admin',
                'Web',
                'Jl. Sudirman Kav. 12, Jakarta',
            ]);

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function importDonors(Request $request)
    {
        if (!Auth::user()->canUploadManageDonorData()) {
            return redirect()->back()->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengunggah data donatur.');
        }

        $request->validate([
            'file' => 'required|file|max:51200',
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        if (!in_array($ext, ['csv', 'txt', 'xlsx', 'xls'])) {
            return redirect()->back()->with('error', 'Format file tidak didukung. Harap unggah file berformat .csv atau .xlsx / .xls.');
        }

        try {
            $dataEngine = app(\App\Services\Harpa\HarpaDataEngineService::class);
            $parsed = $dataEngine->readFile($file->getRealPath(), $ext);

            $headers = $parsed['headers'] ?? [];
            $rows = $parsed['rows'] ?? [];
            if (empty($rows)) {
                return redirect()->back()->with('error', 'File yang diunggah kosong atau tidak memiliki data.');
            }

            $hMap = $this->normalizeHeaderMap($headers);
            $offices = Office::all(['id', 'name']);
            $picUsers = User::whereIn('role', ['admin', 'operator', 'crm_staff', 'field_worker'])->get(['id', 'name']);

            $importedCount = 0;

            foreach ($rows as $row) {
                if (empty($row) || count($row) < 2) continue;

                // Support header mapping and legacy positional [No, ID Donatur, Nama Lengkap, Jenis Kelamin (L/P), No. HP / WhatsApp, Email, Alamat, Segmen Donatur]
                $name = $this->rowVal($row, $hMap, ['nama_lengkap', 'nama', 'name'])
                    ?? (empty($hMap) ? (!empty($row[2]) ? trim((string) $row[2]) : trim((string) ($row[1] ?? ''))) : null);
                if (empty($name) || in_array(strtoupper($name), ['TOTAL', 'NO', 'NAMA LENGKAP'], true)) continue;

                $rawGender = $this->rowVal($row, $hMap, ['jenis_kelamin_l_p', 'jenis_kelamin', 'gender', 'jk'])
                    ?? (empty($hMap) ? trim((string) ($row[3] ?? '')) : null);
                $gender = $this->normalizeGenderCode($rawGender);

                $rawPhone = $this->rowVal($row, $hMap, ['no_hp_whatsapp', 'no_hp', 'whatsapp', 'telepon', 'phone', 'hp'])
                    ?? (empty($hMap) ? trim((string) ($row[4] ?? '')) : null);
                $phone = (!empty($rawPhone) && $rawPhone !== '-') ? $rawPhone : null;

                $rawEmail = $this->rowVal($row, $hMap, ['email', 'surel'])
                    ?? (empty($hMap) ? trim((string) ($row[5] ?? '')) : null);
                $validEmail = (!empty($rawEmail) && filter_var($rawEmail, FILTER_VALIDATE_EMAIL)) ? strtolower($rawEmail) : null;

                $officeName = $this->rowVal($row, $hMap, ['kantor_layanan', 'kantor_cabang', 'kantor', 'office']);
                $officeId = $this->resolveLookupId($offices, $officeName, 'name');

                $seg = $this->rowVal($row, $hMap, ['segmen_donatur', 'segmen', 'segment'])
                    ?? (empty($hMap) ? trim((string) ($row[7] ?? '')) : null)
                    ?? 'Recent Donors';

                $picName = $this->rowVal($row, $hMap, ['pic_prospek', 'pic', 'pj']);
                $picId = $this->resolveLookupId($picUsers, $picName, 'name');

                $sourceInfo = $this->rowVal($row, $hMap, ['sumber_informasi', 'sumber', 'source_info', 'channel']);

                $address = $this->rowVal($row, $hMap, ['alamat', 'alamat_lengkap', 'address'])
                    ?? (empty($hMap) ? trim((string) ($row[6] ?? '')) : null);
                $address = (!empty($address) && $address !== '-') ? $address : null;

                $existing = null;
                if ($validEmail) {
                    $existing = User::where('email', $validEmail)->first();
                } elseif ($phone) {
                    $existing = User::where('role', 'user')->where('phone', $phone)->first();
                }

                if ($existing) {
                    $existing->update([
                        'name'            => $name,
                        'phone'           => $phone ?? $existing->phone,
                        'gender'          => $gender ?? $existing->gender,
                        'office_id'       => $officeId ?? $existing->office_id,
                        'pic_prospect_id' => $picId ?? $existing->pic_prospect_id,
                        'source_info'     => $sourceInfo ?? $existing->source_info,
                        'segment'         => $seg ?? $existing->segment,
                        'address'         => $address ?? $existing->address,
                    ]);
                } else {
                    $finalEmail = $validEmail ?: ('donor_' . time() . '_' . rand(1000, 9999) . '@donor.local');
                    User::create([
                        'name'            => $name,
                        'email'           => $finalEmail,
                        'password'        => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(16)),
                        'role'            => 'user',
                        'phone'           => $phone,
                        'gender'          => $gender,
                        'office_id'       => $officeId,
                        'pic_prospect_id' => $picId,
                        'source_info'     => $sourceInfo,
                        'segment'         => $seg,
                        'address'         => $address,
                        'rfm_alltime'     => 'Recent Donors',
                    ]);
                }

                $importedCount++;
            }

            return redirect()->back()->with('success', "Berhasil mengimpor {$importedCount} data donatur.");
        } catch (\Throwable $e) {
            \Log::error('Error importing donors: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Terjadi kesalahan saat memproses file donatur: ' . $e->getMessage());
        }
    }

    /**
     * Sinkronkan data donatur dan transaksi dari Sistem Data Harpa ke List Donatur.
     * Mendukung mode bertahap (AJAX chunk) agar bebas 504 timeout maupun akses langsung.
     */
    public function syncHarpaDonors(Request $request)
    {
        if (!Auth::user()?->isAdmin()) {
            if ($request->boolean('ajax') || $request->expectsJson()) {
                return response()->json([
                    'status'  => 'ERROR',
                    'message' => 'Akses ditolak: Hanya Super Admin yang berhak menjalankan sinkronisasi Data Harpa.',
                ], 403);
            }
            return redirect()->route('admin.donors_list')->with('error', 'Akses ditolak: Hanya Super Admin yang berhak menjalankan sinkronisasi Data Harpa.');
        }

        try {
            $dataEngine = app(\App\Services\Harpa\HarpaDataEngineService::class);
            $dataEngine->ensureNormalizedSchema();

            if ($request->boolean('ajax') || $request->expectsJson()) {
                $stage = (string) $request->input('stage', 'tx');
                if (!in_array($stage, ['tx', 'donors'], true)) {
                    $stage = 'tx';
                }
                $offset = max(0, (int) $request->input('offset', 0));
                $res = $dataEngine->syncHarpaWebChunk($stage, $offset, 1500);

                if (!empty($res['done'])) {
                    $totalAdded = (int) $request->input('acc_added', 0) + (int) ($res['added_donors'] ?? 0);
                    $totalUpdated = (int) $request->input('acc_updated', 0) + (int) ($res['updated_donors'] ?? 0);
                    $totalSkipped = (int) $request->input('acc_skipped', 0) + (int) ($res['skipped_donors'] ?? 0);
                    $totalDonations = (int) $request->input('acc_donations', 0) + (int) ($res['synced_donations'] ?? 0);
                    session()->flash(
                        'success',
                        "Sinkronisasi selesai! Donatur: {$totalAdded} ditambah, {$totalUpdated} diperbarui, {$totalSkipped} dilewati (tanpa membuat akun login). Transaksi baru disinkronkan: {$totalDonations}."
                    );
                }

                return response()->json($res);
            }

            $res = $dataEngine->syncAllHarpaToWeb();

            return redirect()->route('admin.donors_list')->with(
                'success',
                "Sinkronisasi selesai! {$res['synced_donors']} donatur diproses dan {$res['synced_donations']} transaksi baru disinkronkan (tanpa membuat akun login)."
            );
        } catch (\Throwable $e) {
            \Log::error('Error syncHarpaDonors: ' . $e->getMessage());
            if ($request->boolean('ajax') || $request->expectsJson()) {
                return response()->json([
                    'status'  => 'ERROR',
                    'message' => 'Terjadi kendala saat menyinkronkan data Harpa. Silakan coba lagi.',
                ], 500);
            }
            return redirect()->route('admin.donors_list')->with('error', 'Terjadi kendala saat menyinkronkan data Harpa. Silakan coba lagi.');
        }
    }

    public function donorReceipt(Request $request, $id)
    {
        $donor = User::where('role', 'user')->with(['donations.campaign', 'donations.paymentVia', 'donations.collector'])->findOrFail($id);
        $lastDonation = null;
        if ($request->filled('donation_id')) {
            $lastDonation = $donor->donations()->with(['campaign', 'paymentVia', 'collector'])->where('id', $request->donation_id)->first();
        }
        if (!$lastDonation) {
            $lastDonation = $donor->donations()->with(['campaign', 'paymentVia', 'collector'])->latest()->first();
        }

        return view('admin.donor_receipt', [
            'donor'        => $donor,
            'lastDonation' => $lastDonation,
        ]);
    }

    public function transactionReceipt(Request $request, $id)
    {
        $donation = Donation::with(['user', 'campaign', 'paymentVia', 'collector'])->findOrFail($id);

        if ($request->routeIs('public.receipt')) {
            $sig = (string) $request->query('sig', '');
            $hasValidSig = $sig !== '' && hash_equals($donation->publicReceiptToken(), $sig);
            $hasSessionAccess = Auth::check() && (Auth::user()->hasAdminAccess() || (int) $donation->user_id === (int) Auth::id());
            if (!$hasValidSig && !$hasSessionAccess) {
                abort(403, 'Akses ditolak: Tautan kwitansi tidak valid atau memerlukan otorisasi.');
            }
        }

        $donor = $donation->user ?? new User([
            'name'  => $donation->donor_name ?: 'Donatur Hamba Allah',
            'phone' => $donation->donor_phone ?: '-',
            'email' => $donation->donor_email ?: '-',
        ]);

        return view('admin.donor_receipt', [
            'donor'        => $donor,
            'lastDonation' => $donation,
        ]);
    }

    private function buildTransactionsQuery(Request $request, bool $withRelations = true)
    {
        $query = $withRelations
            ? Donation::with(['user.office', 'campaign.group', 'paymentVia', 'collector', 'donorChannel', 'picUser'])
            : Donation::query();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('donor_name', 'like', "%{$search}%")
                  ->orWhere('id', 'like', "%{$search}%")
                  ->orWhere('transaction_id', 'like', "%{$search}%")
                  ->orWhereHas('user', function($uq) use ($search) {
                      $uq->where('name', 'like', "%{$search}%")
                         ->orWhere('phone', 'like', "%{$search}%")
                         ->orWhere('email', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('start_date')) {
            $query->whereDate('donation_date', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('donation_date', '<=', $request->end_date);
        }
        if ($request->filled('start_insert_date')) {
            $query->whereDate('created_at', '>=', $request->start_insert_date);
        }
        if ($request->filled('end_insert_date')) {
            $query->whereDate('created_at', '<=', $request->end_insert_date);
        }
        if ($request->filled('program_id')) {
            $query->where('campaign_id', $request->program_id);
        }
        if ($request->filled('program_group_id')) {
            $query->whereHas('campaign', function($cq) use ($request) {
                $cq->where('group_id', $request->program_group_id);
            });
        }
        if ($request->filled('start_time') || $request->filled('end_time')) {
            $timeExpr = DB::connection()->getDriverName() === 'sqlite'
                ? "strftime('%H:%M', donation_date)"
                : "TIME_FORMAT(donation_date, '%H:%i')";
            if ($request->filled('start_time')) {
                $query->whereRaw("{$timeExpr} >= ?", [substr((string) $request->start_time, 0, 5)]);
            }
            if ($request->filled('end_time')) {
                $query->whereRaw("{$timeExpr} <= ?", [substr((string) $request->end_time, 0, 5)]);
            }
        }
        if ($request->filled('pic_prospect')) {
            $picId = (int) $request->pic_prospect;
            $picUser = User::find($picId);
            $query->where(function ($pq) use ($picId, $picUser) {
                $pq->where('pic_user_id', $picId)
                   ->orWhereHas('user', function ($uq) use ($picId) {
                       $uq->where('pic_prospect_id', $picId);
                   });
                if ($picUser) {
                    $pq->orWhere('pic', $picUser->name);
                }
            });
        }
        if ($request->filled('payment_via_id')) {
            $query->where('payment_via_id', $request->payment_via_id);
        }
        if ($request->filled('donor_channel_id')) {
            $channelId = (int) $request->donor_channel_id;
            $channel = DonorChannel::find($channelId);
            $query->where(function ($dq) use ($channelId, $channel) {
                $dq->where('donor_channel_id', $channelId);
                if ($channel) {
                    $dq->orWhere(function ($sq) use ($channel) {
                        $sq->whereNull('donor_channel_id')
                           ->where(function ($nq) use ($channel) {
                               $nq->where('source', $channel->name);
                               if (!empty($channel->code)) {
                                   $nq->orWhere('source', $channel->code);
                               }
                           });
                    });
                }
            });
        }
        if ($request->filled('source_info')) {
            $sourceInfo = trim((string) $request->source_info);
            $query->where(function ($sq) use ($sourceInfo) {
                $sq->where('source', 'like', "%{$sourceInfo}%")
                   ->orWhereHas('donorChannel', function ($cq) use ($sourceInfo) {
                       $cq->where('name', 'like', "%{$sourceInfo}%");
                   });
            });
        }
        if ($request->filled('min_amount')) {
            $query->where('amount', '>=', $request->min_amount);
        }
        if ($request->filled('max_amount')) {
            $query->where('amount', '<=', $request->max_amount);
        }
        if ($request->filled('office_id')) {
            $query->whereHas('user', function($uq) use ($request) {
                $uq->where('office_id', $request->office_id);
            });
        }
        if ($request->filled('segment')) {
            $query->whereHas('user', function($uq) use ($request) {
                $uq->where('segment', 'like', "%{$request->segment}%");
            });
        }

        return $query;
    }

    /**
     * Hitung donatur unik dari query donasi (baik user terdaftar maupun donatur tamu/guest)
     */
    private function countUniqueDonorsFromQuery($query): int
    {
        $driver = \Illuminate\Support\Facades\DB::connection()->getDriverName();
        if ($driver === 'mysql' || $driver === 'mariadb') {
            try {
                return (int)(clone $query)
                    ->selectRaw("COUNT(DISTINCT COALESCE(
                        CASE WHEN user_id IS NOT NULL THEN CONCAT('uid_', user_id) ELSE NULL END,
                        NULLIF(TRIM(donor_phone), ''),
                        NULLIF(TRIM(donor_email), ''),
                        NULLIF(TRIM(donor_name), '')
                    )) as aggregate")
                    ->value('aggregate');
            } catch (\Throwable $e) {
                // Fallback ke collection jika query SQL gagal
            }
        }

        return (clone $query)
            ->select(['user_id', 'donor_name', 'donor_phone', 'donor_email'])
            ->get()
            ->unique(function ($item) {
                if (!empty($item->user_id)) {
                    return 'uid_' . $item->user_id;
                }
                $phone = trim($item->donor_phone ?? '');
                if ($phone !== '') {
                    return 'phone_' . $phone;
                }
                $email = trim($item->donor_email ?? '');
                if ($email !== '') {
                    return 'email_' . strtolower($email);
                }
                $name = trim($item->donor_name ?? '');
                if ($name !== '') {
                    return 'name_' . strtolower($name);
                }
                return 'id_' . ($item->id ?? uniqid());
            })
            ->count();
    }

    public function transactionsList(Request $request)
    {
        app(\App\Services\Harpa\HarpaDataEngineService::class)->ensureNormalizedSchema();
        $query = $this->buildTransactionsQuery($request);

        $totalQuantity   = (clone $query)->count();
        $totalDonorsCount= $this->countUniqueDonorsFromQuery($query);
        $totalCapaian    = (clone $query)->where('payment_status', 'Success')->sum('amount');

        $donations     = $query->latest('donation_date')->paginate(10)->withQueryString();
        $programGroups = ProgramGroup::orderBy('name')->get();
        $programs      = Campaign::where('status', 'approved')->orderBy('title')->get();
        $paymentVias   = PaymentVia::orderBy('name')->get();
        $donorChannels = DonorChannel::orderBy('name')->get();
        $offices       = Office::orderBy('name')->get();
        $picUsers      = User::whereIn('role', ['admin', 'operator', 'crm_staff', 'field_worker'])->orderBy('name')->get(['id', 'name']);

        return view('admin.transactions_list', [
            'donations'          => $donations,
            'totalQuantity'      => $totalQuantity,
            'totalDonorsCount'   => $totalDonorsCount,
            'totalCapaian'       => $totalCapaian,
            'programGroups'      => $programGroups,
            'programs'           => $programs,
            'paymentVias'        => $paymentVias,
            'donorChannels'      => $donorChannels,
            'offices'            => $offices,
            'picUsers'           => $picUsers,
            'active'             => 'transactions_list',
        ]);
    }

    public function transactionsBatchReceipt(Request $request)
    {
        $query = $this->buildTransactionsQuery($request);
        $donations = $query->latest('donation_date')->take(200)->get();

        return view('admin.batch_receipt', [
            'donations'   => $donations,
            'source'      => 'transactions',
            'filterCount' => $donations->count(),
        ]);
    }

    public function storeTransaction(Request $request)
    {
        if (!Auth::user()->canUploadManageDonorData()) {
            return redirect()->back()->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk menambah data transaksi.');
        }

        // Pastikan tabel payment_via dan kolom extended sudah ada
        if (!\Illuminate\Support\Facades\Schema::hasTable('payment_via')
            || !\Illuminate\Support\Facades\Schema::hasColumn('donations', 'transaction_id')) {
            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
        }

        $request->validate([
            'donor_name'     => 'required|string|max:255',
            'amount'         => 'required|numeric|min:1000',
            'campaign_id'      => 'required|exists:campaigns,id',
            'payment_via_id'   => 'nullable|exists:payment_via,id',
            'donor_channel_id' => 'nullable|exists:donor_channels,id',
            'pic_user_id'      => 'nullable|exists:users,id',
            'donation_date'    => 'required|date',
            'notes'          => 'nullable|string',
            'donor_phone'    => 'nullable|string|max:50',
            'donor_email'    => 'nullable|email|max:255',
            'payment_status' => 'nullable|in:Pending,Success,Failed',
            'source'         => 'nullable|string|max:100',
            'pic'            => 'nullable|string|max:100',
        ]);

        try {

            $data = [
                'donor_name'     => $request->donor_name,
                'amount'         => $request->amount,
                'campaign_id'    => $request->campaign_id,
                'payment_via_id' => $request->filled('payment_via_id') ? $request->payment_via_id : null,
                'payment_status' => $request->payment_status ?: 'Success',
                'donation_date'  => $request->donation_date,
            ];

            if (\Illuminate\Support\Facades\Schema::hasColumn('donations', 'transaction_id')) {
                $data['transaction_id'] = 'TRX-' . date('Ym') . '-' . rand(1000, 9999);
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('donations', 'donor_phone')) {
                $data['donor_phone'] = $request->donor_phone ?: null;
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('donations', 'donor_email')) {
                $data['donor_email'] = $request->donor_email ?: null;
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('donations', 'notes')) {
                $data['notes'] = $request->notes ?: null;
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('donations', 'source')) {
                $data['source'] = $request->source ?: null;
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('donations', 'pic')) {
                $data['pic'] = $request->pic ?: null;
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('donations', 'donor_channel_id')) {
                $data['donor_channel_id'] = $request->filled('donor_channel_id') ? (int) $request->donor_channel_id : null;
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('donations', 'pic_user_id')) {
                $data['pic_user_id'] = $request->filled('pic_user_id') ? (int) $request->pic_user_id : null;
            }

            $data = $this->syncDonationChannelAndPic($data);

            Donation::create($data);

            return redirect()->route('admin.transactions_list')->with('success', 'Transaksi Donasi baru berhasil dicatat.');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Gagal simpan transaksi: ' . $e->getMessage());
            return redirect()->route('admin.transactions_list')
                ->withInput()
                ->with('error', 'Gagal menyimpan transaksi: ' . $e->getMessage());
        }
    }

    public function updateTransaction(Request $request, $id)
    {
        if (!Auth::user()->canUploadManageDonorData()) {
            return redirect()->back()->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengubah data transaksi.');
        }

        $donation = Donation::findOrFail($id);

        $request->validate([
            'donor_name'     => 'required|string|max:255',
            'donor_phone'    => 'nullable|string|max:50',
            'donor_email'    => 'nullable|email|max:255',
            'amount'         => 'required|numeric|min:1000',
            'donation_date'  => 'nullable|date',
            'campaign_id'      => 'required|exists:campaigns,id',
            'payment_via_id'   => 'nullable|exists:payment_via,id',
            'donor_channel_id' => 'nullable|exists:donor_channels,id',
            'pic_user_id'      => 'nullable|exists:users,id',
            'payment_status'   => 'nullable|in:Pending,Success,Failed',
            'source'         => 'nullable|string|max:100',
            'pic'            => 'nullable|string|max:100',
            'notes'          => 'nullable|string',
        ]);

        try {
            $updateData = [
                'donor_name'     => $request->donor_name,
                'amount'         => $request->amount,
                'campaign_id'    => $request->campaign_id,
                'payment_via_id' => $request->filled('payment_via_id') ? $request->payment_via_id : null,
                'notes'          => $request->has('notes') ? ($request->filled('notes') ? $request->notes : null) : $donation->notes,
            ];

            if ($request->has('donor_phone')) {
                $updateData['donor_phone'] = $request->filled('donor_phone') ? trim((string) $request->donor_phone) : null;
            }
            if ($request->has('donor_email')) {
                $updateData['donor_email'] = $request->filled('donor_email') ? strtolower(trim((string) $request->donor_email)) : null;
            }
            if ($request->filled('donation_date')) {
                $updateData['donation_date'] = $request->donation_date;
            }
            if ($request->filled('payment_status')) {
                $updateData['payment_status'] = $request->payment_status;
            }
            if ($request->has('source')) {
                $updateData['source'] = $request->filled('source') ? trim((string) $request->source) : null;
                if (!$request->has('donor_channel_id') && \Illuminate\Support\Facades\Schema::hasColumn('donations', 'donor_channel_id')) {
                    $updateData['donor_channel_id'] = null;
                }
            }
            if ($request->has('donor_channel_id') && \Illuminate\Support\Facades\Schema::hasColumn('donations', 'donor_channel_id')) {
                $updateData['donor_channel_id'] = $request->filled('donor_channel_id') ? (int) $request->donor_channel_id : null;
            }
            if ($request->has('pic')) {
                $updateData['pic'] = $request->filled('pic') ? trim((string) $request->pic) : null;
                if (!$request->has('pic_user_id') && \Illuminate\Support\Facades\Schema::hasColumn('donations', 'pic_user_id')) {
                    $updateData['pic_user_id'] = null;
                }
            }
            if ($request->has('pic_user_id') && \Illuminate\Support\Facades\Schema::hasColumn('donations', 'pic_user_id')) {
                $updateData['pic_user_id'] = $request->filled('pic_user_id') ? (int) $request->pic_user_id : null;
            }

            $updateData = $this->syncDonationChannelAndPic($updateData);

            $donation->update($updateData);

            return redirect()->back()->with('success', 'Data Transaksi berhasil diperbarui.');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Gagal update transaksi: ' . $e->getMessage());
            return redirect()->back()
                ->withInput()
                ->with('error', 'Gagal memperbarui transaksi: ' . $e->getMessage());
        }
    }

    public function deleteTransaction($id)
    {
        $user = Auth::user();
        if (!$user || !$user->canUploadManageDonorData()) {
            return redirect()->back()->with('error', 'Akses ditolak: Hanya Super Admin, CRM, CS Web, Data Analyst, atau staf berizin yang berhak menghapus transaksi satu per satu.');
        }

        try {
            DB::beginTransaction();

            $donation = null;
            if (is_numeric($id)) {
                $donation = Donation::find($id);
            }

            if (!$donation) {
                $donation = Donation::where('transaction_id', $id)->first();
            }

            $txId = $donation ? $donation->transaction_id : $id;

            // Sinkronkan penghapusan ke tabel transaksi_donasi (Sistem Data Harpa) jika ada
            if (!empty($txId)) {
                \App\Models\Harpa\TransaksiDonasi::where('donasi_id', $txId)->delete();
            }

            if ($donation) {
                $donation->delete();
            }

            DB::commit();

            return redirect()->back()->with('success', 'Data Transaksi berhasil dihapus.');
        } catch (\Throwable $e) {
            DB::rollBack();
            \Illuminate\Support\Facades\Log::error("Gagal menghapus transaksi {$id}: " . $e->getMessage());
            return redirect()->back()->with('error', 'Gagal menghapus data transaksi: ' . $e->getMessage());
        }
    }

    /**
     * Hapus transaksi donasi secara massal (terpilih atau sesuai filter), khusus Super Admin.
     */
    public function bulkDeleteTransactions(Request $request)
    {
        $user = Auth::user();
        if (!$user || !$user->isAdmin()) {
            return response()->json([
                'status'  => 'ERROR',
                'message' => 'Akses ditolak: Hanya Super Admin yang berhak menghapus transaksi secara massal.',
            ], 403);
        }

        $request->validate([
            'mode'         => 'required|in:selected,filtered',
            'ids'          => 'nullable|array',
            'ids.*'        => 'integer|min:1',
            'confirm_text' => 'nullable|string',
        ]);

        @set_time_limit(180);
        @ini_set('memory_limit', '512M');
        DB::disableQueryLog();

        $engine = app(\App\Services\Harpa\HarpaDataEngineService::class);
        $mode = $request->input('mode');

        try {
            if ($mode === 'selected') {
                $ids = array_values(array_unique(array_filter(array_map('intval', $request->input('ids', [])))));
                if (empty($ids)) {
                    return response()->json([
                        'status'  => 'ERROR',
                        'message' => 'Pilih minimal 1 transaksi untuk dihapus.',
                    ], 422);
                }

                $deletedTotal = 0;
                DB::beginTransaction();
                foreach (array_chunk($ids, 500) as $idChunk) {
                    $rows = Donation::whereIn('id', $idChunk)->select('id', 'transaction_id')->get();
                    if ($rows->isEmpty()) {
                        continue;
                    }
                    $txIds = $rows->pluck('transaction_id')->filter()->values()->all();
                    if (!empty($txIds)) {
                        $engine->purgeSyncedHarpaByDonasiIds($txIds);
                    }
                    $deletedTotal += Donation::whereIn('id', $rows->pluck('id')->all())->delete();
                }
                DB::commit();

                $msg = "Berhasil menghapus {$deletedTotal} transaksi terpilih secara massal.";
                session()->flash('success', $msg);

                return response()->json([
                    'status'          => 'ALL_DONE',
                    'done'            => true,
                    'deleted_now'     => $deletedTotal,
                    'remaining_count' => 0,
                    'message'         => $msg,
                ]);
            }

            if (strtoupper(trim((string) $request->input('confirm_text'))) !== 'HAPUS') {
                return response()->json([
                    'status'  => 'ERROR',
                    'message' => 'Ketik HAPUS untuk mengonfirmasi penghapusan massal sesuai filter.',
                ], 422);
            }

            $baseQuery = $this->buildTransactionsQuery($request, false);
            $chunkRows = (clone $baseQuery)->select('id', 'transaction_id')->orderBy('id')->limit(1500)->get();

            if ($chunkRows->isEmpty()) {
                $msg = 'Seluruh transaksi yang sesuai filter telah berhasil dihapus.';
                session()->flash('success', $msg);
                return response()->json([
                    'status'          => 'ALL_DONE',
                    'done'            => true,
                    'deleted_now'     => 0,
                    'remaining_count' => 0,
                    'message'         => $msg,
                ]);
            }

            DB::beginTransaction();
            $txIds = $chunkRows->pluck('transaction_id')->filter()->values()->all();
            if (!empty($txIds)) {
                $engine->purgeSyncedHarpaByDonasiIds($txIds);
            }
            $deletedNow = Donation::whereIn('id', $chunkRows->pluck('id')->all())->delete();
            DB::commit();

            $remaining = (clone $baseQuery)->count();
            $done = ($remaining === 0);
            $msg = $done
                ? 'Hapus massal transaksi selesai. Seluruh data sesuai filter telah dihapus.'
                : 'Menghapus transaksi massal, tersisa ' . number_format($remaining) . ' data...';

            if ($done) {
                session()->flash('success', $msg);
            }

            return response()->json([
                'status'          => $done ? 'ALL_DONE' : 'CONTINUE',
                'done'            => $done,
                'deleted_now'     => $deletedNow,
                'remaining_count' => $remaining,
                'message'         => $msg,
            ]);
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            \Illuminate\Support\Facades\Log::error('Gagal hapus massal transaksi: ' . $e->getMessage());

            return response()->json([
                'status'  => 'ERROR',
                'message' => 'Gagal menghapus massal transaksi: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function exportTransactions(Request $request)
    {
        if (!Auth::user()->canDownloadDonorData()) {
            return redirect()->route('admin.transactions_list')->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengekspor data transaksi donatur.');
        }

        $query = Donation::with(['user', 'campaign', 'paymentVia']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('donor_name', 'like', "%{$search}%")
                  ->orWhere('transaction_id', 'like', "%{$search}%");
            });
        }

        $donations = $query->latest()->get();
        $filename = 'Data_Transaksi_' . date('Y-m-d_H-i') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () use ($donations) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($file, [
                'No', 'ID Transaksi', 'ID Donatur', 'Tgl Donasi', 'Tgl Insert', 'Tgl Konfirmasi', 
                'Nama Lengkap', 'No HP', 'Email', 'Kantor Layanan', 'Segmen', 'Profil', 
                'Channel Donasi', 'Rumpun Program', 'Program Donasi', 'Qty', 'Nominal Donasi', 
                'Via Bayar', 'PIC Prospek', 'Sumber Informasi', 'No Kwitansi', 'Link Kwitansi', 'Keterangan'
            ]);

            $totalNominal = 0;
            foreach ($donations as $index => $row) {
                $totalNominal += $row->amount;
                $linkKwitansi = $row->publicReceiptUrl();
                fputcsv($file, [
                    $index + 1,
                    $row->transaction_id ?: ('TRX-' . str_pad($row->id, 8, '0', STR_PAD_LEFT)),
                    $row->user ? ($row->user->donor_id ?: ('DNR-' . str_pad($row->user->id, 5, '0', STR_PAD_LEFT))) : '-',
                    $row->donation_date ? $row->donation_date->format('Y-m-d H:i:s') : ($row->created_at ? $row->created_at->format('Y-m-d H:i:s') : '-'),
                    $row->created_at ? $row->created_at->format('Y-m-d H:i:s') : '-',
                    $row->payment_status === 'Success' && $row->updated_at ? $row->updated_at->format('Y-m-d') : '-',
                    $row->donor_name ?: ($row->user ? $row->user->name : 'Hamba Allah'),
                    $row->donor_phone ?: ($row->user ? $row->user->phone : '-'),
                    $row->donor_email ?: ($row->user ? $row->user->email : '-'),
                    $row->user && $row->user->office ? $row->user->office->name : 'Kantor Pusat',
                    $row->user && $row->user->segment ? $row->user->segment : 'Digital/Web',
                    $row->user && $row->user->rfm_alltime ? $row->user->rfm_alltime : 'Donatur',
                    $row->donorChannel->name ?? ($row->source ?: 'WEB'),
                    $row->campaign && $row->campaign->category ? $row->campaign->category : 'Umum',
                    $row->campaign ? $row->campaign->title : '-',
                    1,
                    $row->amount,
                    $row->paymentVia ? $row->paymentVia->name : 'Transfer Bank',
                    $row->picUser->name ?? ($row->pic ?: ($row->user && $row->user->picProspect ? $row->user->picProspect->name : 'CRM Staff')),
                    $row->donorChannel->name ?? ($row->source ?: 'WEB'),
                    'KWT-' . str_pad($row->id, 6, '0', STR_PAD_LEFT),
                    $linkKwitansi,
                    $row->notes ?: '-',
                ]);
            }

            fputcsv($file, ['TOTAL', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', $totalNominal, '', '', '', '', '', '']);

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function importTransactions(Request $request)
    {
        if (!Auth::user()->canUploadManageDonorData()) {
            return redirect()->back()->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengunggah data transaksi.');
        }

        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:51200',
        ]);

        ini_set('max_execution_time', '300');
        ini_set('memory_limit', '512M');

        $file = $request->file('file');
        $handle = fopen($file->getRealPath(), 'r');

        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $header = fgetcsv($handle);
        if (!$header) {
            fclose($handle);
            return redirect()->back()->with('error', 'File CSV kosong atau format tidak valid.');
        }

        // Normalisasi header kolom menjadi huruf kecil dan underscore
        $colMap = $this->normalizeHeaderMap($header);
        $getVal = fn ($row, array $candidates, $default = null) => $this->rowVal($row, $colMap, $candidates, $default);

        $firstCampaign = Campaign::where('status', 'approved')->first();
        $defaultCampaignId = $firstCampaign ? $firstCampaign->id : 1;

        // Cache data referensi untuk pencocokan cepat
        $campaigns = Campaign::all(['id', 'title']);
        $paymentVias = PaymentVia::all(['id', 'name']);
        $channelMap = [];
        foreach (DonorChannel::all(['id', 'name', 'code']) as $ch) {
            $nameKey = strtolower(trim((string) $ch->name));
            $codeKey = strtolower(trim((string) ($ch->code ?? '')));
            if ($nameKey !== '') {
                $channelMap[$nameKey] = (int) $ch->id;
            }
            if ($codeKey !== '' && !isset($channelMap[$codeKey])) {
                $channelMap[$codeKey] = (int) $ch->id;
            }
        }
        $picUserMap = [];
        foreach (User::all(['id', 'name']) as $u) {
            $nameKey = strtolower(trim((string) $u->name));
            if ($nameKey !== '' && !isset($picUserMap[$nameKey])) {
                $picUserMap[$nameKey] = (int) $u->id;
            }
        }
        $usersByPhone = User::whereNotNull('phone')
            ->where('phone', '!=', '')
            ->pluck('id', 'phone')
            ->toArray();

        $batch = [];
        $batchSize = 500;
        $importedCount = 0;
        $now = now();

        DB::beginTransaction();
        try {
            while (($row = fgetcsv($handle)) !== false) {
                if (empty($row) || count($row) < 2) continue;

                // 1. ID Transaksi
                $trxCode = $getVal($row, ['id_transaksi', 'transaksi_id', 'transaction_id', 'invoice_id', 'invoice', 'no_transaksi', 'trx_id']);
                if (empty($trxCode) && isset($row[1]) && !empty(trim($row[1])) && !in_array(trim($row[1]), ['TOTAL', 'No', 'ID Transaksi'])) {
                    $trxCode = trim($row[1]);
                }
                if (empty($trxCode)) {
                    $trxCode = 'TRX-' . date('Ym') . '-' . str_pad($importedCount + 1, 6, '0', STR_PAD_LEFT);
                }

                if (in_array(strtoupper($trxCode), ['TOTAL', 'NO', 'ID TRANSAKSI'])) continue;

                // 2. Nama Donatur
                $name = $getVal($row, ['donatur', 'nama_lengkap', 'nama', 'nama_donatur', 'donor_name', 'name', 'full_name'], $row[6] ?? 'Hamba Allah');
                if (empty($name) || strtoupper($name) === 'TOTAL') continue;

                // 3. Nominal Donasi
                $rawAmount = $getVal($row, ['nominal', 'nominal_donasi', 'amount', 'jumlah', 'total', 'donasi']);
                if ($rawAmount === null && isset($row[16])) {
                    $rawAmount = $row[16];
                }
                $cleanAmount = preg_replace('/[^0-9]/', '', (string)$rawAmount);
                $amount = !empty($cleanAmount) ? floatval($cleanAmount) : 0;
                if ($amount <= 0) continue;

                // 4. Nomor WhatsApp / No HP
                $phone = $getVal($row, ['whatsapp', 'no_hp', 'no_whatsapp', 'nohp', 'phone', 'telepon', 'wa', 'nomor_wa']);
                $cleanPhone = null;
                if (!empty($phone)) {
                    $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
                    if (str_starts_with($cleanPhone, '0')) {
                        $cleanPhone = '62' . substr($cleanPhone, 1);
                    } elseif (str_starts_with($cleanPhone, '8')) {
                        $cleanPhone = '62' . $cleanPhone;
                    }
                }

                // 5. Email
                $email = $getVal($row, ['email', 'donor_email', 'surel']);

                // 6. Pencocokan Kampanye / Program
                $campaignTitle = $getVal($row, ['campaign', 'program_donasi', 'program', 'nama_program', 'judul_program']);
                $campaignId = $this->resolveLookupId($campaigns, $campaignTitle, 'title') ?? $defaultCampaignId;

                // 7. Bank / Via Bayar
                $bank = $getVal($row, ['bank', 'via_bayar', 'payment_method', 'metode_pembayaran', 'channel_donasi']);
                $paymentViaId = $this->resolveLookupId($paymentVias, $bank, 'name');

                // 8. Status Pembayaran
                $rawStatus = strtolower((string)$getVal($row, ['payment_status', 'status', 'status_pembayaran', 'status_numeric'], 'Success'));
                $paymentStatus = 'Success';
                if (in_array($rawStatus, ['waiting', 'pending', '0', 'menunggu'])) {
                    $paymentStatus = 'Pending';
                } elseif (in_array($rawStatus, ['failed', 'gagal', 'batal', 'rejected'])) {
                    $paymentStatus = 'Failed';
                }

                // 9. Tanggal & Waktu Donasi
                $rawDate = $getVal($row, ['date__time', 'date_time', 'datetime', 'tgl_donasi', 'tanggal_donasi', 'date']);
                $rawTime = $getVal($row, ['waktu', 'time', 'jam']);
                $donationDate = $now;
                if (!empty($rawDate)) {
                    try {
                        if (!empty($rawTime) && !str_contains($rawDate, ':')) {
                            $donationDate = Carbon::parse($rawDate . ' ' . $rawTime);
                        } else {
                            $donationDate = Carbon::parse($rawDate);
                        }
                    } catch (\Exception $e) {
                        $donationDate = $now;
                    }
                }

                // 10. Sumber, PIC, Keterangan
                $source = $getVal($row, ['sumber', 'sumber_informasi', 'source', 'channel'], 'Google Sheets');
                $pic = $getVal($row, ['pic', 'pic_prospek', 'pengelola']);
                $donorChannelId = $source ? ($channelMap[strtolower(trim($source))] ?? null) : null;
                $picUserId = $pic ? ($picUserMap[strtolower(trim($pic))] ?? null) : null;
                $notes = $getVal($row, ['keterangan', 'notes', 'doa', 'pesan', 'message']);
                if (empty($notes) && !empty($source)) {
                    $notes = "Sumber: {$source}" . (!empty($pic) ? " (PIC: {$pic})" : "");
                }

                // 11. Relasi User Donatur bila cocok
                $userId = null;
                if (!empty($cleanPhone) && isset($usersByPhone[$cleanPhone])) {
                    $userId = $usersByPhone[$cleanPhone];
                }

                $batch[] = [
                    'transaction_id'  => $trxCode,
                    'donor_name'      => $name,
                    'donor_phone'     => $cleanPhone,
                    'donor_email'     => $email,
                    'amount'          => $amount,
                    'campaign_id'     => $campaignId,
                    'user_id'          => $userId,
                    'payment_via_id'   => $paymentViaId,
                    'donor_channel_id' => $donorChannelId,
                    'pic_user_id'      => $picUserId,
                    'payment_method'   => $bank ?: 'Transfer Bank',
                    'bank'            => $bank,
                    'source'          => $source,
                    'pic'             => $pic,
                    'payment_status'  => $paymentStatus,
                    'tracking_status' => 'Diterima',
                    'donation_date'   => $donationDate->format('Y-m-d H:i:s'),
                    'notes'           => $notes,
                    'message'         => $notes,
                    'created_at'      => $now->format('Y-m-d H:i:s'),
                    'updated_at'      => $now->format('Y-m-d H:i:s'),
                ];

                $importedCount++;

                if (count($batch) >= $batchSize) {
                    Donation::insert($batch);
                    $batch = [];
                }
            }

            if (!empty($batch)) {
                Donation::insert($batch);
                $batch = [];
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            fclose($handle);
            return redirect()->back()->with('error', 'Gagal mengimpor data transaksi: ' . $e->getMessage());
        }

        fclose($handle);

        return redirect()->back()->with('success', "Berhasil mengimpor " . number_format($importedCount, 0, ',', '.') . " data transaksi donasi.");
    }

    public function downloadTransactionsTemplate()
    {
        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="Template_Impor_Transaksi_Donasi.csv"',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM

            // Header standar kompatibel dengan Google Sheets & Buku Besar Website
            fputcsv($file, [
                'ID Transaksi',
                'Donatur',
                'Nominal',
                'Whatsapp',
                'Email',
                'Campaign',
                'Program',
                'Bank',
                'Payment Status',
                'Date & Time',
                'Sumber',
                'PIC',
                'Keterangan',
            ]);

            // Baris contoh
            fputcsv($file, [
                'TRX-2026-001',
                'Dio Achmad Zaenudin',
                '500000',
                '081298043022',
                'dio@example.com',
                'Sumatera Memanggil: Ribuan Jiwa Bertahan',
                'Kebencanaan',
                'BSI an. Yayasan Harpa Indonesia Madani',
                'Success',
                date('Y-m-d H:i:s'),
                'Harapan Palestina',
                'Gus',
                'Titip doa keselamatan keluarga',
            ]);

            fputcsv($file, [
                'TRX-2026-002',
                'Hamba Allah',
                '100000',
                '085812345678',
                'hamba.allah@example.com',
                'Wakaf Al-Quran Pelosok',
                'Pendidikan',
                'BRI an. Yayasan Harpa Indonesia Madani',
                'Success',
                date('Y-m-d H:i:s'),
                'Harapan Palestina',
                'Gus',
                'Semoga berkah',
            ]);

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    private function prospectsHasCrmColumns(): bool
    {
        return \Illuminate\Support\Facades\Schema::hasColumn('prospects', 'potential_amount');
    }

    private function buildProspectsQuery(Request $request, bool $withRelations = true)
    {
        $hasCrm = $this->prospectsHasCrmColumns();
        $relations = ['responses', 'latestResponse'];
        if ($hasCrm) {
            $relations = array_merge($relations, [
                'office', 'pic', 'fundraiser', 'media', 'method',
                'type', 'masterResponse', 'programGroup', 'campaign', 'convertedUser',
            ]);
        }

        $query = $withRelations ? Prospect::with($relations) : Prospect::query();

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
                if (is_numeric($search)) {
                    $q->orWhere('id', (int) $search);
                }
            });
        }

        $startDate = $request->input('start_date') ?: $request->input('start_prospect_date');
        $endDate   = $request->input('end_date') ?: $request->input('end_prospect_date');
        if (!empty($startDate)) {
            $hasCrm
                ? $query->whereRaw('COALESCE(prospect_date, DATE(created_at)) >= ?', [$startDate])
                : $query->whereDate('created_at', '>=', $startDate);
        }
        if (!empty($endDate)) {
            $hasCrm
                ? $query->whereRaw('COALESCE(prospect_date, DATE(created_at)) <= ?', [$endDate])
                : $query->whereDate('created_at', '<=', $endDate);
        }

        if ($request->filled('start_last_prospect')) {
            $query->whereHas('responses', fn($q) => $q->whereDate('created_at', '>=', $request->start_last_prospect));
        }
        if ($request->filled('end_last_prospect')) {
            $query->whereHas('responses', fn($q) => $q->whereDate('created_at', '<=', $request->end_last_prospect));
        }

        if ($hasCrm) {
            $targetFilter = $request->input('target_prospect') ?: $request->input('target');
            if ($targetFilter === 'Donatur Resmi' || $request->input('is_donor') === 'Sudah') {
                $query->whereNotNull('converted_user_id');
            } elseif ($targetFilter === 'Calon Donatur' || $request->input('is_donor') === 'Belum') {
                $query->whereNull('converted_user_id');
            }

            if ($request->filled('fundraiser')) {
                $query->where('fundraiser_id', $request->fundraiser);
            }
            if ($mediaId = ($request->input('media_id') ?: $request->input('last_media'))) {
                $query->where('media_id', $mediaId);
            }
            if ($request->filled('method_id')) {
                $query->where('method_id', $request->method_id);
            }
            if ($request->filled('type_id')) {
                $query->where('type_id', $request->type_id);
            }
            if ($request->filled('program_group_id')) {
                $query->where('program_group_id', $request->program_group_id);
            }
            if ($request->filled('program_id')) {
                $query->where('campaign_id', $request->program_id);
            }
            if ($respId = ($request->input('response_id') ?: $request->input('last_response'))) {
                $query->where('response_id', $respId);
            }
            if ($request->filled('office_id')) {
                $query->where('office_id', $request->office_id);
            }
            if ($request->filled('pic_prospect')) {
                $picVal = $request->pic_prospect;
                if (is_numeric($picVal)) {
                    $query->where('pic_id', (int) $picVal);
                } else {
                    $query->whereHas('pic', fn($q) => $q->where('name', $picVal));
                }
            }
            if ($request->input('potensi_dana') === '>0') {
                $query->where('potential_amount', '>', 0);
            }
            if ($request->filled('min_potential')) {
                $query->where('potential_amount', '>=', (float) $request->min_potential);
            }
            if ($request->filled('max_potential')) {
                $query->where('potential_amount', '<=', (float) $request->max_potential);
            }
            if ($request->input('is_active') === 'Ya') {
                $query->where('is_active', true);
            } elseif ($request->input('is_active') === 'Tidak') {
                $query->where('is_active', false);
            }
        }

        if ($request->input('ever_prospected') === 'Ya') {
            $query->where(function ($q) use ($hasCrm) {
                $q->whereHas('responses');
                if ($hasCrm) {
                    $q->orWhereNotNull('response_id');
                }
            });
        } elseif ($request->input('ever_prospected') === 'Tidak') {
            $query->whereDoesntHave('responses');
            if ($hasCrm) {
                $query->whereNull('response_id');
            }
        }

        if ($request->input('has_phone') === 'Ya') {
            $query->whereNotNull('phone')->where('phone', '!=', '');
        } elseif ($request->input('has_phone') === 'Tidak') {
            $query->where(fn($q) => $q->whereNull('phone')->orWhere('phone', ''));
        }

        if ($request->input('has_email') === 'Ya') {
            $query->whereNotNull('email')->where('email', '!=', '');
        } elseif ($request->input('has_email') === 'Tidak') {
            $query->where(fn($q) => $q->whereNull('email')->orWhere('email', ''));
        }

        return $query;
    }

    private function persistProspectFromRequest(Request $request, ?Prospect $prospect = null): Prospect
    {
        $request->validate([
            'name'             => 'required|string|max:255',
            'phone'            => 'nullable|string|max:50',
            'email'            => 'nullable|email|max:255',
            'office_id'        => 'nullable|integer|exists:offices,id',
            'pic_id'           => 'nullable|integer|exists:users,id',
            'fundraiser_id'    => 'nullable|integer|exists:fundraisers,id',
            'media_id'         => 'nullable|integer|exists:prospect_media,id',
            'method_id'        => 'nullable|integer|exists:prospect_methods,id',
            'type_id'          => 'nullable|integer|exists:prospect_types,id',
            'response_id'      => 'nullable|integer|exists:master_prospect_responses,id',
            'program_group_id' => 'nullable|integer|exists:program_groups,id',
            'campaign_id'      => 'nullable|integer|exists:campaigns,id',
            'segment'          => 'nullable|string|max:100',
            'potential_amount' => 'nullable|numeric|min:0',
            'address'          => 'nullable|string|max:1000',
            'notes'            => 'nullable|string|max:2000',
            'prospect_date'    => 'nullable|date',
            'is_active'        => 'nullable|boolean',
        ]);

        $data = [
            'name'  => trim((string) $request->name),
            'phone' => $request->has('phone') ? ($request->filled('phone') ? trim((string) $request->phone) : null) : $prospect?->phone,
            'email' => $request->has('email') ? ($request->filled('email') ? strtolower(trim((string) $request->email)) : null) : $prospect?->email,
        ];

        if ($this->prospectsHasCrmColumns()) {
            $fkFields = [
                'office_id', 'pic_id', 'fundraiser_id', 'media_id',
                'method_id', 'type_id', 'response_id', 'program_group_id', 'campaign_id',
            ];
            foreach ($fkFields as $field) {
                if ($prospect === null || $request->has($field)) {
                    $defaultVal = ($field === 'pic_id' && $prospect === null) ? Auth::id() : null;
                    $data[$field] = $request->input($field) ?: $defaultVal;
                }
            }

            if ($prospect === null || $request->has('segment')) {
                $data['segment'] = $request->filled('segment') ? trim((string) $request->segment) : null;
            }
            if ($prospect === null || $request->has('potential_amount')) {
                $data['potential_amount'] = (float) ($request->input('potential_amount') ?: 0);
            }
            if ($prospect === null || $request->has('address')) {
                $data['address'] = $request->filled('address') ? trim((string) $request->address) : null;
            }
            if ($prospect === null || $request->has('notes')) {
                $data['notes'] = $request->filled('notes') ? trim((string) $request->notes) : null;
            }
            if ($prospect === null || $request->has('prospect_date')) {
                $data['prospect_date'] = $request->input('prospect_date') ?: ($prospect?->prospect_date ?? now()->toDateString());
            }
            if ($prospect === null || $request->has('is_active')) {
                $data['is_active'] = $request->has('is_active') ? (bool) $request->boolean('is_active') : ($prospect?->is_active ?? true);
            }
        }

        if ($prospect) {
            $prospect->update($data);
            return $prospect;
        }

        return Prospect::create($data);
    }

    private function importProspectsFromFile(Request $request, string $label): \Illuminate\Http\RedirectResponse
    {
        $request->validate([
            'file' => 'required|file|max:51200',
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        if (!in_array($ext, ['csv', 'txt', 'xlsx', 'xls'])) {
            return redirect()->back()->with('error', 'Format file tidak didukung. Harap unggah file berformat .csv atau .xlsx / .xls.');
        }

        try {
            $dataEngine = app(\App\Services\Harpa\HarpaDataEngineService::class);
            $parsed = $dataEngine->readFile($file->getRealPath(), $ext);

            $headers = $parsed['headers'] ?? [];
            $rows = $parsed['rows'] ?? [];
            if (empty($rows)) {
                return redirect()->back()->with('error', 'File yang diunggah kosong atau tidak memiliki data.');
            }

            $hMap = $this->normalizeHeaderMap($headers);

            $hasCrm = $this->prospectsHasCrmColumns();
            $today  = now()->toDateString();
            $defaultPicId = Auth::id();

            $offices       = $hasCrm ? Office::all(['id', 'name']) : collect();
            $picUsers      = $hasCrm ? User::whereIn('role', ['admin', 'operator', 'crm_staff', 'field_worker'])->get(['id', 'name']) : collect();
            $fundraisers   = $hasCrm ? Fundraiser::all(['id', 'name']) : collect();
            $mediaList     = $hasCrm ? ProspectMedia::all(['id', 'name']) : collect();
            $methodList    = $hasCrm ? ProspectMethod::all(['id', 'name']) : collect();
            $typeList      = $hasCrm ? ProspectType::all(['id', 'name']) : collect();
            $groupList     = $hasCrm ? ProgramGroup::all(['id', 'name']) : collect();
            $campaigns     = $hasCrm ? Campaign::all(['id', 'title']) : collect();
            $responseList  = $hasCrm ? MasterProspectResponse::all(['id', 'name']) : collect();

            $importedCount = 0;

            DB::beginTransaction();
            foreach ($rows as $row) {
                if (empty($row) || count($row) < 2) {
                    continue;
                }

                $name = $this->rowVal($row, $hMap, ['nama_lengkap', 'nama_lengkap_mitra', 'nama_mitra', 'nama', 'name'])
                    ?? (empty($hMap) ? trim((string) (!empty($row[4]) && empty($row[1]) ? $row[4] : ($row[1] ?? ($row[2] ?? '')))) : null);
                if (empty($name) || in_array(strtolower($name), ['nama lengkap', 'nama lengkap / mitra', 'nama lengkap/mitra', 'no'], true)) {
                    continue;
                }

                $rawPhone = $this->rowVal($row, $hMap, ['no_hp', 'no_hp_whatsapp', 'no_hp_wa', 'telepon', 'phone', 'whatsapp'])
                    ?? (empty($hMap) ? trim((string) ($row[2] ?? ($row[4] ?? ($row[5] ?? '')))) : null);
                $phone = (!empty($rawPhone) && $rawPhone !== '-') ? $rawPhone : null;

                $rawEmail = $this->rowVal($row, $hMap, ['email', 'surel'])
                    ?? (empty($hMap) ? trim((string) ($row[3] ?? ($row[5] ?? ($row[6] ?? '')))) : null);
                $email = (!empty($rawEmail) && filter_var($rawEmail, FILTER_VALIDATE_EMAIL)) ? strtolower($rawEmail) : null;

                $payload = [
                    'name'  => $name,
                    'phone' => $phone,
                    'email' => $email,
                ];

                if ($hasCrm) {
                    $rawDate = $this->rowVal($row, $hMap, ['tgl_prospek', 'tgl_awal_prospek', 'tgl_insert', 'tanggal_prospek', 'prospect_date', 'tanggal']);
                    $rawPic  = $this->rowVal($row, $hMap, ['pic_prospek', 'pic', 'pj']);
                    $potRaw  = $this->rowVal($row, $hMap, ['potensi_donasi', 'potensi_dana', 'potensi', 'potential_amount']);

                    $payload['prospect_date']    = $this->parseFlexibleDateString($rawDate, $today);
                    $payload['office_id']        = $this->resolveLookupId($offices, $this->rowVal($row, $hMap, ['kantor_layanan', 'kantor', 'office']), 'name');
                    $payload['pic_id']           = $this->resolveLookupId($picUsers, $rawPic, 'name') ?? $defaultPicId;
                    $payload['fundraiser_id']    = $this->resolveLookupId($fundraisers, $this->rowVal($row, $hMap, ['fundraiser']), 'name');
                    $payload['media_id']         = $this->resolveLookupId($mediaList, $this->rowVal($row, $hMap, ['media', 'media_prospek']), 'name');
                    $payload['method_id']        = $this->resolveLookupId($methodList, $this->rowVal($row, $hMap, ['metode', 'metode_prospek', 'method']), 'name');
                    $payload['type_id']          = $this->resolveLookupId($typeList, $this->rowVal($row, $hMap, ['jenis', 'jenis_prospek', 'type']), 'name');
                    $payload['program_group_id'] = $this->resolveLookupId($groupList, $this->rowVal($row, $hMap, ['rumpun_program', 'rumpun', 'program_group']), 'name');
                    $payload['campaign_id']      = $this->resolveLookupId($campaigns, $this->rowVal($row, $hMap, ['campaign', 'campaign_tujuan', 'program']), 'title');
                    $payload['response_id']      = $this->resolveLookupId($responseList, $this->rowVal($row, $hMap, ['respon', 'respon_terakhir', 'response']), 'name');
                    $payload['segment']          = $this->rowVal($row, $hMap, ['segmen', 'segment']);
                    $payload['potential_amount'] = $potRaw !== null ? $this->parseAmountValue($potRaw, 0) : 0;
                    $payload['address']          = $this->rowVal($row, $hMap, ['alamat', 'address']);
                    $payload['notes']            = $this->rowVal($row, $hMap, ['keterangan', 'keterangan_follow_up', 'catatan', 'notes']);
                    $payload['is_active']        = true;
                }

                Prospect::create($payload);
                $importedCount++;
            }
            DB::commit();

            return redirect()->back()->with('success', "Berhasil mengimpor {$importedCount} {$label}.");
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            \Illuminate\Support\Facades\Log::error("Error importing {$label}: " . $e->getMessage());
            return redirect()->back()->with('error', "Terjadi kesalahan saat memproses file {$label}: " . $e->getMessage());
        }
    }

    public function prospectsList(Request $request)
    {
        $query            = $this->buildProspectsQuery($request, true);
        $totalProspects   = (clone $query)->count();
        $prospects        = $query->latest()->paginate(10)->withQueryString();
        $prospectMedia    = ProspectMedia::orderBy('name')->get();
        $prospectMethods  = ProspectMethod::orderBy('name')->get();
        $prospectTypes    = ProspectType::orderBy('name')->get();
        $prospectResponses= MasterProspectResponse::orderBy('name')->get();
        $programGroups    = ProgramGroup::orderBy('name')->get();
        $programs         = Campaign::where('status', 'approved')->orderBy('title')->get();
        $offices          = Office::orderBy('name')->get();
        $fundraisers      = Fundraiser::orderBy('name')->get();
        $picUsers         = User::whereIn('role', ['admin', 'operator', 'crm_staff', 'field_worker'])->orderBy('name')->get();

        return view('admin.prospects_list', [
            'prospects'         => $prospects,
            'totalProspects'    => $totalProspects,
            'prospectMedia'     => $prospectMedia,
            'prospectMethods'   => $prospectMethods,
            'prospectTypes'     => $prospectTypes,
            'prospectResponses' => $prospectResponses,
            'programGroups'     => $programGroups,
            'programs'          => $programs,
            'offices'           => $offices,
            'fundraisers'       => $fundraisers,
            'picUsers'          => $picUsers,
            'active'            => 'prospects_list',
        ]);
    }

    public function storeProspect(Request $request)
    {
        $this->persistProspectFromRequest($request);
        return redirect()->back()->with('success', 'Data Prospek baru berhasil ditambahkan.');
    }

    public function updateProspect(Request $request, $id)
    {
        $prospect = Prospect::findOrFail($id);
        $this->persistProspectFromRequest($request, $prospect);
        return redirect()->back()->with('success', 'Data Prospek berhasil diperbarui.');
    }

    public function deleteProspect($id)
    {
        $prospect = Prospect::findOrFail($id);
        $prospect->delete();

        return redirect()->back()->with('success', 'Data Prospek berhasil dihapus.');
    }

    public function exportProspects(Request $request)
    {
        $prospects = $this->buildProspectsQuery($request, true)->latest()->get();
        $filename  = 'Data_Prospek_' . date('Y-m-d_H-i') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () use ($prospects) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($file, [
                'No', 'ID Prospek', 'ID Donatur', 'Tgl Prospek', 'Nama Lengkap', 'No HP', 'Email',
                'Kantor Layanan', 'Segmen', 'Fundraiser', 'Media', 'Metode', 'Jenis',
                'Rumpun Program', 'Campaign', 'Respon', 'Keterangan', 'Potensi Donasi', 'PIC Prospek',
            ]);

            foreach ($prospects as $index => $row) {
                $lastResp = $row->latestResponse;
                $donorCode = $row->convertedUser
                    ? ($row->convertedUser->donor_id ?: ('DNR-' . str_pad($row->convertedUser->id, 5, '0', STR_PAD_LEFT)))
                    : '-';
                $tglProspek = $row->prospect_date
                    ? $row->prospect_date->format('Y-m-d')
                    : ($row->created_at ? $row->created_at->format('Y-m-d') : '-');
                $responLabel = $row->masterResponse?->name
                    ?: ($lastResp ? $lastResp->status : 'Belum Diprospek');
                $ketLabel = $row->notes
                    ?: ($lastResp && $lastResp->response ? $lastResp->response : '-');

                fputcsv($file, [
                    $index + 1,
                    $row->id,
                    $donorCode,
                    $tglProspek,
                    $row->name ?: '-',
                    $row->phone ?: '-',
                    $row->email ?: '-',
                    $row->office?->name ?? '-',
                    $row->segment ?: '-',
                    $row->fundraiser?->name ?? '-',
                    $row->media?->name ?? '-',
                    $row->method?->name ?? '-',
                    $row->type?->name ?? '-',
                    $row->programGroup?->name ?? '-',
                    $row->campaign?->title ?? '-',
                    $responLabel,
                    $ketLabel,
                    (string) ((float) ($row->potential_amount ?? 0)),
                    $row->pic?->name ?? '-',
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function downloadProspectsTemplate()
    {
        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="Template_Impor_Prospek.csv"',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM

            fputcsv($file, [
                'Tgl Prospek',
                'Nama Lengkap',
                'No HP',
                'Email',
                'Kantor Layanan',
                'Segmen',
                'Fundraiser',
                'Media',
                'Metode',
                'Jenis',
                'Rumpun Program',
                'Campaign',
                'Respon',
                'Keterangan',
                'Potensi Donasi',
                'PIC Prospek',
            ]);

            fputcsv($file, [
                date('Y-m-d'),
                'Hendra Gunawan',
                '081234567890',
                'hendra.gunawan@example.com',
                'Kantor Pusat',
                'Digital/Web',
                'Muhammad Ali',
                'WhatsApp',
                'Follow Up Chat',
                'Baru',
                'Kemanusiaan',
                'Bantu Gaza Emergency',
                'Tertarik',
                'Sudah kirim profil lembaga via WA',
                '500000',
                'Super Admin',
            ]);

            fputcsv($file, [
                date('Y-m-d'),
                'Maya Indah',
                '089876543210',
                'maya.indah@example.com',
                'Kantor Pusat',
                'Komunitas',
                '',
                'Telepon',
                'Presentasi',
                'Repeat',
                'Pendidikan',
                'Wakaf Al-Quran Pelosok',
                'Minta Waktu',
                'Follow up ulang pekan depan',
                '1000000',
                'Super Admin',
            ]);

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function importProspects(Request $request)
    {
        return $this->importProspectsFromFile($request, 'data prospek');
    }

    public function potentialDonors(Request $request)
    {
        $query               = $this->buildProspectsQuery($request, true);
        $totalPotentialCount = (clone $query)->count();
        $potentialDonors     = $query->latest()->paginate(10)->withQueryString();
        $prospectMedia       = ProspectMedia::orderBy('name')->get();
        $prospectMethods     = ProspectMethod::orderBy('name')->get();
        $prospectTypes       = ProspectType::orderBy('name')->get();
        $prospectResponses   = MasterProspectResponse::orderBy('name')->get();
        $programGroups       = ProgramGroup::orderBy('name')->get();
        $programs            = Campaign::where('status', 'approved')->orderBy('title')->get();
        $offices             = Office::orderBy('name')->get();
        $fundraisers         = Fundraiser::orderBy('name')->get();
        $picUsers            = User::whereIn('role', ['admin', 'operator', 'crm_staff', 'field_worker'])->orderBy('name')->get();

        return view('admin.potential_donors', [
            'potentialDonors'     => $potentialDonors,
            'totalPotentialCount' => $totalPotentialCount,
            'prospectMedia'       => $prospectMedia,
            'prospectMethods'     => $prospectMethods,
            'prospectTypes'       => $prospectTypes,
            'prospectResponses'   => $prospectResponses,
            'programGroups'       => $programGroups,
            'programs'            => $programs,
            'offices'             => $offices,
            'fundraisers'         => $fundraisers,
            'picUsers'            => $picUsers,
            'active'              => 'potential_donors',
        ]);
    }

    public function storePotentialDonor(Request $request)
    {
        $this->persistProspectFromRequest($request);
        return redirect()->back()->with('success', 'Calon Donatur baru berhasil ditambahkan.');
    }

    public function updatePotentialDonor(Request $request, $id)
    {
        $prospect = Prospect::findOrFail($id);
        $this->persistProspectFromRequest($request, $prospect);
        return redirect()->back()->with('success', 'Data Calon Donatur berhasil diperbarui.');
    }

    public function deletePotentialDonor($id)
    {
        $prospect = Prospect::findOrFail($id);
        $prospect->delete();

        return redirect()->back()->with('success', 'Data Calon Donatur berhasil dihapus.');
    }

    public function setAsDonor($id)
    {
        $prospect = Prospect::findOrFail($id);
        $hasCrm = $this->prospectsHasCrmColumns();

        if ($hasCrm && $prospect->converted_user_id && User::where('id', $prospect->converted_user_id)->exists()) {
            return redirect()->back()->with('success', "{$prospect->name} sudah terdaftar sebagai Donatur Resmi.");
        }

        DB::beginTransaction();
        try {
            $existingUser = User::where('role', 'user')
                ->where(function ($q) use ($prospect) {
                    if (!empty($prospect->email)) {
                        $q->where('email', strtolower(trim($prospect->email)));
                    }
                    if (!empty($prospect->phone)) {
                        if (!empty($prospect->email)) {
                            $q->orWhere('phone', trim($prospect->phone));
                        } else {
                            $q->where('phone', trim($prospect->phone));
                        }
                    }
                })
                ->first();

            if (!$existingUser) {
                $candidateEmail = !empty($prospect->email) ? strtolower(trim($prospect->email)) : null;
                if (!$candidateEmail || User::where('email', $candidateEmail)->exists()) {
                    $candidateEmail = 'donor_' . $prospect->id . '_' . time() . '_' . rand(100, 999) . '@donor.local';
                }

                $existingUser = User::create([
                    'name'                   => $prospect->name,
                    'email'                  => $candidateEmail,
                    'password'               => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(16)),
                    'role'                   => 'user',
                    'phone'                  => $prospect->phone ?: null,
                    'address'                => $hasCrm ? $prospect->address : null,
                    'office_id'              => $hasCrm ? $prospect->office_id : null,
                    'pic_prospect_id'        => $hasCrm ? $prospect->pic_id : null,
                    'last_prospect_media_id' => $hasCrm ? $prospect->media_id : null,
                    'prospect_date'          => $hasCrm && $prospect->prospect_date ? $prospect->prospect_date : now()->toDateString(),
                    'segment'                => ($hasCrm && $prospect->segment) ? $prospect->segment : 'Digital/Web',
                    'rfm_alltime'            => 'Recent Donors',
                ]);
            }

            if ($hasCrm) {
                $prospect->update([
                    'converted_user_id' => $existingUser->id,
                    'converted_at'      => now(),
                ]);
            }

            DB::commit();
            return redirect()->back()->with('success', "Status calon donatur {$prospect->name} berhasil diubah menjadi Donatur Resmi.");
        } catch (\Throwable $e) {
            DB::rollBack();
            \Illuminate\Support\Facades\Log::error("Gagal set donatur prospek {$id}: " . $e->getMessage());
            return redirect()->back()->with('error', 'Gagal mengonversi calon donatur: ' . $e->getMessage());
        }
    }

    public function exportPotentialDonors(Request $request)
    {
        $prospects = $this->buildProspectsQuery($request, true)->latest()->get();
        $filename  = 'Data_Calon_Donatur_' . date('Y-m-d_H-i') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () use ($prospects) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($file, [
                'No', 'ID Calon Donatur', 'Nama Lengkap/Mitra', 'Tgl Insert', 'No HP', 'Email',
                'Nama PIC', 'Alamat', 'Keterangan', 'Tgl Awal Prospek', 'PIC Prospek', 'Donatur',
                'Tgl Set Donatur', 'Tgl Prospek Terakhir', 'Media Prospek Terakhir', 'Respon Prospek Terakhir',
                'Potensi Prospek Terakhir', 'Metode Prospek Terakhir', 'Rumpun Program Prospek Terakhir',
                'Campaign Prospek Terakhir', 'Ket Prospek Terakhir',
            ]);

            foreach ($prospects as $index => $row) {
                $lastResp = $row->latestResponse;
                $lastProspekDate = $lastResp && $lastResp->created_at
                    ? $lastResp->created_at->format('Y-m-d H:i:s')
                    : '-';
                fputcsv($file, [
                    $index + 1,
                    $row->id,
                    $row->name,
                    $row->created_at ? $row->created_at->format('Y-m-d H:i:s') : '',
                    $row->phone ?: '-',
                    $row->email ?: '-',
                    $row->pic?->name ?? '-',
                    $row->address ?: '-',
                    $row->notes ?: '-',
                    $row->prospect_date ? $row->prospect_date->format('Y-m-d') : ($row->created_at ? $row->created_at->format('Y-m-d') : '-'),
                    $row->pic?->name ?? '-',
                    $row->converted_user_id ? 'y' : 'n',
                    $row->converted_at ? $row->converted_at->format('Y-m-d H:i:s') : '-',
                    $lastProspekDate,
                    $row->media?->name ?? '-',
                    $row->masterResponse?->name ?: ($lastResp ? $lastResp->status : 'Belum Diprospek'),
                    (string) ((float) ($row->potential_amount ?? 0)),
                    $row->method?->name ?? '-',
                    $row->programGroup?->name ?? '-',
                    $row->campaign?->title ?? '-',
                    $lastResp && $lastResp->response ? $lastResp->response : ($row->notes ?: '-'),
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function downloadPotentialDonorsTemplate()
    {
        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="Template_Impor_Calon_Donatur.csv"',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM

            fputcsv($file, [
                'Tgl Prospek',
                'Nama Lengkap / Mitra',
                'No HP / WhatsApp',
                'Email',
                'Kantor Layanan',
                'PIC Prospek',
                'Media',
                'Metode',
                'Campaign',
                'Respon',
                'Potensi Donasi',
                'Alamat',
                'Keterangan',
            ]);

            fputcsv($file, [
                date('Y-m-d'),
                'PT Berkah Bersama',
                '081234567890',
                'kontak@berkahbersama.com',
                'Kantor Pusat',
                'Super Admin',
                'WhatsApp',
                'Presentasi CSR',
                'Bantu Gaza Emergency',
                'Tertarik',
                '10000000',
                'Jl. Jendral Sudirman Kav 10, Jakarta',
                'Tertarik kolaborasi program kemanusiaan',
            ]);

            fputcsv($file, [
                date('Y-m-d'),
                'dr. Bambang Irawan',
                '085712345678',
                'bambang.irawan@example.com',
                'Kantor Pusat',
                'Super Admin',
                'Telepon',
                'Silaturahmi',
                'Wakaf Al-Quran Pelosok',
                'Minta Proposal',
                '2500000',
                'Jl. Dago No. 22, Bandung',
                'Kirimkan proposal resmi via WhatsApp',
            ]);

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function importPotentialDonors(Request $request)
    {
        return $this->importProspectsFromFile($request, 'data calon donatur');
    }

    public function transactionsDashboard(Request $request)
    {
        $query = Donation::where('payment_status', 'Success');

        if ($request->filled('start_date')) {
            $query->whereDate('donation_date', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('donation_date', '<=', $request->end_date);
        }
        if ($request->filled('program_id')) {
            $query->where('campaign_id', $request->program_id);
        }

        $totalCapaian          = (float)(clone $query)->sum('amount');
        $totalDonorsCount      = $this->countUniqueDonorsFromQuery($query);
        $totalTransactionsCount= (clone $query)->count();
        $averageDonation       = $totalTransactionsCount > 0 ? round($totalCapaian / $totalTransactionsCount) : 0;

        $programGroups = ProgramGroup::orderBy('name')->get();
        $programs      = Campaign::where('status', 'approved')->orderBy('title')->get();
        $offices       = Office::orderBy('name')->get();
        $donors        = User::where('role', 'user')->orderBy('name')->take(50)->get();

        // 1. Chart Per Tanggal
        $allDonationsForCharts = (clone $query)->get();

        $byDate = $allDonationsForCharts->groupBy(function($d) {
            return $d->donation_date ? \Carbon\Carbon::parse($d->donation_date)->format('Y-m-d') : ($d->created_at ? $d->created_at->format('Y-m-d') : date('Y-m-d'));
        })->sortKeys();
        $chartDates = $byDate->keys()->toArray();
        $chartDateValues = $byDate->map(fn($group) => (float)$group->sum('amount'))->values()->toArray();

        // 2. Chart Per Bulan
        $byMonth = $allDonationsForCharts->groupBy(function($d) {
            return $d->donation_date ? \Carbon\Carbon::parse($d->donation_date)->format('Y-m') : ($d->created_at ? $d->created_at->format('Y-m') : date('Y-m'));
        })->sortKeys();
        $chartMonths = $byMonth->keys()->map(fn($ym) => \Carbon\Carbon::createFromFormat('Y-m', $ym)->translatedFormat('M Y'))->toArray();
        $chartMonthValues = $byMonth->map(fn($group) => (float)$group->sum('amount'))->values()->toArray();

        // 3. Chart Per Hari
        $daysMap = ['Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'];
        $dayOrder = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
        $byDay = $allDonationsForCharts->groupBy(function($d) use ($daysMap) {
            $date = $d->donation_date ? \Carbon\Carbon::parse($d->donation_date) : ($d->created_at ? \Carbon\Carbon::parse($d->created_at) : null);
            $eng = $date ? $date->format('l') : 'Sunday';
            return $daysMap[$eng] ?? 'Minggu';
        });
        $chartDays = $dayOrder;
        $chartDayValues = [];
        foreach ($dayOrder as $indoDay) {
            $chartDayValues[] = (float)($byDay->has($indoDay) ? $byDay->get($indoDay)->sum('amount') : 0);
        }

        // 4. Chart Per Jam
        $byHour = $allDonationsForCharts->groupBy(function($d) {
            $date = $d->donation_date ? \Carbon\Carbon::parse($d->donation_date) : ($d->created_at ? \Carbon\Carbon::parse($d->created_at) : null);
            return $date ? (int)$date->format('G') : 0;
        });
        $chartHours = range(0, 23);
        $chartHourValues = array_map(fn($h) => (float)($byHour->has($h) ? $byHour->get($h)->sum('amount') : 0), $chartHours);

        // 5. Chart Per Rumpun Program
        $byRumpun = (clone $query)
            ->join('campaigns', 'donations.campaign_id', '=', 'campaigns.id')
            ->leftJoin('program_groups', 'campaigns.group_id', '=', 'program_groups.id')
            ->selectRaw("COALESCE(program_groups.name, campaigns.category, 'Lainnya') as r_name, SUM(donations.amount) as total")
            ->groupBy('r_name')
            ->orderByDesc('total')
            ->get();
        $chartRumpunLabels = $byRumpun->pluck('r_name')->toArray();
        $chartRumpunValues = $byRumpun->pluck('total')->map(fn($v) => (float)$v)->toArray();

        // 6. Chart Per Program
        $byProgram = (clone $query)
            ->join('campaigns', 'donations.campaign_id', '=', 'campaigns.id')
            ->selectRaw("campaigns.title as p_title, SUM(donations.amount) as total")
            ->groupBy('p_title')
            ->orderByDesc('total')
            ->take(15)
            ->get();
        $chartProgramLabels = $byProgram->pluck('p_title')->toArray();
        $chartProgramValues = $byProgram->pluck('total')->map(fn($v) => (float)$v)->toArray();

        // 7. Chart Per Kantor
        $byOffice = (clone $query)
            ->leftJoin('users', 'donations.user_id', '=', 'users.id')
            ->leftJoin('offices', 'users.office_id', '=', 'offices.id')
            ->selectRaw("COALESCE(offices.name, 'Kantor Pusat') as ofc_name, SUM(donations.amount) as total")
            ->groupBy('ofc_name')
            ->orderByDesc('total')
            ->get();
        $chartOfficeLabels = $byOffice->pluck('ofc_name')->toArray();
        $chartOfficeValues = $byOffice->pluck('total')->map(fn($v) => (float)$v)->toArray();

        // 8. Chart Per PIC Prospek
        $byPic = (clone $query)
            ->leftJoin('users as donor', 'donations.user_id', '=', 'donor.id')
            ->leftJoin('users as pic', 'donor.pic_prospect_id', '=', 'pic.id')
            ->selectRaw("COALESCE(pic.name, 'Digital Marketing') as pic_name, SUM(donations.amount) as total")
            ->groupBy('pic_name')
            ->orderByDesc('total')
            ->get();
        $chartPicLabels = $byPic->pluck('pic_name')->toArray();
        $chartPicValues = $byPic->pluck('total')->map(fn($v) => (float)$v)->toArray();

        // 9. Chart Distribusi Via Bayar (PIE CHART)
        $byVia = (clone $query)
            ->leftJoin('payment_via', 'donations.payment_via_id', '=', 'payment_via.id')
            ->selectRaw("COALESCE(payment_via.name, donations.payment_method, 'Lainnya') as via_name, COUNT(*) as cnt, SUM(donations.amount) as total")
            ->groupBy('via_name')
            ->orderByDesc('total')
            ->get();
        $chartViaBayarData = [];
        $totalViaAmount = $byVia->sum('total') ?: 1;
        foreach ($byVia as $item) {
            $chartViaBayarData[] = [
                'name' => $item->via_name,
                'y'    => round(((float)$item->total / $totalViaAmount) * 100, 1),
            ];
        }

        // 10. Chart Distribusi Channel Donasi (PIE CHART)
        $byChannel = (clone $query)
            ->leftJoin('users', 'donations.user_id', '=', 'users.id')
            ->selectRaw("COALESCE(users.source_info, 'WEB') as ch_name, COUNT(*) as cnt, SUM(donations.amount) as total")
            ->groupBy('ch_name')
            ->orderByDesc('total')
            ->get();
        $chartChannelData = [];
        $totalChAmount = $byChannel->sum('total') ?: 1;
        foreach ($byChannel as $item) {
            $chartChannelData[] = [
                'name' => $item->ch_name,
                'y'    => round(((float)$item->total / $totalChAmount) * 100, 1),
            ];
        }

        // Top 20 Donatur Base On Kontribusi Donasi
        $topDonorsQuery = (clone $query)
            ->selectRaw("
                COALESCE(donor_name, 'Hamba Allah') as name,
                user_id,
                SUM(amount) as total_amount,
                COUNT(*) as total_trx
            ")
            ->groupBy('donor_name', 'user_id')
            ->orderByDesc('total_amount')
            ->take(20)
            ->get();

        $topDonorsList = [];
        $grandTotal = $totalCapaian > 0 ? $totalCapaian : 1;
        foreach ($topDonorsQuery as $td) {
            $user = $td->user_id ? User::with(['office', 'picProspect'])->find($td->user_id) : null;
            $topDonorsList[] = [
                'name'       => $td->name,
                'id_donatur' => $user ? ($user->donor_id ?: ('DNR-' . str_pad($user->id, 5, '0', STR_PAD_LEFT))) : '-',
                'office'     => $user && $user->office ? $user->office->name : 'Kantor Pusat',
                'segment'    => $user && $user->segment ? $user->segment : 'Digital/Web',
                'profile'    => 'Baru',
                'pic'        => $user && $user->picProspect ? $user->picProspect->name : 'Digital Marketing',
                'amount'     => (float)$td->total_amount,
                'percent'    => number_format(((float)$td->total_amount / $grandTotal) * 100, 2) . '%',
            ];
        }

        // Resume Capaian PIC Prospek
        $resumePicList = [];
        foreach ($byPic as $item) {
            $resumePicList[] = [
                'name'    => $item->pic_name,
                'amount'  => (float)$item->total,
                'percent' => number_format(((float)$item->total / $grandTotal) * 100, 2) . '%',
            ];
        }

        // Resume Capaian Per Kantor
        $resumeOfficeList = [];
        foreach ($byOffice as $item) {
            $resumeOfficeList[] = [
                'name'    => $item->ofc_name,
                'amount'  => (float)$item->total,
                'percent' => number_format(((float)$item->total / $grandTotal) * 100, 2) . '%',
            ];
        }

        return view('admin.transactions_dashboard', [
            'totalCapaian'           => $totalCapaian,
            'totalDonorsCount'       => $totalDonorsCount,
            'totalTransactionsCount' => $totalTransactionsCount,
            'averageDonation'        => $averageDonation,
            'programGroups'          => $programGroups,
            'programs'               => $programs,
            'offices'                => $offices,
            'picUsers'               => User::whereIn('role', ['admin', 'operator', 'crm_staff', 'field_worker'])->orderBy('name')->get(),
            'donors'                 => $donors,
            'topDonorsList'          => $topDonorsList,
            'resumePicList'          => $resumePicList,
            'resumeOfficeList'       => $resumeOfficeList,
            'chartDates'             => $chartDates,
            'chartDateValues'        => $chartDateValues,
            'chartMonths'            => $chartMonths,
            'chartMonthValues'       => $chartMonthValues,
            'chartDays'              => $chartDays,
            'chartDayValues'         => $chartDayValues,
            'chartHours'             => $chartHours,
            'chartHourValues'        => $chartHourValues,
            'chartRumpunLabels'      => $chartRumpunLabels,
            'chartRumpunValues'      => $chartRumpunValues,
            'chartProgramLabels'     => $chartProgramLabels,
            'chartProgramValues'     => $chartProgramValues,
            'chartOfficeLabels'      => $chartOfficeLabels,
            'chartOfficeValues'      => $chartOfficeValues,
            'chartPicLabels'         => $chartPicLabels,
            'chartPicValues'         => $chartPicValues,
            'chartViaBayarData'      => $chartViaBayarData,
            'chartChannelData'       => $chartChannelData,
            'active'                 => 'transactions_dashboard',
        ]);
    }

    public function donorsDashboard(Request $request)
    {
        $totalDonorsAll       = $this->realDonorsBaseQuery()->count();
        $maleDonors           = $this->realDonorsBaseQuery()->where('gender', 'L')->count();
        $femaleDonors         = $this->realDonorsBaseQuery()->where('gender', 'P')->count();
        $unknownGenderDonors  = $this->realDonorsBaseQuery()->where(function($q) {
            $q->whereNull('gender')->orWhereNotIn('gender', ['L', 'P']);
        })->count();

        $thAktifFreq = (int) \App\Models\Harpa\HarpaSetting::get('threshold_aktif_min_freq', 1);
        $thLoyalFreq = (int) \App\Models\Harpa\HarpaSetting::get('threshold_loyal_min_freq', 3);

        $offices    = Office::orderBy('name')->get();
        $segments   = ['Digital/Web', 'Retail WA', 'Cash', 'Sekolah', 'Perusahaan', 'Community'];
        $profiles   = ['Baru', 'Aktif', 'Lama'];
        $categories = ['BARU', 'AKTIF', 'LOYAL'];
        $donorBadges = DonorBadge::activeOrdered();
        $badges     = $donorBadges->pluck('name')->values()->all();

        $totalSegCount = $totalDonorsAll ?: 1;

        // Chart 1: Distribusi Segmen
        $bySegment = User::where('role', 'user')
            ->selectRaw("COALESCE(segment, 'Umum') as seg_name, COUNT(*) as cnt")
            ->groupBy('seg_name')
            ->orderByDesc('cnt')
            ->get();
        $chartSegmenData = [];
        foreach ($bySegment as $s) {
            $chartSegmenData[] = [
                'name' => $s->seg_name,
                'y'    => round(($s->cnt / $totalSegCount) * 100, 1),
            ];
        }

        // Chart 2: Distribusi Profil
        $byProfile = User::where('role', 'user')
            ->selectRaw("COALESCE(rfm_alltime, 'Baru') as prof_name, COUNT(*) as cnt")
            ->groupBy('prof_name')
            ->orderByDesc('cnt')
            ->get();
        $chartProfilData = [];
        foreach ($byProfile as $p) {
            $chartProfilData[] = [
                'name' => $p->prof_name,
                'y'    => round(($p->cnt / $totalSegCount) * 100, 1),
            ];
        }

        // Chart 3: Distribusi Jenis Kelamin
        $chartGenderData = [
            ['name' => 'Laki-laki', 'y' => round(($maleDonors / $totalSegCount) * 100, 1), 'color' => '#10b981'],
            ['name' => 'Perempuan', 'y' => round(($femaleDonors / $totalSegCount) * 100, 1), 'color' => '#facc15'],
            ['name' => 'Belum Diketahui', 'y' => round(($unknownGenderDonors / $totalSegCount) * 100, 1), 'color' => '#38bdf8'],
        ];

        // Chart 4: Distribusi Contact
        $hpAndEmail = User::where('role', 'user')->whereNotNull('phone')->where('phone', '!=', '')->whereNotNull('email')->where('email', 'not like', '%@donor.local')->count();
        $hpOnly = User::where('role', 'user')->whereNotNull('phone')->where('phone', '!=', '')->where(function($q) { $q->whereNull('email')->orWhere('email', 'like', '%@donor.local'); })->count();
        $emailOnly = User::where('role', 'user')->where(function($q) { $q->whereNull('phone')->orWhere('phone', ''); })->whereNotNull('email')->where('email', 'not like', '%@donor.local')->count();
        $noneContact = User::where('role', 'user')->where(function($q) { $q->whereNull('phone')->orWhere('phone', ''); })->where(function($q) { $q->whereNull('email')->orWhere('email', 'like', '%@donor.local'); })->count();

        $chartContactData = [
            ['name' => 'Hanya No HP', 'y' => round(($hpOnly / $totalSegCount) * 100, 1), 'color' => '#38bdf8'],
            ['name' => 'No HP dan Email', 'y' => round(($hpAndEmail / $totalSegCount) * 100, 1), 'color' => '#facc15'],
            ['name' => 'Hanya Email', 'y' => round(($emailOnly / $totalSegCount) * 100, 1), 'color' => '#10b981'],
            ['name' => 'Tanpa No HP dan Email', 'y' => round(($noneContact / $totalSegCount) * 100, 1), 'color' => '#f43f5e'],
        ];

        // Chart 5: Distribusi Donasi
        $pernahDonasi = User::where('role', 'user')->has('donations')->count();
        $belumDonasi = max(0, $totalDonorsAll - $pernahDonasi);
        $chartDonasiData = [
            ['name' => 'Pernah Donasi', 'y' => round(($pernahDonasi / $totalSegCount) * 100, 1), 'color' => '#10b981'],
            ['name' => 'Belum Pernah Donasi', 'y' => round(($belumDonasi / $totalSegCount) * 100, 1), 'color' => '#38bdf8'],
        ];

        // Chart 6: Distribusi Prospek
        $diprospek = User::where('role', 'user')->whereNotNull('prospect_date')->count();
        $belumDiprospek = max(0, $totalDonorsAll - $diprospek);
        $chartProspekData = [
            ['name' => 'Pernah Diprospek', 'y' => round(($diprospek / $totalSegCount) * 100, 1), 'color' => '#10b981'],
            ['name' => 'Belum Pernah Diprospek', 'y' => round(($belumDiprospek / $totalSegCount) * 100, 1), 'color' => '#38bdf8'],
        ];

        // Chart 7: Total Data Berdasarkan Kantor
        $donorsByOffice = User::where('users.role', 'user')
            ->leftJoin('offices', 'users.office_id', '=', 'offices.id')
            ->selectRaw("COALESCE(offices.name, 'Kantor Pusat') as ofc_name, COUNT(*) as cnt")
            ->groupBy('ofc_name')
            ->orderByDesc('cnt')
            ->get();
        $chartDonorsOfficeLabels = $donorsByOffice->pluck('ofc_name')->toArray();
        $chartDonorsOfficeValues = $donorsByOffice->pluck('cnt')->toArray();

        // Chart 8: Total Data Berdasarkan PIC Prospek
        $donorsByPic = User::where('users.role', 'user')
            ->leftJoin('users as pic', 'users.pic_prospect_id', '=', 'pic.id')
            ->selectRaw("COALESCE(pic.name, 'Digital Marketing') as pic_name, COUNT(*) as cnt")
            ->groupBy('pic_name')
            ->orderByDesc('cnt')
            ->get();
        $chartDonorsPicLabels = $donorsByPic->pluck('pic_name')->toArray();
        $chartDonorsPicValues = $donorsByPic->pluck('cnt')->toArray();

        // Resume Donatur By Kantor
        $resumeDonorsOffice = [];
        foreach ($donorsByOffice as $o) {
            $resumeDonorsOffice[] = [
                'name'    => $o->ofc_name,
                'count'   => $o->cnt,
                'percent' => number_format(($o->cnt / $totalSegCount) * 100, 2) . '%',
            ];
        }

        // Resume Donatur By PIC Prospek
        $resumeDonorsPic = [];
        foreach ($donorsByPic as $p) {
            $resumeDonorsPic[] = [
                'name'    => $p->pic_name,
                'count'   => $p->cnt,
                'percent' => number_format(($p->cnt / $totalSegCount) * 100, 2) . '%',
            ];
        }

        // Top 20 Donatur Base On Kontribusi Donasi (All Time Donation)
        $topDonorsQuery = $this->realDonorsBaseQuery()
            ->withCount(['donations as success_donations_count' => function ($q) {
                $q->where('payment_status', 'Success');
            }])
            ->withSum(['donations as total_donated' => function($q) {
                $q->where('payment_status', 'Success');
            }], 'amount')
            ->with(['office', 'picProspect']);

        if ($request->filled('office_id')) {
            $topDonorsQuery->where('office_id', $request->office_id);
        }
        if ($request->filled('badge') && $request->badge !== 'All') {
            DonorBadge::applyFilterToDonorsQuery($topDonorsQuery, $request->badge);
        }

        $topDonorsAllTimeRaw = $topDonorsQuery
            ->orderByDesc('total_donated')
            ->take(20)
            ->get();

        $grandAllDonation = Donation::where('payment_status', 'Success')->sum('amount') ?: 1;
        $topDonorsAllTime = [];
        foreach ($topDonorsAllTimeRaw as $d) {
            $amt = (float)($d->total_donated ?? 0);
            $cnt = (int)($d->success_donations_count ?? 0);
            $resolvedBadge = DonorBadge::resolveForStats($amt, $cnt, $donorBadges);
            $topDonorsAllTime[] = [
                'name'          => $d->name,
                'id_donatur'    => $d->donor_id ?: ('DNR-' . str_pad($d->id, 5, '0', STR_PAD_LEFT)),
                'office'        => $d->office ? $d->office->name : 'Kantor Pusat',
                'segment'       => $d->segment ?: 'Digital/Web',
                'category'      => $cnt >= $thLoyalFreq ? 'LOYAL' : ($cnt >= $thAktifFreq ? 'AKTIF' : 'BARU'),
                'badge'         => $resolvedBadge ? $resolvedBadge->name : '-',
                'badge_icon'    => $resolvedBadge?->icon ?? 'fa-solid fa-medal',
                'badge_classes' => $resolvedBadge?->pillClasses() ?? 'bg-slate-100 text-slate-700 border-slate-200',
                'pic'           => $d->picProspect ? $d->picProspect->name : 'Digital Marketing',
                'amount'        => $amt,
                'percent'       => number_format(($amt / $grandAllDonation) * 100, 2) . '%',
            ];
        }

        return view('admin.donors_dashboard', [
            'totalDonorsAll'          => $totalDonorsAll,
            'maleDonors'              => $maleDonors,
            'femaleDonors'            => $femaleDonors,
            'unknownGenderDonors'     => $unknownGenderDonors,
            'offices'                 => $offices,
            'segments'                => $segments,
            'profiles'                => $profiles,
            'categories'              => $categories,
            'badges'                  => $badges,
            'resumeDonorsOffice'      => $resumeDonorsOffice,
            'resumeDonorsPic'         => $resumeDonorsPic,
            'topDonorsAllTime'        => $topDonorsAllTime,
            'chartSegmenData'         => $chartSegmenData,
            'chartProfilData'         => $chartProfilData,
            'chartGenderData'         => $chartGenderData,
            'chartContactData'        => $chartContactData,
            'chartDonasiData'         => $chartDonasiData,
            'chartProspekData'        => $chartProspekData,
            'chartDonorsOfficeLabels' => $chartDonorsOfficeLabels,
            'chartDonorsOfficeValues' => $chartDonorsOfficeValues,
            'chartDonorsPicLabels'    => $chartDonorsPicLabels,
            'chartDonorsPicValues'    => $chartDonorsPicValues,
            'active'                  => 'donors_dashboard',
        ]);
    }

    public function prospectsDashboard(Request $request)
    {
        $hasCrm = $this->prospectsHasCrmColumns();
        $allProspects = $this->buildProspectsQuery($request, true)->get();
        $totalAllProspects = $allProspects->count();

        // Preload donor lookup maps in 1 query (avoids N+1 queries inside loops)
        $donorUsers = User::where('role', 'user')
            ->select('id', 'donor_id', 'email', 'phone', 'office_id', 'segment', 'rfm_alltime', 'pic_prospect_id')
            ->with(['office', 'picProspect'])
            ->get();
        $donorsById    = $donorUsers->keyBy('id');
        $donorsByEmail = [];
        $donorsByPhone = [];
        foreach ($donorUsers as $du) {
            if (!empty($du->email)) {
                $donorsByEmail[strtolower($du->email)] = $du;
            }
            if (!empty($du->phone)) {
                $donorsByPhone[$du->phone] = $du;
            }
        }

        $resolveDonorUser = function ($p) use ($hasCrm, $donorsById, $donorsByEmail, $donorsByPhone) {
            if ($hasCrm && !empty($p->converted_user_id) && $donorsById->has($p->converted_user_id)) {
                return $donorsById->get($p->converted_user_id);
            }
            if (!empty($p->email) && isset($donorsByEmail[strtolower($p->email)])) {
                return $donorsByEmail[strtolower($p->email)];
            }
            if (!empty($p->phone) && isset($donorsByPhone[$p->phone])) {
                return $donorsByPhone[$p->phone];
            }
            return null;
        };

        $convertedList = collect();
        $calonList = collect();
        foreach ($allProspects as $p) {
            $matchedUser = $resolveDonorUser($p);
            if ($matchedUser || ($hasCrm && !empty($p->converted_user_id))) {
                $convertedList->push(['prospect' => $p, 'user' => $matchedUser]);
            } else {
                $calonList->push($p);
            }
        }

        $prospectDonors      = $convertedList->count();
        $prospectCalonDonors = $calonList->count();
        $totalPotensiDana    = $hasCrm ? (float) $allProspects->sum(fn($p) => (float) ($p->potential_amount ?? 0)) : 0.0;

        $prospectMedia     = ProspectMedia::orderBy('name')->get();
        $prospectResponses = MasterProspectResponse::orderBy('name')->get();
        $prospectMethods   = ProspectMethod::orderBy('name')->get();
        $prospectTypes     = ProspectType::orderBy('name')->get();
        $programGroups     = ProgramGroup::orderBy('name')->get();
        $programs          = Campaign::where('status', 'approved')->orderBy('title')->get();
        $offices           = Office::orderBy('name')->get();
        $picUsers          = User::whereIn('role', ['admin', 'operator', 'crm_staff', 'field_worker'])->orderBy('name')->get();

        // 1 & 2. Chart Prospek Per Tanggal (Potensi & Total)
        $byDate = $allProspects->groupBy(function ($p) use ($hasCrm) {
            if ($hasCrm && $p->prospect_date) {
                return $p->prospect_date->format('Y-m-d');
            }
            return $p->created_at ? $p->created_at->format('Y-m-d') : date('Y-m-d');
        })->sortKeys();

        $chartProspekDates         = $byDate->keys()->toArray();
        $chartProspekCounts        = $byDate->map(fn($group) => $group->count())->values()->toArray();
        $chartProspekPotensiValues = $byDate->map(fn($group) => $hasCrm ? round((float) $group->sum('potential_amount'), 2) : 0)->values()->toArray();

        $palette = ['#38bdf8', '#10b981', '#f59e0b', '#ec4899', '#8b5cf6', '#06b6d4', '#f43f5e'];
        $buildRealPie = function (callable $labelResolver) use ($allProspects, $totalAllProspects, $palette) {
            if ($totalAllProspects === 0) {
                return [];
            }
            $grouped = $allProspects->groupBy($labelResolver)->sortByDesc->count();
            $out = [];
            $i = 0;
            foreach ($grouped as $label => $items) {
                $out[] = [
                    'name'  => $label ?: 'Belum Diisi',
                    'y'     => round(($items->count() / $totalAllProspects) * 100, 1),
                    'color' => $palette[$i % count($palette)],
                ];
                $i++;
            }
            return $out;
        };

        if ($totalAllProspects === 0) {
            $chartDistribusiTargetData     = [];
            $chartRespData                 = [];
            $chartDistribusiMediaData      = [];
            $chartDistribusiMetodeData     = [];
            $chartDistribusiJenisData      = [];
            $chartDistribusiFundraiserData = [];
            $chartDistribusiRumpunData     = [];
            $chartDistribusiCampaignData   = [];
        } else {
            $chartDistribusiTargetData = [
                ['name' => 'Calon Donatur', 'y' => round(($prospectCalonDonors / $totalAllProspects) * 100, 1), 'color' => '#38bdf8'],
                ['name' => 'Donatur Resmi', 'y' => round(($prospectDonors / $totalAllProspects) * 100, 1), 'color' => '#10b981'],
            ];

            $chartRespData = $buildRealPie(function ($p) use ($hasCrm) {
                if ($hasCrm && $p->masterResponse?->name) {
                    return $p->masterResponse->name;
                }
                return $p->latestResponse?->status ?: 'Belum Diprospek';
            });

            $chartDistribusiMediaData      = $buildRealPie(fn($p) => $hasCrm ? ($p->media?->name ?: 'Belum Diisi') : 'Belum Diisi');
            $chartDistribusiMetodeData     = $buildRealPie(fn($p) => $hasCrm ? ($p->method?->name ?: 'Belum Diisi') : 'Belum Diisi');
            $chartDistribusiJenisData      = $buildRealPie(fn($p) => $hasCrm ? ($p->type?->name ?: 'Belum Diisi') : 'Belum Diisi');
            $chartDistribusiFundraiserData = $buildRealPie(fn($p) => $hasCrm ? ($p->fundraiser?->name ?: 'Belum Diisi') : 'Belum Diisi');
            $chartDistribusiRumpunData     = $buildRealPie(fn($p) => $hasCrm ? ($p->programGroup?->name ?: 'Belum Diisi') : 'Belum Diisi');
            $chartDistribusiCampaignData   = $buildRealPie(fn($p) => $hasCrm ? ($p->campaign?->title ?: 'Belum Diisi') : 'Belum Diisi');
        }

        // 11. Chart & Resume Prospek by Real PIC
        $picGroups = $allProspects->groupBy(fn($p) => ($hasCrm && $p->pic?->name) ? $p->pic->name : 'Belum Ada PIC')
            ->sortByDesc->count();
        $chartPicCategories = [];
        $chartPicValues     = [];
        $resumeProspekPic   = [];
        foreach ($picGroups as $picName => $items) {
            $cnt = $items->count();
            $pot = $hasCrm ? (float) $items->sum('potential_amount') : 0.0;
            $chartPicCategories[] = $picName;
            $chartPicValues[]     = $cnt;
            $resumeProspekPic[]   = ['name' => $picName, 'total' => $cnt, 'potensi' => $pot];
        }

        // 12. Chart & Resume Prospek by Real Kantor Layanan
        $officeGroups = $allProspects->groupBy(fn($p) => ($hasCrm && $p->office?->name) ? $p->office->name : 'Belum Ditentukan')
            ->sortByDesc->count();
        $chartOfficeCategories = [];
        $chartOfficeValues     = [];
        $resumeProspekOffice   = [];
        foreach ($officeGroups as $officeName => $items) {
            $cnt = $items->count();
            $pot = $hasCrm ? (float) $items->sum('potential_amount') : 0.0;
            $chartOfficeCategories[] = $officeName;
            $chartOfficeValues[]     = $cnt;
            $resumeProspekOffice[]   = ['name' => $officeName, 'total' => $cnt, 'potensi' => $pot];
        }

        // Top 20 Converted Donors sorted by Potensi Dana DESC
        $topProspekDonors = $convertedList
            ->sortByDesc(fn($pair) => $hasCrm ? (float) ($pair['prospect']->potential_amount ?? 0) : $pair['prospect']->responses->count())
            ->take(20)
            ->values()
            ->map(function ($pair) use ($hasCrm) {
                $cp = $pair['prospect'];
                $userMatch = $pair['user'];
                return [
                    'name'       => $cp->name,
                    'id_donatur' => $userMatch ? ($userMatch->donor_id ?: ('DNR-' . str_pad($userMatch->id, 5, '0', STR_PAD_LEFT))) : ('PRS-' . str_pad($cp->id, 5, '0', STR_PAD_LEFT)),
                    'office'     => ($hasCrm ? $cp->office?->name : null) ?: ($userMatch?->office?->name ?: '-'),
                    'segment'    => ($hasCrm ? $cp->segment : null) ?: ($userMatch?->segment ?: '-'),
                    'profile'    => $userMatch?->rfm_alltime ?: 'Donatur Baru',
                    'pic'        => ($hasCrm ? $cp->pic?->name : null) ?: ($userMatch?->picProspect?->name ?: '-'),
                    'total'      => $cp->responses->count(),
                    'potensi'    => $hasCrm ? (float) ($cp->potential_amount ?? 0) : 0.0,
                ];
            })
            ->all();

        // Top 20 Calon Donatur sorted by Potensi Dana DESC
        $topProspekCalonDonors = $calonList
            ->sortByDesc(fn($p) => $hasCrm ? (float) ($p->potential_amount ?? 0) : $p->responses->count())
            ->take(20)
            ->values()
            ->map(fn($p) => [
                'name'    => $p->name,
                'phone'   => $p->phone ?: '-',
                'email'   => $p->email ?: '-',
                'pic'     => ($hasCrm ? $p->pic?->name : null) ?: '-',
                'total'   => $p->responses->count(),
                'potensi' => $hasCrm ? (float) ($p->potential_amount ?? 0) : 0.0,
            ])
            ->all();

        return view('admin.prospects_dashboard', [
            'totalAllProspects'             => $totalAllProspects,
            'prospectDonors'                => $prospectDonors,
            'prospectCalonDonors'           => $prospectCalonDonors,
            'totalPotensiDana'              => $totalPotensiDana,
            'prospectMedia'                 => $prospectMedia,
            'prospectResponses'             => $prospectResponses,
            'prospectMethods'               => $prospectMethods,
            'prospectTypes'                 => $prospectTypes,
            'programGroups'                 => $programGroups,
            'programs'                      => $programs,
            'offices'                       => $offices,
            'picUsers'                      => $picUsers,
            'resumeProspekPic'              => $resumeProspekPic,
            'resumeProspekOffice'           => $resumeProspekOffice,
            'topProspekDonors'              => $topProspekDonors,
            'topProspekCalonDonors'         => $topProspekCalonDonors,
            'chartProspekDates'             => $chartProspekDates,
            'chartProspekCounts'            => $chartProspekCounts,
            'chartProspekPotensiValues'     => $chartProspekPotensiValues,
            'chartDistribusiTargetData'     => $chartDistribusiTargetData,
            'chartRespData'                 => $chartRespData,
            'chartDistribusiMediaData'      => $chartDistribusiMediaData,
            'chartDistribusiMetodeData'     => $chartDistribusiMetodeData,
            'chartDistribusiJenisData'      => $chartDistribusiJenisData,
            'chartDistribusiFundraiserData' => $chartDistribusiFundraiserData,
            'chartDistribusiRumpunData'     => $chartDistribusiRumpunData,
            'chartDistribusiCampaignData'   => $chartDistribusiCampaignData,
            'chartPicCategories'            => $chartPicCategories,
            'chartPicValues'                => $chartPicValues,
            'chartOfficeCategories'         => $chartOfficeCategories,
            'chartOfficeValues'             => $chartOfficeValues,
            'active'                        => 'prospects_dashboard',
        ]);
    }

    public function targetVsAchievementDashboard(Request $request)
    {
        $allTargets = MasterTarget::orderBy('target_date', 'asc')->get();
        $donationsQuery = Donation::where('payment_status', 'Success');

        if ($request->filled('start_date')) {
            $donationsQuery->whereDate('donation_date', '>=', $request->start_date);
            $allTargets = $allTargets->filter(fn($t) => $t->target_date >= $request->start_date);
        }
        if ($request->filled('end_date')) {
            $donationsQuery->whereDate('donation_date', '<=', $request->end_date);
            $allTargets = $allTargets->filter(fn($t) => $t->target_date <= $request->end_date);
        }

        $donations = $donationsQuery->get();

        $donationsGrouped = $donations->groupBy(function($d) {
            $date = $d->donation_date ? \Carbon\Carbon::parse($d->donation_date) : ($d->created_at ? \Carbon\Carbon::parse($d->created_at) : null);
            return $date ? $date->format('Y-m') : 'unknown';
        });

        $targetsGrouped = $allTargets->groupBy(function($t) {
            return $t->target_date ? \Carbon\Carbon::parse($t->target_date)->format('Y-m') : 'unknown';
        });

        $allMonths = $targetsGrouped->keys()
            ->merge($donationsGrouped->keys())
            ->filter(fn($m) => preg_match('/^\d{4}-\d{2}$/', $m))
            ->unique()
            ->sort()
            ->values();

        $totalTarget = (float)$allTargets->sum('target_amount');
        $totalCapaian = (float)$donations->sum('amount');
        
        $achievementPctNum = $totalTarget > 0 ? round(($totalCapaian / $totalTarget) * 100, 2) : ($totalCapaian > 0 ? 100 : 0);
        $achievementPct = $achievementPctNum . '%';
        $diff = $totalCapaian - $totalTarget;
        $sisaTarget = ($diff >= 0 ? '+' : '-') . number_format(abs($diff), 0, ',', '.');

        $resumeTargetVsCapaian = [];
        $chartMonths = [];
        $chartCapaianData = [];
        $chartTargetData = [];

        foreach ($allMonths as $ym) {
            $monthLabel = \Carbon\Carbon::createFromFormat('Y-m', $ym)->translatedFormat('F Y');
            $monthTarget = (float)($targetsGrouped->get($ym)?->sum('target_amount') ?? 0);
            $capaian = (float)($donationsGrouped->get($ym)?->sum('amount') ?? 0);
            $diffM = $capaian - $monthTarget;
            $pctM = $monthTarget > 0 ? round(($capaian / $monthTarget) * 100, 2) : ($capaian > 0 ? 100 : 0);

            $resumeTargetVsCapaian[] = [
                'month'     => $monthLabel,
                'target'    => $monthTarget,
                'capaian'   => $capaian,
                'sisa'      => ($diffM >= 0 ? '+' : '-') . number_format(abs($diffM), 0, ',', '.'),
                'pct'       => $pctM . '%',
                'highlight' => $pctM >= 100,
            ];

            $chartMonths[] = $monthLabel;
            $chartCapaianData[] = $capaian;
            $chartTargetData[] = $monthTarget;
        }

        if (!empty($chartMonths)) {
            $chartMonthsWithTotal = array_merge($chartMonths, ['Total']);
            $chartCapaianWithTotal = array_merge($chartCapaianData, [$totalCapaian]);
            $chartTargetWithTotal = array_merge($chartTargetData, [$totalTarget]);
        } else {
            $chartMonthsWithTotal = ['Total'];
            $chartCapaianWithTotal = [$totalCapaian];
            $chartTargetWithTotal = [$totalTarget];
        }

        return view('admin.target_vs_achievement', [
            'totalTarget'           => $totalTarget,
            'totalCapaian'          => $totalCapaian,
            'achievementPct'        => $achievementPct,
            'sisaTarget'            => $sisaTarget,
            'resumeTargetVsCapaian' => $resumeTargetVsCapaian,
            'chartMonths'           => $chartMonthsWithTotal,
            'chartCapaianData'      => $chartCapaianWithTotal,
            'chartTargetData'       => $chartTargetWithTotal,
            'active'                => 'target_vs_achievement',
        ]);
    }

    public function rfmDashboard(Request $request)
    {
        $allDonors = User::where('role', 'user')
            ->with(['donations' => function($q) {
                $q->where('payment_status', 'Success');
            }])
            ->with(['office', 'picProspect'])
            ->get();

        $totalDonors       = $allDonors->count();
        $maleDonors        = $allDonors->where('gender', 'L')->count();
        $femaleDonors      = $allDonors->where('gender', 'P')->count();
        $unknownSexDonors  = $allDonors->filter(fn($d) => !in_array($d->gender, ['L', 'P']))->count();

        $prospectMedia     = ProspectMedia::orderBy('name')->get();
        $prospectResponses = MasterProspectResponse::orderBy('name')->get();
        $prospectMethods   = ProspectMethod::orderBy('name')->get();
        $prospectTypes     = ProspectType::orderBy('name')->get();
        $offices           = Office::orderBy('name')->get();
        $picUsers          = User::whereIn('role', ['admin', 'operator', 'crm_staff', 'field_worker'])->orderBy('name')->get();

        $totalDonorsSafe = $totalDonors ?: 1;

        // Baca seluruh ambang RFM dari Pengaturan Ambang (satu aturan dengan Sistem Data Harpa)
        $thChampFreq = (int) \App\Models\Harpa\HarpaSetting::get('threshold_champion_min_freq', 3);
        $thChampAmount = (float) \App\Models\Harpa\HarpaSetting::get('threshold_champion_min_amount', 1000000);
        $thChampDays = (int) \App\Models\Harpa\HarpaSetting::get('threshold_days_champion_vs_at_risk', 90);
        $thFreshDays = (int) \App\Models\Harpa\HarpaSetting::get('threshold_days_fresh', 30);
        $thPotentialDays = (int) \App\Models\Harpa\HarpaSetting::get('threshold_days_potential_vs_dormant', 180);
        $thAktifFreq = (int) \App\Models\Harpa\HarpaSetting::get('threshold_aktif_min_freq', 1);
        $thLoyalFreq = (int) \App\Models\Harpa\HarpaSetting::get('threshold_loyal_min_freq', 3);
        $windowMonths = (int) \App\Models\Harpa\HarpaSetting::get('window_rfm_months', 12);
        $refMonthRaw = trim((string) \App\Models\Harpa\HarpaSetting::get('rfm_reference_month', ''));

        $now = \Carbon\Carbon::now()->endOfDay();
        if (preg_match('/^\d{4}-\d{2}$/', $refMonthRaw)) {
            try {
                $now = \Carbon\Carbon::createFromFormat('Y-m', $refMonthRaw)->endOfMonth()->endOfDay();
            } catch (\Throwable $e) {
                $now = \Carbon\Carbon::now()->endOfDay();
            }
        }
        $windowStart = $windowMonths > 0 ? $now->copy()->subMonths($windowMonths)->startOfDay() : null;
        $champAmountLabel = number_format($thChampAmount, 0, ',', '.');

        $rfm90Stats = ['CHAMPION' => 0, 'LOYAL' => 0, 'POTENTIAL' => 0, 'NEED_ATTENTION' => 0, 'LOW_ENGAGEMENT' => 0, 'DORMANT' => 0];
        $rfmAllStats = ['CHAMPION' => 0, 'LOYAL' => 0, 'POTENTIAL' => 0, 'NEED_ATTENTION' => 0, 'LOW_ENGAGEMENT' => 0, 'DORMANT' => 0];
        
        $profile90Keys = ['CHAMPION', 'LOYAL', 'POTENTIAL', 'NEED_ATTENTION', 'LOW_ENGAGEMENT', 'DORMANT'];
        $profileAllKeys = ['DORMANT', 'LOW_ENGAGEMENT', 'NEED_ATTENTION', 'POTENTIAL', 'LOYAL', 'CHAMPION'];

        $heatmapMatrix = [];
        for ($x = 0; $x < 6; $x++) {
            for ($y = 0; $y < 6; $y++) {
                $heatmapMatrix[$x][$y] = 0;
            }
        }

        foreach ($allDonors as $donor) {
            $eligibleDonations = $donor->donations->filter(function ($d) use ($now) {
                return \Carbon\Carbon::parse($d->donation_date ?: $d->created_at)->lte($now);
            });
            $windowDonations = $windowStart
                ? $eligibleDonations->filter(fn($d) => \Carbon\Carbon::parse($d->donation_date ?: $d->created_at)->gte($windowStart))
                : $eligibleDonations;

            $totalAll = $windowDonations->sum('amount');
            $countAll = $windowDonations->count();
            $lastDonation = $eligibleDonations->sortByDesc(fn($d) => $d->donation_date ?: $d->created_at)->first();
            $daysSince = $lastDonation
                ? (int) max(0, \Carbon\Carbon::parse($lastDonation->donation_date ?: $lastDonation->created_at)->startOfDay()->diffInDays($now->copy()->startOfDay(), false))
                : 9999;

            $donations90 = $eligibleDonations->filter(fn($d) => \Carbon\Carbon::parse($d->donation_date ?: $d->created_at)->gte($now->copy()->subDays($thChampDays)));
            $count90 = $donations90->count();
            $total90 = $donations90->sum('amount');

            // Categorize window CHAMPION/AT-RISK
            if ($count90 >= $thChampFreq && $total90 >= $thChampAmount) {
                $cat90 = 'CHAMPION';
            } elseif ($count90 >= $thLoyalFreq || $count90 >= 2) {
                $cat90 = 'LOYAL';
            } elseif ($count90 >= 1) {
                $cat90 = 'POTENTIAL';
            } elseif ($eligibleDonations->count() > 0) {
                $cat90 = 'NEED_ATTENTION';
            } else {
                $cat90 = 'DORMANT';
            }

            // Categorize All Time / RFM Window sesuai Pengaturan Ambang
            if ($eligibleDonations->count() == 0) {
                $catAll = 'DORMANT';
            } elseif ($daysSince <= $thChampDays && $countAll >= $thChampFreq && $totalAll >= $thChampAmount) {
                $catAll = 'CHAMPION';
            } elseif ($countAll >= $thChampFreq && $totalAll >= $thChampAmount && $daysSince > $thChampDays) {
                $catAll = 'NEED_ATTENTION';
            } elseif ($countAll >= $thLoyalFreq || ($countAll >= 2 && $daysSince <= $thChampDays)) {
                $catAll = 'LOYAL';
            } elseif ($daysSince <= $thFreshDays) {
                $catAll = 'POTENTIAL';
            } elseif ($daysSince <= $thPotentialDays) {
                $catAll = 'LOW_ENGAGEMENT';
            } else {
                $catAll = 'DORMANT';
            }

            $rfm90Stats[$cat90]++;
            $rfmAllStats[$catAll]++;

            $xIdx = array_search($cat90, $profile90Keys);
            $yIdx = array_search($catAll, $profileAllKeys);
            if ($xIdx !== false && $yIdx !== false) {
                $heatmapMatrix[$xIdx][$yIdx]++;
            }
        }

        $rfm90DaysCounts = [
            'CHAMPION'       => ['count' => $rfm90Stats['CHAMPION'],       'percent' => round(($rfm90Stats['CHAMPION'] / $totalDonorsSafe) * 100, 1) . '%', 'desc' => "≥ {$thChampFreq} transaksi & total ≥ Rp {$champAmountLabel}"],
            'LOYAL'          => ['count' => $rfm90Stats['LOYAL'],          'percent' => round(($rfm90Stats['LOYAL'] / $totalDonorsSafe) * 100, 1) . '%',    'desc' => "≥ 2 transaksi dalam {$thChampDays} hari"],
            'POTENTIAL'      => ['count' => $rfm90Stats['POTENTIAL'],      'percent' => round(($rfm90Stats['POTENTIAL'] / $totalDonorsSafe) * 100, 1) . '%','desc' => "1 transaksi dalam {$thChampDays} hari"],
            'NEED_ATTENTION' => ['count' => $rfm90Stats['NEED_ATTENTION'], 'percent' => round(($rfm90Stats['NEED_ATTENTION'] / $totalDonorsSafe) * 100, 1) . '%', 'desc' => "Perlu perhatian (>{$thChampDays} hari)"],
            'LOW_ENGAGEMENT' => ['count' => $rfm90Stats['LOW_ENGAGEMENT'], 'percent' => round(($rfm90Stats['LOW_ENGAGEMENT'] / $totalDonorsSafe) * 100, 1) . '%', 'desc' => 'Aktif rendah'],
            'DORMANT'        => ['count' => $rfm90Stats['DORMANT'],        'percent' => round(($rfm90Stats['DORMANT'] / $totalDonorsSafe) * 100, 1) . '%',  'desc' => 'Tidak ada transaksi'],
        ];

        $rfmAllTimeCounts = [
            'NEW'            => ['count' => $rfmAllStats['DORMANT'],        'percent' => round(($rfmAllStats['DORMANT'] / $totalDonorsSafe) * 100, 1) . '%',  'desc' => 'Belum pernah donasi / Dormant'],
            'CHAMPION'       => ['count' => $rfmAllStats['CHAMPION'],       'percent' => round(($rfmAllStats['CHAMPION'] / $totalDonorsSafe) * 100, 1) . '%', 'desc' => "≤ {$thChampDays} hari, ≥ {$thChampFreq} transaksi, total ≥ Rp {$champAmountLabel}"],
            'LOYAL'          => ['count' => $rfmAllStats['LOYAL'],          'percent' => round(($rfmAllStats['LOYAL'] / $totalDonorsSafe) * 100, 1) . '%',    'desc' => "≥ {$thLoyalFreq} transaksi atau ≥ 2 transaksi ≤ {$thChampDays} hari"],
            'POTENTIAL'      => ['count' => $rfmAllStats['POTENTIAL'],      'percent' => round(($rfmAllStats['POTENTIAL'] / $totalDonorsSafe) * 100, 1) . '%','desc' => "Fresh ≤ {$thFreshDays} hari"],
            'NEED_ATTENTION' => ['count' => $rfmAllStats['NEED_ATTENTION'], 'percent' => round(($rfmAllStats['NEED_ATTENTION'] / $totalDonorsSafe) * 100, 1) . '%', 'desc' => "High Value At Risk (>{$thChampDays} hari)"],
            'LOW_ENGAGEMENT' => ['count' => $rfmAllStats['LOW_ENGAGEMENT'], 'percent' => round(($rfmAllStats['LOW_ENGAGEMENT'] / $totalDonorsSafe) * 100, 1) . '%', 'desc' => "Potential ({$thFreshDays}–{$thPotentialDays} hari)"],
            'DORMANT'        => ['count' => $rfmAllStats['DORMANT'],        'percent' => round(($rfmAllStats['DORMANT'] / $totalDonorsSafe) * 100, 1) . '%',  'desc' => "> {$thPotentialDays} hari tidak donasi"],
        ];

        // Chart Data for RFM Comparison
        $chartRfmComparison90 = array_values($rfm90Stats);
        $chartRfmComparisonAll = array_values($rfmAllStats);

        // Chart Data for Pie 90 & All Time
        $chartDistribusiRfm90Data = [];
        $colorMap = ['CHAMPION' => '#10b981', 'LOYAL' => '#eab308', 'POTENTIAL' => '#f97316', 'NEED_ATTENTION' => '#ef4444', 'LOW_ENGAGEMENT' => '#8b5cf6', 'DORMANT' => '#64748b'];
        foreach ($rfm90Stats as $k => $val) {
            if ($val > 0 || $totalDonors == 0) {
                $chartDistribusiRfm90Data[] = ['name' => $k, 'y' => round(($val / $totalDonorsSafe) * 100, 1), 'color' => $colorMap[$k] ?? '#38bdf8'];
            }
        }
        $chartDistribusiRfmAllData = [];
        foreach ($rfmAllStats as $k => $val) {
            if ($val > 0 || $totalDonors == 0) {
                $chartDistribusiRfmAllData[] = ['name' => $k, 'y' => round(($val / $totalDonorsSafe) * 100, 1), 'color' => $colorMap[$k] ?? '#38bdf8'];
            }
        }

        // Heatmap points: [x, y, value]
        $chartHeatmapData = [];
        for ($x = 0; $x < 6; $x++) {
            for ($y = 0; $y < 6; $y++) {
                if ($heatmapMatrix[$x][$y] > 0 || $totalDonors == 0) {
                    $chartHeatmapData[] = [$x, $y, $heatmapMatrix[$x][$y]];
                }
            }
        }

        // Resume Tables
        $resumeRfmByPic = [];
        $resumeRfmAllTimeByPic = [];
        foreach ($picUsers as $pic) {
            $pDonors = $allDonors->where('pic_prospect_id', $pic->id);
            $pCount = $pDonors->count();
            if ($pCount > 0) {
                $resumeRfmByPic[] = [
                    'name' => $pic->name, 'champion' => 0, 'loyal' => 0, 'potential' => $pCount, 'need_attention' => 0, 'low_engagement' => 0, 'dormant' => 0
                ];
                $resumeRfmAllTimeByPic[] = [
                    'name' => $pic->name, 'champion' => 0, 'loyal' => 0, 'potential' => $pCount, 'need_attention' => 0, 'low_engagement' => 0, 'dormant' => 0, 'new' => 0
                ];
            }
        }

        $resumeRfm90ByOffice = [];
        $resumeRfmAllTimeByOffice = [];
        foreach ($offices as $ofc) {
            $oDonors = $allDonors->where('office_id', $ofc->id);
            $oCount = $oDonors->count();
            if ($oCount > 0) {
                $resumeRfm90ByOffice[] = [
                    'name' => $ofc->name, 'champion' => 0, 'loyal' => 0, 'potential' => $oCount, 'need_attention' => 0, 'low_engagement' => 0, 'dormant' => 0
                ];
                $resumeRfmAllTimeByOffice[] = [
                    'name' => $ofc->name, 'champion' => 0, 'loyal' => 0, 'potential' => $oCount, 'need_attention' => 0, 'low_engagement' => 0, 'dormant' => 0, 'new' => 0
                ];
            }
        }

        $topDonorsRaw = $allDonors->sortByDesc(fn($d) => $d->donations->sum('amount'))->take(20);
        $grandDonation = Donation::where('payment_status', 'Success')->sum('amount') ?: 1;
        $topDonorsByContribution = [];
        foreach ($topDonorsRaw as $td) {
            $amt = (float)$td->donations->sum('amount');
            $tdCount = (int) $td->donations->count();
            $tdLast = $td->donations->sortByDesc(fn ($d) => $d->donation_date ?: $d->created_at)->first();
            $tdDays = $tdLast
                ? (int) max(0, \Carbon\Carbon::parse($tdLast->donation_date ?: $tdLast->created_at)->startOfDay()->diffInDays($now->copy()->startOfDay(), false))
                : 9999;
            $tdRfm = ($tdCount >= $thChampFreq && $amt >= $thChampAmount && $tdDays <= $thChampDays)
                ? 'CHAMPION'
                : (($tdCount >= $thLoyalFreq || ($tdCount >= 2 && $tdDays <= $thChampDays)) ? 'LOYAL' : ($tdCount >= $thAktifFreq ? 'POTENTIAL' : 'DORMANT'));
            $topDonorsByContribution[] = [
                'name'        => $td->name,
                'id_donatur'  => $td->donor_id ?: ('DNR-' . str_pad($td->id, 5, '0', STR_PAD_LEFT)),
                'office'      => $td->office ? $td->office->name : 'Kantor Pusat',
                'rfm_90'      => $tdRfm,
                'rfm_alltime' => $td->rfm_alltime ?: 'Recent Donors',
                'pic'         => $td->picProspect ? $td->picProspect->name : 'Digital Marketing',
                'trx'         => $td->donations->count(),
                'donation'    => $amt,
                'percent'     => number_format(($amt / $grandDonation) * 100, 2) . '%',
            ];
        }

        return view('admin.rfm_dashboard', [
            'totalDonors'               => $totalDonors,
            'maleDonors'                => $maleDonors,
            'femaleDonors'              => $femaleDonors,
            'unknownSexDonors'          => $unknownSexDonors,
            'prospectMedia'             => $prospectMedia,
            'prospectResponses'         => $prospectResponses,
            'prospectMethods'           => $prospectMethods,
            'prospectTypes'             => $prospectTypes,
            'offices'                   => $offices,
            'picUsers'                  => $picUsers,
            'rfm90DaysCounts'           => $rfm90DaysCounts,
            'rfmAllTimeCounts'          => $rfmAllTimeCounts,
            'chartRfmComparison90'      => $chartRfmComparison90,
            'chartRfmComparisonAll'     => $chartRfmComparisonAll,
            'chartDistribusiRfm90Data'  => $chartDistribusiRfm90Data,
            'chartDistribusiRfmAllData' => $chartDistribusiRfmAllData,
            'chartHeatmapData'          => $chartHeatmapData,
            'resumeRfmByPic'            => $resumeRfmByPic,
            'resumeRfmAllTimeByPic'     => $resumeRfmAllTimeByPic,
            'resumeRfm90ByOffice'       => $resumeRfm90ByOffice,
            'resumeRfmAllTimeByOffice'  => $resumeRfmAllTimeByOffice,
            'topDonorsByContribution'   => $topDonorsByContribution,
            'active'                    => 'rfm_dashboard',
        ]);
    }

    public function officesList(Request $request)
    {
        $query = Office::query();

        if (method_exists(Office::class, 'parent')) {
            try {
                $query->with('parent');
            } catch (\Exception $e) {
                // Fallback if parent relationship or column is missing on server
            }
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('id', $search);
                if (\Illuminate\Support\Facades\Schema::hasColumn('offices', 'office_code')) {
                    $q->orWhere('office_code', 'like', "%{$search}%");
                }
            });
        }

        if ($request->filled('city') && \Illuminate\Support\Facades\Schema::hasColumn('offices', 'city')) {
            $query->where('city', 'like', "%{$request->city}%");
        }

        if ($request->filled('parent_id') && \Illuminate\Support\Facades\Schema::hasColumn('offices', 'parent_id')) {
            $query->where('parent_id', $request->parent_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $offices = $query->orderBy('id', 'asc')->paginate(10)->withQueryString();
        $allOffices = Office::orderBy('name')->get();

        return view('admin.offices', [
            'offices'    => $offices,
            'allOffices' => $allOffices,
            'active'     => 'offices',
        ]);
    }

    public function storeOffice(Request $request)
    {
        $request->validate([
            'office_code' => 'nullable|string|max:50',
            'name'        => 'required|string|max:255',
            'city'        => 'nullable|string|max:100',
            'province'    => 'nullable|string|max:100',
            'parent_id'   => 'nullable|exists:offices,id',
            'status'      => 'required|in:Aktif,Non-Aktif',
        ]);

        Office::create($request->only(['office_code', 'name', 'city', 'province', 'parent_id', 'address', 'phone', 'status']));

        return redirect()->route('admin.offices')->with('success', 'Data Master Kantor berhasil ditambahkan.');
    }

    public function updateOffice(Request $request, $id)
    {
        $office = Office::findOrFail($id);

        $request->validate([
            'office_code' => 'nullable|string|max:50',
            'name'        => 'required|string|max:255',
            'city'        => 'nullable|string|max:100',
            'province'    => 'nullable|string|max:100',
            'parent_id'   => 'nullable|exists:offices,id',
            'status'      => 'required|in:Aktif,Non-Aktif',
        ]);

        $office->update($request->only(['office_code', 'name', 'city', 'province', 'parent_id', 'address', 'phone', 'status']));

        return redirect()->route('admin.offices')->with('success', 'Data Master Kantor berhasil diperbarui.');
    }

    public function deleteOffice($id)
    {
        if (!Auth::user()->isAdmin()) {
            return redirect()->back()->with('error', 'Akses ditolak: Hanya Super Admin yang berhak menghapus data kantor cabang.');
        }

        $office = Office::findOrFail($id);
        $office->delete();

        return redirect()->route('admin.offices')->with('success', 'Data Master Kantor berhasil dihapus.');
    }

    public function exportOffices()
    {
        $offices = Office::with('parent')->get();
        $filename = "master_kantor_" . date('Y-m-d_H-i-s') . ".csv";

        $headers = [
            "Content-type"        => "text/csv",
            "Content-Disposition" => "attachment; filename=$filename",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        ];

        $callback = function() use($offices) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['ID Kantor', 'Nama Kantor', 'Kota', 'Provinsi', 'Kantor Parent', 'Status']);

            foreach ($offices as $ofc) {
                fputcsv($file, [
                    $ofc->office_code ?? $ofc->id,
                    $ofc->name,
                    $ofc->city ?? '-',
                    $ofc->province ?? '-',
                    $ofc->parent ? $ofc->parent->name : '-',
                    $ofc->status == 'Aktif' ? 'y' : 'n',
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Normalisasi array header CSV/Excel menjadi map ['nama_kolom_normalisasi' => index].
     */
    private function normalizeHeaderMap(array $headers): array
    {
        $map = [];
        foreach ($headers as $idx => $h) {
            $clean = strtolower(trim(str_replace(["\xEF\xBB\xBF", '"', "'"], '', (string) $h)));
            $key = preg_replace('/[^a-z0-9_]/', '_', $clean);
            $key = trim(preg_replace('/_+/', '_', $key), '_');
            if ($key !== '' && !isset($map[$key])) {
                $map[$key] = $idx;
            }
        }
        return $map;
    }

    /**
     * Ambil nilai sel pertama yang cocok dari beberapa alias nama kolom header.
     */
    private function rowVal(array $row, array $hMap, array $candidates, ?string $default = null): ?string
    {
        foreach ($candidates as $candidate) {
            if (isset($hMap[$candidate]) && isset($row[$hMap[$candidate]])) {
                $val = trim((string) $row[$hMap[$candidate]]);
                if ($val !== '') {
                    return $val;
                }
            }
        }
        return $default;
    }

    /**
     * Sinkronisasi FK donor_channel_id <-> source dan pic_user_id <-> pic pada data donasi.
     */
    private function syncDonationChannelAndPic(array $data): array
    {
        if (\Illuminate\Support\Facades\Schema::hasColumn('donations', 'donor_channel_id')) {
            $channels = DonorChannel::all(['id', 'name', 'code']);
            if (!empty($data['donor_channel_id'])) {
                $channel = $channels->firstWhere('id', (int) $data['donor_channel_id']);
                if ($channel && empty($data['source'])) {
                    $data['source'] = $channel->name;
                }
            } elseif (!empty($data['source'])) {
                $data['donor_channel_id'] = $this->resolveLookupId($channels, $data['source'], 'name')
                    ?? $this->resolveLookupId($channels, $data['source'], 'code');
            }
        }

        if (\Illuminate\Support\Facades\Schema::hasColumn('donations', 'pic_user_id')) {
            $users = User::all(['id', 'name']);
            if (!empty($data['pic_user_id'])) {
                $picUser = $users->firstWhere('id', (int) $data['pic_user_id']);
                if ($picUser && empty($data['pic'])) {
                    $data['pic'] = $picUser->name;
                }
            } elseif (!empty($data['pic'])) {
                $data['pic_user_id'] = $this->resolveLookupId($users, $data['pic'], 'name');
            }
        }

        return $data;
    }

    /**
     * Cari ID record master berdasarkan pencocokan persis (case-insensitive) lalu substring.
     */
    private function resolveLookupId(iterable $items, ?string $rawName, string $column = 'name'): ?int
    {
        $needle = strtolower(trim((string) $rawName));
        if ($needle === '' || $needle === '-') {
            return null;
        }

        foreach ($items as $item) {
            $value = strtolower(trim((string) ($item->{$column} ?? '')));
            if ($value !== '' && $value === $needle) {
                return (int) $item->id;
            }
        }

        foreach ($items as $item) {
            $value = strtolower(trim((string) ($item->{$column} ?? '')));
            if ($value !== '' && (str_contains($value, $needle) || str_contains($needle, $value))) {
                return (int) $item->id;
            }
        }

        return null;
    }

    /**
     * Parse nominal dari string Rupiah/angka berformat Indonesia atau standar menjadi float.
     */
    private function parseAmountValue(?string $raw, float $default = 0): float
    {
        $clean = trim((string) $raw);
        if ($clean === '') {
            return $default;
        }
        if (preg_match('/^\d+(\.\d{1,2})?$/', $clean)) {
            return (float) $clean;
        }
        $digits = preg_replace('/[^0-9]/', '', $clean);
        return $digits !== '' ? (float) $digits : $default;
    }

    /**
     * Parse berbagai format tanggal menjadi YYYY-MM-DD dengan fallback aman.
     */
    private function parseFlexibleDateString(?string $raw, ?string $fallback = null): ?string
    {
        $clean = trim((string) $raw);
        if ($clean === '' || $clean === '-') {
            return $fallback;
        }
        try {
            return Carbon::parse($clean)->format('Y-m-d');
        } catch (\Throwable $e) {
            return $fallback;
        }
    }

    /**
     * Normalisasi input jenis kelamin dari spreadsheet menjadi 'L', 'P', atau null.
     */
    private function normalizeGenderCode(?string $raw): ?string
    {
        $upper = strtoupper(trim((string) $raw));
        if ($upper === '' || $upper === '-') {
            return null;
        }
        if (in_array($upper, ['L', 'LAKI-LAKI', 'LAKI', 'PRIA', 'M', 'MALE'], true)) {
            return 'L';
        }
        if (in_array($upper, ['P', 'PEREMPUAN', 'WANITA', 'F', 'FEMALE'], true)) {
            return 'P';
        }
        return null;
    }
}

