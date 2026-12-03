<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('metrika_page_stats', function (Blueprint $table) {
            $table->id();
            $table->string('counter_id')->index();
            $table->date('date');
            $table->string('path_hash', 64);
            $table->text('path');
            $table->unsignedBigInteger('visits')->default(0);
            $table->unsignedBigInteger('users')->default(0);
            $table->unsignedBigInteger('pageviews')->default(0);
            $table->decimal('bounce_rate', 6, 2)->nullable();
            $table->decimal('avg_visit_duration_seconds', 10, 2)->nullable();
            $table->timestamps();
            $table->unique(['counter_id', 'date', 'path_hash'], 'metrika_page_stats_unique');
            $table->index(['counter_id', 'date']);
        });
        Schema::create('metrika_query_stats', function (Blueprint $table) {
            $table->id();
            $table->string('counter_id')->index();
            $table->date('date');
            $table->string('query_hash', 64);
            $table->text('query');
            $table->unsignedBigInteger('visits')->default(0);
            $table->unsignedBigInteger('users')->default(0);
            $table->timestamps();
            $table->unique(['counter_id', 'date', 'query_hash'], 'metrika_query_stats_unique');
            $table->index(['counter_id', 'date']);
        });
    }

    public function down(): void
    {
        foreach (['metrika_query_stats', 'metrika_page_stats'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
