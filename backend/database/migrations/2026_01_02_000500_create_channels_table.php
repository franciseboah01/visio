<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('m3u_source_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->char('external_hash', 64)->unique();
            $table->string('tvg_id', 191)->nullable()->index();
            $table->string('source_name', 191);
            $table->string('display_name', 191)->index();
            $table->string('quality', 20)->nullable();
            $table->boolean('is_geo_blocked')->default(false)->index();
            $table->boolean('is_not_247')->default(false)->index();
            $table->string('source_logo', 1000)->nullable();
            $table->string('custom_logo', 1000)->nullable();
            $table->string('country', 10)->nullable()->index();
            $table->string('language', 30)->nullable()->index();
            $table->string('stream_url', 1500);
            $table->string('http_user_agent', 500)->nullable();
            $table->string('http_referrer', 1000)->nullable();
            $table->boolean('is_active')->default(false)->index();
            $table->boolean('manual_override')->default(false);
            $table->boolean('is_adult')->default(false)->index();
            $table->integer('sort_order')->default(0);
            $table->string('health_status', 20)->default('unknown')->index();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('last_seen_in_m3u_at')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'category_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channels');
    }
};
