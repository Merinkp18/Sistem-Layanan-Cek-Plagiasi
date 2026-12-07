<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_submission_result_changes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('submission_id')->index();
            $table->unsignedInteger('admin_id')->nullable();
            $table->string('admin_name', 150);
            $table->timestamp('changed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_submission_result_changes');
    }
};
