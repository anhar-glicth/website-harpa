<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\DonationController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\FieldController;
use App\Http\Controllers\DonorDashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Harpa\HarpaDataController;
use App\Http\Controllers\MarketingController;
use Illuminate\Support\Facades\Route;

// Public Routes
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/about', [HomeController::class, 'about'])->name('about');
Route::get('/contact', [HomeController::class, 'contact'])->name('contact');
Route::post('/contact', [HomeController::class, 'submitContact'])->middleware('throttle:10,1');
Route::get('/news', [HomeController::class, 'news'])->name('news');
Route::get('/news/{id}', [HomeController::class, 'newsDetail'])->name('news.detail');
Route::get('/volunteer', [HomeController::class, 'volunteer'])->name('volunteer');
Route::post('/volunteer', [HomeController::class, 'submitVolunteer'])->middleware('throttle:10,1');
Route::post('/newsletter', [HomeController::class, 'submitNewsletter'])->middleware('throttle:10,1')->name('newsletter');

Route::get('/campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
Route::get('/campaigns/{id}', [CampaignController::class, 'show'])->name('campaigns.show');
Route::get('/kwitansi/{id}', [AdminController::class, 'transactionReceipt'])->name('public.receipt');

// Authenticated Routes (Donors / General Users)
Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [DonorDashboardController::class, 'dashboard'])->name('dashboard');
    
    // Zakat
    Route::get('/zakat', [DonorDashboardController::class, 'zakatIndex'])->name('zakat.index');
    Route::post('/zakat', [DonorDashboardController::class, 'submitZakat'])->name('zakat.submit');
    
    // Prayers
    Route::get('/prayers', [DonorDashboardController::class, 'prayers'])->name('prayers.index');
    Route::post('/prayers', [DonorDashboardController::class, 'submitPrayer'])->name('prayers.submit');
    Route::post('/prayers/{id}/aamiin', [DonorDashboardController::class, 'upvotePrayer'])->name('prayers.upvote');
    
    // Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/profile/custom', [DonorDashboardController::class, 'profile'])->name('profile.custom');
    Route::post('/profile/custom', [DonorDashboardController::class, 'updateProfile'])->name('profile.custom.update');
    
    // Campaign Creation by users
    Route::get('/campaigns/create/new', [CampaignController::class, 'create'])->name('campaigns.create');
    Route::post('/campaigns/store', [CampaignController::class, 'store'])->name('campaigns.store');
    
    // Donations checkout
    Route::get('/donate/{campaign_id}', [DonationController::class, 'checkout'])->name('donations.checkout');
    Route::post('/donate/{campaign_id}/submit', [DonationController::class, 'submitCheckout'])->name('donations.submit');
    Route::get('/receipt/{donation_id}', [DonationController::class, 'receipt'])->name('donations.receipt');
    Route::post('/receipt/{donation_id}/upload', [DonationController::class, 'uploadProof'])->name('donations.upload');
});

