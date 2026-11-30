import { useEffect } from 'react';
import { NavLink, Outlet, useNavigate } from 'react-router-dom';
import api from '../api';
import { usePot } from '../PotContext';

// Verrouillage de la session après une période sans activité (cahier des charges : 15 min)
export const INACTIVITE_MINUTES = Number(import.meta.env.VITE_INACTIVITE_MINUTES || 15);
const CLE_ACTIVITE = 'derniereActivite';

const liens = [
  ['/tontines', 'Mes tontines'],
  ['/membres', 'Membres'],
  ['/paiements', 'Encaisser'],
  ['/tours', 'Tours'],
  ['/notifications', 'Rappels'],
  ['/registre', 'Registre'],
  ['/attestations', 'Attestations'],
  ['/confidentialite', 'Confidentialité'],
];

export default function Layout() {
  const navigate = useNavigate();
  const { pots, potId, setPotId } = usePot();

  const deconnexion = async () => {
    try {
      await api.post('/auth/logout');
    } catch {
      /* session déjà expirée */
    }
    localStorage.removeItem('token');
    localStorage.removeItem(CLE_ACTIVITE);
    navigate('/');
  };

  useEffect(() => {
    const delai = INACTIVITE_MINUTES * 60 * 1000;
    const verrouiller = () => {
      sessionStorage.setItem('verrou', '1');
      deconnexion();
    };
    // Onglet rouvert après une longue absence : verrouillage immédiat
    const derniere = Number(localStorage.getItem(CLE_ACTIVITE) || 0);
    if (derniere && Date.now() - derniere > delai) {
      verrouiller();
      return undefined;
    }
    let minuteur;
    const activite = () => {
      localStorage.setItem(CLE_ACTIVITE, String(Date.now()));
      clearTimeout(minuteur);
      minuteur = setTimeout(verrouiller, delai);
    };
    const evenements = ['mousedown', 'keydown', 'touchstart', 'scroll'];
    evenements.forEach((e) => window.addEventListener(e, activite, { passive: true }));
    activite();
    return () => {
      clearTimeout(minuteur);
      evenements.forEach((e) => window.removeEventListener(e, activite));
    };
  }, []);

  return (
    <>
      <header className="nav">
        <div className="nav-top">
          <NavLink to="/tontines" className="brand">Tontine</NavLink>
          {pots.length > 0 && (
            <select className="pot-select" value={potId || ''} onChange={(e) => setPotId(e.target.value)} aria-label="Tontine active">
              {pots.map((p) => (
                <option key={p.id} value={p.id}>{p.nom}{p.archive ? ' (archivée)' : ''}</option>
              ))}
            </select>
          )}
          <button type="button" className="btn btn-sm" style={{ marginLeft: pots.length ? 0 : 'auto' }} onClick={deconnexion}>Sortir</button>
        </div>
        <nav className="nav-links">
          {liens.map(([to, label]) => (
            <NavLink key={to} to={to} className={({ isActive }) => (isActive ? 'active' : undefined)}>{label}</NavLink>
          ))}
        </nav>
      </header>
      <main className="wrap">
        <Outlet />
      </main>
    </>
  );
}
