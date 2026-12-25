<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('channels', function (Blueprint $table) {
            $table->text('stream_url')->change();
            $table->text('source_logo')->nullable()->change();
            $table->text('custom_logo')->nullable()->change();
            $table->text('http_referrer')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('channels', function (Blueprint $table) {
            $table->string('stream_url', 1500)->change();
            $table->string('source_logo', 1000)->nullable()->change();
            $table->string('custom_logo', 1000)->nullable()->change();
            $table->string('http_referrer', 1000)->nullable()->change();
        });
    }
};
