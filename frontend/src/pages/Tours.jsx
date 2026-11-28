import { useCallback, useEffect, useState } from 'react';
import api, { erreur, telecharger } from '../api';
import BoutonWhatsApp from '../components/BoutonWhatsApp';
import { Alerte, EnTete, Modal, SansTontine } from '../components/Ui';
import { date, dateHeure, fcfa, libelleMode, MODES } from '../format';
import { usePot } from '../PotContext';

const STATUTS = { verse: ['Versé', 'p-gold'], a_verser: ['À verser', 'p-info'], a_venir: ['À venir', 'p-grey'] };

export default function Tours() {
  const { pot, recharger } = usePot();
  const [donnees, setDonnees] = useState(null);
  const [versement, setVersement] = useState(null);
  const [err, setErr] = useState('');
  const [ok, setOk] = useState('');

  const charger = useCallback(async () => {
    if (!pot) return;
    try {
      const { data } = await api.get(`/pots/${pot.id}/tours`);
      setDonnees(data);
    } catch (e) {
      setErr(erreur(e));
    }
  }, [pot?.id]);

  useEffect(() => {
    charger();
  }, [charger]);

  if (!pot) return <SansTontine />;

  const annoncer = async (t) => {
    setErr('');
    setOk('');
    try {
      const { data } = await api.post(`/tours/${t.id}/annoncer`);
      setOk(`${t.membre.nom} : ${data.message}`);
      charger();
    } catch (e) {
      setErr(erreur(e));
    }
  };

  return (
    <>
      <EnTete eyebrow="TOURS DE BÉNÉFICE" titre={`Calendrier des tours — ${pot.nom}`}>
        L’ordre suit le rang des membres. Chaque bénéficiaire est prévenu automatiquement avant son tour. À la remise du pot, une attestation signée est produite : c’est la preuve si le membre arrête de cotiser ensuite.
      </EnTete>
      <Alerte onClose={() => setErr('')}>{err}</Alerte>
      <Alerte type="ok" onClose={() => setOk('')}>{ok}</Alerte>

      {!donnees ? <div className="empty">Chargement…</div> : donnees.tours.length === 0 ? <div className="empty">Ajoutez des membres pour générer le calendrier.</div> : (
        <>
          <p className="sub">Montant prévu par bénéficiaire : <strong>{fcfa(donnees.montant_tour)}</strong> · échéance en cours : n° {donnees.echeance_courante || '—'}</p>
          <div className="liste">
            {donnees.tours.map((t) => {
              const [label, cls] = STATUTS[t.statut];
              return (
                <div className="ligne" key={t.id} style={t.statut === 'a_verser' ? { borderColor: 'var(--indigo)', borderWidth: 2 } : undefined}>
                  <div className="avatar" style={{ borderRadius: 10 }}>{t.numero}</div>
                  <div className="corps">
                    <div className="nom">{t.membre?.nom}</div>
                    <div className="meta">
                      Prévu le {date(t.date_prevue)}
                      {t.verse_le && ` · reçu ${fcfa(t.montant_verse)} (${libelleMode(t.mode_versement)}) le ${dateHeure(t.verse_le)}`}
                      {!t.verse_le && t.annonce_le && ` · prévenu(e) le ${dateHeure(t.annonce_le)}`}
                    </div>
                    <span className={`pill ${cls}`} style={{ marginTop: 4 }}>{label}</span>
                  </div>
                  <div style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
                    {t.statut !== 'verse' && <button type="button" className="btn btn-sm btn-primary" onClick={() => setVersement(t)}>Remettre le pot</button>}
                    {t.statut !== 'verse' && <BoutonWhatsApp endpoint={`/whatsapp/tours/${t.id}`} params={{ type: 'annonce' }} nom={t.membre?.nom} onOk={setOk} onErreur={setErr}>Prévenir (WhatsApp)</BoutonWhatsApp>}
                    {t.statut !== 'verse' && <button type="button" className="btn btn-sm" onClick={() => annoncer(t)}>Prévenir (SMS)</button>}
                    {t.statut === 'verse' && <button type="button" className="btn btn-sm" onClick={() => telecharger(`/tours/${t.id}/preuve`, `remise-pot-${t.numero}.pdf`).catch((e) => setErr(erreur(e)))}>Attestation</button>}
                    {t.statut === 'verse' && <BoutonWhatsApp endpoint={`/whatsapp/tours/${t.id}`} params={{ type: 'versement' }} nom={t.membre?.nom} onOk={setOk} onErreur={setErr}>Attestation par WhatsApp</BoutonWhatsApp>}
                  </div>
                </div>
              );
            })}
          </div>
        </>
      )}

      {versement && (
        <Versement
          tour={versement}
          montant={donnees.montant_tour}
          onClose={() => setVersement(null)}
          onFait={async () => { setVersement(null); setOk(`Remise du pot à ${versement.membre.nom} enregistrée. Attestation envoyée au membre.`); await charger(); recharger(); }}
        />
      )}
    </>
  );
}

function Versement({ tour, montant, onClose, onFait }) {
  const [f, setF] = useState({ montant_verse: montant, mode_versement: 'especes' });
  const [err, setErr] = useState('');
  const [envoi, setEnvoi] = useState(false);

  const soumettre = async (e) => {
    e.preventDefault();
    if (!window.confirm(`Confirmer la remise de ${fcfa(f.montant_verse)} à ${tour.membre.nom} ? Cette opération est définitive.`)) return;
    setEnvoi(true);
    try {
      await api.post(`/tours/${tour.id}/verser`, { ...f, montant_verse: Number(f.montant_verse) });
      onFait();
    } catch (e2) {
      setErr(erreur(e2));
      setEnvoi(false);
    }
  };

  return (
    <Modal titre={`Remettre le pot à ${tour.membre.nom}`} onClose={onClose}>
      <Alerte onClose={() => setErr('')}>{err}</Alerte>
      <form onSubmit={soumettre}>
        <div className="form">
          <div className="field">
            <label htmlFor="v-montant">Montant remis (FCFA)</label>
            <input id="v-montant" type="number" min="1" value={f.montant_verse} onChange={(e) => setF({ ...f, montant_verse: e.target.value })} required />
          </div>
          <div className="field">
            <label htmlFor="v-mode">Moyen</label>
            <select id="v-mode" value={f.mode_versement} onChange={(e) => setF({ ...f, mode_versement: e.target.value })}>
              {MODES.map((m) => <option key={m.code} value={m.code}>{m.label}</option>)}
            </select>
          </div>
        </div>
        <p className="sub" style={{ marginTop: 10 }}>Une attestation de remise (à faire signer par le bénéficiaire) est générée, inscrite au registre et envoyée au membre.</p>
        <div className="actions"><button className="btn btn-primary" disabled={envoi}>{envoi ? 'Enregistrement…' : 'Confirmer la remise'}</button></div>
      </form>
    </Modal>
  );
}
