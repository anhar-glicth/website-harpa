<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Amankan data bila ada di tabel duplikat payment_vias lalu hapus tabel duplikatnya
        if (Schema::hasTable('payment_vias')) {
            $orphanedRows = DB::table('payment_vias')->get();
            foreach ($orphanedRows as $row) {
                $exists = DB::table('payment_via')->where('name', $row->name)->exists();
                if (!$exists) {
                    DB::table('payment_via')->insert([
                        'name'       => $row->name,
                        'provider'   => $row->bank_name ?? null,
                        'account_no' => $row->account_number ?? null,
                        'status'     => !empty($row->is_active) ? 'Aktif' : 'Non-Aktif',
                        'created_at' => $row->created_at ?? now(),
                        'updated_at' => $row->updated_at ?? now(),
                    ]);
                }
            }
            Schema::dropIfExists('payment_vias');
        }

        // 2. Pastikan ref_campaign_alias.program_id valid lalu pasang FK -> programs.id
        if (Schema::hasTable('ref_campaign_alias') && Schema::hasColumn('ref_campaign_alias', 'program_id')) {
            $validProgramIds = DB::table('programs')->pluck('id')->map(fn ($id) => (int) $id)->all();
            if (!empty($validProgramIds)) {
                DB::table('ref_campaign_alias')
                    ->whereNotNull('program_id')
                    ->whereNotIn('program_id', $validProgramIds)
                    ->update(['program_id' => null]);
            } else {
                DB::table('ref_campaign_alias')->update(['program_id' => null]);
            }

            $hasAliasProgramFk = false;
            if (DB::getDriverName() === 'sqlite') {
                $hasAliasProgramFk = collect(DB::select("PRAGMA foreign_key_list('ref_campaign_alias')"))->contains(fn ($fk) => $fk->from === 'program_id' && $fk->table === 'programs');
            }
            if (!$hasAliasProgramFk && Schema::hasTable('programs')) {
                Schema::table('ref_campaign_alias', function (Blueprint $table) {
                    $table->foreign('program_id')->references('id')->on('programs')->nullOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ref_campaign_alias')) {
            Schema::table('ref_campaign_alias', function (Blueprint $table) {
                $table->dropForeign(['program_id']);
            });
        }

        if (!Schema::hasTable('payment_vias')) {
            Schema::create('payment_vias', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('account_number')->nullable();
                $table->string('account_name')->nullable();
                $table->string('bank_name')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
    }
};
