<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('submission_result_repair_requests')
            && ! Schema::hasColumn('submission_result_repair_requests', 'admin_read_at')) {
            Schema::table('submission_result_repair_requests', function (Blueprint $table): void {
                $table->timestamp('admin_read_at')->nullable()->after('requested_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('submission_result_repair_requests')
            && Schema::hasColumn('submission_result_repair_requests', 'admin_read_at')) {
            Schema::table('submission_result_repair_requests', function (Blueprint $table): void {
                $table->dropColumn('admin_read_at');
            });
        }
    }
};
