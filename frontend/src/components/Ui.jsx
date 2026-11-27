import { useEffect } from 'react';

export function Alerte({ type = 'error', children, onClose }) {
  if (!children) return null;
  return (
    <div className={`alert alert-${type}`} role={type === 'error' ? 'alert' : 'status'}>
      <span>{children}</span>
      {onClose && <button type="button" onClick={onClose} aria-label="Fermer">×</button>}
    </div>
  );
}

export function Pill({ map, valeur }) {
  const [label, cls] = map[valeur] || [valeur || '—', 'p-grey'];
  return <span className={`pill ${cls}`}>{label}</span>;
}

export function EnTete({ eyebrow, titre, children }) {
  return (
    <div className="page-head">
      {eyebrow && <div className="eyebrow">{eyebrow}</div>}
      <h1>{titre}</h1>
      {children && <p>{children}</p>}
    </div>
  );
}

export function Modal({ titre, onClose, children }) {
  useEffect(() => {
    const f = (e) => e.key === 'Escape' && onClose();
    window.addEventListener('keydown', f);
    return () => window.removeEventListener('keydown', f);
  }, [onClose]);

  return (
    <div className="modal-fond" onClick={onClose}>
      <div className="modal" role="dialog" aria-modal="true" aria-label={titre} onClick={(e) => e.stopPropagation()}>
        <div className="card-head">
          <h2>{titre}</h2>
          <button type="button" className="btn btn-sm" onClick={onClose}>Fermer</button>
        </div>
        {children}
      </div>
    </div>
  );
}

export function SansTontine() {
  return (
    <div className="empty">
      Choisissez ou créez d’abord une tontine dans <a href="/tontines">Mes tontines</a>.
    </div>
  );
}
