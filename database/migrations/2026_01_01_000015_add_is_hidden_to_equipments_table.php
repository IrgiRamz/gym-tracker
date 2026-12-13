<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipments', function (Blueprint $table) {
            // Alat yang dimatikan pelatih: tidak tampil di daftar utama dan tidak
            // dipakai program AI / pilihan gerakan, tapi tetap tersimpan.
            $table->boolean('is_hidden')->default(false)->after('is_available');
        });
    }

    public function down(): void
    {
        Schema::table('equipments', function (Blueprint $table) {
            $table->dropColumn('is_hidden');
        });
    }
};
