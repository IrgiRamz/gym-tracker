<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_measurements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->date('measured_at');
            $table->decimal('weight_kg', 5, 1);
            $table->decimal('fat_percent', 5, 2)->nullable();
            $table->decimal('visceral_fat', 5, 2)->nullable();
            // Lemak bawah kulit (subcutaneous) per segmen, persen
            $table->decimal('subq_whole', 5, 2)->nullable();
            $table->decimal('subq_trunk', 5, 2)->nullable();
            $table->decimal('subq_arms', 5, 2)->nullable();
            $table->decimal('subq_legs', 5, 2)->nullable();
            // Otot rangka (skeletal muscle) per segmen, persen
            $table->decimal('muscle_whole', 5, 2)->nullable();
            $table->decimal('muscle_trunk', 5, 2)->nullable();
            $table->decimal('muscle_arms', 5, 2)->nullable();
            $table->decimal('muscle_legs', 5, 2)->nullable();
            $table->decimal('waist_cm', 5, 1)->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_measurements');
    }
};
