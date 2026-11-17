<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('game_officials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained('games')->cascadeOnDelete();
            $table->foreignId('official_id')->nullable()->constrained('officials')->nullOnDelete();
            $table->string('name_snapshot');
            $table->string('country_snapshot', 100)->nullable();
            $table->string('role', 50);
            $table->string('shirt_number', 10)->nullable();
            $table->timestamps();

            $table->index('game_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_officials');
    }
};
