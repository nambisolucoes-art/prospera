import { useLayoutEffect, useState, type ReactNode } from 'react';
import './MainTable.css';

export type ExpandedRows<Row> = { rows: Row[]; footer?: ReactNode };

// Linhas ou conteúdo que abrem abaixo de uma linha, com a mesma animação em listagens e em tabelas de ficha.
export default function MainTableBranch<Row>({ branch, columnCount, rowKey, renderCells }: {
  branch?: ExpandedRows<Row>;
  columnCount: number;
  rowKey: (row: Row) => string | number;
  renderCells: (row: Row, nested: boolean) => ReactNode;
}) {
  const [retained, setRetained] = useState(branch);
  const closing = !branch && Boolean(retained);
  const visible = branch ?? retained;

  useLayoutEffect(() => {
    if (branch) {
      setRetained(branch);
      return;
    }
    if (!retained) return;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      setRetained(undefined);
      return;
    }

    // The animation can be interrupted when the listing is hidden.
    const cleanup = window.setTimeout(() => setRetained(undefined), 240);
    return () => window.clearTimeout(cleanup);
  }, [branch, retained]);

  if (!visible) return null;

  const rowTransition = {
    'data-closing': closing || undefined,
    'aria-hidden': closing || undefined,
    inert: closing || undefined,
    onAnimationEnd: (event: React.AnimationEvent<HTMLTableRowElement>) => {
      if (closing && event.animationName === 'business-list-conceal-branch') setRetained(undefined);
    },
  };

  return <>
    {visible.rows.map((child) => <tr key={rowKey(child)} className="business-list__nested-row" {...rowTransition}>
      {renderCells(child, true)}
    </tr>)}
    {visible.footer && <tr className="business-list__expanded-footer" {...rowTransition}>
      <td colSpan={columnCount}>
        <div className="business-list__branch-cell">
          <div className="business-list__branch-inner">
            <div className="business-list__branch-footer">{visible.footer}</div>
          </div>
        </div>
      </td>
    </tr>}
  </>;
}
