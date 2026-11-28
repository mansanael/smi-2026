# Tontine — application de gestion orientée trésorière

Application web **en production réelle** (aucun mode test, aucune simulation) conforme au cahier des charges
« Application de gestion de tontine orientée trésorière » :

| Exigence | Réalisation |
|---|---|
| Connexion | Téléphone + **code OTP envoyé par SMS réel** (API SMS Orange Sénégal ou Twilio). Le code n'est jamais affiché ni renvoyé au navigateur. |
| F1 Tontines | Création, modification, archivage ; montant, périodicité, date de début, bénéficiaires par tour, délai de tolérance, règles de sortie. |
| F2 / F3 Membres | Nom, téléphone, adresse, photo, CNI recto/verso et autres garanties **chiffrées (AES-256)**, consentement CDP obligatoire. |
| F4 Paiements | **Liens et QR codes de paiement réels** Wave / Orange Money / Free Money via **PayDunya ou PayTech en production**. Confirmation automatique par IPN signé + vérification de statut. Saisie des espèces. |
| F5 Registre | Registre horodaté, auteur identifié, **chaîné par SHA-256** (toute modification en base est détectée), propre à chaque trésorière, export PDF. |
| F6 Rappels | Rappels automatiques **WhatsApp réels** (Twilio), **repli SMS** si pas de WhatsApp / échec / non lu sous 24 h, **appel vocal** en escalade. |
| F7 Reçus | Reçu PDF scellé généré à chaque paiement, archivé et **envoyé automatiquement** au membre (WhatsApp ou SMS, lien signé). |
| F8 Attestations | Attestation de participation PDF + **attestation de remise du pot** (preuve si le membre arrête de cotiser après son tour) + page publique `/verifier/{référence}` pour la police ou un huissier. |
| Tours | Calendrier automatique selon l'ordre des membres, annonce automatique au bénéficiaire, enregistrement de la remise. |
| CDP (loi 2008-12) | Demandes d'accès (export JSON), rectification, suppression (destruction des pièces + anonymisation). |
| Smartphone bas de gamme | Interface mobile d'abord, grandes zones de clic, 120 Ko compressés, installable (PWA). |

> **Important :** « prêt à être utilisé » veut dire que le code appelle les vraies API. Pour que des SMS partent et que de
> l'argent réel soit encaissé, **il faut ouvrir les comptes ci-dessous et mettre vos clés dans `backend/.env`**. Sans clé,
> l'application refuse proprement l'action (« service SMS non configuré ») : elle ne simule jamais.

---

## 1. Comptes à ouvrir (clés réelles)

### a) SMS — code de connexion et repli des rappels (choisir un)

**Orange — API « SMS Senegal »** (recommandé, tarif local) : <https://developer.orange.com/apis/sms-sn>
1. Créer un compte développeur, puis une application (« MyApps ») et lui associer l'API *SMS Senegal*.
2. Acheter un bundle SMS (payable avec une ligne Orange).
3. Copier dans `.env` :
   ```
   SMS_DRIVER=orange
   ORANGE_SMS_CLIENT_ID=...
   ORANGE_SMS_CLIENT_SECRET=...
   ORANGE_SMS_SENDER_ADDRESS=+2210000        # valeur fixe imposée par Orange pour le Sénégal
   ORANGE_SMS_SENDER_NAME=TONTINE            # facultatif, si validé par Orange
   ```

**Ou Twilio SMS** : `SMS_DRIVER=twilio` + `TWILIO_MESSAGING_SERVICE_SID` (ou `TWILIO_SMS_FROM`).

### b) Twilio — WhatsApp Business et appels vocaux

<https://www.twilio.com/console> (compte payant « pay-as-you-go », comme recommandé au §9.4 du cahier).
1. Récupérer `TWILIO_ACCOUNT_SID` et `TWILIO_AUTH_TOKEN`.
2. **WhatsApp** : *Messaging → Senders → WhatsApp senders* : enregistrer votre numéro WhatsApp Business (vérification Meta). Mettre ce numéro dans `TWILIO_WHATSAPP_FROM`.
3. **Modèles WhatsApp** (obligatoires pour écrire à un membre qui ne vous a pas écrit depuis 24 h). Dans *Content Template Builder*, créer ces modèles (catégorie **Utility**, langue **French**), les faire approuver, puis copier leur Content SID (`HX…`) :

   | Variable `.env` | Texte du modèle à soumettre |
   |---|---|
   | `TWILIO_WA_TEMPLATE_RAPPEL` | `Bonjour {{1}}, rappel de la tontine « {{2}} » : il reste {{3}} à payer (échéance du {{4}}). Merci de régler auprès de la trésorière.` |
   | `TWILIO_WA_TEMPLATE_RECU` | `Reçu {{4}} : {{1}} a payé {{2}} pour la tontine « {{3}} ». Votre reçu PDF : {{5}}` |
   | `TWILIO_WA_TEMPLATE_TOUR` | `Bonne nouvelle {{1}} ! Votre tour dans la tontine « {{2}} » est prévu le {{3}}. Montant prévu : {{4}}.` |
   | `TWILIO_WA_TEMPLATE_LIEN_PAIEMENT` | `Bonjour {{1}}, pour payer votre cotisation de {{2}} (tontine « {{3}} »), ouvrez ce lien : {{4}}` |
   | `TWILIO_WA_TEMPLATE_ESCALADE` | `URGENT {{1}} : votre cotisation à la tontine « {{2}} » est en retard. Reste à payer : {{3}}. Contactez votre trésorière aujourd'hui.` |

   Tant qu'un modèle n'est pas renseigné, le message part en texte libre (accepté seulement dans la fenêtre de 24 h) ;
   en cas d'échec, **le SMS de repli part automatiquement**.
