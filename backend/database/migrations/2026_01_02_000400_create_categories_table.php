<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('source_group_name', 191)->unique()->nullable();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->string('icon', 255)->nullable();
            $table->boolean('is_visible')->default(true)->index();
            $table->boolean('is_adult')->default(false)->index();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
