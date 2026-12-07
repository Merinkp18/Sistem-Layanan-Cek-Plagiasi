<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_report_downloads', function (Blueprint $table): void {
            $table->id();
            $table->string('report_type', 20);
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->string('created_by', 150);
            $table->timestamps();

            $table->index(['report_type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_report_downloads');
    }
};
