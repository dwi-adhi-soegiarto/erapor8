<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('dapodik_kirim_snapshot')) {
            Schema::create('dapodik_kirim_snapshot', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('sekolah_id', 64)->index();
                $table->string('semester_id', 10)->index();
                $table->string('rombongan_belajar_id', 64)->index();
                $table->string('pembelajaran_id', 64)->nullable()->index();
                $table->string('id_evaluasi', 64);
                $table->string('anggota_rombel_id', 64);
                $table->string('nilai_akhir_id', 64)->nullable();
                $table->float('nilai_terkirim')->nullable();
                $table->timestamp('sent_at')->nullable()->index();
                $table->string('sent_by', 191)->nullable();

                $table->unique(['id_evaluasi', 'anggota_rombel_id'], 'dks_evaluasi_anggota_unique');
                $table->index(['sekolah_id', 'semester_id', 'rombongan_belajar_id'], 'dks_sek_sem_rombel_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dapodik_kirim_snapshot');
    }
};
