import { useId, useState, type ReactNode } from 'react';
import './CollapsePanel.css';

function readOpen(key: string | undefined, fallback: boolean): boolean {
  try {
    const stored = key && localStorage.getItem(key);
    return stored ? stored === 'open' : fallback;
  } catch {
    return fallback;
  }
}

// Faixa recolhível entre os filtros e a tabela de uma listagem. Faixas vizinhas formam um bloco só.
export default function CollapsePanel({ title, summary, defaultOpen = false, forced = false, preferenceKey, tourTarget, children }: {
  title: string;
  // Resumo ao lado do título enquanto está recolhida.
  summary?: ReactNode;
  defaultOpen?: boolean;
  // Abre de qualquer jeito, como quando há um erro lá dentro.
  forced?: boolean;
  // Com a chave, a escolha de abrir ou recolher fica no navegador.
  preferenceKey?: string;
  tourTarget?: string;
  children: ReactNode;
}) {
  const [chosen, setOpen] = useState(() => readOpen(preferenceKey, defaultOpen));
  const open = chosen || forced;
  const id = useId();

  function toggle() {
    setOpen(!open);
    if (!preferenceKey) return;
    try {
      localStorage.setItem(preferenceKey, open ? 'closed' : 'open');
    } catch {
      // A escolha vale só nesta visita.
    }
  }

  return <section className="collapse-panel" data-open={open} data-tour={tourTarget} aria-labelledby={`${id}-title`}>
    <button type="button" className="collapse-panel__toggle" aria-expanded={open} aria-controls={id} onClick={toggle}>
      <i className="fa fa-angle-right" aria-hidden="true" />
      <span id={`${id}-title`}>{title}</span>
      {!open && summary}
    </button>
    <div id={id} className="collapse-panel__body" inert={!open || undefined}>
      <div className="collapse-panel__content">{children}</div>
    </div>
  </section>;
}
