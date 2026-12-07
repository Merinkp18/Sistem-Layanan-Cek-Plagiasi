<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('smtp_host')->nullable();
            $table->unsignedSmallInteger('smtp_port')->nullable();
            $table->string('smtp_encryption', 10)->nullable();
            $table->string('smtp_username')->nullable();
            $table->text('smtp_password')->nullable();
            $table->string('from_address')->nullable();
            $table->string('from_name')->nullable();
            $table->timestamps();
        });

        Schema::create('email_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('template_key', 50)->unique();
            $table->string('subject');
            $table->longText('body');
            $table->timestamps();
        });

        Schema::create('email_outbox', function (Blueprint $table): void {
            $table->id();
            $table->string('dedupe_key')->unique();
            $table->string('template_key', 50);
            $table->string('recipient');
            $table->longText('variables');
            $table->string('status', 20)->index();
            $table->timestamp('sent_at')->nullable();
            $table->text('failure_message')->nullable();
            $table->timestamps();
        });

        Schema::create('staff_registration_rejections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('registration_id')->unique();
            $table->unsignedInteger('admin_id')->nullable();
            $table->text('reason');
            $table->timestamp('rejected_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_registration_rejections');
        Schema::dropIfExists('email_outbox');
        Schema::dropIfExists('email_templates');
        Schema::dropIfExists('email_settings');
    }
};
