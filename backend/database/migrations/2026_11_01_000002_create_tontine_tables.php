<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Schéma métier de la tontine (cahier des charges F1 à F8).
 */
return new class extends Migration
{
    public function up(): void
    {
        // F1 — Tontines (« pots »)
        Schema::create('pots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tresorier_id')->constrained('tresoriers')->cascadeOnDelete();
            $table->string('nom');
            $table->unsignedInteger('montant'); // cotisation par échéance, en FCFA
            $table->enum('periode', ['quotidienne', 'hebdomadaire', 'mensuelle']);
            $table->date('date_debut');
            $table->unsignedTinyInteger('beneficiaires_par_tour')->default(1);
            $table->unsignedTinyInteger('delai_grace_jours')->default(2);
            $table->text('regle_sortie')->nullable();
            $table->boolean('rappels_auto')->default(true);
            $table->boolean('archive')->default(false);
            $table->timestamp('archive_le')->nullable();
            $table->timestamps();
        });

        // F2 — Membres
        Schema::create('membres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pot_id')->constrained('pots')->cascadeOnDelete();
            $table->string('nom');
            $table->string('telephone', 20);
            $table->string('adresse')->nullable();
            $table->string('photo')->nullable(); // chemin du fichier chiffré
            $table->boolean('a_whatsapp')->default(true);
            $table->unsignedInteger('ordre_tour')->nullable();
            $table->timestamp('consentement_date')->nullable();
            $table->string('consentement_ip', 45)->nullable();
            $table->boolean('archive')->default(false);
            $table->timestamps();

            $table->index(['pot_id', 'telephone']);
        });

        // F3 — Dossier membre : CNI et garanties (chiffrées)
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('membre_id')->constrained('membres')->cascadeOnDelete();
            $table->enum('type', ['cni_recto', 'cni_verso', 'autre_garantie']);
            $table->string('nom_original')->nullable();
            $table->string('mime')->nullable();
            $table->string('chemin_fichier');
            $table->string('empreinte_sha256', 64)->nullable();
            $table->boolean('chiffre')->default(true);
            $table->timestamps();
        });

        // F4 — Cotisations (Mobile Money via agrégateur ou espèces)
        Schema::create('cotisations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('membre_id')->constrained('membres')->cascadeOnDelete();
            $table->foreignId('pot_id')->constrained('pots')->cascadeOnDelete();
            $table->unsignedInteger('montant');
            $table->enum('mode_paiement', ['wave', 'orange_money', 'free_money', 'especes']);
            $table->enum('statut', ['en_attente', 'confirme', 'echoue', 'annule'])->default('en_attente');
            $table->string('reference', 40)->unique();            // référence interne (TNT-…)
            $table->string('fournisseur', 20)->nullable();         // paydunya | paytech | null (espèces)
            $table->string('token_fournisseur')->nullable()->index();
            $table->text('lien_paiement')->nullable();
            $table->json('reponse_fournisseur')->nullable();
            $table->string('telephone_payeur', 20)->nullable();
            $table->timestamp('date_paiement')->nullable();
            $table->string('recu_chemin')->nullable();
            $table->string('recu_empreinte', 64)->nullable();
            $table->string('saisi_par', 20)->default('systeme'); // systeme | tresorier
            $table->text('note')->nullable();
            $table->timestamps();
        });

        // Planification et versement des tours (objectif spécifique 3)
        Schema::create('tours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pot_id')->constrained('pots')->cascadeOnDelete();
            $table->foreignId('membre_id')->constrained('membres')->cascadeOnDelete();
            $table->unsignedInteger('numero');      // index de l'échéance (1 = première)
            $table->date('date_prevue');
            $table->unsignedInteger('montant_verse')->nullable();
            $table->timestamp('verse_le')->nullable();
            $table->enum('mode_versement', ['wave', 'orange_money', 'free_money', 'especes'])->nullable();
            $table->string('preuve_chemin')->nullable();
            $table->string('preuve_empreinte', 64)->nullable();
            $table->timestamp('annonce_le')->nullable();
            $table->timestamps();

            $table->unique(['pot_id', 'membre_id']);
        });

        // F6 — Journal de chaque envoi WhatsApp / SMS / appel
        Schema::create('notifications_envoyees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tresorier_id')->nullable()->constrained('tresoriers')->cascadeOnDelete();
            $table->foreignId('membre_id')->nullable()->constrained('membres')->nullOnDelete();
            $table->string('telephone', 20);
            $table->enum('canal', ['whatsapp', 'sms', 'appel']);
            $table->string('type', 30); // otp, rappel, recu, tour, escalade, lien_paiement, autre
            $table->text('contenu');
            $table->enum('statut', ['envoye', 'echec']);
            $table->string('fournisseur', 20)->nullable();
            $table->string('identifiant_fournisseur')->nullable()->index();
            $table->string('statut_livraison', 20)->nullable(); // queued, sent, delivered, read, failed, undelivered
            $table->boolean('repli_effectue')->default(false);
            $table->text('erreur')->nullable();
            $table->timestamps();

            $table->index(['membre_id', 'type', 'created_at']);
        });

        Schema::create('configurations_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tresorier_id')->unique()->constrained('tresoriers')->cascadeOnDelete();
            $table->boolean('rappels_whatsapp')->default(true);
            $table->boolean('repli_sms')->default(true);
            $table->boolean('appel_vocal_critique')->default(false);
            $table->unsignedTinyInteger('heure_rappel')->default(9);
            $table->unsignedTinyInteger('jours_avant_escalade')->default(7);
            $table->timestamps();
        });

        // F5 — Registre inaltérable, chaîné par trésorier·e
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tresorier_id')->nullable()->constrained('tresoriers')->nullOnDelete();
            $table->string('action', 50);
            $table->string('auteur');
            $table->text('description');
            $table->string('table_affectee', 50)->nullable();
            $table->unsignedBigInteger('ligne_id')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('hash_precedent', 64)->nullable();
            $table->string('signature_sha256', 64)->unique();
            $table->timestamp('horodatage');
            $table->timestamps();

            $table->index(['tresorier_id', 'id']);
        });

        // Contraintes légales — demandes au titre du CDP (loi 2008-12)
        Schema::create('demandes_cdp', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tresorier_id')->constrained('tresoriers')->cascadeOnDelete();
            $table->foreignId('membre_id')->nullable()->constrained('membres')->nullOnDelete();
            $table->string('membre_nom');
            $table->enum('type', ['acces', 'rectification', 'suppression']);
            $table->enum('statut', ['en_attente', 'traitee', 'rejetee'])->default('en_attente');
            $table->text('details')->nullable();
            $table->text('reponse')->nullable();
            $table->timestamp('traitee_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demandes_cdp');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('configurations_notifications');
        Schema::dropIfExists('notifications_envoyees');
        Schema::dropIfExists('tours');
        Schema::dropIfExists('cotisations');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('membres');
        Schema::dropIfExists('pots');
    }
};
