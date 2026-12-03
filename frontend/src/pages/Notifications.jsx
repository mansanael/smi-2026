import { useCallback, useEffect, useState } from 'react';
import api, { erreur } from '../api';
import BoutonWhatsApp from '../components/BoutonWhatsApp';
import { Alerte, EnTete, SansTontine } from '../components/Ui';
import { dateHeure, fcfa, tel } from '../format';
import { usePot } from '../PotContext';

const CANAUX = { whatsapp: 'WhatsApp', sms: 'SMS', appel: 'Appel' };
const TYPES = { rappel: 'Rappel', recu: 'Reçu', tour: 'Tour', escalade: 'Urgent', lien_paiement: 'Lien de paiement', otp: 'Code' };
const LIVRAISON = { queued: 'en file', sent: 'envoyé', delivered: 'livré', read: 'lu', failed: 'échec', undelivered: 'non livré', completed: 'décroché', 'no-answer': 'pas de réponse', busy: 'occupé' };

export default function Notifications() {
  const { pot } = usePot();
  const [membres, setMembres] = useState([]);
  const [historique, setHistorique] = useState([]);
  const [envoi, setEnvoi] = useState(null);
  const [services, setServices] = useState({});
  const [err, setErr] = useState('');
  const [ok, setOk] = useState('');

  const charger = useCallback(async () => {
    if (!pot) return;
    try {
      const [m, n] = await Promise.all([api.get('/membres', { params: { pot_id: pot.id } }), api.get('/notifications', { params: { pot_id: pot.id } })]);
      setMembres(m.data);
      setHistorique(n.data);
      setServices((await api.get('/confidentialite')).data.canaux || {});
    } catch (e) {
      setErr(erreur(e));
    }
  }, [pot?.id]);

  useEffect(() => {
    charger();
  }, [charger]);

  if (!pot) return <SansTontine />;

  const envoyer = async (m, type) => {
    setErr('');
    setOk('');
    setEnvoi(`${m.id}-${type}`);
    try {
      const { data } = type === 'appel'
        ? await api.post('/notifications/appel', { membre_id: m.id })
        : await api.post('/notifications/rappel', { membre_id: m.id, urgence: type === 'urgent' });
      setOk(`${m.nom} : ${data.message}`);
    } catch (e) {
      setErr(`${m.nom} : ${erreur(e)}`);
    } finally {
      setEnvoi(null);
      charger();
    }
  };

  const appelerMoiMeme = async (m) => {
    setErr('');
    try {
      await api.post('/notifications/appel-manuel', { membre_id: m.id });
    } catch (e) {
      setErr(`${m.nom} : ${erreur(e)}`);
    }
    window.location.href = `tel:${m.telephone}`;
    setOk(`Appel de ${m.nom} noté dans le registre.`);
  };

  const enRetard = membres.filter((m) => m.reste_a_payer > 0).sort((a, b) => b.jours_retard - a.jours_retard);

  return (
    <>
      <EnTete eyebrow="F6 · RAPPELS" titre="Rappels et messages">
        Les rappels partent automatiquement chaque jour à l’heure choisie (WhatsApp, sinon SMS). Vous pouvez aussi relancer un membre à la main.
      </EnTete>
      <Alerte onClose={() => setErr('')}>{err}</Alerte>
      <Alerte type="ok" onClose={() => setOk('')}>{ok}</Alerte>

      <section className="card">
        <h2>Membres qui doivent de l’argent</h2>
        <p className="sub">« Mon WhatsApp » ouvre votre propre WhatsApp avec le rappel déjà écrit (gratuit ; le ton devient urgent si le membre est en retard). « Appeler » lance l’appel depuis votre téléphone et le note dans le registre. « Rappel SMS » et « Urgent » partent automatiquement par les services configurés.</p>
        {enRetard.length === 0 ? <div className="empty">Tout le monde est à jour.</div> : (
          <div className="liste">
            {enRetard.map((m) => (
              <div className="ligne" key={m.id}>
                <div className="corps">
                  <div className="nom">{m.nom}</div>
                  <div className="meta">{tel(m.telephone)} · doit {fcfa(m.reste_a_payer)}{m.jours_retard > 0 ? ` · ${m.jours_retard} j de retard` : ''}{m.statut_tour === 'a_recu' ? ' · a déjà reçu son tour' : ''}</div>
                </div>
                <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', justifyContent: 'flex-end' }}>
                  <BoutonWhatsApp endpoint={`/whatsapp/membres/${m.id}`} params={{ type: 'rappel' }} nom={m.nom} onOk={setOk} onErreur={setErr} />
                  <button type="button" className="btn btn-sm" disabled={!!envoi} onClick={() => envoyer(m, 'rappel')}>Rappel SMS</button>
                  <button type="button" className="btn btn-sm btn-danger" disabled={!!envoi} onClick={() => envoyer(m, 'urgent')}>Urgent</button>
                  {services.appel
                    ? <button type="button" className="btn btn-sm" disabled={!!envoi} onClick={() => window.confirm(`Appeler ${m.nom} (message vocal automatique) ?`) && envoyer(m, 'appel')}>Appel auto</button>
                    : <button type="button" className="btn btn-sm" onClick={() => appelerMoiMeme(m)}>Appeler</button>}
                </div>
              </div>
            ))}
          </div>
        )}
      </section>

      <section className="card">
        <h2>Messages envoyés</h2>
        {historique.length === 0 ? <div className="empty">Aucun message pour l’instant.</div> : (
          <div className="table-wrap">
            <table className="t">
              <thead><tr><th>Date</th><th>Membre</th><th>Type</th><th>Canal</th><th>Statut</th><th>Message</th></tr></thead>
              <tbody>
                {historique.map((n) => (
                  <tr key={n.id}>
                    <td style={{ whiteSpace: 'nowrap' }}>{dateHeure(n.created_at)}</td>
                    <td>{n.membre?.nom || tel(n.telephone)}</td>
                    <td>{TYPES[n.type] || n.type}</td>
                    <td>{CANAUX[n.canal]}{n.repli_effectue ? ' → SMS' : ''}</td>
                    <td>
                      <span className={`pill ${n.statut === 'envoye' ? 'p-ok' : 'p-warn'}`}>{n.statut === 'envoye' ? (LIVRAISON[n.statut_livraison] || 'envoyé') : 'échec'}</span>
                      {n.erreur && <div style={{ fontSize: 11.5, color: 'var(--brick)', maxWidth: 220 }}>{n.erreur}</div>}
                    </td>
                    <td style={{ fontSize: 12.5, maxWidth: 360 }}>{n.contenu}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </>
  );
}
