import { useCallback, useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import api, { erreur, imageProtegee, telecharger } from '../api';
import BoutonWhatsApp from '../components/BoutonWhatsApp';
import { Alerte, EnTete, Modal, Pill, SansTontine } from '../components/Ui';
import { dateHeure, fcfa, initiales, libelleMode, STATUT_COTISATION, STATUT_PAIEMENT, STATUT_TOUR, tel } from '../format';
import { usePot } from '../PotContext';

const TYPES_DOC = { cni_recto: 'CNI recto', cni_verso: 'CNI verso', autre_garantie: 'Autre garantie' };

function Avatar({ membre }) {
  const [src, setSrc] = useState(null);
  useEffect(() => {
    let url;
    if (membre.a_photo) imageProtegee(`/membres/${membre.id}/photo`).then((u) => { url = u; setSrc(u); }).catch(() => {});
    return () => url && URL.revokeObjectURL(url);
  }, [membre.id, membre.a_photo, membre.updated_at]);
  return <div className="avatar">{src ? <img src={src} alt="" /> : initiales(membre.nom)}</div>;
}

export default function Membres() {
  const { pot, recharger: rechargerPots } = usePot();
  const navigate = useNavigate();
  const [membres, setMembres] = useState([]);
  const [chargement, setChargement] = useState(true);
  const [ajout, setAjout] = useState(false);
  const [detail, setDetail] = useState(null);
  const [filtre, setFiltre] = useState('');
  const [err, setErr] = useState('');
  const [ok, setOk] = useState('');

  const charger = useCallback(async () => {
    if (!pot) return;
    setChargement(true);
    try {
      const { data } = await api.get('/membres', { params: { pot_id: pot.id } });
      setMembres(data);
    } catch (e) {
      setErr(erreur(e));
    } finally {
      setChargement(false);
    }
  }, [pot?.id]);

  useEffect(() => {
    charger();
  }, [charger]);

  if (!pot) return <SansTontine />;

  const visibles = membres.filter((m) => !filtre || m.nom.toLowerCase().includes(filtre.toLowerCase()) || m.telephone.includes(filtre.replace(/\s/g, '')));

  const rappel = async (m) => {
    setErr('');
    setOk('');
    try {
      const { data } = await api.post('/notifications/rappel', { membre_id: m.id });
      setOk(`${m.nom} : ${data.message}`);
    } catch (e) {
      setErr(`${m.nom} : ${erreur(e)}`);
    }
  };

  const apresChangement = async (msg) => {
    if (msg) setOk(msg);
    await Promise.all([charger(), rechargerPots()]);
  };

  return (
    <>
      <EnTete eyebrow="F2 · F3 · MEMBRES" titre={`Membres — ${pot.nom}`}>
        Ordre des tours, situation de chaque membre et dossier de garanties (CNI chiffrées).
      </EnTete>
      <Alerte onClose={() => setErr('')}>{err}</Alerte>
      <Alerte type="ok" onClose={() => setOk('')}>{ok}</Alerte>

      <div className="actions" style={{ marginTop: 0, marginBottom: 12 }}>
        {!pot.archive && <button type="button" className="btn btn-primary" onClick={() => setAjout(true)}>+ Ajouter un membre</button>}
        <div className="field" style={{ flex: 1, minWidth: 180 }}>
          <input placeholder="Rechercher un nom ou un numéro" value={filtre} onChange={(e) => setFiltre(e.target.value)} aria-label="Rechercher" />
        </div>
      </div>

      {chargement ? <div className="empty">Chargement…</div> : visibles.length === 0 ? (
        <div className="empty">Aucun membre. Ajoutez les membres dans l’ordre où ils recevront le pot.</div>
      ) : (
        <div className="liste">
          {visibles.map((m) => (
            <div className="ligne" key={m.id}>
              <Avatar membre={m} />
              <div className="corps" role="button" tabIndex={0} style={{ cursor: 'pointer' }} onClick={() => setDetail(m)} onKeyDown={(e) => e.key === 'Enter' && setDetail(m)}>
                <div className="nom"><span className="rang">Tour {m.tour_numero ?? m.ordre_tour}</span> {m.nom}</div>
                <div className="meta">{tel(m.telephone)}{m.a_whatsapp ? ' · WhatsApp' : ' · SMS uniquement'} · payé {fcfa(m.montant_paye)}{m.reste_a_payer > 0 ? ` · doit ${fcfa(m.reste_a_payer)}` : ''}</div>
                <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginTop: 4 }}>
                  <Pill map={STATUT_PAIEMENT} valeur={m.statut_paiement} />
                  <Pill map={STATUT_TOUR} valeur={m.statut_tour} />
                  <span className={`pill ${m.dossier === 'complet' ? 'p-ok' : 'p-wait'}`}>{m.dossier === 'complet' ? 'CNI complète' : 'CNI manquante'}</span>
                  {m.jours_retard > 0 && <span className="pill p-warn">{m.jours_retard} j de retard</span>}
                </div>
              </div>
              <div style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
                <button type="button" className="btn btn-sm btn-gold" onClick={() => navigate(`/paiements?membre=${m.id}`)}>Encaisser</button>
                {m.reste_a_payer > 0 && <BoutonWhatsApp endpoint={`/whatsapp/membres/${m.id}`} params={{ type: 'rappel' }} nom={m.nom} onOk={setOk} onErreur={setErr}>Rappel WhatsApp</BoutonWhatsApp>}
                {m.reste_a_payer > 0 && <button type="button" className="btn btn-sm" onClick={() => rappel(m)}>Rappel SMS</button>}
              </div>
            </div>
          ))}
        </div>
      )}

      {ajout && <AjoutMembre pot={pot} onClose={() => setAjout(false)} onFait={async (m) => { setAjout(false); await apresChangement(`${m.nom} ajouté(e) au tour n° ${m.ordre_tour}.`); }} />}
      {detail && <DetailMembre membreId={detail.id} total={membres.length} onClose={() => setDetail(null)} onChange={apresChangement} />}
    </>
  );
}

