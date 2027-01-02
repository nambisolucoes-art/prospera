import { useLayoutEffect, useState, type ReactNode } from 'react';
import '@/components/MainTable/MainTable.css';

// Conteúdo de um grupo que abre e recolhe com animação.
export default function BranchDisclosure({ open, children }: { open: boolean; children: ReactNode }) {
  const [retained, setRetained] = useState(open);

  useLayoutEffect(() => {
    if (open) {
      setRetained(true);
      return;
    }
    if (!retained) return;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      setRetained(false);
      return;
    }

    const cleanup = window.setTimeout(() => setRetained(false), 240);
    return () => window.clearTimeout(cleanup);
  }, [open, retained]);

  if (!open && !retained) return null;

  return <div data-closing={!open || undefined} aria-hidden={!open || undefined} inert={!open || undefined}>
    <div className="business-list__branch-cell" onAnimationEnd={(event) => {
      if (event.target === event.currentTarget && !open && event.animationName === 'business-list-conceal-branch') {
        setRetained(false);
      }
    }}>
      <div className="business-list__branch-inner">{children}</div>
    </div>
  </div>;
}
