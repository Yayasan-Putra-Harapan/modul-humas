<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interaksi', function (Blueprint $table) {
            $table->unsignedBigInteger('unit_id')->nullable()->after('master_user_id')->index();
        });

        Schema::table('masukan', function (Blueprint $table) {
            $table->text('arahan_pimpinan')->nullable()->after('status_masukan');
            $table->foreignId('pemberi_arahan_user_id')
                ->nullable()
                ->after('arahan_pimpinan')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('masukan', function (Blueprint $table) {
            $table->dropForeign(['pemberi_arahan_user_id']);
            $table->dropColumn(['arahan_pimpinan', 'pemberi_arahan_user_id']);
        });

        Schema::table('interaksi', function (Blueprint $table) {
            $table->dropColumn('unit_id');
        });
    }
};
