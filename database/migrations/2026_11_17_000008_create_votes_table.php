<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('votes', function (Blueprint $table) {
            $table->foreignId('utilisateur_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('adresse_id')->constrained('adresses');
            $table->tinyInteger('valeur');
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['utilisateur_id', 'adresse_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('votes');
    }
};
