<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blocked_countries', function (Blueprint $table) {
            $table->string('mode', 10)->default('block')->after('code')->comment('block — блокировать; monitor — только наблюдать и логировать');
        });

        Schema::create('country_request_logs', function (Blueprint $table) {
            $table->id();
            $table->string('country_code', 2)->comment('Код страны ISO 3166-1 alpha-2');
            $table->string('ip_address', 45)->nullable();
            $table->string('method', 10)->default('GET');
            $table->string('path', 255)->default('');
            $table->string('user_agent', 512)->default('');
            $table->string('referer', 512)->default('');
            $table->string('accept_language', 255)->default('');
            $table->timestamp('created_at')->nullable();
            $table->index(['country_code', 'created_at']);
            $table->index('created_at');
            $table->index('ip_address');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('country_request_logs');
        Schema::table('blocked_countries', function (Blueprint $table) {
            $table->dropColumn('mode');
        });
    }
};
