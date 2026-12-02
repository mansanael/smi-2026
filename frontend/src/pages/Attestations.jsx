import { useEffect, useState } from 'react';
import api, { erreur, telecharger } from '../api';
import BoutonWhatsApp from '../components/BoutonWhatsApp';
import { Alerte, EnTete, Pill, SansTontine } from '../components/Ui';
import { fcfa, STATUT_PAIEMENT, STATUT_TOUR } from '../format';
import { usePot } from '../PotContext';

export default function Attestations() {
  const { pot } = usePot();
  const [membres, setMembres] = useState([]);
  const [du, setDu] = useState('');
  const [au, setAu] = useState('');
  const [err, setErr] = useState('');
  const [ok, setOk] = useState('');

  useEffect(() => {
    if (!pot) return;
    api.get('/membres', { params: { pot_id: pot.id } }).then((r) => setMembres(r.data)).catch((e) => setErr(erreur(e)));
  }, [pot?.id]);

  if (!pot) return <SansTontine />;

  const generer = async (m) => {
    setErr('');
    try {
      const params = new URLSearchParams();
      if (du) params.set('du', du);
      if (au) params.set('au', au);
      const qs = params.toString();
      await telecharger(`/membres/${m.id}/attestation${qs ? `?${qs}` : ''}`, `attestation-${m.nom}.pdf`);
      setOk(`Attestation de ${m.nom} téléchargée.`);
    } catch (e) {
      setErr(erreur(e));
    }
  };

  return (
    <>
      <EnTete eyebrow="F8 · ATTESTATIONS" titre="Attestations de participation">
        Document PDF scellé, avec un numéro unique vérifiable en ligne, à présenter en cas de litige (police, huissier, administration) : versements, reste dû, tour reçu et règles de la tontine.
        Les reçus de chaque paiement sont dans « Encaisser » ; les attestations de remise du pot dans « Tours ».
      </EnTete>
      <Alerte onClose={() => setErr('')}>{err}</Alerte>
      <Alerte type="ok" onClose={() => setOk('')}>{ok}</Alerte>

      <div className="card">
        <p className="sub" style={{ marginTop: 0 }}>Période couverte (facultatif) : seuls les versements payés entre ces deux dates sont comptés. Laissez vide pour tout l’historique.</p>
        <div className="form">
          <div className="field">
            <label htmlFor="a-du">Du</label>
            <input id="a-du" type="date" value={du} onChange={(e) => setDu(e.target.value)} />
          </div>
          <div className="field">
            <label htmlFor="a-au">Au</label>
            <input id="a-au" type="date" value={au} min={du || undefined} onChange={(e) => setAu(e.target.value)} />
          </div>
        </div>
      </div>

      <div className="liste">
        {membres.map((m) => (
          <div className="ligne" key={m.id}>
            <div className="corps">
              <div className="nom">{m.nom}</div>
              <div className="meta">Payé {fcfa(m.montant_paye)} · reste {fcfa(m.reste_a_payer)}</div>
              <div style={{ display: 'flex', gap: 6, marginTop: 4 }}><Pill map={STATUT_PAIEMENT} valeur={m.statut_paiement} /><Pill map={STATUT_TOUR} valeur={m.statut_tour} /></div>
            </div>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
              <button type="button" className="btn btn-sm btn-gold" onClick={() => generer(m)}>PDF</button>
              <BoutonWhatsApp endpoint={`/whatsapp/membres/${m.id}`} params={{ type: 'participation' }} nom={m.nom} onOk={setOk} onErreur={setErr} />
            </div>
          </div>
        ))}
      </div>
    </>
  );
}
