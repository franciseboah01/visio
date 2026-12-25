<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m3u_sources', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('url', 1000);
            $table->string('epg_url', 1000)->nullable();
            $table->boolean('exclude_geo_blocked')->default(true);
            $table->boolean('exclude_not_247')->default(false);
            $table->unsignedInteger('sync_interval_hours')->default(12);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_sync_status', 20)->nullable();
            $table->text('last_sync_message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m3u_sources');
    }
};
