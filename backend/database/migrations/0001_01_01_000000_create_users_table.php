<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comptes trésorier·e·s (seuls utilisateurs techniques du système)
 * et codes OTP envoyés par SMS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tresoriers', function (Blueprint $table) {
            $table->id();
            $table->string('nom')->nullable();
            $table->string('telephone', 20)->unique();
            $table->timestamp('telephone_verifie_le')->nullable();
            $table->timestamp('derniere_connexion')->nullable();
            $table->timestamps();
        });

        Schema::create('otp_codes', function (Blueprint $table) {
            $table->id();
            $table->string('telephone', 20)->index();
            $table->string('code_hash');
            $table->unsignedTinyInteger('tentatives')->default(0);
            $table->timestamp('expire_le');
            $table->timestamp('utilise_le')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('otp_codes');
        Schema::dropIfExists('tresoriers');
    }
};
