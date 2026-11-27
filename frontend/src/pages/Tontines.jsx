import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import api, { erreur } from '../api';
import { Alerte, EnTete } from '../components/Ui';
import { date, fcfa, PERIODES } from '../format';
import { usePot } from '../PotContext';

const VIDE = { nom: '', montant: '', periode: 'mensuelle', date_debut: '', beneficiaires_par_tour: 1, delai_grace_jours: 2, regle_sortie: '', rappels_auto: true };

export default function Tontines() {
  const { pots, setPotId, recharger, charge } = usePot();
  const navigate = useNavigate();
  const [form, setForm] = useState(VIDE);
  const [edition, setEdition] = useState(null); // null | 'nouveau' | id
  const [envoi, setEnvoi] = useState(false);
  const [err, setErr] = useState('');
  const [ok, setOk] = useState('');

  const ouvrir = (pot) => {
    setErr('');
    setOk('');
    if (!pot) {
      setForm({ ...VIDE, date_debut: new Date().toISOString().slice(0, 10) });
      setEdition('nouveau');
    } else {
      setForm({
        nom: pot.nom, montant: pot.montant, periode: pot.periode, date_debut: String(pot.date_debut).slice(0, 10),
        beneficiaires_par_tour: pot.beneficiaires_par_tour, delai_grace_jours: pot.delai_grace_jours,
        regle_sortie: pot.regle_sortie || '', rappels_auto: pot.rappels_auto,
      });
      setEdition(pot.id);
    }
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const ch = (e) => {
    const { name, value, type, checked } = e.target;
    setForm((f) => ({ ...f, [name]: type === 'checkbox' ? checked : value }));
  };

  const soumettre = async (e) => {
    e.preventDefault();
    setErr('');
    setEnvoi(true);
    const donnees = { ...form, montant: Number(form.montant), beneficiaires_par_tour: Number(form.beneficiaires_par_tour), delai_grace_jours: Number(form.delai_grace_jours), regle_sortie: form.regle_sortie || null };
    try {
      if (edition === 'nouveau') {
        const { data } = await api.post('/pots', donnees);
        await recharger();
        setPotId(data.id);
        setOk(`Tontine « ${data.nom} » créée. Ajoutez maintenant les membres.`);
      } else {
        await api.patch(`/pots/${edition}`, donnees);
        await recharger();
        setOk('Modifications enregistrées.');
      }
      setEdition(null);
    } catch (e2) {
      setErr(erreur(e2));
    } finally {
      setEnvoi(false);
    }
  };

  const archiver = async (pot) => {
    if (!window.confirm(pot.archive ? `Réactiver « ${pot.nom} » ?` : `Archiver « ${pot.nom} » ? Les données et preuves sont conservées.`)) return;
    try {
      await api.patch(`/pots/${pot.id}`, { archive: !pot.archive });
      await recharger();
    } catch (e2) {
      setErr(erreur(e2));
    }
  };

  const supprimer = async (pot) => {
    if (!window.confirm(`Supprimer définitivement « ${pot.nom} » ? (possible seulement si aucun paiement)`)) return;
    try {
      await api.delete(`/pots/${pot.id}`);
      await recharger();
    } catch (e2) {
      setErr(erreur(e2));
    }
  };

  const aller = (pot, page) => {
    setPotId(pot.id);
    navigate(page);
  };

  return (
    <>
      <EnTete eyebrow="F1 · TONTINES" titre="Mes tontines">Créez une tontine, suivez les cotisations et l’avancement des tours.</EnTete>
      <Alerte onClose={() => setErr('')}>{err}</Alerte>
      <Alerte type="ok" onClose={() => setOk('')}>{ok}</Alerte>

      {edition === null ? (
        <div className="actions" style={{ marginTop: 0, marginBottom: 14 }}>
          <button type="button" className="btn btn-primary" onClick={() => ouvrir(null)}>+ Nouvelle tontine</button>
        </div>
      ) : (
        <form className="card" onSubmit={soumettre}>
          <h2>{edition === 'nouveau' ? 'Nouvelle tontine' : 'Modifier la tontine'}</h2>
          <div className="form" style={{ marginTop: 12 }}>
            <div className="field full">
              <label htmlFor="t-nom">Nom de la tontine</label>
              <input id="t-nom" name="nom" value={form.nom} onChange={ch} required placeholder="Ex. Tontine des femmes du marché" />
            </div>
            <div className="field">
              <label htmlFor="t-montant">Cotisation par personne (FCFA)</label>
              <input id="t-montant" name="montant" type="number" inputMode="numeric" min="100" step="1" value={form.montant} onChange={ch} required />
            </div>
            <div className="field">
              <label htmlFor="t-periode">Fréquence</label>
              <select id="t-periode" name="periode" value={form.periode} onChange={ch}>
                {Object.entries(PERIODES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
              </select>
            </div>
            <div className="field">
              <label htmlFor="t-debut">Date de la première cotisation</label>
              <input id="t-debut" name="date_debut" type="date" value={form.date_debut} onChange={ch} required />
            </div>
            <div className="field">
              <label htmlFor="t-benef">Nombre de bénéficiaires à chaque tour</label>
              <input id="t-benef" name="beneficiaires_par_tour" type="number" min="1" max="20" value={form.beneficiaires_par_tour} onChange={ch} />
            </div>
            <div className="field">
              <label htmlFor="t-grace">Jours de tolérance avant « retard »</label>
              <input id="t-grace" name="delai_grace_jours" type="number" min="0" max="30" value={form.delai_grace_jours} onChange={ch} />
            </div>
            <div className="field full">
              <label htmlFor="t-regle">Règles de sortie (lues par les membres sur leur attestation)</label>
              <textarea id="t-regle" name="regle_sortie" value={form.regle_sortie} onChange={ch} placeholder="Ex. Un membre qui a reçu son tour doit cotiser jusqu’à la fin du cycle." />
            </div>
            <label className="check field full">
              <input type="checkbox" name="rappels_auto" checked={form.rappels_auto} onChange={ch} />
              <span>Envoyer automatiquement les rappels et les annonces de tour (WhatsApp, sinon SMS)</span>
            </label>
          </div>
          <div className="actions">
            <button className="btn btn-primary" disabled={envoi}>{envoi ? 'Enregistrement…' : 'Enregistrer'}</button>
            <button type="button" className="btn" onClick={() => setEdition(null)}>Annuler</button>
          </div>
        </form>
      )}

      {charge && pots.length === 0 && <div className="empty">Aucune tontine pour l’instant. Créez la première.</div>}

      <div className="grid2">
        {pots.map((p) => (
          <article className="card" key={p.id} style={{ marginBottom: 0, opacity: p.archive ? 0.75 : 1 }}>
            <div className="card-head" style={{ marginBottom: 2 }}>
              <h2 style={{ fontSize: 17 }}>{p.nom}</h2>
              <span className={`pill ${p.archive ? 'p-grey' : 'p-ok'}`}>{p.archive ? 'Archivée' : 'Active'}</span>
            </div>
            <div className="sub" style={{ margin: 0 }}>{fcfa(p.montant)} · {PERIODES[p.periode]} · depuis le {date(p.date_debut)}</div>
            <div className="stats">
              <div className="stat"><span>Membres</span><strong>{p.membres_count}</strong></div>
              <div className="stat"><span>Collecté</span><strong>{fcfa(p.total_collecte)}</strong></div>
              <div className="stat"><span>En retard</span><strong style={{ color: p.retards ? 'var(--brick)' : undefined }}>{p.retards}</strong></div>
              <div className="stat"><span>Montant d’un tour</span><strong>{fcfa(p.montant_tour)}</strong></div>
            </div>
            <div style={{ fontSize: 13, display: 'flex', justifyContent: 'space-between' }}>
              <span>Tours versés : {p.tours_verses}/{p.membres_count}</span><strong>{p.progression}%</strong>
            </div>
            <div className="progress" style={{ margin: '6px 0 10px' }}><div style={{ width: `${p.progression}%` }} /></div>
            <div style={{ fontSize: 13.5 }}>
              <strong>Tour en cours :</strong> {p.tour_actuel ? `${p.tour_actuel.nom} (${date(p.tour_actuel.date)})` : p.echeance_courante === 0 ? `démarre le ${date(p.date_debut)}` : '—'}
            </div>
            {p.prochaine_echeance && <div style={{ fontSize: 13.5 }}><strong>Prochaine échéance :</strong> {date(p.prochaine_echeance)}</div>}
            <div className="actions">
              {!p.archive && <button type="button" className="btn btn-sm btn-primary" onClick={() => aller(p, '/membres')}>Membres</button>}
              {!p.archive && <button type="button" className="btn btn-sm btn-gold" onClick={() => aller(p, '/paiements')}>Encaisser</button>}
              <button type="button" className="btn btn-sm" onClick={() => aller(p, '/tours')}>Tours</button>
              {!p.archive && <button type="button" className="btn btn-sm" onClick={() => ouvrir(p)}>Modifier</button>}
              <button type="button" className="btn btn-sm" onClick={() => archiver(p)}>{p.archive ? 'Réactiver' : 'Archiver'}</button>
              {p.total_collecte === 0 && <button type="button" className="btn btn-sm btn-danger" onClick={() => supprimer(p)}>Supprimer</button>}
            </div>
          </article>
        ))}
      </div>
    </>
  );
}
