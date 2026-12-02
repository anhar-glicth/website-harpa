<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('prospects')) {
            return;
        }

        Schema::table('prospects', function (Blueprint $table) {
            if (!Schema::hasColumn('prospects', 'office_id')) {
                $table->foreignId('office_id')->nullable()->after('email')->constrained('offices')->nullOnDelete();
            }
            if (!Schema::hasColumn('prospects', 'pic_id')) {
                $table->unsignedBigInteger('pic_id')->nullable()->after('office_id');
                $table->foreign('pic_id')->references('id')->on('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('prospects', 'fundraiser_id')) {
                $table->foreignId('fundraiser_id')->nullable()->after('pic_id')->constrained('fundraisers')->nullOnDelete();
            }
            if (!Schema::hasColumn('prospects', 'media_id')) {
                $table->foreignId('media_id')->nullable()->after('fundraiser_id')->constrained('prospect_media')->nullOnDelete();
            }
            if (!Schema::hasColumn('prospects', 'method_id')) {
                $table->foreignId('method_id')->nullable()->after('media_id')->constrained('prospect_methods')->nullOnDelete();
            }
            if (!Schema::hasColumn('prospects', 'type_id')) {
                $table->foreignId('type_id')->nullable()->after('method_id')->constrained('prospect_types')->nullOnDelete();
            }
            if (!Schema::hasColumn('prospects', 'response_id')) {
                $table->foreignId('response_id')->nullable()->after('type_id')->constrained('master_prospect_responses')->nullOnDelete();
            }
            if (!Schema::hasColumn('prospects', 'program_group_id')) {
                $table->foreignId('program_group_id')->nullable()->after('response_id')->constrained('program_groups')->nullOnDelete();
            }
            if (!Schema::hasColumn('prospects', 'campaign_id')) {
                $table->foreignId('campaign_id')->nullable()->after('program_group_id')->constrained('campaigns')->nullOnDelete();
            }
            if (!Schema::hasColumn('prospects', 'segment')) {
                $table->string('segment', 100)->nullable()->after('campaign_id');
            }
            if (!Schema::hasColumn('prospects', 'potential_amount')) {
                $table->decimal('potential_amount', 15, 2)->default(0)->after('segment');
            }
            if (!Schema::hasColumn('prospects', 'address')) {
                $table->text('address')->nullable()->after('potential_amount');
            }
            if (!Schema::hasColumn('prospects', 'notes')) {
                $table->text('notes')->nullable()->after('address');
            }
            if (!Schema::hasColumn('prospects', 'prospect_date')) {
                $table->date('prospect_date')->nullable()->after('notes');
            }
            if (!Schema::hasColumn('prospects', 'converted_user_id')) {
                $table->unsignedBigInteger('converted_user_id')->nullable()->after('prospect_date');
                $table->foreign('converted_user_id')->references('id')->on('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('prospects', 'converted_at')) {
                $table->timestamp('converted_at')->nullable()->after('converted_user_id');
            }
            if (!Schema::hasColumn('prospects', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('converted_at');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('prospects')) {
            return;
        }

        $fkColumns = [
            'office_id', 'pic_id', 'fundraiser_id', 'media_id', 'method_id',
            'type_id', 'response_id', 'program_group_id', 'campaign_id', 'converted_user_id',
        ];

        Schema::table('prospects', function (Blueprint $table) use ($fkColumns) {
            foreach ($fkColumns as $col) {
                if (Schema::hasColumn('prospects', $col)) {
                    $table->dropForeign([$col]);
                }
            }

            $allColumns = array_merge($fkColumns, [
                'segment', 'potential_amount', 'address', 'notes',
                'prospect_date', 'converted_at', 'is_active',
            ]);
            $existing = array_values(array_filter($allColumns, fn($c) => Schema::hasColumn('prospects', $c)));
            if (!empty($existing)) {
                $table->dropColumn($existing);
            }
        });
    }
};