function AjoutMembre({ pot, onClose, onFait }) {
  const [f, setF] = useState({ nom: '', telephone: '', adresse: '', a_whatsapp: true, consentement: false });
  const [fichiers, setFichiers] = useState({});
  const [envoi, setEnvoi] = useState(false);
  const [err, setErr] = useState('');

  const soumettre = async (e) => {
    e.preventDefault();
    setErr('');
    setEnvoi(true);
    const fd = new FormData();
    fd.append('pot_id', pot.id);
    fd.append('nom', f.nom);
    fd.append('telephone', f.telephone);
    if (f.adresse) fd.append('adresse', f.adresse);
    fd.append('a_whatsapp', f.a_whatsapp ? '1' : '0');
    fd.append('consentement', f.consentement ? '1' : '0');
    Object.entries(fichiers).forEach(([k, v]) => v && fd.append(k, v));
    try {
      const { data } = await api.post('/membres', fd);
      onFait(data);
    } catch (e2) {
      setErr(erreur(e2));
    } finally {
      setEnvoi(false);
    }
  };

  const fichier = (cle, label, accept = 'image/*,application/pdf') => (
    <div className="field">
      <label htmlFor={`f-${cle}`}>{label}</label>
      <input id={`f-${cle}`} type="file" accept={accept} capture="environment" onChange={(e) => setFichiers((x) => ({ ...x, [cle]: e.target.files[0] }))} />
    </div>
  );

  return (
    <Modal titre="Ajouter un membre" onClose={onClose}>
      <Alerte onClose={() => setErr('')}>{err}</Alerte>
      <form onSubmit={soumettre}>
        <div className="form">
          <div className="field full">
            <label htmlFor="m-nom">Prénom et nom</label>
            <input id="m-nom" value={f.nom} onChange={(e) => setF({ ...f, nom: e.target.value })} required />
          </div>
          <div className="field">
            <label htmlFor="m-tel">Téléphone</label>
            <input id="m-tel" type="tel" inputMode="tel" placeholder="77 123 45 67" value={f.telephone} onChange={(e) => setF({ ...f, telephone: e.target.value })} required />
          </div>
          <div className="field">
            <label htmlFor="m-adr">Adresse / quartier</label>
            <input id="m-adr" value={f.adresse} onChange={(e) => setF({ ...f, adresse: e.target.value })} placeholder="Ex. Keur Massar, unité 3" />
          </div>
          <label className="check field full">
            <input type="checkbox" checked={f.a_whatsapp} onChange={(e) => setF({ ...f, a_whatsapp: e.target.checked })} />
            <span>Ce numéro a WhatsApp (sinon les messages partent par SMS)</span>
          </label>
          {fichier('photo', 'Photo du membre', 'image/*')}
          {fichier('cni_recto', 'CNI — recto')}
          {fichier('cni_verso', 'CNI — verso')}
          <label className="check field full" style={{ background: 'var(--gold-tint)' }}>
            <input type="checkbox" checked={f.consentement} onChange={(e) => setF({ ...f, consentement: e.target.checked })} required />
            <span>
              Le membre accepte que ses informations et sa pièce d’identité soient conservées de façon chiffrée par la trésorière
              pour la gestion de la tontine, et sait qu’il peut demander à les consulter, les corriger ou les supprimer (loi n° 2008-12).
            </span>
          </label>
        </div>
        <p className="sub" style={{ marginTop: 10 }}>Il recevra le pot au tour n° {pot.membres_count + 1} (modifiable ensuite).</p>
        <div className="actions">
          <button className="btn btn-primary" disabled={envoi || !f.consentement}>{envoi ? 'Enregistrement…' : 'Ajouter'}</button>
          <button type="button" className="btn" onClick={onClose}>Annuler</button>
        </div>
      </form>
    </Modal>
  );
}

