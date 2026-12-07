<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('form_pengajuan')) {
            throw new RuntimeException('Tabel form_pengajuan harus tersedia sebelum migrasi hasil pengajuan dijalankan.');
        }

        $addResultNote = ! Schema::hasColumn('form_pengajuan', 'catatan_hasil');
        $addEmailTimestamp = ! Schema::hasColumn('form_pengajuan', 'hasil_email_sent_at');

        if (! $addResultNote && ! $addEmailTimestamp) {
            return;
        }

        Schema::table('form_pengajuan', function (Blueprint $table) use ($addResultNote, $addEmailTimestamp): void {
            if ($addResultNote) {
                $table->text('catatan_hasil')->nullable();
            }

            if ($addEmailTimestamp) {
                $table->timestamp('hasil_email_sent_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('form_pengajuan')) {
            throw new RuntimeException('Tabel form_pengajuan tidak tersedia untuk membatalkan migrasi hasil pengajuan.');
        }

        $dropEmailTimestamp = Schema::hasColumn('form_pengajuan', 'hasil_email_sent_at');
        $dropResultNote = Schema::hasColumn('form_pengajuan', 'catatan_hasil');

        if (! $dropEmailTimestamp && ! $dropResultNote) {
            return;
        }

        Schema::table('form_pengajuan', function (Blueprint $table) use ($dropEmailTimestamp, $dropResultNote): void {
            if ($dropEmailTimestamp) {
                $table->dropColumn('hasil_email_sent_at');
            }

            if ($dropResultNote) {
                $table->dropColumn('catatan_hasil');
            }
        });
    }
};
