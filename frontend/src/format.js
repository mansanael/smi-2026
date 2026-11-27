export const fcfa = (n) => `${new Intl.NumberFormat('fr-FR').format(Number(n || 0))} FCFA`;

export const date = (v) => {
  if (!v) return '—';
  const d = new Date(String(v).length === 10 ? `${v}T00:00:00` : v);
  return Number.isNaN(d.getTime()) ? String(v) : d.toLocaleDateString('fr-FR');
};

export const dateHeure = (v) => {
  if (!v) return '—';
  const d = new Date(v);
  return Number.isNaN(d.getTime()) ? String(v) : `${d.toLocaleDateString('fr-FR')} ${d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })}`;
};

export const MODES = [
  { code: 'wave', label: 'Wave', court: 'W' },
  { code: 'orange_money', label: 'Orange Money', court: 'OM' },
  { code: 'free_money', label: 'Free Money', court: 'FM' },
  { code: 'especes', label: 'Espèces', court: 'CFA' },
];
export const libelleMode = (c) => MODES.find((m) => m.code === c)?.label || c || '—';

export const PERIODES = { quotidienne: 'Chaque jour', hebdomadaire: 'Chaque semaine', mensuelle: 'Chaque mois' };

export const STATUT_PAIEMENT = {
  a_jour: ['À jour', 'p-ok'],
  a_payer: ['À payer', 'p-wait'],
  retard: ['En retard', 'p-warn'],
  pas_commence: ['Pas commencé', 'p-grey'],
};
export const STATUT_TOUR = {
  a_recu: ['A reçu', 'p-gold'],
  tour: ['Doit recevoir', 'p-info'],
  a_venir: ['À venir', 'p-grey'],
};
export const STATUT_COTISATION = {
  confirme: ['Payé', 'p-ok'],
  en_attente: ['En attente', 'p-wait'],
  echoue: ['Échoué', 'p-warn'],
  annule: ['Annulé', 'p-grey'],
};

export const initiales = (nom = '') => nom.split(/\s+/).filter(Boolean).slice(0, 2).map((p) => p[0].toUpperCase()).join('');

/** Affichage lisible d'un numéro +221771234567 → 77 123 45 67 */
export const tel = (t = '') => {
  const m = String(t).match(/^\+221(\d{2})(\d{3})(\d{2})(\d{2})$/);
  return m ? `${m[1]} ${m[2]} ${m[3]} ${m[4]}` : t;
};
