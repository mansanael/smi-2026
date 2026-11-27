import { createContext, useCallback, useContext, useEffect, useState } from 'react';
import api from './api';

const Ctx = createContext(null);

/** Tontine active choisie par la trésorière (mémorisée sur l'appareil). */
export function PotProvider({ children }) {
  const [pots, setPots] = useState([]);
  const [potId, setPotIdState] = useState(() => Number(localStorage.getItem('pot_id')) || null);
  const [charge, setCharge] = useState(false);

  const recharger = useCallback(async () => {
    try {
      const { data } = await api.get('/pots');
      setPots(data);
      setPotIdState((actuel) => {
        const actifs = data.filter((p) => !p.archive);
        const valide = data.find((p) => p.id === actuel) ? actuel : actifs[0]?.id || data[0]?.id || null;
        if (valide) localStorage.setItem('pot_id', valide);
        return valide;
      });
    } finally {
      setCharge(true);
    }
  }, []);

  useEffect(() => {
    recharger();
  }, [recharger]);

  const setPotId = (id) => {
    localStorage.setItem('pot_id', id);
    setPotIdState(Number(id));
  };

  const pot = pots.find((p) => p.id === potId) || null;

  return <Ctx.Provider value={{ pots, pot, potId, setPotId, recharger, charge }}>{children}</Ctx.Provider>;
}

export const usePot = () => useContext(Ctx);
