import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import QRCode from 'qrcode';
import api, { erreur, partagerRecu, telecharger } from '../api';
import { Alerte, EnTete, Pill, SansTontine } from '../components/Ui';
import { dateHeure, fcfa, libelleMode, MODES, STATUT_COTISATION, tel } from '../format';
import { usePot } from '../PotContext';

function PanneauLien({ cotisation, onMaj, onFermer }) {
  const [qr, setQr] = useState('');
  const [msg, setMsg] = useState('');
  const [err, setErr] = useState('');
  const [occupe, setOccupe] = useState(false);
  const minuteur = useRef(null);

  useEffect(() => {
    QRCode.toDataURL(cotisation.lien_paiement, { width: 260, margin: 1, errorCorrectionLevel: 'M' }).then(setQr);
  }, [cotisation.lien_paiement]);

  // Suivi automatique : l'agrégateur confirme le paiement par IPN au serveur
  useEffect(() => {
    if (cotisation.statut !== 'en_attente') return undefined;
    let n = 0;
    minuteur.current = setInterval(async () => {
      n += 1;
      try {
        const { data } = await api.get('/cotisations', { params: { membre_id: cotisation.membre_id } });
        const c = data.cotisations.find((x) => x.id === cotisation.id);
        if (c && c.statut !== 'en_attente') onMaj(c);
      } catch {
        /* réseau instable : on réessaie */
      }
      if (n > 100) clearInterval(minuteur.current);
    }, 6000);
    return () => clearInterval(minuteur.current);
  }, [cotisation.id, cotisation.statut]);

  const appel = async (fn) => {
    setErr('');
    setMsg('');
    setOccupe(true);
    try {
      await fn();
    } catch (e) {
      setErr(erreur(e));
    } finally {
      setOccupe(false);
    }
  };

  const texte = `Bonjour ${cotisation.membre?.nom}, voici le lien pour payer votre cotisation de ${fcfa(cotisation.montant)} par ${libelleMode(cotisation.mode_paiement)} : ${cotisation.lien_paiement}`;
  const waMe = `https://wa.me/${String(cotisation.membre?.telephone || '').replace('+', '')}?text=${encodeURIComponent(texte)}`;

  if (cotisation.statut === 'confirme') {
    return (
      <div className="qr" style={{ borderColor: 'var(--forest)' }}>
        <div>
          <h2 style={{ color: 'var(--forest)' }}>Paiement reçu ✓</h2>
          <p>{cotisation.membre?.nom} a payé {fcfa(cotisation.montant)} par {libelleMode(cotisation.mode_paiement)}. Le reçu lui a été envoyé.</p>
          <div className="actions">
            <button type="button" className="btn btn-sm" onClick={() => telecharger(`/cotisations/${cotisation.id}/recu`, `recu-${cotisation.reference}.pdf`)}>Télécharger le reçu</button>
            <button type="button" className="btn btn-sm" onClick={onFermer}>Nouveau paiement</button>
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className="qr">
      {qr && <img src={qr} alt="QR code de paiement à scanner par le membre" />}
      <div style={{ flex: 1, minWidth: 220 }}>
        <h2 style={{ fontSize: 17 }}>{libelleMode(cotisation.mode_paiement)} · {fcfa(cotisation.montant)}</h2>
        <p className="sub" style={{ margin: '4px 0 8px' }}>
          Le membre scanne le QR code ou ouvre le lien, puis valide sur son téléphone. La confirmation arrive ici automatiquement.
        </p>
        <div className="lien mono">{cotisation.lien_paiement}</div>
        <p style={{ fontSize: 13, marginTop: 8 }}>
          <Pill map={STATUT_COTISATION} valeur={cotisation.statut} /> Réf. <span className="mono">{cotisation.reference}</span>
          {cotisation.statut === 'en_attente' && <span className="sub"> — en attente du paiement…</span>}
        </p>
        <Alerte onClose={() => setErr('')}>{err}</Alerte>
        <Alerte type="ok" onClose={() => setMsg('')}>{msg}</Alerte>
        {cotisation.statut === 'en_attente' && (
          <div className="actions">
            <button type="button" className="btn btn-sm btn-green" disabled={occupe} onClick={() => appel(async () => { const { data } = await api.post(`/cotisations/${cotisation.id}/envoyer-lien`); setMsg(data.message); })}>Envoyer au membre</button>
            <a className="btn btn-sm" href={waMe} target="_blank" rel="noreferrer">Partager via mon WhatsApp</a>
            <button type="button" className="btn btn-sm" onClick={() => navigator.clipboard?.writeText(cotisation.lien_paiement).then(() => setMsg('Lien copié.'))}>Copier le lien</button>
            <button type="button" className="btn btn-sm" disabled={occupe} onClick={() => appel(async () => { const { data } = await api.post(`/cotisations/${cotisation.id}/verifier`); setMsg(data.message); onMaj(data.cotisation); })}>Vérifier maintenant</button>
          </div>
        )}
        <div className="actions"><button type="button" className="btn btn-sm" onClick={onFermer}>Fermer</button></div>
      </div>
    </div>
  );
}

export default function Paiements() {
  const { pot, recharger: rechargerPots } = usePot();
  const [params] = useSearchParams();
  const [membres, setMembres] = useState([]);
  const [historique, setHistorique] = useState([]);
  const [fournisseur, setFournisseur] = useState('');
  const [form, setForm] = useState({ membre_id: params.get('membre') || '', montant: '', mode: 'wave', envoyer: true, date_paiement: '', note: '' });
  const [lien, setLien] = useState(null);
  const [dernierRecu, setDernierRecu] = useState(null);
  const [filtre, setFiltre] = useState('');
  const [envoi, setEnvoi] = useState(false);
  const [err, setErr] = useState('');
  const [ok, setOk] = useState('');

  const charger = useCallback(async () => {
    if (!pot) return;
    try {
      const [m, c] = await Promise.all([
        api.get('/membres', { params: { pot_id: pot.id } }),
        api.get('/cotisations', { params: { pot_id: pot.id } }),
      ]);
      setMembres(m.data);
      setHistorique(c.data.cotisations);
      setFournisseur(c.data.fournisseur);
    } catch (e) {
      setErr(erreur(e));
    }
  }, [pot?.id]);

  useEffect(() => {
    charger();
  }, [charger]);

  const membre = useMemo(() => membres.find((m) => String(m.id) === String(form.membre_id)), [membres, form.membre_id]);

  useEffect(() => {
    if (membre && !form.montant) setForm((f) => ({ ...f, montant: membre.reste_a_payer > 0 ? membre.reste_a_payer : pot.montant }));
  }, [membre?.id]);

  if (!pot) return <SansTontine />;

  const ch = (e) => {
    const { name, value, type, checked } = e.target;
    setForm((f) => ({ ...f, [name]: type === 'checkbox' ? checked : value, ...(name === 'membre_id' ? { montant: '' } : {}) }));
  };

  const soumettre = async (e) => {
    e.preventDefault();
    setErr('');
    setOk('');
    setEnvoi(true);
    try {
      if (form.mode === 'especes') {
        const { data } = await api.post('/cotisations/especes', {
          membre_id: Number(form.membre_id), montant: Number(form.montant), date_paiement: form.date_paiement || null, note: form.note || null,
        });
        setOk(`Paiement en espèces enregistré (réf. ${data.reference}). Le reçu est envoyé automatiquement par SMS/WhatsApp quand les services sont actifs — vous pouvez aussi l’envoyer tout de suite avec « Mon WhatsApp ».`);
        setDernierRecu(data);
        setForm((f) => ({ ...f, membre_id: '', montant: '', note: '', date_paiement: '' }));
      } else {
        const { data } = await api.post('/cotisations/lien', {
          membre_id: Number(form.membre_id), montant: Number(form.montant), mode_paiement: form.mode, envoyer: form.envoyer,
        });
        setLien(data);
        if (form.envoyer) setOk(`Lien créé et envoyé à ${data.membre.nom}.`);
      }
      await Promise.all([charger(), rechargerPots()]);
    } catch (e2) {
      setErr(erreur(e2));
    } finally {
      setEnvoi(false);
    }
  };

  const action = async (fn) => {
    setErr('');
    setOk('');
    try {
      await fn();
      await charger();
    } catch (e) {
      setErr(erreur(e));
    }
  };

  const partager = async (c) => {
    setErr('');
    setOk('');
    try {
      const r = await partagerRecu(c.id);
      if (r === 'whatsapp') setOk(`WhatsApp s’est ouvert avec le message pour ${c.membre?.nom}. Le reçu PDF vient d’être téléchargé : joignez-le au message (trombone 📎), puis appuyez sur Envoyer.`);
      if (r === 'partage') setOk(`Reçu partagé. Vérifiez dans WhatsApp qu’il est bien parti à ${c.membre?.nom}.`);
    } catch (e) {
      setErr(erreur(e));
    }
  };

  const visibles = historique.filter((c) => !filtre || c.statut === filtre);

  return (
    <>
      <EnTete eyebrow="F4 · F7 · ENCAISSER" titre="Encaisser une cotisation">
        Paiement réel Wave, Orange Money ou Free Money par lien et QR code{fournisseur ? ` (via ${fournisseur === 'paytech' ? 'PayTech' : 'PayDunya'})` : ''}, ou en espèces. Le reçu PDF part automatiquement au membre.
      </EnTete>
      <Alerte onClose={() => setErr('')}>{err}</Alerte>
      <Alerte type="ok" onClose={() => setOk('')}>{ok}</Alerte>

      <form className="card" onSubmit={soumettre}>
        <div className="form">
          <div className="field">
            <label htmlFor="p-membre">Membre</label>
            <select id="p-membre" name="membre_id" value={form.membre_id} onChange={ch} required>
              <option value="">Choisir…</option>
              {membres.map((m) => <option key={m.id} value={m.id}>{m.nom}{m.reste_a_payer > 0 ? ` — doit ${fcfa(m.reste_a_payer)}` : ''}</option>)}
            </select>
          </div>
          <div className="field">
            <label htmlFor="p-montant">Montant (FCFA)</label>
            <input id="p-montant" name="montant" type="number" inputMode="numeric" min="100" value={form.montant} onChange={ch} required />
            {membre && <span className="aide">Payé {fcfa(membre.montant_paye)} · dû à ce jour {fcfa(membre.montant_du)} · {tel(membre.telephone)}</span>}
          </div>
          <div className="field full">
            <label>Moyen de paiement</label>
            <div className="modes">
              {MODES.map((m) => (
                <button type="button" key={m.code} className={`mode ${form.mode === m.code ? 'on' : ''}`} onClick={() => setForm((f) => ({ ...f, mode: m.code }))} aria-pressed={form.mode === m.code}>
                  <span className={`logo l-${m.code}`}>{m.court}</span>{m.label}
                </button>
              ))}
            </div>
          </div>
          {form.mode === 'especes' ? (
            <>
              <div className="field">
                <label htmlFor="p-date">Date du versement</label>
                <input id="p-date" name="date_paiement" type="date" max={new Date().toISOString().slice(0, 10)} value={form.date_paiement} onChange={ch} />
                <span className="aide">Laissez vide pour aujourd’hui.</span>
              </div>
              <div className="field">
                <label htmlFor="p-note">Note (facultatif)</label>
                <input id="p-note" name="note" value={form.note} onChange={ch} placeholder="Ex. remis au marché" />
              </div>
            </>
          ) : (
            <label className="check field full">
              <input type="checkbox" name="envoyer" checked={form.envoyer} onChange={ch} />
              <span>Envoyer le lien au membre par WhatsApp (ou SMS s’il n’a pas WhatsApp)</span>
            </label>
          )}
        </div>
        <div className="actions">
          <button className="btn btn-primary" disabled={envoi || !form.membre_id}>
            {envoi ? 'Traitement…' : form.mode === 'especes' ? 'Enregistrer et envoyer le reçu' : 'Créer le lien de paiement'}
          </button>
        </div>
        {dernierRecu && !lien && (
          <div className="actions">
            <button type="button" className="btn btn-green" onClick={() => partager(dernierRecu)}>Envoyer le reçu de {dernierRecu.membre?.nom} par mon WhatsApp</button>
            <button type="button" className="btn" onClick={() => telecharger(`/cotisations/${dernierRecu.id}/recu`, `recu-${dernierRecu.reference}.pdf`).catch((e) => setErr(erreur(e)))}>Télécharger le reçu</button>
          </div>
        )}
        {lien && (
          <PanneauLien
            cotisation={lien}
            onMaj={(c) => { setLien((l) => ({ ...l, ...c })); charger(); rechargerPots(); }}
            onFermer={() => { setLien(null); setForm((f) => ({ ...f, membre_id: '', montant: '' })); }}
          />
        )}
      </form>

      <section className="card">
        <div className="card-head">
          <h2>Historique</h2>
          <select value={filtre} onChange={(e) => setFiltre(e.target.value)} aria-label="Filtrer" style={{ minHeight: 40, borderRadius: 8, border: '1px solid var(--line)', padding: '0 8px' }}>
            <option value="">Tous</option>
            {Object.entries(STATUT_COTISATION).map(([k, [l]]) => <option key={k} value={k}>{l}</option>)}
          </select>
        </div>
        {visibles.length === 0 ? <div className="empty">Aucun paiement.</div> : (
          <div className="table-wrap">
            <table className="t">
              <thead><tr><th>Date</th><th>Membre</th><th>Montant</th><th>Moyen</th><th>Statut</th><th>Actions</th></tr></thead>
              <tbody>
                {visibles.map((c) => (
                  <tr key={c.id}>
                    <td>{dateHeure(c.date_paiement || c.created_at)}<div className="mono" style={{ fontSize: 11, color: 'var(--ink-soft)' }}>{c.reference}</div></td>
                    <td>{c.membre?.nom}</td>
                    <td style={{ whiteSpace: 'nowrap' }}>{fcfa(c.montant)}</td>
                    <td>{libelleMode(c.mode_paiement)}</td>
                    <td><Pill map={STATUT_COTISATION} valeur={c.statut} /></td>
                    <td>
                      <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                        {c.statut === 'confirme' && (
                          <>
                            <button type="button" className="btn btn-sm" onClick={() => telecharger(`/cotisations/${c.id}/recu`, `recu-${c.reference}.pdf`).catch((e) => setErr(erreur(e)))}>Reçu</button>
                            <button type="button" className="btn btn-sm btn-green" onClick={() => partager(c)}>Mon WhatsApp</button>
                            <button type="button" className="btn btn-sm" onClick={() => action(async () => { const { data } = await api.post(`/cotisations/${c.id}/renvoyer-recu`); setOk(`Reçu ${c.reference} : ${data.message}`); })}>Renvoyer</button>
                          </>
                        )}
                        {c.statut === 'en_attente' && (
                          <>
                            <button type="button" className="btn btn-sm" onClick={() => { setLien(c); window.scrollTo({ top: 0, behavior: 'smooth' }); }}>QR / lien</button>
                            <button type="button" className="btn btn-sm" onClick={() => action(async () => { const { data } = await api.post(`/cotisations/${c.id}/verifier`); setOk(data.message); })}>Vérifier</button>
                            <button type="button" className="btn btn-sm btn-danger" onClick={() => window.confirm('Annuler ce lien ?') && action(() => api.post(`/cotisations/${c.id}/annuler`))}>Annuler</button>
                          </>
                        )}
                      </div>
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
