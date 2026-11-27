import { NavLink, Outlet, useNavigate } from 'react-router-dom';
import api from '../api';
import { usePot } from '../PotContext';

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
    navigate('/');
  };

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