// Admin Protected Routes
Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/admin/dashboard', [AdminController::class, 'dashboard'])->name('admin.dashboard');
    Route::get('/admin/analytics', [AdminController::class, 'analytics'])->middleware('menu:analytics')->name('admin.analytics');

    Route::middleware('menu:campaigns')->group(function () {
        Route::get('/admin/campaigns', [AdminController::class, 'campaigns'])->name('admin.campaigns');
        Route::post('/admin/campaigns/store', [AdminController::class, 'storeCampaign'])->name('admin.campaigns.store');
        Route::put('/admin/campaigns/{id}/update', [AdminController::class, 'updateCampaign'])->name('admin.campaigns.update');
        Route::post('/admin/campaigns/{id}/update', [AdminController::class, 'updateCampaign'])->name('admin.campaigns.update.post');
        Route::delete('/admin/campaigns/{id}/delete', [AdminController::class, 'deleteCampaign'])->name('admin.campaigns.delete');
        Route::post('/admin/campaigns/{id}/approve', [AdminController::class, 'approveCampaign'])->name('admin.campaigns.approve');
        Route::post('/admin/campaigns/{id}/reject', [AdminController::class, 'rejectCampaign'])->name('admin.campaigns.reject');
    });

    Route::middleware('menu:donations')->group(function () {
        Route::get('/admin/donations', [AdminController::class, 'donations'])->name('admin.donations');
        Route::post('/admin/donations/{id}/verify', [AdminController::class, 'verifyDonation'])->name('admin.donations.verify');
    });
    
    // Distribusi Management Routes
    Route::get('/admin/distribution-dashboard', [AdminController::class, 'distributionDashboard'])->middleware('menu:distribution_dashboard')->name('admin.distribution_dashboard');
    Route::middleware('menu:distributions')->group(function () {
        Route::get('/admin/distributions', [AdminController::class, 'distributions'])->name('admin.distributions');
        Route::post('/admin/distributions/store', [AdminController::class, 'storeDistribution'])->name('admin.distributions.store');
        Route::put('/admin/distributions/{id}/update', [AdminController::class, 'updateDistribution'])->name('admin.distributions.update');
        Route::delete('/admin/distributions/{id}/delete', [AdminController::class, 'deleteDistribution'])->name('admin.distributions.delete');
        Route::get('/admin/distributions/export', [AdminController::class, 'exportDistributions'])->name('admin.distributions.export');
        Route::get('/admin/distributions/template', [AdminController::class, 'downloadDistributionsTemplate'])->name('admin.distributions.template');
        Route::post('/admin/distributions/import', [AdminController::class, 'importDistributions'])->name('admin.distributions.import');
    });

    // Master Kantor Routes
    Route::middleware('menu:offices')->group(function () {
        Route::get('/admin/offices', [AdminController::class, 'officesList'])->name('admin.offices');
        Route::post('/admin/offices/store', [AdminController::class, 'storeOffice'])->name('admin.offices.store');
        Route::put('/admin/offices/{id}/update', [AdminController::class, 'updateOffice'])->name('admin.offices.update');
        Route::delete('/admin/offices/{id}/delete', [AdminController::class, 'deleteOffice'])->name('admin.offices.delete');
        Route::get('/admin/offices/export', [AdminController::class, 'exportOffices'])->name('admin.offices.export');
    });
    
    // Master Channel Donasi Routes
    Route::middleware('menu:donor_channels')->group(function () {
        Route::get('/admin/donor-channels', [AdminController::class, 'donorChannelsList'])->name('admin.donor_channels');
        Route::post('/admin/donor-channels/store', [AdminController::class, 'storeDonorChannel'])->name('admin.donor_channels.store');
        Route::put('/admin/donor-channels/{id}/update', [AdminController::class, 'updateDonorChannel'])->name('admin.donor_channels.update');
        Route::delete('/admin/donor-channels/{id}/delete', [AdminController::class, 'deleteDonorChannel'])->name('admin.donor_channels.delete');
    });

    // Master Rumpun Program Routes
    Route::middleware('menu:program_groups')->group(function () {
        Route::get('/admin/program-groups', [AdminController::class, 'programGroupsList'])->name('admin.program_groups');
        Route::post('/admin/program-groups/store', [AdminController::class, 'storeProgramGroup'])->name('admin.program_groups.store');
        Route::put('/admin/program-groups/{id}/update', [AdminController::class, 'updateProgramGroup'])->name('admin.program_groups.update');
        Route::delete('/admin/program-groups/{id}/delete', [AdminController::class, 'deleteProgramGroup'])->name('admin.program_groups.delete');
    });

    // Master Program Routes
    Route::middleware('menu:programs')->group(function () {
        Route::get('/admin/programs', [AdminController::class, 'programList'])->name('admin.programs');
        Route::post('/admin/programs/store', [AdminController::class, 'storeProgram'])->name('admin.programs.store');
        Route::put('/admin/programs/{id}/update', [AdminController::class, 'updateProgram'])->name('admin.programs.update');
        Route::delete('/admin/programs/{id}/delete', [AdminController::class, 'deleteProgram'])->name('admin.programs.delete');
    });

    // Master Via Bayar Routes
    Route::middleware('menu:payment_via')->group(function () {
        Route::get('/admin/payment-via', [AdminController::class, 'paymentViaList'])->name('admin.payment_via');
        Route::post('/admin/payment-via/store', [AdminController::class, 'storePaymentVia'])->name('admin.payment_via.store');
        Route::put('/admin/payment-via/{id}/update', [AdminController::class, 'updatePaymentVia'])->name('admin.payment_via.update');
        Route::delete('/admin/payment-via/{id}/delete', [AdminController::class, 'deletePaymentVia'])->name('admin.payment_via.delete');
    });

    // Master Media Prospek Routes
    Route::middleware('menu:prospect_media')->group(function () {
        Route::get('/admin/prospect-media', [AdminController::class, 'prospectMediaList'])->name('admin.prospect_media');
        Route::post('/admin/prospect-media/store', [AdminController::class, 'storeProspectMedia'])->name('admin.prospect_media.store');
        Route::put('/admin/prospect-media/{id}/update', [AdminController::class, 'updateProspectMedia'])->name('admin.prospect_media.update');
        Route::delete('/admin/prospect-media/{id}/delete', [AdminController::class, 'deleteProspectMedia'])->name('admin.prospect_media.delete');
    });

    // Master Metode Prospek Routes
    Route::middleware('menu:prospect_methods')->group(function () {
        Route::get('/admin/prospect-methods', [AdminController::class, 'prospectMethodsList'])->name('admin.prospect_methods');
        Route::post('/admin/prospect-methods/store', [AdminController::class, 'storeProspectMethod'])->name('admin.prospect_methods.store');
        Route::put('/admin/prospect-methods/{id}/update', [AdminController::class, 'updateProspectMethod'])->name('admin.prospect_methods.update');
        Route::delete('/admin/prospect-methods/{id}/delete', [AdminController::class, 'deleteProspectMethod'])->name('admin.prospect_methods.delete');
    });

    // Master Jenis Prospek Routes
    Route::middleware('menu:prospect_types')->group(function () {
        Route::get('/admin/prospect-types', [AdminController::class, 'prospectTypesList'])->name('admin.prospect_types');
        Route::post('/admin/prospect-types/store', [AdminController::class, 'storeProspectType'])->name('admin.prospect_types.store');
        Route::put('/admin/prospect-types/{id}/update', [AdminController::class, 'updateProspectType'])->name('admin.prospect_types.update');
        Route::delete('/admin/prospect-types/{id}/delete', [AdminController::class, 'deleteProspectType'])->name('admin.prospect_types.delete');
    });

    // Master Fundraiser Routes
    Route::middleware('menu:fundraisers')->group(function () {
        Route::get('/admin/fundraisers', [AdminController::class, 'fundraisersList'])->name('admin.fundraisers');
        Route::post('/admin/fundraisers/store', [AdminController::class, 'storeFundraiser'])->name('admin.fundraisers.store');
        Route::put('/admin/fundraisers/{id}/update', [AdminController::class, 'updateFundraiser'])->name('admin.fundraisers.update');
        Route::delete('/admin/fundraisers/{id}/delete', [AdminController::class, 'deleteFundraiser'])->name('admin.fundraisers.delete');
    });

    // Master Respon Prospek Routes
    Route::middleware('menu:prospect_responses')->group(function () {
        Route::get('/admin/prospect-responses', [AdminController::class, 'prospectResponsesList'])->name('admin.prospect_responses');
        Route::post('/admin/prospect-responses/store', [AdminController::class, 'storeProspectResponseMaster'])->name('admin.prospect_responses.store');
        Route::put('/admin/prospect-responses/{id}/update', [AdminController::class, 'updateProspectResponseMaster'])->name('admin.prospect_responses.update');
        Route::delete('/admin/prospect-responses/{id}/delete', [AdminController::class, 'deleteProspectResponseMaster'])->name('admin.prospect_responses.delete');
    });

    // Master Target Routes
    Route::middleware('menu:targets')->group(function () {
        Route::get('/admin/targets', [AdminController::class, 'targetsList'])->name('admin.targets');
        Route::post('/admin/targets/store', [AdminController::class, 'storeTarget'])->name('admin.targets.store');
        Route::put('/admin/targets/{id}/update', [AdminController::class, 'updateTarget'])->name('admin.targets.update');
        Route::delete('/admin/targets/{id}/delete', [AdminController::class, 'deleteTarget'])->name('admin.targets.delete');
        Route::get('/admin/targets/export', [AdminController::class, 'exportTargets'])->name('admin.targets.export');
    });

    // Master Badge Penghargaan Donatur
    Route::middleware('menu:donor_badges')->group(function () {
        Route::get('/admin/donor-badges', [AdminController::class, 'donorBadgesList'])->name('admin.donor_badges');
        Route::post('/admin/donor-badges/store', [AdminController::class, 'storeDonorBadge'])->name('admin.donor_badges.store');
        Route::put('/admin/donor-badges/{id}/update', [AdminController::class, 'updateDonorBadge'])->name('admin.donor_badges.update');
        Route::delete('/admin/donor-badges/{id}/delete', [AdminController::class, 'deleteDonorBadge'])->name('admin.donor_badges.delete');
    });
    
    // Global Staff Monitoring Routes
    Route::middleware('menu:attendance')->group(function () {
        Route::get('/admin/attendance', [AdminController::class, 'attendanceList'])->name('admin.attendance');
        Route::get('/admin/attendance/export', [AdminController::class, 'exportAttendance'])->name('admin.attendance.export');
    });
    Route::middleware('menu:tasks')->group(function () {
        Route::get('/admin/tasks', [AdminController::class, 'taskList'])->name('admin.tasks');
        Route::post('/admin/tasks/store', [AdminController::class, 'storeTask'])->name('admin.tasks.store');
        Route::post('/admin/tasks/{id}/move', [AdminController::class, 'moveTask'])->name('admin.tasks.move');
        Route::post('/admin/tasks/archive-completed', [AdminController::class, 'archiveCompletedTasks'])->name('admin.tasks.archive_completed');
        Route::post('/admin/tasks/{id}/archive', [AdminController::class, 'archiveTask'])->name('admin.tasks.archive');
        Route::post('/admin/tasks/{id}/restore', [AdminController::class, 'restoreTask'])->name('admin.tasks.restore');
        Route::delete('/admin/tasks/{id}/delete', [AdminController::class, 'deleteTask'])->name('admin.tasks.delete');
        Route::get('/admin/tasks/export', [AdminController::class, 'exportTasks'])->name('admin.tasks.export');
    });

    // Personal Attendance & Todo Routes
    Route::post('/attendance', [FieldController::class, 'attendanceStore'])->name('attendance.store');
    Route::post('/todo/store', [FieldController::class, 'todoStore'])->name('todo.store');
    Route::post('/todo/{id}/update', [FieldController::class, 'todoUpdate'])->name('todo.update');
    Route::post('/todo/{id}/move', [AdminController::class, 'moveTask'])->name('todo.move');
    Route::post('/todo/{id}/archive', [AdminController::class, 'archiveTask'])->name('todo.archive');
    Route::post('/todo/{id}/restore', [AdminController::class, 'restoreTask'])->name('todo.restore');
    Route::delete('/todo/{id}/delete', [AdminController::class, 'deleteTask'])->name('todo.delete');
    
    // Transaction Management Routes
    Route::middleware('menu:donors_list')->group(function () {
        Route::get('/admin/donors-list', [AdminController::class, 'donorsList'])->name('admin.donors_list');
        Route::post('/admin/donors/store', [AdminController::class, 'storeDonor'])->name('admin.donors.store');
        Route::put('/admin/donors/{id}/update', [AdminController::class, 'updateDonor'])->name('admin.donors.update');
        Route::delete('/admin/donors/{id}/delete', [AdminController::class, 'deleteDonor'])->name('admin.donors.delete');
        Route::get('/admin/donors/export', [AdminController::class, 'exportDonors'])->name('admin.donors.export');
        Route::get('/admin/donors/template', [AdminController::class, 'downloadDonorsTemplate'])->name('admin.donors.template');
        Route::post('/admin/donors/import', [AdminController::class, 'importDonors'])->name('admin.donors.import');
        Route::get('/admin/donors-batch-receipt', [AdminController::class, 'donorsBatchReceipt'])->name('admin.donors.batch_receipt');
        Route::get('/admin/donors/{id}/receipt', [AdminController::class, 'donorReceipt'])->name('admin.donors.receipt');
        Route::get('/admin/donors/sync-harpa', [AdminController::class, 'syncHarpaDonors'])->name('admin.donors.sync_harpa');
    });

    Route::middleware('menu:transactions_list')->group(function () {
        Route::get('/admin/transactions-list', [AdminController::class, 'transactionsList'])->name('admin.transactions_list');
        Route::post('/admin/transactions/store', [AdminController::class, 'storeTransaction'])->name('admin.transactions.store');
        Route::put('/admin/transactions/{id}/update', [AdminController::class, 'updateTransaction'])->name('admin.transactions.update');
        Route::match(['get', 'post', 'delete'], '/admin/transactions/{id}/delete', [AdminController::class, 'deleteTransaction'])->name('admin.transactions.delete');
        Route::get('/admin/transactions/export', [AdminController::class, 'exportTransactions'])->name('admin.transactions.export');
        Route::post('/admin/transactions/import', [AdminController::class, 'importTransactions'])->name('admin.transactions.import');
        Route::get('/admin/transactions/template', [AdminController::class, 'downloadTransactionsTemplate'])->name('admin.transactions.template');
        Route::get('/admin/transactions-batch-receipt', [AdminController::class, 'transactionsBatchReceipt'])->name('admin.transactions.batch_receipt');
        Route::get('/admin/transactions/{id}/receipt', [AdminController::class, 'transactionReceipt'])->name('admin.transactions.receipt');
    });

    Route::middleware('menu:prospects_list')->group(function () {
        Route::get('/admin/prospects-list', [AdminController::class, 'prospectsList'])->name('admin.prospects_list');
        Route::post('/admin/prospects/store', [AdminController::class, 'storeProspect'])->name('admin.prospects.store');
        Route::put('/admin/prospects/{id}/update', [AdminController::class, 'updateProspect'])->name('admin.prospects.update');
        Route::delete('/admin/prospects/{id}/delete', [AdminController::class, 'deleteProspect'])->name('admin.prospects.delete');
        Route::get('/admin/prospects/export', [AdminController::class, 'exportProspects'])->name('admin.prospects.export');
        Route::get('/admin/prospects/template', [AdminController::class, 'downloadProspectsTemplate'])->name('admin.prospects.template');
        Route::post('/admin/prospects/import', [AdminController::class, 'importProspects'])->name('admin.prospects.import');
    });

    Route::middleware('menu:potential_donors')->group(function () {
        Route::get('/admin/potential-donors', [AdminController::class, 'potentialDonors'])->name('admin.potential_donors');
        Route::post('/admin/potential-donors/store', [AdminController::class, 'storePotentialDonor'])->name('admin.potential_donors.store');
        Route::put('/admin/potential-donors/{id}/update', [AdminController::class, 'updatePotentialDonor'])->name('admin.potential_donors.update');
        Route::delete('/admin/potential-donors/{id}/delete', [AdminController::class, 'deletePotentialDonor'])->name('admin.potential_donors.delete');
        Route::post('/admin/potential-donors/{id}/set-donor', [AdminController::class, 'setAsDonor'])->name('admin.potential_donors.set_donor');
        Route::get('/admin/potential-donors/export', [AdminController::class, 'exportPotentialDonors'])->name('admin.potential_donors.export');
        Route::get('/admin/potential-donors/template', [AdminController::class, 'downloadPotentialDonorsTemplate'])->name('admin.potential_donors.template');
        Route::post('/admin/potential-donors/import', [AdminController::class, 'importPotentialDonors'])->name('admin.potential_donors.import');
    });

    Route::get('/admin/transactions-dashboard', [AdminController::class, 'transactionsDashboard'])->middleware('menu:transactions_dashboard')->name('admin.transactions_dashboard');
    Route::get('/admin/donors-dashboard', [AdminController::class, 'donorsDashboard'])->middleware('menu:donors_dashboard')->name('admin.donors_dashboard');
    Route::get('/admin/prospects-dashboard', [AdminController::class, 'prospectsDashboard'])->middleware('menu:prospects_dashboard')->name('admin.prospects_dashboard');
    Route::get('/admin/target-vs-achievement', [AdminController::class, 'targetVsAchievementDashboard'])->middleware('menu:target_vs_achievement')->name('admin.target_vs_achievement');
    Route::get('/admin/rfm-dashboard', [AdminController::class, 'rfmDashboard'])->middleware('menu:rfm_dashboard')->name('admin.rfm_dashboard');

    // Harpa Data Engine Routes (Alur A - F)
    Route::middleware('menu:harpa')->prefix('admin/harpa')->name('admin.harpa.')->group(function () {
        Route::get('/papan-kerja', [HarpaDataController::class, 'papanKerja'])->name('papan_kerja');
        Route::post('/papan-kerja/approve', [HarpaDataController::class, 'papanKerjaApprove'])->name('papan_kerja.approve');
        Route::get('/import-donasi', [HarpaDataController::class, 'importDonationsForm'])->name('import_donasi');
        Route::post('/import-donasi', [HarpaDataController::class, 'importDonationsSubmit'])->name('import_donasi.submit');
        Route::post('/import-donasi/prepare', [HarpaDataController::class, 'importDonationsPrepare'])->name('import_donasi.prepare');
        Route::post('/import-donasi/chunk', [HarpaDataController::class, 'importDonationsChunk'])->name('import_donasi.chunk');
        Route::post('/import-donasi/manual', [HarpaDataController::class, 'storeManualDonation'])->name('import_donasi.manual');
        Route::match(['get', 'post', 'delete'], '/transactions/{donasiId}/delete', [HarpaDataController::class, 'deleteTransaction'])->name('transaction.delete');
        Route::get('/blast', [HarpaDataController::class, 'blastHistory'])->name('blast_history');
        Route::post('/blast', [HarpaDataController::class, 'importBlastSubmit'])->name('blast.submit');
        Route::post('/blast/manual', [HarpaDataController::class, 'storeManualBlast'])->name('blast.manual');
        Route::get('/wbs', [HarpaDataController::class, 'wbsPro'])->name('wbs');
        Route::post('/wbs', [HarpaDataController::class, 'importWbsSubmit'])->name('wbs.submit');
        Route::post('/wbs/manual', [HarpaDataController::class, 'storeManualDeadNumber'])->name('wbs.manual');

        // Unduh Template Format File CSV / Excel
        Route::get('/templates/{type}', [HarpaDataController::class, 'downloadTemplate'])->name('template.download');

        // Alur C, D, F & Settings
        Route::get('/rekap', [HarpaDataController::class, 'rekapSegmen'])->name('rekap');
        Route::get('/rekap/export', [HarpaDataController::class, 'exportRekapSegmen'])->name('rekap.export');
        Route::get('/blast/export', [HarpaDataController::class, 'exportBlastHistory'])->name('blast.export');
        Route::get('/wbs/export', [HarpaDataController::class, 'exportWbsPro'])->name('wbs.export');
        Route::get('/workbook/{workbook}', [HarpaDataController::class, 'exportWorkbook'])->name('workbook.export');
        Route::get('/daftar-kirim', [HarpaDataController::class, 'daftarKirim'])->name('daftar_kirim');
        Route::post('/daftar-kirim/update-status', [HarpaDataController::class, 'updateDaftarKirimStatus'])->name('daftar_kirim.update_status');
        Route::get('/daftar-kirim/export/{type}', [HarpaDataController::class, 'exportDaftarKirim'])->name('daftar_kirim.export');
        Route::get('/laporan', [HarpaDataController::class, 'laporanAnalitik'])->name('laporan');
        Route::post('/laporan/update-nomor-baru', [HarpaDataController::class, 'updateNomorBaru'])->name('laporan.update_nomor_baru');
        Route::get('/laporan/export/{type}', [HarpaDataController::class, 'exportLaporanAnalitik'])->name('laporan.export');
        Route::post('/laporan/sync', [HarpaDataController::class, 'syncWebDonations'])->name('laporan.sync');
        Route::get('/settings', [HarpaDataController::class, 'settings'])->name('settings');
        Route::post('/settings', [HarpaDataController::class, 'updateSettings'])->name('settings.update');
    });

    // Pengaturan Web & Konten Publik (Super Admin & Staff Media)
    Route::get('/admin/settings', [AdminController::class, 'settings'])->name('admin.settings');
    Route::post('/admin/settings/update', [AdminController::class, 'updateSettings'])->name('admin.settings.update');

    // Marketing & Meta Ads Routes (Super Admin, Staff Marketing & Staff Media)
    Route::prefix('admin/marketing')->name('admin.marketing.')->group(function () {
        Route::get('/dashboard', [MarketingController::class, 'dashboard'])->name('dashboard');
        Route::get('/ads', [MarketingController::class, 'index'])->name('index');
        Route::get('/ads/create', [MarketingController::class, 'create'])->name('create');
        Route::post('/ads/store', [MarketingController::class, 'store'])->name('store');
        Route::get('/ads/{id}/edit', [MarketingController::class, 'edit'])->name('edit');
        Route::put('/ads/{id}/update', [MarketingController::class, 'update'])->name('update');
        Route::delete('/ads/{id}/delete', [MarketingController::class, 'destroy'])->name('destroy');
        Route::get('/ads/export', [MarketingController::class, 'export'])->name('export');
        Route::post('/ads/import', [MarketingController::class, 'import'])->name('import');
        Route::get('/ads/template', [MarketingController::class, 'downloadTemplate'])->name('template');
    });

    // Super Admin Strictly Protected Routes (Kelola Staff, Web Settings, Master Karyawan, Evaluasi Kinerja)
    Route::middleware(['superadmin'])->group(function () {
        Route::get('/admin/users', [AdminController::class, 'users'])->name('admin.users');
        Route::post('/admin/users/store', [AdminController::class, 'storeUser'])->name('admin.users.store');
        Route::put('/admin/users/{id}/update', [AdminController::class, 'updateUser'])->name('admin.users.update');
        Route::delete('/admin/users/{id}/delete', [AdminController::class, 'deleteUser'])->name('admin.users.delete');
        Route::get('/admin/users/export', [AdminController::class, 'exportUsers'])->name('admin.users.export');
        Route::get('/admin/users/template', [AdminController::class, 'downloadUsersTemplate'])->name('admin.users.template');
        Route::post('/admin/users/import', [AdminController::class, 'importUsers'])->name('admin.users.import');
        Route::get('/admin/users/{id}/monitoring', [AdminController::class, 'userMonitoring'])->name('admin.users.monitoring');
        Route::post('/admin/users/{id}/tasks', [AdminController::class, 'assignTask'])->name('admin.users.assign_task');

        Route::get('/admin/karyawan', [AdminController::class, 'karyawanList'])->name('admin.karyawan');
        Route::post('/admin/karyawan/store', [AdminController::class, 'storeKaryawan'])->name('admin.karyawan.store');
        Route::put('/admin/karyawan/{id}/update', [AdminController::class, 'updateKaryawan'])->name('admin.karyawan.update');
        Route::delete('/admin/karyawan/{id}/delete', [AdminController::class, 'deleteKaryawan'])->name('admin.karyawan.delete');
        Route::get('/admin/karyawan/export', [AdminController::class, 'exportKaryawan'])->name('admin.karyawan.export');

        Route::get('/admin/performance', [AdminController::class, 'performanceList'])->name('admin.performance');

        Route::post('/admin/donors/bulk-delete', [AdminController::class, 'bulkDeleteDonors'])->name('admin.donors.bulk_delete');
        Route::post('/admin/transactions/bulk-delete', [AdminController::class, 'bulkDeleteTransactions'])->name('admin.transactions.bulk_delete');
        Route::post('/admin/harpa/import-donasi/batch-delete', [HarpaDataController::class, 'deleteDonationBatch'])->name('admin.harpa.import_donasi.batch_delete');
        Route::get('/admin/system-migrate', function () {
            if (!Auth::user()->isAdmin()) {
                abort(403, 'Akses ditolak: Hanya Super Admin yang berhak menjalankan migrasi database.');
            }

            $output = '';
            $migrateError = null;
            try {
                \Illuminate\Support\Facades\Artisan::call('optimize:clear');
                $output .= \Illuminate\Support\Facades\Artisan::output();
                \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
                $output .= \Illuminate\Support\Facades\Artisan::output();
            } catch (\Throwable $e) {
                $migrateError = $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
                \Illuminate\Support\Facades\Log::error('system-migrate failed: ' . $migrateError);
            }

            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }

            $lastCommit = 'N/A';
            if (function_exists('exec')) {
                try {
                    $gitOut = @exec('git log -n 1 --oneline');
                    if (!empty($gitOut)) {
                        $lastCommit = $gitOut;
                    }
                } catch (\Throwable $e) {
                    // Abaikan jika exec diblokir oleh hoster
                }
            }
            if ($lastCommit === 'N/A') {
                foreach ([base_path('../.git/HEAD'), base_path('.git/HEAD')] as $headPath) {
                    if (@is_file($headPath)) {
                        $head = trim((string) @file_get_contents($headPath));
                        $lastCommit = $head !== '' ? $head : 'N/A';
                        break;
                    }
                }
            }

            $statusColor = $migrateError ? '#fb7185' : '#10b981';
            $statusMsg = $migrateError
                ? "MIGRASI GAGAL: " . htmlspecialchars($migrateError)
                : "Status: Cache telah dibersihkan & OPcache direset.";

            return response(
                "<pre style='background:#0f172a;color:{$statusColor};padding:24px;border-radius:16px;font-family:monospace;font-size:14px;line-height:1.6;'>=== HASIL SINKRONISASI SERVER & DATABASE HOSTINGER ===\n\nCommit Aktif: "
                . htmlspecialchars($lastCommit)
                . "\n\nMigrasi Database:\n"
                . htmlspecialchars(trim($output) !== '' ? $output : "Semua tabel database sudah yang terbaru (Nothing to migrate).\n")
                . "\n{$statusMsg}\n\n<a href='/admin/donors-list' style='color:#38bdf8;font-weight:bold;text-decoration:underline;'>&larr; Buka List Donatur</a> | <a href='/admin/transactions-list' style='color:#38bdf8;font-weight:bold;text-decoration:underline;'>Buka List Transaksi</a></pre>",
                $migrateError ? 500 : 200
            );
        })->name('admin.system_migrate');
    });
});

