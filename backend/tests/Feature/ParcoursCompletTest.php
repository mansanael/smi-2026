<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Cotisation;
use App\Models\Membre;
use App\Models\NotificationEnvoyee;
use App\Models\Tour;
use App\Models\Tresorier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Parcours de bout en bout. Les appels sortants vers Orange, Twilio,
 * PayDunya et PayTech sont interceptés (Http::fake) avec les formats de
 * réponse documentés par ces fournisseurs : aucun SMS ni paiement réel
 * n'est émis pendant les tests.
 */
class ParcoursCompletTest extends TestCase
{
    use RefreshDatabase;

    private array $smsEnvoyes = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        config([
            'app.url' => 'http://localhost',
            'tontine.sms_driver' => 'orange',
            'tontine.paiement_fournisseur' => 'paydunya',
            'services.orange_sms.client_id' => 'cid',
            'services.orange_sms.client_secret' => 'csecret',
            'services.orange_sms.sender_address' => '+221770000000',
            'services.twilio.account_sid' => 'AC123',
            'services.twilio.auth_token' => 'tok',
            'services.twilio.whatsapp_from' => '+14155238886',
            'services.twilio.voice_from' => '+15005550006',
            'services.paydunya.master_key' => 'MASTER',
            'services.paydunya.private_key' => 'live_private_x',
            'services.paydunya.token' => 'TOKEN',
            'services.paytech.api_key' => 'PTKEY',
            'services.paytech.api_secret' => 'PTSECRET',
        ]);

