<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('perencanaan_kegiatan', function (Blueprint $table) {
            $table->string('bidang_humas', 60)->nullable()->index()->after('lingkup');
            $table->string('lokasi_kegiatan', 255)->nullable()->after('anggaran');
            $table->unsignedInteger('jumlah_peserta')->nullable()->after('lokasi_kegiatan');
            $table->string('tautan_dokumentasi', 500)->nullable()->after('deskripsi');
            $table->text('catatan_dokumentasi')->nullable()->after('tautan_dokumentasi');
            $table->string('penanggung_jawab_dokumentasi', 255)->nullable()->after('catatan_dokumentasi');
        });

        Schema::table('interaksi', function (Blueprint $table) {
            $table->string('bidang_humas', 60)->nullable()->index()->after('jenis_interaksi');
        });
    }

    public function down(): void
    {
        Schema::table('interaksi', function (Blueprint $table) {
            $table->dropIndex(['bidang_humas']);
            $table->dropColumn('bidang_humas');
        });

        Schema::table('perencanaan_kegiatan', function (Blueprint $table) {
            $table->dropIndex(['bidang_humas']);
            $table->dropColumn([
                'bidang_humas',
                'lokasi_kegiatan',
                'jumlah_peserta',
                'tautan_dokumentasi',
                'catatan_dokumentasi',
                'penanggung_jawab_dokumentasi',
            ]);
        });
    }
};
