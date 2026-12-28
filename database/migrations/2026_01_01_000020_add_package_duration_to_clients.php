<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->unsignedTinyInteger('package_months')->nullable();
            $table->unsignedSmallInteger('package_total_sessions')->nullable();
            $table->date('package_started_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn(['package_months', 'package_total_sessions', 'package_started_at']);
        });
    }
};
