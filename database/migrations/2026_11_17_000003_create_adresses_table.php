<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('adresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bibliotheque_id')->constrained('bibliotheques');
            $table->text('hexagone');
            $table->unsignedTinyInteger('mur');
            $table->unsignedTinyInteger('etagere');
            $table->unsignedTinyInteger('volume');
            $table->unsignedSmallInteger('page')->nullable();
            $table->string('empreinte', 64);
            $table->string('empreinte_livre', 64)->index();
            $table->foreignId('texte_banni_id')->nullable()->constrained('textes_bannis')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['bibliotheque_id', 'empreinte']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adresses');
    }
};