// Field Worker Protected Routes
Route::middleware(['auth', 'field'])->group(function () {
    Route::get('/field/dashboard', [FieldController::class, 'dashboard'])->name('field.dashboard');
    Route::post('/field/attendance', [FieldController::class, 'attendanceStore'])->name('field.attendance.store');
    Route::post('/field/todo/store', [FieldController::class, 'todoStore'])->name('field.todo.store');
    Route::post('/field/todo/{id}/update', [FieldController::class, 'todoUpdate'])->name('field.todo.update');
    Route::post('/field/todo/{id}/move', [AdminController::class, 'moveTask'])->name('field.todo.move');
    Route::delete('/field/todo/{id}/delete', [AdminController::class, 'deleteTask'])->name('field.todo.delete');
    Route::get('/field/prospects', [FieldController::class, 'prospects'])->name('field.prospects');
    Route::post('/field/prospects/store', [FieldController::class, 'storeProspect'])->name('field.prospects.store');
    Route::post('/field/prospects/{id}/response', [FieldController::class, 'storeProspectResponse'])->name('field.prospects.response');
    
    // Additional staff features matching Vue
    Route::post('/field/campaigns/store', [FieldController::class, 'campaignStore'])->name('field.campaigns.store');
    Route::post('/field/campaigns/{id}/update', [FieldController::class, 'campaignUpdateStore'])->name('field.campaigns.update');
    Route::post('/field/news/store', [FieldController::class, 'newsStore'])->name('field.news.store');
    Route::post('/field/distributions/store', [FieldController::class, 'distributionStore'])->name('field.distributions.store');
    Route::post('/field/donations/store', [FieldController::class, 'storeManualDonation'])->name('field.donations.store');
});

