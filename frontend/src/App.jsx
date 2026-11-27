import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import Layout from './components/Layout';
import ProtectedRoute from './components/ProtectedRoute';
import { PotProvider } from './PotContext';
import Login from './pages/Login';
import Tontines from './pages/Tontines';
import Membres from './pages/Membres';
import Paiements from './pages/Paiements';
import Tours from './pages/Tours';
import Notifications from './pages/Notifications';
import Registre from './pages/Registre';
import Attestations from './pages/Attestations';
import Confidentialite from './pages/Confidentialite';

export default function App() {
  return (
    <BrowserRouter>
      <Routes>
        <Route path="/" element={<Login />} />
        <Route
          element={
            <ProtectedRoute>
              <PotProvider>
                <Layout />
              </PotProvider>
            </ProtectedRoute>
          }
        >
          <Route path="/tontines" element={<Tontines />} />
          <Route path="/membres" element={<Membres />} />
          <Route path="/paiements" element={<Paiements />} />
          <Route path="/tours" element={<Tours />} />
          <Route path="/notifications" element={<Notifications />} />
          <Route path="/registre" element={<Registre />} />
          <Route path="/attestations" element={<Attestations />} />
          <Route path="/confidentialite" element={<Confidentialite />} />
          <Route path="/dashboard" element={<Navigate to="/tontines" replace />} />
        </Route>
        <Route path="*" element={<Navigate to="/" replace />} />
      </Routes>
    </BrowserRouter>
  );
}
