import { useEffect, useRef, useState } from 'react';
import { Navigate, useNavigate } from 'react-router-dom';
import api, { erreur } from '../api';
import { Alerte } from '../components/Ui';
import { INACTIVITE_MINUTES } from '../components/Layout';

export default function Login() {
  const navigate = useNavigate();
  const [etape, setEtape] = useState('telephone'); // telephone | code | nom
  const [telephone, setTelephone] = useState('');
  const [telNormalise, setTelNormalise] = useState('');
  const [code, setCode] = useState('');
  const [nom, setNom] = useState('');
  const [attente, setAttente] = useState(0);
  const [chargement, setChargement] = useState(false);
  const [message, setMessage] = useState('');
  const [err, setErr] = useState(() => {
    if (sessionStorage.getItem('verrou')) {
      sessionStorage.removeItem('verrou');
      return `Session verrouillée après ${INACTIVITE_MINUTES} minutes sans activité. Reconnectez-vous avec un nouveau code.`;
    }
    return '';
  });
  const champCode = useRef(null);

  useEffect(() => {
    if (attente <= 0) return undefined;
    const t = setTimeout(() => setAttente(attente - 1), 1000);
    return () => clearTimeout(t);
  }, [attente]);

  useEffect(() => {
    if (etape === 'code') champCode.current?.focus();
  }, [etape]);

  // Lien de connexion généré par l'administrateur du serveur (php artisan tontine:acces)
  useEffect(() => {
    const params = new URLSearchParams(window.location.search);
    const tel = params.get('telephone');
    const c = params.get('code');
    if (!tel || !c) return;
    window.history.replaceState(null, '', window.location.pathname);
    (async () => {
      setChargement(true);
      try {
        const { data } = await api.post('/auth/otp/verify', { telephone: tel, code: c });
        localStorage.setItem('token', data.token);
        if (data.nouveau_compte) setEtape('nom');
        else navigate('/tontines', { replace: true });
      } catch (e2) {
        setErr(erreur(e2, 'Lien de connexion invalide ou expiré.'));
      } finally {
        setChargement(false);
      }
    })();
  }, []);

  if (localStorage.getItem('token') && etape !== 'nom') return <Navigate to="/tontines" replace />;

  const demanderCode = async (e) => {
    e?.preventDefault();
    setErr('');
    setChargement(true);
    try {
      const { data } = await api.post('/auth/otp/request', { telephone });
      setTelNormalise(data.telephone);
      setMessage(data.message);
      setEtape('code');
      setCode('');
      setAttente(30);
    } catch (e2) {
      setErr(erreur(e2, "Impossible d'envoyer le code."));
    } finally {
      setChargement(false);
    }
  };

  const verifier = async (e) => {
    e.preventDefault();
    setErr('');
    setChargement(true);
    try {
      const { data } = await api.post('/auth/otp/verify', { telephone: telNormalise || telephone, code });
      localStorage.setItem('token', data.token);
      if (data.nouveau_compte) {
        setEtape('nom');
      } else {
        navigate('/tontines', { replace: true });
      }
    } catch (e2) {
      setErr(erreur(e2, 'Code invalide.'));
    } finally {
      setChargement(false);
    }
  };

  const enregistrerNom = async (e) => {
    e.preventDefault();
    setErr('');
    setChargement(true);
    try {
      await api.put('/auth/profil', { nom });
      navigate('/tontines', { replace: true });
    } catch (e2) {
      setErr(erreur(e2));
    } finally {
      setChargement(false);
    }
  };

  return (
    <div className="login">
      <div className="logo-app">T</div>
      <h1 style={{ fontSize: 26 }}>Espace trésorière</h1>
      <p style={{ color: 'var(--ink-soft)', marginTop: 6 }}>
        Gérez votre tontine : cotisations, tours, reçus et preuves. Vos membres n’ont rien à installer.
      </p>

      <div className="card" style={{ marginTop: 18 }}>
        <Alerte onClose={() => setErr('')}>{err}</Alerte>

        {etape === 'telephone' && (
          <form onSubmit={demanderCode}>
            <div className="field">
              <label htmlFor="tel">Votre numéro de téléphone</label>
              <input id="tel" type="tel" inputMode="tel" autoComplete="tel" placeholder="77 123 45 67" value={telephone}
                onChange={(e) => setTelephone(e.target.value)} required />
              <span className="aide">Vous allez recevoir un code par SMS.</span>
            </div>
            <button className="btn btn-primary btn-block" style={{ marginTop: 14 }} disabled={chargement || telephone.replace(/\D/g, '').length < 9}>
              {chargement ? 'Envoi du SMS…' : 'Recevoir mon code par SMS'}
            </button>
          </form>
        )}

        {etape === 'code' && (
          <form onSubmit={verifier}>
            <Alerte type="ok">{message}</Alerte>
            <div className="field">
              <label htmlFor="code">Code reçu par SMS (6 chiffres)</label>
              <input id="code" ref={champCode} className="code-input" inputMode="numeric" autoComplete="one-time-code" maxLength={6}
                value={code} onChange={(e) => setCode(e.target.value.replace(/\D/g, '').slice(0, 6))} required />
            </div>
            <button className="btn btn-primary btn-block" style={{ marginTop: 14 }} disabled={chargement || code.length !== 6}>
              {chargement ? 'Vérification…' : 'Se connecter'}
            </button>
            <div className="actions">
              <button type="button" className="btn btn-sm" onClick={demanderCode} disabled={attente > 0 || chargement}>
                {attente > 0 ? `Renvoyer le code (${attente} s)` : 'Renvoyer le code'}
              </button>
              <button type="button" className="btn btn-sm" onClick={() => { setEtape('telephone'); setErr(''); }}>Changer de numéro</button>
            </div>
          </form>
        )}

        {etape === 'nom' && (
          <form onSubmit={enregistrerNom}>
            <Alerte type="ok">Bienvenue ! Votre compte est créé.</Alerte>
            <div className="field">
              <label htmlFor="nom">Votre nom (affiché sur les reçus et attestations)</label>
              <input id="nom" value={nom} onChange={(e) => setNom(e.target.value)} placeholder="Ex. Awa Ndiaye" required minLength={2} />
            </div>
            <button className="btn btn-primary btn-block" style={{ marginTop: 14 }} disabled={chargement}>Continuer</button>
          </form>
        )}
      </div>
    </div>
  );
}
