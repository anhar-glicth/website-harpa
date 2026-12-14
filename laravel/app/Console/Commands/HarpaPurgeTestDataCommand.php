<?php

namespace App\Console\Commands;

use App\Services\Harpa\HarpaDataEngineService;
use Illuminate\Console\Command;

class HarpaPurgeTestDataCommand extends Command
{
    protected $signature = 'harpa:purge-test-data
        {--scope=trial_dec9 : Cakupan data (trial_dec9 atau all_harpa_transactions)}
        {--dry-run : Tampilkan jumlah data yang akan dihapus tanpa menghapus}';

    protected $description = 'Kosongkan 5.005 donatur contoh, blast manual, dan data uji coba 3-9 Des 2026 dengan aman tanpa menghapus master/staf.';

    public function handle(HarpaDataEngineService $engine): int
    {
        $scope = (string) $this->option('scope');
        $dryRun = (bool) $this->option('dry-run');

        $res = $engine->purgeSampleAndTestData($dryRun, $scope);

        $this->info(($dryRun ? '[DRY RUN] ' : '[SELESAI] ') . "Ringkasan pembersihan ({$scope}):");
        $this->line("- Transaksi Harpa: {$res['transaksi']}");
        $this->line("- Master Donatur Harpa: {$res['donatur_harpa']}");
        $this->line("- Raw Blast Everpro/Manual: {$res['raw_blast']}");
        $this->line("- Hasil Cek WA (WBS Pro): {$res['raw_cek_wa']}");
        $this->line("- Salinan Donations Web (is_imported/IM/FH/WA): {$res['web_donations']}");
        $this->line("- Akun Dummy Donatur di Web (users role=user): {$res['web_donors']}");

        if ($dryRun) {
            $this->comment('Jalankan ulang tanpa --dry-run untuk mengeksekusi pembersihan.');
        }

        return self::SUCCESS;
    }
}
