<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('audit_logs')) {
            Schema::create('audit_logs', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('sekolah_id', 64)->nullable()->index();
                $table->string('user_id', 64)->nullable();
                $table->string('user_email', 191)->nullable();
                $table->string('category', 40)->index();
                $table->string('action', 80)->index();
                $table->string('description', 500);
                $table->text('context_json')->nullable();
                $table->string('ip_address', 64)->nullable();
                $table->timestamp('created_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
