<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('form_pengajuan')) {
            throw new RuntimeException('Tabel form_pengajuan harus tersedia sebelum migrasi jenis pengajuan dijalankan.');
        }

        if (Schema::hasColumn('form_pengajuan', 'jenis_pengajuan')) {
            return;
        }

        Schema::table('form_pengajuan', function (Blueprint $table): void {
            $table->string('jenis_pengajuan', 20)->nullable()->after('tujuan_cek');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('form_pengajuan')) {
            throw new RuntimeException('Tabel form_pengajuan tidak tersedia untuk membatalkan migrasi jenis pengajuan.');
        }

        if (! Schema::hasColumn('form_pengajuan', 'jenis_pengajuan')) {
            return;
        }

        Schema::table('form_pengajuan', function (Blueprint $table): void {
            $table->dropColumn('jenis_pengajuan');
        });
    }
};