function DetailMembre({ membreId, total, onClose, onChange }) {
  const [m, setM] = useState(null);
  const [form, setForm] = useState(null);
  const [err, setErr] = useState('');
  const [ok, setOk] = useState('');
  const [occupe, setOccupe] = useState(false);

  const charger = useCallback(async () => {
    try {
      const { data } = await api.get(`/membres/${membreId}`);
      setM(data);
      setForm({ nom: data.nom, telephone: tel(data.telephone), adresse: data.adresse || '', a_whatsapp: data.a_whatsapp, ordre_tour: data.ordre_tour });
    } catch (e) {
      setErr(erreur(e));
    }
  }, [membreId]);

  useEffect(() => {
    charger();
  }, [charger]);

  const action = async (fn, msg) => {
    setErr('');
    setOk('');
    setOccupe(true);
    try {
      await fn();
      setOk(msg);
      await charger();
      onChange();
    } catch (e) {
      setErr(erreur(e));
    } finally {
      setOccupe(false);
    }
  };

  const enregistrer = (e) => {
    e.preventDefault();
    action(() => api.patch(`/membres/${membreId}`, { ...form, ordre_tour: Number(form.ordre_tour) }), 'Modifications enregistrées.');
  };

  const ajouterDoc = (type, file) => {
    if (!file) return;
    const fd = new FormData();
    fd.append('type', type);
    fd.append('fichier', file);
    action(() => api.post(`/membres/${membreId}/documents`, fd), 'Document ajouté et chiffré.');
  };

  const nouvellePhoto = (file) => {
    if (!file) return;
    const fd = new FormData();
    fd.append('photo', file);
    action(() => api.post(`/membres/${membreId}/photo`, fd), 'Photo mise à jour.');
  };

  const retirer = () => {
    if (!window.confirm(`Retirer ${m.nom} de la tontine ? Son historique de paiements est conservé.`)) return;
    action(() => api.delete(`/membres/${membreId}`), 'Membre retiré.').then(onClose);
  };

  if (!m || !form) return <Modal titre="Membre" onClose={onClose}><Alerte>{err}</Alerte><div className="empty">Chargement…</div></Modal>;

  return (
    <Modal titre={m.nom} onClose={onClose}>
      <Alerte onClose={() => setErr('')}>{err}</Alerte>
      <Alerte type="ok" onClose={() => setOk('')}>{ok}</Alerte>

      <div style={{ display: 'flex', gap: 12, alignItems: 'center' }}>
        <Avatar membre={m} />
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
          <Pill map={STATUT_PAIEMENT} valeur={m.statut_paiement} />
          <Pill map={STATUT_TOUR} valeur={m.statut_tour} />
        </div>
      </div>
      <div className="stats">
        <div className="stat"><span>Payé</span><strong>{fcfa(m.montant_paye)}</strong></div>
        <div className="stat"><span>Dû à ce jour</span><strong>{fcfa(m.montant_du)}</strong></div>
        <div className="stat"><span>Reste</span><strong style={{ color: m.reste_a_payer ? 'var(--brick)' : undefined }}>{fcfa(m.reste_a_payer)}</strong></div>
        <div className="stat"><span>Son tour</span><strong>{m.tour_date ? `n° ${m.tour_numero} · ${new Date(m.tour_date).toLocaleDateString('fr-FR')}` : '—'}</strong></div>
      </div>

      <div className="actions">
        <button type="button" className="btn btn-sm" disabled={occupe} onClick={() => telecharger(`/membres/${m.id}/attestation`, `attestation-${m.id}.pdf`).catch((e) => setErr(erreur(e)))}>Attestation PDF</button>
        <BoutonWhatsApp endpoint={`/whatsapp/membres/${m.id}`} params={{ type: 'participation' }} nom={m.nom} onOk={setOk} onErreur={setErr}>Attestation par WhatsApp</BoutonWhatsApp>
        {m.reste_a_payer > 0 && <BoutonWhatsApp endpoint={`/whatsapp/membres/${m.id}`} params={{ type: 'rappel' }} nom={m.nom} onOk={setOk} onErreur={setErr}>Rappel WhatsApp</BoutonWhatsApp>}
        <label className="btn btn-sm">Nouvelle photo<input type="file" accept="image/*" capture="user" hidden onChange={(e) => nouvellePhoto(e.target.files[0])} /></label>
        {m.statut_tour !== 'a_recu' && <button type="button" className="btn btn-sm btn-danger" disabled={occupe} onClick={retirer}>Retirer de la tontine</button>}
      </div>

      <h3 style={{ fontSize: 15, margin: '16px 0 8px' }}>Dossier (pièces chiffrées)</h3>
      <div className="liste">
        {m.documents.map((d) => (
          <div className="ligne" key={d.id}>
            <div className="corps"><div className="nom">{TYPES_DOC[d.type]}</div><div className="meta">{d.nom_original} · ajouté le {dateHeure(d.created_at)}</div></div>
            <button type="button" className="btn btn-sm" onClick={() => telecharger(`/documents/${d.id}/voir`, d.nom_original, { ouvrir: true }).catch((e) => setErr(erreur(e)))}>Voir</button>
            <button type="button" className="btn btn-sm btn-danger" onClick={() => window.confirm('Supprimer ce document ?') && action(() => api.delete(`/documents/${d.id}`), 'Document supprimé.')}>×</button>
          </div>
        ))}
      </div>
      <div className="actions">
        {Object.entries(TYPES_DOC).map(([k, v]) => (
          <label key={k} className="btn btn-sm">+ {v}<input type="file" accept="image/*,application/pdf" capture="environment" hidden onChange={(e) => ajouterDoc(k, e.target.files[0])} /></label>
        ))}
      </div>

      <h3 style={{ fontSize: 15, margin: '16px 0 8px' }}>Informations</h3>
      <form onSubmit={enregistrer}>
        <div className="form">
          <div className="field"><label htmlFor="d-nom">Nom</label><input id="d-nom" value={form.nom} onChange={(e) => setForm({ ...form, nom: e.target.value })} /></div>
          <div className="field"><label htmlFor="d-tel">Téléphone</label><input id="d-tel" type="tel" value={form.telephone} onChange={(e) => setForm({ ...form, telephone: e.target.value })} /></div>
          <div className="field"><label htmlFor="d-adr">Adresse</label><input id="d-adr" value={form.adresse} onChange={(e) => setForm({ ...form, adresse: e.target.value })} /></div>
          <div className="field">
            <label htmlFor="d-ordre">Rang du tour (1 à {total})</label>
            <input id="d-ordre" type="number" min="1" max={total} value={form.ordre_tour} disabled={m.statut_tour === 'a_recu'} onChange={(e) => setForm({ ...form, ordre_tour: e.target.value })} />
          </div>
          <label className="check field full"><input type="checkbox" checked={form.a_whatsapp} onChange={(e) => setForm({ ...form, a_whatsapp: e.target.checked })} /><span>A WhatsApp</span></label>
        </div>
        <div className="actions"><button className="btn btn-primary" disabled={occupe}>Enregistrer</button></div>
      </form>

      <h3 style={{ fontSize: 15, margin: '16px 0 8px' }}>Historique des paiements</h3>
      {m.cotisations.length === 0 ? <div className="empty">Aucun paiement.</div> : (
        <div className="table-wrap">
          <table className="t">
            <thead><tr><th>Date</th><th>Montant</th><th>Moyen</th><th>Statut</th></tr></thead>
            <tbody>
              {m.cotisations.map((c) => (
                <tr key={c.id}><td>{dateHeure(c.date_paiement || c.created_at)}</td><td>{fcfa(c.montant)}</td><td>{libelleMode(c.mode_paiement)}</td><td><Pill map={STATUT_COTISATION} valeur={c.statut} /></td></tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <p className="sub" style={{ marginTop: 12 }}>Consentement CDP recueilli le {dateHeure(m.consentement_date)}.</p>
    </Modal>
  );
}
