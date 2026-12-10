<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('users')) {
            return;
        }

        $externalIds = DB::table('users')
            ->where(function ($q) {
                $q->where('email', 'like', '%@humanity.org')
                    ->orWhere('email', 'like', '%@abadi-ntb.com');
            })
            ->pluck('id')
            ->all();

        if (!empty($externalIds)) {
            $fallbackAdminId = DB::table('users')
                ->where('role', 'admin')
                ->whereNotIn('id', $externalIds)
                ->value('id');

            if (Schema::hasTable('campaigns') && Schema::hasColumn('campaigns', 'author_id') && $fallbackAdminId) {
                DB::table('campaigns')->whereIn('author_id', $externalIds)->update(['author_id' => $fallbackAdminId]);
            }
            if (Schema::hasTable('distributions') && Schema::hasColumn('distributions', 'worker_id')) {
                DB::table('distributions')->whereIn('worker_id', $externalIds)->update(['worker_id' => $fallbackAdminId]);
            }
            if (Schema::hasTable('donations') && Schema::hasColumn('donations', 'user_id')) {
                DB::table('donations')->whereIn('user_id', $externalIds)->update(['user_id' => null]);
            }
            if (Schema::hasTable('todo_list') && Schema::hasColumn('todo_list', 'assigned_by')) {
                DB::table('todo_list')->whereIn('assigned_by', $externalIds)->update(['assigned_by' => null]);
            }
            if (Schema::hasColumn('users', 'pic_prospect_id')) {
                DB::table('users')->whereIn('pic_prospect_id', $externalIds)->update(['pic_prospect_id' => null]);
            }

            DB::table('users')->whereIn('id', $externalIds)->delete();
        }

        if (Schema::hasTable('karyawans') && Schema::hasColumn('karyawans', 'email')) {
            DB::table('karyawans')
                ->where(function ($q) {
                    $q->where('email', 'like', '%@humanity.org')
                        ->orWhere('email', 'like', '%@abadi-ntb.com');
                })
                ->delete();
        }
    }

    public function down(): void
    {
        // Pembersihan akun eksternal tidak dikembalikan.
    }
};
