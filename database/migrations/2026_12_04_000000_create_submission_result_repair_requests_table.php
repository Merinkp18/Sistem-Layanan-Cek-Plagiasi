<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('submission_result_repair_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('submission_id')->index();
            $table->string('requester_role', 30);
            $table->string('requester_identity', 100);
            $table->text('reason');
            $table->string('status', 30)->default('menunggu_diproses');
            $table->string('previous_result_path', 255);
            $table->string('replacement_result_path', 255)->nullable();
            $table->text('rejection_reason')->nullable();
            $table->unsignedInteger('admin_id')->nullable();
            $table->string('admin_name', 150)->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamps();

            $table->index(['submission_id', 'status']);
            $table->index(['status', 'requested_at']);
        });

        Schema::create('submission_result_repair_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('repair_request_id')->index();
            $table->string('actor_role', 30);
            $table->unsignedInteger('actor_id')->nullable();
            $table->string('actor_name', 150);
            $table->string('action', 30);
            $table->text('note')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_result_repair_events');
        Schema::dropIfExists('submission_result_repair_requests');
    }
};
