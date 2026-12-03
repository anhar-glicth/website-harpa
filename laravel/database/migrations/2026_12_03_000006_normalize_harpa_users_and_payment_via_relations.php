<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Hubungkan users.donor_id -> master_donatur.donatur_id
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (!Schema::hasColumn('users', 'donor_id')) {
                    if (Schema::hasTable('master_donatur')) {
                        $table->string('donor_id', 30)->nullable()->index()->after('last_prospect_media_id');
                        $table->foreign('donor_id')->references('donatur_id')->on('master_donatur')->nullOnDelete();
                    } else {
                        $table->string('donor_id', 30)->nullable()->index()->after('last_prospect_media_id');
                    }
                }
            });

            // Backfill users.donor_id dari master_nomor / master_donatur (kecualikan TANPA-NOMOR & DNR-ERR)
            if (Schema::hasTable('master_donatur')) {
                $donors = DB::table('master_donatur')
                    ->whereNotIn('donatur_id', ['TANPA-NOMOR', 'DNR-ERR'])
                    ->get(['donatur_id', 'no_hp', 'email']);

                $phoneMap = [];
                $emailMap = [];
                foreach ($donors as $dnr) {
                    $cleanHp = preg_replace('/[^0-9]/', '', (string) ($dnr->no_hp ?? ''));
                    if ($cleanHp !== '') {
                        if (str_starts_with($cleanHp, '0')) {
                            $cleanHp = '62' . substr($cleanHp, 1);
                        }
                        $phoneMap[$cleanHp] = $dnr->donatur_id;
                    }
                    $emailKey = strtolower(trim((string) ($dnr->email ?? '')));
                    if ($emailKey !== '') {
                        $emailMap[$emailKey] = $dnr->donatur_id;
                    }
                }

                if (Schema::hasTable('master_nomor')) {
                    foreach (DB::table('master_nomor')->whereNotIn('donatur_id', ['TANPA-NOMOR', 'DNR-ERR'])->get(['no_hp', 'donatur_id']) as $mn) {
                        $cleanHp = preg_replace('/[^0-9]/', '', (string) $mn->no_hp);
                        if ($cleanHp !== '' && !isset($phoneMap[$cleanHp])) {
                            $phoneMap[$cleanHp] = $mn->donatur_id;
                        }
                    }
                }

                if (!empty($phoneMap) || !empty($emailMap)) {
                    $users = DB::table('users')
                        ->whereNull('donor_id')
                        ->where('role', 'user')
                        ->get(['id', 'phone', 'email']);

                    foreach ($users as $u) {
                        $matchedId = null;
                        $uPhone = preg_replace('/[^0-9]/', '', (string) ($u->phone ?? ''));
                        if ($uPhone !== '') {
                            if (str_starts_with($uPhone, '0')) {
                                $uPhone = '62' . substr($uPhone, 1);
                            }
                            $matchedId = $phoneMap[$uPhone] ?? null;
                        }
                        if (!$matchedId && !empty($u->email)) {
                            $matchedId = $emailMap[strtolower(trim((string) $u->email))] ?? null;
                        }
                        if ($matchedId) {
                            DB::table('users')->where('id', $u->id)->update(['donor_id' => $matchedId]);
                        }
                    }
                }
            }
        }

        // 2. Hubungkan transaksi_donasi.payment_via_id -> payment_via.id
        if (Schema::hasTable('transaksi_donasi')) {
            Schema::table('transaksi_donasi', function (Blueprint $table) {
                if (!Schema::hasColumn('transaksi_donasi', 'payment_via_id')) {
                    if (Schema::hasTable('payment_via')) {
                        $table->foreignId('payment_via_id')
                            ->nullable()
                            ->after('bank_id')
                            ->constrained('payment_via')
                            ->nullOnDelete();
                    } else {
                        $table->unsignedBigInteger('payment_via_id')->nullable()->after('bank_id');
                    }
                }
            });

            if (Schema::hasTable('payment_via')) {
                $paymentVias = DB::table('payment_via')->get(['id', 'name', 'provider']);
                $txRows = DB::table('transaksi_donasi')
                    ->whereNull('payment_via_id')
                    ->get(['donasi_id', 'via_bayar', 'bank_id']);

                foreach ($txRows as $tx) {
                    $raw = trim((string) ($tx->via_bayar ?: ($tx->bank_id ?? '')));
                    if ($raw === '') {
                        continue;
                    }
                    $needle = strtolower($raw);
                    $cleanNeedle = trim(preg_replace('/^(transfer|bank|via|pembayaran)\s+/i', '', $needle));
                    $matchedId = null;

                    foreach ($paymentVias as $pv) {
                        $pvName = strtolower(trim((string) $pv->name));
                        if ($pvName === $needle) {
                            $matchedId = (int) $pv->id;
                            break;
                        }
                    }

                    if (!$matchedId && $cleanNeedle !== '') {
                        foreach ($paymentVias as $pv) {
                            $pvName = strtolower(trim((string) $pv->name));
                            $cleanPv = trim(preg_replace('/^(bank)\s+/i', '', $pvName));
                            if ($cleanPv === $cleanNeedle || str_contains($pvName, $cleanNeedle) || str_contains($cleanNeedle, $cleanPv)) {
                                $matchedId = (int) $pv->id;
                                break;
                            }
                        }
                    }

                    if ($matchedId) {
                        DB::table('transaksi_donasi')
                            ->where('donasi_id', $tx->donasi_id)
                            ->update(['payment_via_id' => $matchedId]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('transaksi_donasi') && Schema::hasColumn('transaksi_donasi', 'payment_via_id')) {
            Schema::table('transaksi_donasi', function (Blueprint $table) {
                $table->dropForeign(['payment_via_id']);
                $table->dropColumn('payment_via_id');
            });
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'donor_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropForeign(['donor_id']);
                $table->dropIndex(['donor_id']);
                $table->dropColumn('donor_id');
            });
        }
    }
};
