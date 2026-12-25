<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m3u_filter_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('m3u_source_id')->constrained()->cascadeOnDelete();
            $table->string('rule_type', 20); // include, exclude
            $table->string('field', 30); // group_title, country, language, channel_name, tvg_id, quality, url
            $table->string('operator', 20)->default('contains'); // equals, contains, starts_with, regex
            $table->string('value', 255);
            $table->boolean('is_active')->default(true);
            $table->integer('priority')->default(0);
            $table->timestamps();

            $table->index(['m3u_source_id', 'is_active', 'rule_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m3u_filter_rules');
    }
};
