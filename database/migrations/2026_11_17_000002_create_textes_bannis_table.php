<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('textes_bannis', function (Blueprint $table) {
            $table->id();
            $table->text('texte');
            $table->string('empreinte', 64)->unique();
            $table->text('motif')->nullable();
            $table->foreignId('origine_id')->constrained('bibliotheques');
            $table->string('statut', 20)->default('propose');
            $table->timestamp('decide_le')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('textes_bannis');
    }
};
