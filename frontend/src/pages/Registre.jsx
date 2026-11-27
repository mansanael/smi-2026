import { useCallback, useEffect, useState } from 'react';
import api, { erreur, telecharger } from '../api';
import { Alerte, EnTete } from '../components/Ui';

export default function Registre() {
  const [lignes, setLignes] = useState([]);
  const [recherche, setRecherche] = useState('');
  const [verif, setVerif] = useState(null);
  const [occupe, setOccupe] = useState(false);
  const [err, setErr] = useState('');

  const charger = useCallback(async (search = '') => {
    try {
      const { data } = await api.get('/registre', { params: search ? { search } : {} });
      setLignes(data);
    } catch (e) {
      setErr(erreur(e));
    }
  }, []);

  useEffect(() => {
    charger();
  }, [charger]);

  const verifier = async () => {
    setOccupe(true);
    try {
      const { data } = await api.get('/registre/integrite');
      setVerif(data);
    } catch (e) {
      setErr(erreur(e));
    } finally {
      setOccupe(false);
    }
  };

  const alteres = new Set((verif?.verification || []).filter((v) => !v.valide).map((v) => v.id));

  return (
    <>
      <EnTete eyebrow="F5 · REGISTRE" titre="Registre inaltérable">
        Toutes les opérations, horodatées avec leur auteur. Chaque ligne est scellée avec l’empreinte de la précédente : une modification est immédiatement détectée.
      </EnTete>
      <Alerte onClose={() => setErr('')}>{err}</Alerte>
      {verif && <Alerte type={verif.integrite ? 'ok' : 'error'} onClose={() => setVerif(null)}>{verif.message}</Alerte>}

      <div className="actions" style={{ marginTop: 0, marginBottom: 12 }}>
        <button type="button" className="btn btn-primary" disabled={occupe} onClick={verifier}>{occupe ? 'Vérification…' : 'Vérifier l’intégrité'}</button>
        <button type="button" className="btn btn-gold" onClick={() => telecharger('/registre/export', 'registre-audit.pdf').catch((e) => setErr(erreur(e)))}>Exporter en PDF</button>
        <form style={{ display: 'flex', gap: 6, flex: 1, minWidth: 220 }} onSubmit={(e) => { e.preventDefault(); charger(recherche); }}>
          <div className="field" style={{ flex: 1 }}><input placeholder="Rechercher (nom, référence…)" value={recherche} onChange={(e) => setRecherche(e.target.value)} aria-label="Rechercher" /></div>
          <button className="btn">OK</button>
        </form>
      </div>

      <section className="card">
        {lignes.length === 0 ? <div className="empty">Aucune écriture.</div> : (
          <div className="table-wrap">
            <table className="t">
              <thead><tr><th>N°</th><th>Date et heure</th><th>Auteur</th><th>Opération</th><th>Sceau</th></tr></thead>
              <tbody>
                {lignes.map((l) => (
                  <tr key={l.id} style={alteres.has(l.id) ? { background: 'var(--brick-tint)' } : undefined}>
                    <td>{l.id}</td>
                    <td style={{ whiteSpace: 'nowrap' }}>{new Date(l.horodatage).toLocaleString('fr-FR')}</td>
                    <td>{l.auteur}</td>
                    <td><strong style={{ fontWeight: 500 }}>{l.action.replaceAll('_', ' ')}</strong><div style={{ fontSize: 12.5, color: 'var(--ink-soft)' }}>{l.description}</div></td>
                    <td className="mono" style={{ fontSize: 11 }} title={l.signature_sha256}>{l.signature_sha256.slice(0, 12)}…{alteres.has(l.id) && <div style={{ color: 'var(--brick)' }}>ALTÉRÉ</div>}</td>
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
