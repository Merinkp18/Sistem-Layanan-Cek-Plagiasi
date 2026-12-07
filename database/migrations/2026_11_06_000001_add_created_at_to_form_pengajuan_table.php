<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('form_pengajuan')) {
            throw new RuntimeException('Tabel form_pengajuan harus tersedia sebelum migrasi waktu pencatatan dijalankan.');
        }

        if (! Schema::hasColumn('form_pengajuan', 'created_at')) {
            Schema::table('form_pengajuan', function (Blueprint $table): void {
                $table->timestamp('created_at')->nullable()->after('tanggal_pengajuan');
            });
        }

        DB::table('form_pengajuan')
            ->whereNull('created_at')
            ->update(['created_at' => DB::raw('tanggal_pengajuan')]);
    }

    public function down(): void
    {
        if (Schema::hasTable('form_pengajuan') && Schema::hasColumn('form_pengajuan', 'created_at')) {
            Schema::table('form_pengajuan', function (Blueprint $table): void {
                $table->dropColumn('created_at');
            });
        }
    }
};