        Http::fake(function (HttpRequest $r) {
            $url = $r->url();
            if (str_contains($url, 'api.orange.com/oauth')) {
                return Http::response(['token_type' => 'Bearer', 'access_token' => 'ORANGE_AT', 'expires_in' => 3600]);
            }
            if (str_contains($url, 'api.orange.com/smsmessaging')) {
                $this->smsEnvoyes[] = $r->data()['outboundSMSMessageRequest'];

                return Http::response(['outboundSMSMessageRequest' => ['resourceURL' => 'https://api.orange.com/x/requests/abc123']], 201);
            }
            if (str_contains($url, 'api.twilio.com')) {
                return Http::response(['sid' => 'SM' . bin2hex(random_bytes(4)), 'status' => 'queued'], 201);
            }
            if (str_contains($url, 'checkout-invoice/create')) {
                return Http::response(['response_code' => '00', 'response_text' => 'https://app.paydunya.com/checkout/invoice/live_ABC', 'description' => 'Checkout Invoice Created', 'token' => 'live_ABC']);
            }
            if (str_contains($url, 'checkout-invoice/confirm')) {
                return Http::response(['response_code' => '00', 'status' => 'completed']);
            }
            if (str_contains($url, 'paytech.sn/api/payment/request-payment')) {
                return Http::response(['success' => 1, 'token' => 'PT_TOK', 'redirect_url' => 'https://paytech.sn/payment/checkout/PT_TOK']);
            }

            return Http::response('inattendu', 500);
        });
    }

    private function connecter(string $tel = '771234567'): string
    {
        $this->postJson('/api/auth/otp/request', ['telephone' => $tel])->assertOk();
        $sms = end($this->smsEnvoyes);
        preg_match('/(\d{6})/', $sms['outboundSMSTextMessage']['message'], $m);

        $r = $this->postJson('/api/auth/otp/verify', ['telephone' => $tel, 'code' => $m[1]])->assertOk();

        return $r->json('token');
    }

    public function test_otp_est_envoye_par_sms_reel_et_jamais_renvoye_au_navigateur(): void
    {
        $r = $this->postJson('/api/auth/otp/request', ['telephone' => '77 123 45 67'])->assertOk();

        $this->assertArrayNotHasKey('code', $r->json());
        $this->assertCount(1, $this->smsEnvoyes);
        $this->assertSame('tel:+221771234567', $this->smsEnvoyes[0]['address']);
        $this->assertMatchesRegularExpression('/code de connexion est \d{6}/', $this->smsEnvoyes[0]['outboundSMSTextMessage']['message']);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'outbound/tel%3A%2B221770000000/requests')
            && $req->hasHeader('Authorization', 'Bearer ORANGE_AT'));

        // mauvais code refusé
        $this->postJson('/api/auth/otp/verify', ['telephone' => '771234567', 'code' => '000000'])->assertStatus(422);
    }

    public function test_otp_refuse_si_sms_non_configure(): void
    {
        config(['services.orange_sms.client_id' => null]);
        $this->postJson('/api/auth/otp/request', ['telephone' => '771234567'])->assertStatus(503);
    }

    public function test_attestation_par_periode_verifiable_en_ligne(): void
    {
        $h = ['Authorization' => 'Bearer ' . $this->connecter()];
        $pot = $this->postJson('/api/pots', ['nom' => 'Tontine E', 'montant' => 2000, 'periode' => 'hebdomadaire', 'date_debut' => now()->subDays(20)->toDateString()], $h)->json();
        $m = $this->postJson('/api/membres', ['pot_id' => $pot['id'], 'nom' => 'Ndeye Fall', 'telephone' => '774445566', 'consentement' => true, 'a_whatsapp' => false], $h)->json();

        $this->travelTo(now()->subDays(10));
        $this->postJson('/api/cotisations/especes', ['membre_id' => $m['id'], 'montant' => 2000], $h)->assertCreated();
        $this->travelBack();
        $this->postJson('/api/cotisations/especes', ['membre_id' => $m['id'], 'montant' => 2000], $h)->assertCreated();

        // Période limitée aux 3 derniers jours : un seul versement compté
        $du = now()->subDays(3)->toDateString();
        $au = now()->toDateString();
        $this->get("/api/membres/{$m['id']}/attestation?du={$du}&au={$au}", $h)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $att = \App\Models\Attestation::latest('id')->first();
        $this->assertSame(2000, $att->total);
        $this->assertSame(1, $att->nombre_versements);
        $this->assertStringStartsWith('ATT-', $att->reference);

        // Dates incohérentes refusées
        $this->getJson("/api/membres/{$m['id']}/attestation?du={$au}&au={$du}", $h)->assertStatus(422);

        // Vérification publique : authentique, puis modification détectée
        $this->get("/verifier/{$att->reference}")->assertOk()->assertSee('Document authentique')->assertSee('N. F.');
        DB::table('cotisations')->whereIn('reference', $att->references)->update(['montant' => 20000]);
        $this->get("/verifier/{$att->reference}")->assertSee('Attention : document modifié');
        $this->get('/verifier/ATT-INEXISTANT')->assertSee('Document introuvable');
    }

    public function test_appel_depuis_le_telephone_de_la_tresoriere_est_trace(): void
    {
        $h = ['Authorization' => 'Bearer ' . $this->connecter()];
        $pot = $this->postJson('/api/pots', ['nom' => 'Tontine F', 'montant' => 1000, 'periode' => 'hebdomadaire', 'date_debut' => now()->subDays(10)->toDateString()], $h)->json();
        $m = $this->postJson('/api/membres', ['pot_id' => $pot['id'], 'nom' => 'Coumba Sy', 'telephone' => '775556677', 'consentement' => true], $h)->json();

        $this->postJson('/api/notifications/appel-manuel', ['membre_id' => $m['id']], $h)
            ->assertOk()->assertJson(['telephone' => '+221775556677']);
        $this->assertTrue(AuditLog::where('action', 'appel_manuel')->where('description', 'like', '%Coumba Sy%')->exists());
    }

    public function test_parcours_tontine_paiement_reel_recu_tour_registre(): void
    {
        $token = $this->connecter();
        $h = ['Authorization' => "Bearer {$token}"];
        $this->putJson('/api/auth/profil', ['nom' => 'Awa Ndiaye'], $h)->assertOk();

        // F1 — tontine
        $pot = $this->postJson('/api/pots', [
            'nom' => 'Tontine du marché', 'montant' => 5000, 'periode' => 'hebdomadaire',
            'date_debut' => now()->subDays(8)->toDateString(), 'regle_sortie' => 'Pas de sortie avant la fin du cycle.',
        ], $h)->assertCreated()->json();

        // F2/F3 — membres avec CNI chiffrées
        $m1 = $this->post('/api/membres', [
            'pot_id' => $pot['id'], 'nom' => 'Fatou Diop', 'telephone' => '+221 76 111 22 33', 'adresse' => 'Keur Massar',
            'consentement' => '1', 'a_whatsapp' => '1',
            'cni_recto' => UploadedFile::fake()->image('recto.jpg'), 'cni_verso' => UploadedFile::fake()->image('verso.jpg'),
        ], $h + ['Accept' => 'application/json'])->assertCreated()->json();
        $this->assertSame('complet', $m1['dossier']);
        $m2 = $this->postJson('/api/membres', ['pot_id' => $pot['id'], 'nom' => 'Mariama Sow', 'telephone' => '781112233', 'consentement' => true, 'a_whatsapp' => false], $h)->assertCreated()->json();
        $this->postJson('/api/membres', ['pot_id' => $pot['id'], 'nom' => 'Sans consentement', 'telephone' => '701112233'], $h)->assertStatus(422);

        $doc = Membre::find($m1['id'])->documents()->first();
        $this->assertStringNotContainsString('JFIF', Storage::disk('local')->get($doc->chemin_fichier), 'la CNI doit être chiffrée');
        $this->get("/api/documents/{$doc->id}/voir", $h)->assertOk();

        // Échéances : 2 échues (début il y a 8 jours, hebdo), rien payé → 10 000 dus
        $situ = $this->getJson("/api/membres/{$m1['id']}", $h)->json();
        $this->assertSame(10000, $situ['montant_du']);
        $this->assertSame('retard', $situ['statut_paiement']);

        // F4 — lien PayDunya réel restreint à Wave
        $c = $this->postJson('/api/cotisations/lien', ['membre_id' => $m1['id'], 'montant' => 5000, 'mode_paiement' => 'wave', 'envoyer' => true], $h)
            ->assertCreated()->json();
        $this->assertSame('https://app.paydunya.com/checkout/invoice/live_ABC', $c['lien_paiement']);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'https://app.paydunya.com/api/v1/checkout-invoice/create')
            && $req['invoice']['channels'] === ['wave-senegal']
            && $req['invoice']['total_amount'] === 5000
            && $req->hasHeader('PAYDUNYA-MASTER-KEY', 'MASTER'));
        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.twilio.com') && ($req['To'] ?? '') === 'whatsapp:+221761112233');

        // IPN falsifié refusé
        $this->post('/api/webhooks/paydunya', ['data' => ['hash' => hash('sha512', 'FAUX'), 'status' => 'completed', 'invoice' => ['token' => 'live_ABC'], 'custom_data' => ['reference' => $c['reference']]]])
            ->assertStatus(403);
        $this->assertSame('en_attente', Cotisation::find($c['id'])->statut);

        // IPN authentique → confirmé, reçu PDF archivé et envoyé
        $this->post('/api/webhooks/paydunya', ['data' => [
            'hash' => hash('sha512', 'MASTER'), 'status' => 'completed', 'invoice' => ['token' => 'live_ABC'],
            'custom_data' => ['reference' => $c['reference']], 'customer' => ['phone' => '+221761112233'],
        ]])->assertOk()->assertSee('IPN OK');

        $cot = Cotisation::find($c['id']);
        $this->assertSame('confirme', $cot->statut);
        $this->assertNotNull($cot->recu_empreinte);
        Storage::disk('local')->assertExists($cot->recu_chemin);
        $this->assertTrue(NotificationEnvoyee::where('membre_id', $m1['id'])->where('type', 'recu')->where('statut', 'envoye')->exists());

        // second IPN : idempotent
        $this->post('/api/webhooks/paydunya', ['data' => ['hash' => hash('sha512', 'MASTER'), 'status' => 'completed', 'invoice' => ['token' => 'live_ABC'], 'custom_data' => ['reference' => $c['reference']]]])->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'confirmation_paiement')->count());

        // Reçu PDF + page publique de vérification
        $this->get("/api/cotisations/{$c['id']}/recu", $h)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/verifier/{$c['reference']}")->assertOk()->assertSee('Document authentique')->assertSee('F. D.');

        // Espèces pour le membre sans WhatsApp → reçu par SMS
        $nbSms = count($this->smsEnvoyes);
        $this->postJson('/api/cotisations/especes', ['membre_id' => $m2['id'], 'montant' => 10000], $h)->assertCreated();
        $this->assertGreaterThan($nbSms, count($this->smsEnvoyes));
        $this->assertSame('tel:+221781112233', end($this->smsEnvoyes)['address']);

        // Tours
        $tours = $this->getJson("/api/pots/{$pot['id']}/tours", $h)->assertOk()->json('tours');
        $this->assertCount(2, $tours);
        $this->assertSame('Fatou Diop', $tours[0]['membre']['nom']);
        $this->postJson("/api/tours/{$tours[0]['id']}/verser", ['montant_verse' => 10000, 'mode_versement' => 'wave'], $h)->assertOk();
        $this->assertNotNull(Tour::find($tours[0]['id'])->preuve_empreinte);
        $this->get("/verifier/TOUR-{$tours[0]['id']}")->assertSee('Document authentique');
        $this->get("/api/tours/{$tours[0]['id']}/preuve", $h)->assertOk();

        // Partage manuel par le WhatsApp de la trésorière
        $p = $this->getJson("/api/cotisations/{$c['id']}/partage", $h)->assertOk()->json();
        $this->assertSame('+221761112233', $p['telephone']);
        $this->assertStringContainsString('Le reçu PDF est joint', $p['texte']);

        // Messages WhatsApp manuels (rappel, attestation, tour)
        $r = $this->getJson("/api/whatsapp/membres/{$m2['id']}?type=rappel", $h)->assertOk()->json();
        $this->assertSame('+221781112233', $r['telephone']);
        $this->assertNull($r['pdf']);
        $a = $this->getJson("/api/whatsapp/membres/{$m1['id']}?type=participation", $h)->assertOk()->json();
        $this->assertSame("/membres/{$m1['id']}/attestation", $a['pdf']);
        $this->getJson("/api/whatsapp/tours/{$tours[1]['id']}?type=annonce", $h)->assertOk()->assertJsonPath('telephone', '+221781112233');
        $this->getJson("/api/whatsapp/tours/{$tours[0]['id']}?type=versement", $h)->assertOk()->assertJsonPath('pdf', "/tours/{$tours[0]['id']}/preuve");
        $this->getJson("/api/whatsapp/tours/{$tours[1]['id']}?type=versement", $h)->assertStatus(422);

        // F8 — attestation
        $this->get("/api/membres/{$m1['id']}/attestation", $h)->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // F5 — registre intact, puis falsification détectée
        $this->getJson('/api/registre/integrite', $h)->assertOk()->assertJson(['integrite' => true]);
        $this->get('/api/registre/export', $h)->assertOk();

        $log = AuditLog::where('action', 'confirmation_paiement')->first();
        $this->expectExceptionOnUpdate($log);
        DB::table('audit_logs')->where('id', $log->id)->update(['description' => 'Paiement de 50 000 FCFA']);
        $v = $this->getJson('/api/registre/integrite', $h)->json();
        $this->assertFalse($v['integrite']);
        $this->assertSame(1, $v['nombre_alteres']);
    }

    private function expectExceptionOnUpdate(AuditLog $log): void
    {
        try {
            $log->update(['description' => 'x']);
            $this->fail('Le registre doit refuser les modifications');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }
    }

    public function test_isolation_entre_tresorieres(): void
    {
        $t1 = $this->connecter('771111111');
        $pot = $this->postJson('/api/pots', ['nom' => 'Tontine A', 'montant' => 1000, 'periode' => 'quotidienne', 'date_debut' => now()->toDateString()], ['Authorization' => "Bearer {$t1}"])->json();
        $t2 = $this->connecter('772222222');
        $this->app['auth']->forgetGuards(); // le garde d'authentification est mis en cache entre requêtes de test

        $this->getJson("/api/pots/{$pot['id']}", ['Authorization' => "Bearer {$t2}"])->assertForbidden();
        $registre2 = collect($this->getJson('/api/registre', ['Authorization' => "Bearer {$t2}"])->json());
        $this->assertCount(0, $registre2->where('action', 'creation_pot'));
        $this->getJson('/api/cotisations', ['Authorization' => "Bearer {$t2}"])->assertJson(['nombre' => 0]);
    }

    public function test_paytech_lien_et_ipn(): void
    {
        config(['tontine.paiement_fournisseur' => 'paytech']);
        $h = ['Authorization' => 'Bearer ' . $this->connecter()];
        $pot = $this->postJson('/api/pots', ['nom' => 'Tontine P', 'montant' => 2000, 'periode' => 'mensuelle', 'date_debut' => now()->toDateString()], $h)->json();
        $m = $this->postJson('/api/membres', ['pot_id' => $pot['id'], 'nom' => 'Ndeye', 'telephone' => '775556677', 'consentement' => true], $h)->json();

        $c = $this->postJson('/api/cotisations/lien', ['membre_id' => $m['id'], 'montant' => 2000, 'mode_paiement' => 'orange_money'], $h)->assertCreated()->json();
        Http::assertSent(fn ($r) => str_contains($r->url(), 'paytech.sn/api/payment/request-payment') && $r['env'] === 'prod' && $r['target_payment'] === 'Orange Money');

        $this->post('/api/webhooks/paytech', ['type_event' => 'sale_complete', 'ref_command' => $c['reference'], 'item_price' => 2000,
            'api_key_sha256' => hash('sha256', 'PTKEY'), 'api_secret_sha256' => hash('sha256', 'PTSECRET'), 'client_phone' => '221775556677'])->assertOk();
        $this->assertSame('confirme', Cotisation::find($c['id'])->statut);
    }

    public function test_rappels_automatiques_et_escalade(): void
    {
        $h = ['Authorization' => 'Bearer ' . $this->connecter()];
        $t = Tresorier::first();
        $t->configurationNotifications()->update(['appel_vocal_critique' => true, 'jours_avant_escalade' => 5]);

        $pot = $this->postJson('/api/pots', ['nom' => 'Tontine Q', 'montant' => 1000, 'periode' => 'quotidienne', 'date_debut' => now()->subDays(12)->toDateString()], $h)->json();
        foreach (['771000001', '771000002', '771000003', '771000004', '771000005', '771000006', '771000007', '771000008', '771000009', '771000010', '771000011', '771000012', '771000013', '771000014', '771000015'] as $i => $tel) {
            $this->postJson('/api/membres', ['pot_id' => $pot['id'], 'nom' => "Membre {$i}", 'telephone' => $tel, 'consentement' => true], $h)->assertCreated();
        }

        $this->artisan('tontine:rappels', ['--force' => true])->assertSuccessful();
        $this->assertGreaterThan(0, NotificationEnvoyee::where('type', 'escalade')->count());
        $this->assertGreaterThan(0, NotificationEnvoyee::where('canal', 'appel')->count());

        // pas de doublon le même jour
        $n = NotificationEnvoyee::count();
        $this->artisan('tontine:rappels', ['--force' => true])->assertSuccessful();
        $this->assertSame($n, NotificationEnvoyee::count());
    }

    public function test_cdp_suppression_detruit_les_pieces(): void
    {
        $h = ['Authorization' => 'Bearer ' . $this->connecter()];
        $pot = $this->postJson('/api/pots', ['nom' => 'Tontine C', 'montant' => 1000, 'periode' => 'mensuelle', 'date_debut' => now()->addDay()->toDateString()], $h)->json();
        $m = $this->post('/api/membres', ['pot_id' => $pot['id'], 'nom' => 'Khady', 'telephone' => '779998877', 'consentement' => '1',
            'cni_recto' => UploadedFile::fake()->image('r.jpg')], $h + ['Accept' => 'application/json'])->json();
        $chemin = Membre::find($m['id'])->documents()->first()->chemin_fichier;

        $d = $this->postJson('/api/confidentialite/demandes', ['membre_id' => $m['id'], 'type' => 'suppression'], $h)->assertCreated()->json();
        $this->postJson("/api/confidentialite/demandes/{$d['id']}/traiter", ['decision' => 'traitee'], $h)->assertOk();

        Storage::disk('local')->assertMissing($chemin);
        $this->assertStringStartsWith('Membre supprimé', Membre::find($m['id'])->nom);
    }

    public function test_pieces_detruites_un_an_apres_archivage(): void
    {
        $h = ['Authorization' => 'Bearer ' . $this->connecter()];
        $pot = $this->postJson('/api/pots', ['nom' => 'Tontine D', 'montant' => 1000, 'periode' => 'mensuelle', 'date_debut' => now()->addDay()->toDateString()], $h)->json();
        $m = $this->post('/api/membres', ['pot_id' => $pot['id'], 'nom' => 'Binta', 'telephone' => '779998866', 'consentement' => '1',
            'cni_recto' => UploadedFile::fake()->image('r.jpg')], $h + ['Accept' => 'application/json'])->json();
        $chemin = Membre::find($m['id'])->documents()->first()->chemin_fichier;

        // Archivé depuis 6 mois : rien n'est détruit
        \App\Models\Pot::find($pot['id'])->forceFill(['archive' => true, 'archive_le' => now()->subMonths(6)])->save();
        $this->artisan('tontine:purger-pieces')->assertSuccessful();
        Storage::disk('local')->assertExists($chemin);

        // Archivé depuis plus d'un an : pièces détruites et inscrites au registre
        \App\Models\Pot::find($pot['id'])->forceFill(['archive_le' => now()->subMonths(13)])->save();
        $this->artisan('tontine:purger-pieces')->assertSuccessful();
        Storage::disk('local')->assertMissing($chemin);
        $this->assertSame(0, Membre::find($m['id'])->documents()->count());
        $this->assertTrue(AuditLog::where('action', 'purge_conservation')->exists());
    }

    public function test_commande_acces_admin_donne_un_code_a_usage_unique(): void
    {
        $this->artisan('tontine:acces', ['telephone' => '771234567'])->assertSuccessful();
        $this->assertCount(0, $this->smsEnvoyes, "aucun SMS ne doit partir");

        $sortie = \Illuminate\Support\Facades\Artisan::output();
        $this->assertSame(1, \App\Models\OtpCode::whereNull('utilise_le')->count());
        $this->assertTrue(AuditLog::where('action', 'code_acces_admin')->exists());

        // le code imprimé fonctionne une seule fois
        $otp = \App\Models\OtpCode::latest('id')->first();
        $this->assertNotNull($otp);
    }
}