require __DIR__.'/auth.php';

// Route utilitas untuk inisialisasi / menambahkan semua role akun di server (khusus Super Admin)
Route::get('/init-roles', function () {
    $commonPassword = \Illuminate\Support\Facades\Hash::make('password123');
    $rolesData = [
        ['name' => 'Admin Humanity', 'username' => 'admin', 'email' => 'admin@humanity.org', 'role' => 'admin'],
        ['name' => 'Super Admin Harpa', 'username' => 'admin_harpa', 'email' => 'admin@harpa.id', 'role' => 'admin'],
        ['name' => 'Rina Staff Keuangan', 'username' => 'finance', 'email' => 'finance@humanity.org', 'role' => 'finance'],
        ['name' => 'Staff Keuangan Harpa', 'username' => 'finance_harpa', 'email' => 'finance@harpa.id', 'role' => 'finance'],
        ['name' => 'Budi Petugas Lapangan', 'username' => 'petugas', 'email' => 'petugas@humanity.org', 'role' => 'field_worker'],
        ['name' => 'Petugas Lapangan Harpa', 'username' => 'petugas_harpa', 'email' => 'petugas@harpa.id', 'role' => 'field_worker'],
        ['name' => 'Fajri Manager Program', 'username' => 'program', 'email' => 'program@humanity.org', 'role' => 'program_manager'],
        ['name' => 'Manager Program Harpa', 'username' => 'program_harpa', 'email' => 'program@harpa.id', 'role' => 'program_manager'],
        ['name' => 'Dwi Staff CRM Telemarketing', 'username' => 'crm', 'email' => 'crm@humanity.org', 'role' => 'crm_staff'],
        ['name' => 'Staff CRM Harpa', 'username' => 'crm_harpa', 'email' => 'crm@harpa.id', 'role' => 'crm_staff'],
        ['name' => 'Siti Admin Data Entry', 'username' => 'operator', 'email' => 'operator@humanity.org', 'role' => 'operator'],
        ['name' => 'Operator Data Entry Harpa', 'username' => 'operator_harpa', 'email' => 'operator@harpa.id', 'role' => 'operator'],
        ['name' => 'Fadli Staff Marketing', 'username' => 'marketing', 'email' => 'marketing@humanity.org', 'role' => 'marketing'],
        ['name' => 'Staff Marketing Harpa', 'username' => 'marketing_harpa', 'email' => 'marketing@harpa.id', 'role' => 'marketing'],
        ['name' => 'Staff Media Humanity', 'username' => 'media', 'email' => 'media@humanity.org', 'role' => 'media'],
        ['name' => 'Staff Media Harpa', 'username' => 'media_harpa', 'email' => 'media@harpa.id', 'role' => 'media'],
        ['name' => 'Ahmad Donatur', 'username' => 'donatur', 'email' => 'donatur@humanity.org', 'role' => 'user'],
        ['name' => 'Donatur Harpa', 'username' => 'donatur_harpa', 'email' => 'donatur@harpa.id', 'role' => 'user'],
    ];

    $results = [];
    foreach ($rolesData as $data) {
        try {
            $user = \App\Models\User::where('email', $data['email'])->first();
            if ($user) {
                $user->update([
                    'name' => $data['name'],
                    'role' => $data['role'],
                    'password' => $commonPassword,
                ]);
                $results[] = "[AKTIF / UPDATE] {$data['role']}: {$data['email']} (username: {$user->username})";
            } else {
                $targetUsername = $data['username'];
                
                // Cek jika username sudah dipakai user lain
                $existingByUsername = \App\Models\User::where('username', $targetUsername)->first();
                if ($existingByUsername) {
                    // Update password akun lama jika rolenya sejenis agar bisa dipakai
                    if (!\Illuminate\Support\Facades\Hash::check('password123', $existingByUsername->password)) {
                        $existingByUsername->update(['password' => $commonPassword]);
                    }
                    $results[] = "[INFO] Username '{$targetUsername}' sudah dipakai akun: {$existingByUsername->email} (password disinkronkan ke password123)";
                    
                    // Buat username unik untuk akun email baru ini
                    $cleanDomain = str_replace(['@', '.', '-'], '_', explode('@', $data['email'])[1] ?? 'user');
                    $targetUsername = $data['username'] . '_' . $cleanDomain;
                    while (\App\Models\User::where('username', $targetUsername)->exists()) {
                        $targetUsername = $data['username'] . '_' . rand(100, 9999);
                    }
                }

                \App\Models\User::create([
                    'name' => $data['name'],
                    'username' => $targetUsername,
                    'email' => $data['email'],
                    'role' => $data['role'],
                    'password' => $commonPassword,
                ]);
                $results[] = "[BERHASIL DIBUAT] {$data['role']}: {$data['email']} (username: {$targetUsername})";
            }
        } catch (\Throwable $e) {
            $results[] = "[GAGAL] {$data['email']}: " . $e->getMessage();
        }
    }

    return response()->json([
        'status' => 'success',
        'message' => 'Semua akun role berhasil dibuat/diaktifkan dengan password: password123',
        'accounts' => $results
    ], 200, [], JSON_PRETTY_PRINT);
})->middleware(['auth', 'admin', 'superadmin'])->name('admin.init_roles');
