<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blocked_ips', function (Blueprint $table) {
            $table->id();
            $table->string('cidr', 45)->unique()->comment('IP или CIDR-подсеть: 1.2.3.4 или 103.10.0.0/16 (IPv4/IPv6)');
            $table->string('note', 255)->default('')->comment('Кто это и почему заблокирован');
            $table->timestamp('expires_at')->nullable()->comment('Автоматическая разблокировка после этой даты (null — бессрочно)');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('hit_count')->default(0)->comment('Сколько раз пытался зайти, будучи заблокированным');
            $table->timestamp('last_hit_at')->nullable()->comment('Последняя заблокированная попытка');
            $table->timestamps();
        });

        Schema::create('blocked_ip_hits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blocked_ip_id')->constrained('blocked_ips')->cascadeOnDelete();
            $table->string('path', 255)->default('');
            $table->string('user_agent', 255)->default('');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('rate_limit_hits', function (Blueprint $table) {
            $table->id();
            $table->char('ip_hash', 64)->comment('sha256 IP — сам IP не храним в логе');
            $table->string('bucket', 32)->default('global')->comment('Лимит-бакет: global / analyzer');
            $table->timestamp('created_at')->nullable();
            $table->index(['ip_hash', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_limit_hits');
        Schema::dropIfExists('blocked_ip_hits');
        Schema::dropIfExists('blocked_ips');
    }
};
