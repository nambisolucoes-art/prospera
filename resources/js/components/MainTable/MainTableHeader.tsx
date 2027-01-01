import type { ReactNode } from 'react';

// Barra de uma listagem. A contagem permanece centralizada quando há ações à direita.
export default function MainTableHeader({ total, note, actions }: { total: number; note?: string; actions: ReactNode }) {
  return (
    <div className="business-list__summary">
      <span>{total} {total === 1 ? 'registro' : 'registros'}{note && ` ${note}`}</span>
      <div className="business-list__toolbar">{actions}</div>
    </div>
  );
}
