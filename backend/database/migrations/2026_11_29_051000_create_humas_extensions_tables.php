<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospek_ppdb', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('unit_id')->nullable()->index();
            $table->foreignId('pic_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nama_calon');
            $table->string('asal_sekolah')->nullable();
            $table->string('kontak', 100)->nullable();
            $table->string('sumber', 50)->default('Live Chat');
            $table->string('tahap', 30)->default('tanya_info'); // tanya_info, konsultasi, formulir, mendaftar, batal
            $table->text('catatan')->nullable();
            $table->timestamps();
        });

        Schema::create('faq_humas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('unit_id')->nullable()->index();
            $table->foreignId('pembuat_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kategori', 100)->default('Umum');
            $table->string('pertanyaan');
            $table->text('jawaban');
            $table->timestamps();
        });

        Schema::create('mitra_eksternal', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('unit_id')->nullable()->index();
            $table->foreignId('pembuat_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nama_mitra');
            $table->string('kategori', 80)->default('Media / Pers');
            $table->string('kontak_person')->nullable();
            $table->string('telepon', 100)->nullable();
            $table->string('email')->nullable();
            $table->text('catatan')->nullable();
            $table->timestamps();
        });

        Schema::table('publikasi', function (Blueprint $table) {
            $table->json('kanal_tayang')->nullable()->after('status_publikasi');
            $table->string('tautan_dokumentasi')->nullable()->after('kanal_tayang');
        });
    }

    public function down(): void
    {
        Schema::table('publikasi', function (Blueprint $table) {
            $table->dropColumn(['kanal_tayang', 'tautan_dokumentasi']);
        });
        Schema::dropIfExists('mitra_eksternal');
        Schema::dropIfExists('faq_humas');
        Schema::dropIfExists('prospek_ppdb');
    }
};
