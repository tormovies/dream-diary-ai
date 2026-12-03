<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('metrika_query_page_stats', function (Blueprint $table) {
            $table->id();
            $table->string('counter_id')->index();
            $table->date('date');
            $table->string('query_hash', 64);
            $table->text('query');
            $table->string('path_hash', 64);
            $table->text('path');
            $table->unsignedBigInteger('visits')->default(0);
            $table->unsignedBigInteger('users')->default(0);
            $table->timestamps();
            $table->unique(['counter_id', 'date', 'query_hash', 'path_hash'], 'metrika_query_page_stats_unique');
            $table->index(['counter_id', 'date', 'path_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('metrika_query_page_stats');
    }
};
