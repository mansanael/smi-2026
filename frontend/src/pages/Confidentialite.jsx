import { useCallback, useEffect, useState } from 'react';
import api, { erreur, telecharger } from '../api';
import { Alerte, EnTete } from '../components/Ui';
import { dateHeure } from '../format';
import { usePot } from '../PotContext';

const TYPES = { acces: 'Accès à ses données', rectification: 'Correction', suppression: 'Suppression' };

export default function Confidentialite() {
  const { pot } = usePot();
  const [config, setConfig] = useState(null);
  const [canaux, setCanaux] = useState({});
  const [demandes, setDemandes] = useState([]);
  const [membres, setMembres] = useState([]);
  const [nouvelle, setNouvelle] = useState({ membre_id: '', type: 'acces', details: '' });
  const [err, setErr] = useState('');
  const [ok, setOk] = useState('');

  const charger = useCallback(async () => {
    try {
      const { data } = await api.get('/confidentialite');
      setConfig(data.configuration);
      setDemandes(data.demandes);
      setCanaux(data.canaux);
      if (pot) setMembres((await api.get('/membres', { params: { pot_id: pot.id } })).data);
    } catch (e) {
      setErr(erreur(e));
    }
  }, [pot?.id]);

  useEffect(() => {
    charger();
  }, [charger]);

  const maj = async (changement) => {
    const avant = config;
    setConfig({ ...config, ...changement });
    try {
      const { data } = await api.put('/confidentialite', changement);
      setConfig(data);
      setOk('Réglage enregistré.');
    } catch (e) {
      setConfig(avant);
      setErr(erreur(e));
    }
  };

  const creer = async (e) => {
    e.preventDefault();
    try {
      await api.post('/confidentialite/demandes', { ...nouvelle, membre_id: Number(nouvelle.membre_id) });
      setNouvelle({ membre_id: '', type: 'acces', details: '' });
      setOk('Demande enregistrée.');
      charger();
    } catch (e2) {
      setErr(erreur(e2));
    }
  };

  const traiter = async (d, decision) => {
    const confirmation = d.type === 'suppression' && decision === 'traitee'
      ? `Supprimer définitivement la CNI, la photo et l’identité de ${d.membre_nom} ? Les montants restent dans le registre de façon anonyme.`
      : `Marquer la demande de ${d.membre_nom} comme ${decision === 'traitee' ? 'traitée' : 'rejetée'} ?`;
    if (!window.confirm(confirmation)) return;
    const reponse = window.prompt('Réponse donnée au membre (facultatif)') || null;
    try {
      await api.post(`/confidentialite/demandes/${d.id}/traiter`, { decision, reponse });
      setOk('Demande traitée.');
      charger();
    } catch (e) {
      setErr(erreur(e));
    }
  };

  const exporter = async (d) => {
    try {
      await telecharger(`/confidentialite/demandes/${d.id}/export`, `donnees-${d.membre_nom}.json`);
      setOk('Export téléchargé : remettez-le au membre.');
      charger();
    } catch (e) {
      setErr(erreur(e));
    }
  };

  if (!config) return <div className="empty">Chargement…</div>;

  const interrupteurs = [
    ['rappels_whatsapp', 'Messages WhatsApp', 'Canal principal pour les rappels, reçus et annonces de tour.'],
    ['repli_sms', 'Repli par SMS', 'Si WhatsApp échoue ou n’est pas lu sous 24 h, un SMS est envoyé.'],
    ['appel_vocal_critique', 'Appel vocal automatique en cas de retard grave', 'Message vocal automatique en français (service payant, étape ultérieure). En attendant, le bouton « Appeler » de l’écran Rappels lance l’appel depuis votre téléphone.'],
  ];

  return (
    <>
      <EnTete eyebrow="CDP · LOI 2008-12" titre="Confidentialité et canaux">
        Réglage des messages envoyés aux membres et gestion de leurs droits sur leurs données personnelles.
      </EnTete>
      <Alerte onClose={() => setErr('')}>{err}</Alerte>
      <Alerte type="ok" onClose={() => setOk('')}>{ok}</Alerte>

      <section className="card">
        <h2>Canaux de notification</h2>
        {interrupteurs.map(([cle, titre, note]) => (
          <div className="switch-row" key={cle}>
            <div className="corps"><strong style={{ fontWeight: 500 }}>{titre}</strong><div className="sub" style={{ margin: 0 }}>{note}</div></div>
            <button type="button" role="switch" aria-checked={config[cle]} aria-label={titre} className={`switch ${config[cle] ? 'on' : ''}`} onClick={() => maj({ [cle]: !config[cle] })} />
          </div>
        ))}
        <div className="form" style={{ marginTop: 12 }}>
          <div className="field">
            <label htmlFor="c-heure">Heure d’envoi des rappels automatiques</label>
            <select id="c-heure" value={config.heure_rappel} onChange={(e) => maj({ heure_rappel: Number(e.target.value) })}>
              {Array.from({ length: 16 }, (_, i) => i + 6).map((h) => <option key={h} value={h}>{h} h 00</option>)}
            </select>
          </div>
          <div className="field">
            <label htmlFor="c-esc">Message urgent après (jours de retard)</label>
            <input id="c-esc" type="number" min="1" max="60" value={config.jours_avant_escalade} onChange={(e) => setConfig({ ...config, jours_avant_escalade: e.target.value })} onBlur={(e) => maj({ jours_avant_escalade: Number(e.target.value) })} />
          </div>
        </div>
        <p className="sub" style={{ marginTop: 12 }}>
          Services du serveur : SMS via {canaux.sms === 'twilio' ? 'Twilio' : 'Orange'} · WhatsApp {canaux.whatsapp ? 'configuré' : 'non configuré'} · appels {canaux.appel ? 'configurés' : 'non configurés'} · paiements via {canaux.paiement === 'paytech' ? 'PayTech' : 'PayDunya'}.
        </p>
      </section>

      <section className="card">
        <h2>Droits des membres</h2>
        <p className="sub">Un membre peut demander à voir, corriger ou supprimer ses données (dont sa CNI). Enregistrez sa demande puis traitez-la.</p>
        <form className="form" onSubmit={creer}>
          <div className="field">
            <label htmlFor="d-membre">Membre</label>
            <select id="d-membre" value={nouvelle.membre_id} onChange={(e) => setNouvelle({ ...nouvelle, membre_id: e.target.value })} required>
              <option value="">Choisir…</option>
              {membres.map((m) => <option key={m.id} value={m.id}>{m.nom}</option>)}
            </select>
          </div>
          <div className="field">
            <label htmlFor="d-type">Demande</label>
            <select id="d-type" value={nouvelle.type} onChange={(e) => setNouvelle({ ...nouvelle, type: e.target.value })}>
              {Object.entries(TYPES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
            </select>
          </div>
          <div className="field full">
            <label htmlFor="d-details">Précisions</label>
            <input id="d-details" value={nouvelle.details} onChange={(e) => setNouvelle({ ...nouvelle, details: e.target.value })} placeholder="Ex. corriger l’adresse" />
          </div>
          <div className="actions field full" style={{ marginTop: 0 }}><button className="btn btn-primary">Enregistrer la demande</button></div>
        </form>

        {demandes.length > 0 && (
          <div className="table-wrap" style={{ marginTop: 14 }}>
            <table className="t">
              <thead><tr><th>Date</th><th>Membre</th><th>Demande</th><th>Statut</th><th>Actions</th></tr></thead>
              <tbody>
                {demandes.map((d) => (
                  <tr key={d.id}>
                    <td>{dateHeure(d.created_at)}</td>
                    <td>{d.membre_nom}</td>
                    <td>{TYPES[d.type]}{d.details && <div className="sub" style={{ margin: 0 }}>{d.details}</div>}</td>
                    <td><span className={`pill ${d.statut === 'en_attente' ? 'p-wait' : d.statut === 'traitee' ? 'p-ok' : 'p-grey'}`}>{d.statut === 'en_attente' ? 'En attente' : d.statut === 'traitee' ? 'Traitée' : 'Rejetée'}</span>{d.reponse && <div className="sub" style={{ margin: 0 }}>{d.reponse}</div>}</td>
                    <td>
                      {d.statut === 'en_attente' && (
                        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                          {d.type === 'acces' && <button type="button" className="btn btn-sm btn-primary" onClick={() => exporter(d)}>Exporter les données</button>}
                          {d.type === 'rectification' && <a className="btn btn-sm" href="/membres">Corriger la fiche</a>}
                          {d.type !== 'acces' && <button type="button" className={`btn btn-sm ${d.type === 'suppression' ? 'btn-danger' : 'btn-green'}`} onClick={() => traiter(d, 'traitee')}>{d.type === 'suppression' ? 'Supprimer les données' : 'Marquer traitée'}</button>}
                          <button type="button" className="btn btn-sm" onClick={() => traiter(d, 'rejetee')}>Rejeter</button>
                        </div>
                      )}
                    </td>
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