4. **Appels** : acheter un numéro Twilio avec la capacité *Voice* et autoriser le Sénégal dans *Voice → Geo permissions*. Mettre ce numéro dans `TWILIO_VOICE_FROM`.

### c) Paiement Mobile Money (choisir un)

**PayDunya** (par défaut) : <https://paydunya.com>
1. Créer un compte **Business**, fournir les pièces (NINEA/RCCM ou pièce d'identité) et faire **valider le compte** : c'est obligatoire pour encaisser en réel.
2. *Intégrez notre API → Configurer une application* : choisir le **mode Production**, activer les moyens **Wave Sénégal, Orange Money Sénégal, Free Money Sénégal**.
3. Copier les clés **de production** :
   ```
   PAIEMENT_FOURNISSEUR=paydunya
   PAYDUNYA_MASTER_KEY=...
   PAYDUNYA_PRIVATE_KEY=live_private_...
   PAYDUNYA_TOKEN=...
   ```
   L'URL de notification (IPN) est envoyée automatiquement avec chaque facture : `https://VOTRE_API/api/webhooks/paydunya`.

**PayTech** : <https://paytech.sn> — compte validé, clés dans `PAYTECH_API_KEY` / `PAYTECH_API_SECRET`,
`PAIEMENT_FOURNISSEUR=paytech`. IPN automatique : `https://VOTRE_API/api/webhooks/paytech`.

> Les IPN et les accusés WhatsApp **exigent une URL publique en HTTPS** (`APP_URL=https://…`). En local
> (`http://localhost`), les liens de paiement fonctionnent et le bouton « Vérifier » interroge l'agrégateur, mais la
> confirmation automatique arrive seulement par la tâche planifiée `tontine:verifier-paiements`.

---

## 2. Installation

Prérequis : PHP 8.3 (extensions `pdo_mysql`, `mbstring`, `gd`, `dom`, `curl`), Composer, MySQL/MariaDB, Node 20+.

```bash
# Backend
cd backend
composer install --no-dev --optimize-autoloader
cp .env.example .env          # puis remplir les clés (section 1) et la base de données
php artisan key:generate      # UNE SEULE FOIS — voir « Sauvegarde » ci-dessous
php artisan migrate --force
php artisan config:cache && php artisan route:cache

# Frontend
cd ../frontend
cp .env.example .env          # VITE_API_URL=https://VOTRE_API/api
npm ci && npm run build       # le site est dans frontend/dist/
```

**Tâches automatiques** (rappels, annonces de tour, vérification des paiements, repli SMS) — ajouter une ligne cron :

```
* * * * * cd /chemin/vers/backend && php artisan schedule:run >> /dev/null 2>&1
```

Lancer à la main : `php artisan tontine:rappels --force`, `php artisan tontine:verifier-paiements`.

### Mise en ligne (exemple VPS Ubuntu + Nginx)

- `api.votre-domaine.sn` → racine `backend/public` (PHP-FPM), certificat HTTPS (Let's Encrypt / certbot).
- `tontine.votre-domaine.sn` → fichiers statiques `frontend/dist` avec `try_files $uri /index.html;`.
- `backend/.env` : `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://api…`, `FRONTEND_URL=https://tontine…`.
- Droits d'écriture : `backend/storage` et `backend/bootstrap/cache` pour l'utilisateur du serveur web.

### Sauvegarde — à ne pas oublier

Les CNI et photos sont chiffrées avec `APP_KEY`. **Si cette clé est perdue ou régénérée, les pièces d'identité
deviennent illisibles.** Sauvegardez `backend/.env`, la base de données et le dossier `backend/storage/app/private`
(pièces chiffrées, reçus et attestations archivés).

---

## 3. Vérifier que tout fonctionne en réel (avant la soutenance)

1. Ouvrir le site, saisir votre numéro → **vous recevez le SMS** avec le code.
2. Créer une tontine (cotisation 100 FCFA), ajouter votre propre numéro comme membre.
3. *Encaisser* → Wave → « Créer le lien » : le lien arrive sur votre WhatsApp ; scannez le QR code, payez 100 FCFA.
4. Quelques secondes après : le statut passe à **Payé**, le reçu PDF arrive par WhatsApp, une ligne apparaît dans le *Registre*.
5. *Registre* → « Vérifier l'intégrité » : registre intact.

Tests automatisés (les appels aux fournisseurs y sont interceptés, aucun SMS ni paiement n'est émis) :

```bash
cd backend && php artisan test
```

---

## 4. Organisation du code

```
backend/
  app/Services/Messagerie/   OrangeSms, Twilio (SMS, WhatsApp, voix)
  app/Services/Paiement/     PayDunya, PayTech (production)
  app/Services/              NotificationService (hiérarchie WhatsApp → SMS → appel), PaiementService,
                             AuditService (registre chaîné), PdfService, PlanningService (tours), FichierChiffre
  app/Console/Commands/      tontine:rappels, tontine:verifier-paiements, tontine:repli-sms
  app/Http/Controllers/      API trésorière, WebhookController (IPN, accusés Twilio), PublicController (pages membres)
  resources/views/pdfs/      reçu, attestation, remise du pot, registre
  tests/Feature/             parcours complet de bout en bout
frontend/src/
  pages/                     Login, Tontines, Membres, Paiements, Tours, Notifications, Registre, Attestations, Confidentialite
```

**Base de données :** le schéma a été refait proprement. Sur une base existante, lancer `php artisan migrate:fresh --force`
(les anciennes données de test sont effacées).
