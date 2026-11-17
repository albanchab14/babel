<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bibliotheques', function (Blueprint $table) {
            $table->id();
            $table->string('identifiant', 40)->unique();
            $table->string('nom');
            $table->text('description')->nullable();
            $table->string('url_actuelle');
            $table->boolean('est_locale')->default(false);
            $table->string('etat', 20)->default('inconnu');
            $table->unsignedInteger('echecs_consecutifs')->default(0);
            $table->timestamp('dernier_contact_le')->nullable();
            $table->timestamp('vue_annuaire_le')->nullable();
            $table->string('empreinte_cle', 64)->nullable();
            $table->timestamp('cle_changee_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bibliotheques');
    }
};
