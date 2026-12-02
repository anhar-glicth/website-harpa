<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('donor_badges')) {
            Schema::create('donor_badges', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100)->unique();
                $table->decimal('min_amount', 15, 2)->default(0);
                $table->unsignedInteger('min_transactions')->default(0);
                $table->string('icon', 100)->default('fa-solid fa-medal');
                $table->string('color', 30)->default('slate');
                $table->string('description', 255)->nullable();
                $table->integer('sort_order')->default(0);
                $table->enum('status', ['Aktif', 'Non-Aktif'])->default('Aktif');
                $table->timestamps();
            });

            $now = now();
            DB::table('donor_badges')->insert([
                [
                    'name'             => 'SILVER',
                    'min_amount'       => 0,
                    'min_transactions' => 0,
                    'icon'             => 'fa-solid fa-medal',
                    'color'            => 'slate',
                    'description'      => 'Badge awal sahabat donatur kebaikan',
                    'sort_order'       => 1,
                    'status'           => 'Aktif',
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ],
                [
                    'name'             => 'GOLD',
                    'min_amount'       => 2000000,
                    'min_transactions' => 0,
                    'icon'             => 'fa-solid fa-award',
                    'color'            => 'amber',
                    'description'      => 'Kontributor dermawan dengan total donasi >= Rp 2.000.000',
                    'sort_order'       => 2,
                    'status'           => 'Aktif',
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ],
                [
                    'name'             => 'PLATINUM',
                    'min_amount'       => 10000000,
                    'min_transactions' => 0,
                    'icon'             => 'fa-solid fa-crown',
                    'color'            => 'sky',
                    'description'      => 'Donatur utama dengan total donasi >= Rp 10.000.000',
                    'sort_order'       => 3,
                    'status'           => 'Aktif',
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ],
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('donor_badges');
    }
};
