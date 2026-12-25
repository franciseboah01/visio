<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m3u_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('m3u_source_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('running');
            $table->unsignedInteger('total_parsed')->default(0);
            $table->unsignedInteger('total_matched')->default(0);
            $table->unsignedInteger('total_created')->default(0);
            $table->unsignedInteger('total_updated')->default(0);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m3u_sync_logs');
    }
};
