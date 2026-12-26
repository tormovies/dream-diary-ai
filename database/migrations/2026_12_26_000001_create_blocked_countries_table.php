<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blocked_countries', function (Blueprint $table) {
            $table->id();
            $table->string('code', 2)->unique()->comment('Код страны ISO 3166-1 alpha-2: SG, CN, IN...');
            $table->string('note', 255)->default('')->comment('Почему заблокирована');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('hit_count')->default(0)->comment('Сколько раз пытался зайти из страны');
            $table->timestamp('last_hit_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_countries');
    }
};
