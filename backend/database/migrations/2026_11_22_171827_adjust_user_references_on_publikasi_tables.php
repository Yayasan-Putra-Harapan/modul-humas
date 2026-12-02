<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publikasi', function (Blueprint $table) {
            $table->renameColumn('master_user_id', 'pengaju_user_id');
        });

        Schema::table('publikasi', function (Blueprint $table) {
            $table->foreign('pengaju_user_id')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });

        Schema::table('persetujuan_publikasi', function (Blueprint $table) {
            $table->renameColumn(
                'master_user_id',
                'pemberi_persetujuan_user_id'
            );
        });

        Schema::table('persetujuan_publikasi', function (Blueprint $table) {
            $table->foreign('pemberi_persetujuan_user_id')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('persetujuan_publikasi', function (Blueprint $table) {
            $table->dropForeign(['pemberi_persetujuan_user_id']);
        });

        Schema::table('publikasi', function (Blueprint $table) {
            $table->dropForeign(['pengaju_user_id']);
        });

        Schema::table('persetujuan_publikasi', function (Blueprint $table) {
            $table->renameColumn(
                'pemberi_persetujuan_user_id',
                'master_user_id'
            );
        });

        Schema::table('publikasi', function (Blueprint $table) {
            $table->renameColumn('pengaju_user_id', 'master_user_id');
        });
    }
};
