import type { ReactNode } from 'react';
import LoadingIndicator from '@/components/LoadingIndicator/LoadingIndicator';
import './BusyRegion.css';

// Conteúdo que se atualiza sem sair do lugar: o anterior fica esmaecido, com o loader por cima.
export default function BusyRegion({ busy, label, children }: { busy: boolean; label: string; children?: ReactNode }) {
  return <div className="busyRegion" aria-busy={busy}>
    {children}
    {busy && <div className="busyRegion__loader" role="status"><LoadingIndicator /><span>{label}</span></div>}
  </div>;
}
