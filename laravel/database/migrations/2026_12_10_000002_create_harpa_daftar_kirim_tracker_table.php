<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('harpa_daftar_kirim_tracker')) {
            Schema::create('harpa_daftar_kirim_tracker', function (Blueprint $table) {
                $table->id();
                $table->string('no_hp', 32)->index();
                $table->string('tab', 32)->default('jumat');
                $table->date('batch_date')->index();
                $table->string('status', 20)->default('PENDING');
                $table->text('catatan_crm')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->unique(['no_hp', 'tab', 'batch_date'], 'hdk_tracker_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('harpa_daftar_kirim_tracker');
    }
};
