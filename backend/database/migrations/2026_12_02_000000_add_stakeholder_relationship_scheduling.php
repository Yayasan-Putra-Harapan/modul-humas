<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospek_ppdb', function (Blueprint $table) {
            $table->dateTime('jadwal_follow_up')->nullable()->after('catatan');
            $table->string('status_follow_up', 30)->default('belum_dijadwalkan')->after('jadwal_follow_up');
            $table->text('realisasi_follow_up')->nullable()->after('status_follow_up');
            $table->dateTime('tanggal_realisasi')->nullable()->after('realisasi_follow_up');
        });

        Schema::create('agenda_relasi', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('unit_id')->nullable()->index();
            $table->foreignId('pic_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('interaksi_id')->nullable()->constrained('interaksi')->nullOnDelete();
            $table->unsignedBigInteger('master_stakeholder_id')->nullable()->index();
            $table->unsignedBigInteger('master_vendor_id')->nullable()->index();
            $table->string('tipe_stakeholder', 50)->default('donatur'); // donatur, calon_siswa, mitra_media, alumni, orang_tua, komunitas
            $table->string('nama_stakeholder');
            $table->string('kontak', 100)->nullable();
            $table->string('judul_agenda');
            $table->text('tujuan')->nullable();
            $table->dateTime('tanggal_jadwal');
            $table->string('lokasi_atau_kanal', 150)->nullable();
            $table->string('status', 30)->default('terjadwal'); // terjadwal, terealisasi, dijadwalkan_ulang, dibatalkan
            $table->dateTime('tanggal_realisasi')->nullable();
            $table->text('hasil_realisasi')->nullable();
            $table->decimal('nilai_dukungan', 15, 2)->nullable();
            $table->text('rencana_tindak_lanjut')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agenda_relasi');

        Schema::table('prospek_ppdb', function (Blueprint $table) {
            $table->dropColumn([
                'jadwal_follow_up',
                'status_follow_up',
                'realisasi_follow_up',
                'tanggal_realisasi',
            ]);
        });
    }
};
