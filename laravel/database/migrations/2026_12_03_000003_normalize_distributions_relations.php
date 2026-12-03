<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('distributions', 'campaign_id')) {
            Schema::table('distributions', function (Blueprint $table) {
                $table->foreignId('campaign_id')->nullable()->after('program_id')->constrained('campaigns')->nullOnDelete();
            });
        }

        // Migrate existing campaign-linked distributions cleanly before enforcing program_id FK
        $validProgramIds = DB::table('programs')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $validCampaignIds = DB::table('campaigns')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $rows = DB::table('distributions')->select('id', 'distribution_code', 'title', 'program_id', 'campaign_id')->get();
        foreach ($rows as $row) {
            if ($row->program_id === null) {
                continue;
            }

            $isFieldGpsStyle = empty($row->distribution_code) && !empty($row->title);
            $inPrograms = in_array((int) $row->program_id, $validProgramIds, true);
            $inCampaigns = in_array((int) $row->program_id, $validCampaignIds, true);

            if (($isFieldGpsStyle || !$inPrograms) && $inCampaigns && empty($row->campaign_id)) {
                DB::table('distributions')->where('id', $row->id)->update([
                    'campaign_id' => (int) $row->program_id,
                    'program_id'  => null,
                ]);
            } elseif (!$inPrograms) {
                DB::table('distributions')->where('id', $row->id)->update([
                    'program_id' => null,
                ]);
            }
        }

        // Enforce proper FK on distributions.program_id -> programs.id (aman bila sudah terpasang)
        $hasProgramFk = false;
        if (DB::getDriverName() === 'sqlite') {
            $hasProgramFk = collect(DB::select("PRAGMA foreign_key_list('distributions')"))->contains(fn ($fk) => $fk->from === 'program_id' && $fk->table === 'programs');
        }
        if (!$hasProgramFk && Schema::hasTable('programs')) {
            Schema::table('distributions', function (Blueprint $table) {
                $table->foreign('program_id')->references('id')->on('programs')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('distributions', function (Blueprint $table) {
            $table->dropForeign(['program_id']);
            if (Schema::hasColumn('distributions', 'campaign_id')) {
                $table->dropForeign(['campaign_id']);
                $table->dropColumn('campaign_id');
            }
        });
    }
};
