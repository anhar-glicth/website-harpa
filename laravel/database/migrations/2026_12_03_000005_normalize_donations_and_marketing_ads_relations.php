<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('donations')) {
            Schema::table('donations', function (Blueprint $table) {
                if (!Schema::hasColumn('donations', 'donor_channel_id')) {
                    if (Schema::hasTable('donor_channels')) {
                        $table->foreignId('donor_channel_id')
                            ->nullable()
                            ->after('payment_via_id')
                            ->constrained('donor_channels')
                            ->nullOnDelete();
                    } else {
                        $table->unsignedBigInteger('donor_channel_id')->nullable()->after('payment_via_id');
                    }
                }

                if (!Schema::hasColumn('donations', 'pic_user_id')) {
                    $table->foreignId('pic_user_id')
                        ->nullable()
                        ->after('donor_channel_id')
                        ->constrained('users')
                        ->nullOnDelete();
                }
            });

            // Backfill donor_channel_id dari donations.source bila cocok dengan donor_channels (name / code)
            if (Schema::hasTable('donor_channels') && Schema::hasColumn('donations', 'source')) {
                $channels = DB::table('donor_channels')->get(['id', 'name', 'code']);
                $channelMap = [];
                foreach ($channels as $ch) {
                    $nameKey = strtolower(trim((string) $ch->name));
                    $codeKey = strtolower(trim((string) ($ch->code ?? '')));
                    if ($nameKey !== '') {
                        $channelMap[$nameKey] = (int) $ch->id;
                    }
                    if ($codeKey !== '' && !isset($channelMap[$codeKey])) {
                        $channelMap[$codeKey] = (int) $ch->id;
                    }
                }

                if (!empty($channelMap)) {
                    $donationsWithSource = DB::table('donations')
                        ->whereNull('donor_channel_id')
                        ->whereNotNull('source')
                        ->where('source', '!=', '')
                        ->get(['id', 'source']);

                    foreach ($donationsWithSource as $don) {
                        $key = strtolower(trim((string) $don->source));
                        if ($key !== '' && isset($channelMap[$key])) {
                            DB::table('donations')
                                ->where('id', $don->id)
                                ->update(['donor_channel_id' => $channelMap[$key]]);
                        }
                    }
                }
            }

            // Backfill pic_user_id dari donations.pic bila cocok dengan users.name
            if (Schema::hasTable('users') && Schema::hasColumn('donations', 'pic')) {
                $users = DB::table('users')->get(['id', 'name']);
                $userMap = [];
                foreach ($users as $u) {
                    $nameKey = strtolower(trim((string) $u->name));
                    if ($nameKey !== '' && !isset($userMap[$nameKey])) {
                        $userMap[$nameKey] = (int) $u->id;
                    }
                }

                if (!empty($userMap)) {
                    $donationsWithPic = DB::table('donations')
                        ->whereNull('pic_user_id')
                        ->whereNotNull('pic')
                        ->where('pic', '!=', '')
                        ->get(['id', 'pic']);

                    foreach ($donationsWithPic as $don) {
                        $key = strtolower(trim((string) $don->pic));
                        if ($key !== '' && isset($userMap[$key])) {
                            DB::table('donations')
                                ->where('id', $don->id)
                                ->update(['pic_user_id' => $userMap[$key]]);
                        }
                    }
                }
            }
        }

        if (Schema::hasTable('marketing_ads_data')) {
            Schema::table('marketing_ads_data', function (Blueprint $table) {
                if (!Schema::hasColumn('marketing_ads_data', 'program_id')) {
                    if (Schema::hasTable('programs')) {
                        $table->foreignId('program_id')
                            ->nullable()
                            ->after('campaign_id')
                            ->constrained('programs')
                            ->nullOnDelete();
                    } else {
                        $table->unsignedBigInteger('program_id')->nullable()->after('campaign_id');
                    }
                }
            });

            // Backfill program_id dari marketing_ads_data.program_name bila cocok dengan programs.name
            if (Schema::hasTable('programs') && Schema::hasColumn('marketing_ads_data', 'program_name')) {
                $programs = DB::table('programs')->get(['id', 'name']);
                $programMap = [];
                foreach ($programs as $prog) {
                    $nameKey = strtolower(trim((string) $prog->name));
                    if ($nameKey !== '' && !isset($programMap[$nameKey])) {
                        $programMap[$nameKey] = (int) $prog->id;
                    }
                }

                if (!empty($programMap)) {
                    $adsWithProgram = DB::table('marketing_ads_data')
                        ->whereNull('program_id')
                        ->whereNotNull('program_name')
                        ->where('program_name', '!=', '')
                        ->get(['id', 'program_name']);

                    foreach ($adsWithProgram as $ad) {
                        $key = strtolower(trim((string) $ad->program_name));
                        if ($key !== '' && isset($programMap[$key])) {
                            DB::table('marketing_ads_data')
                                ->where('id', $ad->id)
                                ->update(['program_id' => $programMap[$key]]);
                        }
                    }
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('marketing_ads_data') && Schema::hasColumn('marketing_ads_data', 'program_id')) {
            Schema::table('marketing_ads_data', function (Blueprint $table) {
                $table->dropForeign(['program_id']);
                $table->dropColumn('program_id');
            });
        }

        if (Schema::hasTable('donations')) {
            Schema::table('donations', function (Blueprint $table) {
                if (Schema::hasColumn('donations', 'pic_user_id')) {
                    $table->dropForeign(['pic_user_id']);
                    $table->dropColumn('pic_user_id');
                }
                if (Schema::hasColumn('donations', 'donor_channel_id')) {
                    $table->dropForeign(['donor_channel_id']);
                    $table->dropColumn('donor_channel_id');
                }
            });
        }
    }
};
