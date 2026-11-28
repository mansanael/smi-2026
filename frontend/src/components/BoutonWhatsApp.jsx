import { useState } from 'react';
import { erreur, partagerWhatsApp } from '../api';

const MESSAGES = {
  whatsapp: (nom) => `WhatsApp s’est ouvert avec le message pour ${nom}. Appuyez sur Envoyer.`,
  whatsapp_pdf: (nom) => `WhatsApp s’est ouvert avec le message pour ${nom}, et le PDF vient d’être téléchargé : joignez-le avec le trombone 📎, puis appuyez sur Envoyer.`,
  partage: (nom) => `Partage ouvert : choisissez WhatsApp, puis vérifiez que le message part bien à ${nom}.`,
};

/**
 * Bouton « Mon WhatsApp » : prépare le message (et le PDF) côté serveur
 * puis ouvre le WhatsApp de la trésorière sur la conversation du membre.
 */
export default function BoutonWhatsApp({ endpoint, params, nom, onOk, onErreur, children = 'Mon WhatsApp', className = 'btn btn-sm btn-green' }) {
  const [occupe, setOccupe] = useState(false);

  const cliquer = async () => {
    setOccupe(true);
    try {
      const r = await partagerWhatsApp(endpoint, params);
      if (MESSAGES[r]) onOk?.(MESSAGES[r](nom));
    } catch (e) {
      onErreur?.(erreur(e));
    } finally {
      setOccupe(false);
    }
  };

  return (
    <button type="button" className={className} onClick={cliquer} disabled={occupe} title="Envoyer depuis mon propre WhatsApp (gratuit)">
      {occupe ? 'Préparation…' : children}
    </button>
  );
}
