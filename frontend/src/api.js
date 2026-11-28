import axios from 'axios';

export const API_URL = (import.meta.env.VITE_API_URL || 'http://localhost:8000/api').replace(/\/$/, '');

const api = axios.create({
  baseURL: API_URL,
  headers: { Accept: 'application/json' },
  timeout: 45000,
});

api.interceptors.request.use((config) => {
  const token = localStorage.getItem('token');
  if (token) config.headers.Authorization = `Bearer ${token}`;
  return config;
});

api.interceptors.response.use(
  (r) => r,
  async (error) => {
    if (error.response?.status === 401 && !error.config?.url?.includes('/auth/otp')) {
      localStorage.removeItem('token');
      if (window.location.pathname !== '/') window.location.href = '/';
    }
    // Les erreurs des téléchargements (blob) contiennent du JSON à relire
    if (error.response?.data instanceof Blob) {
      try {
        error.response.data = JSON.parse(await error.response.data.text());
      } catch {
        /* pas du JSON */
      }
    }
    return Promise.reject(error);
  },
);

/** Message lisible à partir d'une erreur Axios / Laravel. */
export function erreur(e, defaut = 'Une erreur est survenue.') {
  const d = e?.response?.data;
  if (d?.errors) return Object.values(d.errors).flat().join(' ');
  if (d?.message) return d.message;
  if (e?.code === 'ECONNABORTED') return 'Le serveur met trop de temps à répondre. Réessayez.';
  if (!e?.response) return 'Pas de connexion au serveur. Vérifiez votre connexion internet.';
  return defaut;
}

/** Télécharge un fichier protégé (PDF, JSON) et l'ouvre / l'enregistre. */
export async function telecharger(url, nomFichier, { ouvrir = false } = {}) {
  const r = await api.get(url, { responseType: 'blob' });
  const lien = URL.createObjectURL(r.data);
  if (ouvrir) {
    window.open(lien, '_blank', 'noopener');
  } else {
    const a = document.createElement('a');
    a.href = lien;
    a.download = nomFichier;
    document.body.appendChild(a);
    a.click();
    a.remove();
  }
  setTimeout(() => URL.revokeObjectURL(lien), 60000);
}

/**
 * Envoi par le WhatsApp personnel de la trésorière (gratuit).
 * Le serveur prépare le texte (et le PDF à joindre s'il y en a un).
 * Avec un PDF : partage natif (téléphone / Windows) avec le fichier joint si possible,
 * sinon le PDF est téléchargé et WhatsApp s'ouvre sur la conversation du membre.
 * Renvoie 'partage' | 'whatsapp' | 'whatsapp_pdf' | 'annule'.
 */
export async function partagerWhatsApp(endpoint, params = {}) {
  const { data } = await api.get(endpoint, { params });
  const ouvrirWhatsApp = () =>
    window.open(`https://wa.me/${String(data.telephone).replace('+', '')}?text=${encodeURIComponent(data.texte)}`, '_blank', 'noopener');

  if (!data.pdf) {
    ouvrirWhatsApp();
    return 'whatsapp';
  }

  const pdf = await api.get(data.pdf, { responseType: 'blob' });
  const fichier = new File([pdf.data], data.fichier, { type: 'application/pdf' });

  if (navigator.canShare?.({ files: [fichier] })) {
    try {
      await navigator.share({ files: [fichier], text: data.texte, title: data.fichier });
      return 'partage';
    } catch (e) {
      if (e?.name === 'AbortError') return 'annule';
    }
  }

  const lien = URL.createObjectURL(pdf.data);
  const a = document.createElement('a');
  a.href = lien;
  a.download = data.fichier;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(lien), 60000);
  ouvrirWhatsApp();
  return 'whatsapp_pdf';
}

export const partagerRecu = (cotisationId) => partagerWhatsApp(`/cotisations/${cotisationId}/partage`);

/** Image protégée (photo de membre) → URL locale */
export async function imageProtegee(url) {
  const r = await api.get(url, { responseType: 'blob' });
  return URL.createObjectURL(r.data);
}

export default api;
