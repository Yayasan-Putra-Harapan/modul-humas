<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interaksi', function (Blueprint $table) {
            if (!Schema::hasColumn('interaksi', 'status')) {
                $table->string('status', 40)->default('tercatat')->after('sumber_interaksi');
            }
        });

        Schema::table('prospek_ppdb', function (Blueprint $table) {
            if (!Schema::hasColumn('prospek_ppdb', 'chat_session_id')) {
                $table->foreignId('chat_session_id')
                    ->nullable()
                    ->after('pic_user_id')
                    ->constrained('chat_sessions')
                    ->nullOnDelete();
            }
            if (!Schema::hasColumn('prospek_ppdb', 'interaksi_id')) {
                $table->foreignId('interaksi_id')
                    ->nullable()
                    ->after('chat_session_id')
                    ->constrained('interaksi')
                    ->nullOnDelete();
            }
        });

        Schema::table('perencanaan_kegiatan', function (Blueprint $table) {
            if (!Schema::hasColumn('perencanaan_kegiatan', 'tahun_perencanaan')) {
                $table->unsignedSmallInteger('tahun_perencanaan')->default(2026)->after('lingkup');
            }
            if (!Schema::hasColumn('perencanaan_kegiatan', 'referensi_kegiatan_id')) {
                $table->foreignId('referensi_kegiatan_id')
                    ->nullable()
                    ->after('tahun_perencanaan')
                    ->constrained('perencanaan_kegiatan')
                    ->nullOnDelete();
            }
            if (!Schema::hasColumn('perencanaan_kegiatan', 'keputusan_evaluasi')) {
                $table->string('keputusan_evaluasi', 60)->nullable()->after('catatan_evaluasi');
            }
            if (!Schema::hasColumn('perencanaan_kegiatan', 'rekomendasi_tahun_berikutnya')) {
                $table->text('rekomendasi_tahun_berikutnya')->nullable()->after('keputusan_evaluasi');
            }
        });
    }

    public function down(): void
    {
        Schema::table('perencanaan_kegiatan', function (Blueprint $table) {
            if (Schema::hasColumn('perencanaan_kegiatan', 'referensi_kegiatan_id')) {
                $table->dropForeign(['referensi_kegiatan_id']);
                $table->dropColumn('referensi_kegiatan_id');
            }
            foreach (['tahun_perencanaan', 'keputusan_evaluasi', 'rekomendasi_tahun_berikutnya'] as $col) {
                if (Schema::hasColumn('perencanaan_kegiatan', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('prospek_ppdb', function (Blueprint $table) {
            if (Schema::hasColumn('prospek_ppdb', 'chat_session_id')) {
                $table->dropForeign(['chat_session_id']);
                $table->dropColumn('chat_session_id');
            }
            if (Schema::hasColumn('prospek_ppdb', 'interaksi_id')) {
                $table->dropForeign(['interaksi_id']);
                $table->dropColumn('interaksi_id');
            }
        });

        Schema::table('interaksi', function (Blueprint $table) {
            if (Schema::hasColumn('interaksi', 'status')) {
                $table->dropColumn('status');
            }
        });
    }
};
