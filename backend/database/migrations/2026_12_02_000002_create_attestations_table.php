<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Attestations de participation éditées : référence unique et empreinte, vérifiables en ligne. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attestations', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->foreignId('membre_id')->constrained('membres')->cascadeOnDelete();
            $table->foreignId('pot_id')->constrained('pots')->cascadeOnDelete();
            $table->date('du')->nullable();
            $table->date('au')->nullable();
            $table->unsignedInteger('total');
            $table->unsignedInteger('nombre_versements');
            $table->json('references');
            $table->string('empreinte', 64);
            $table->timestamp('editee_le');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attestations');
    }
};
