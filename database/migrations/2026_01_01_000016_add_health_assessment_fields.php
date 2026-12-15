<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_measurements', function (Blueprint $table) {
            // Health assessment (materi Ade Rai): rasio pinggang-pinggul, tekanan
            // darah, dan detak jantung istirahat (RHR).
            $table->decimal('hip_cm', 5, 1)->nullable()->after('waist_cm');
            $table->unsignedSmallInteger('bp_systolic')->nullable()->after('hip_cm');
            $table->unsignedSmallInteger('bp_diastolic')->nullable()->after('bp_systolic');
            $table->unsignedSmallInteger('resting_hr')->nullable()->after('bp_diastolic');
        });
        Schema::table('clients', function (Blueprint $table) {
            // Kondisi khusus klien (mis. asma), dipakai menyesuaikan saran WA.
            $table->string('health_condition')->nullable()->after('goal_note');
        });
    }

    public function down(): void
    {
        Schema::table('client_measurements', function (Blueprint $table) {
            $table->dropColumn(['hip_cm', 'bp_systolic', 'bp_diastolic', 'resting_hr']);
        });
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('health_condition');
        });
    }
};
