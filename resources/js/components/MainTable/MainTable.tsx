import { isRowDoubleClick } from '@/utils/editRowOnDoubleClick';
import { RecordListContext } from '@/components/PageTabs/RecordTabsContext';
import Button from '@/components/Button/Button';
import { useApiPage as usePage } from '@/hooks/useApiPage';
import { Fragment, useContext, useEffect, useLayoutEffect, useRef, useState, type PointerEvent, type ReactNode } from 'react';
import CardBox from '@/components/CardBox/CardBox';
import SelectChecklist from '@/components/SelectControl/SelectChecklist';
import Table from '@/components/Table/Table';
import type { SessionProps } from '@/types/Session.types';
import MainTableBranch, { type ExpandedRows } from './MainTableBranch';
import MainTableHeader from './MainTableHeader';
import MainTablePagination from './MainTablePagination';
import './MainTable.css';

export type PageSummary = {
  total: number; from: number | null; to: number | null;
  current_page: number; last_page: number; per_page: number;
  first_page_url: string; last_page_url: string;
  prev_page_url: string | null; next_page_url: string | null;
};

export type TableColumn<Row> = {
  id: string;
  label: string;
  // No lugar do rótulo no cabeçalho, como a caixa que marca a página inteira.
  heading?: ReactNode;
  width: number;
  locked?: boolean;
  compact?: boolean;
  compactWidth?: number;
  // Não encolhe até o operador arrastar alguma coluna: valores e selos precisam caber inteiros.
  fixed?: boolean;
  // Some quando a tabela tem até esta largura, salvo escolha do operador em Colunas.
  hideBelow?: number;
  // Começa oculta e fica disponível em Colunas.
  optional?: boolean;
  render: (row: Row) => ReactNode;
};

type Preferences = { hidden: string[]; shown?: string[]; compactHidden?: string[]; columnWeights: Record<string, number>;
  // O operador já arrastou: as larguras guardadas valem também para as colunas `fixed`.
  resized?: boolean };
type ColumnPair = {
  leftId: string;
  rightId: string;
  leftWidth: number;
  rightWidth: number;
  // Largura atual de cada coluna ajustável, para nenhuma outra sair do lugar ao arrastar.
  widths: Record<string, number>;
};
type ResizeState = { pointerId: number; x: number; pair: ColumnPair };
const defaultPreferences: Preferences = { hidden: [], columnWeights: {} };
const minimumColumnWidth = 48;
const compactTableWidth = 560;

function readPreferences(key: string): Preferences {
  try {
    const stored = localStorage.getItem(key);
    if (stored) {
      const { hidden, shown, compactHidden, columnWeights, resized } = JSON.parse(stored) as Partial<Preferences>;
      return {
        hidden: Array.isArray(hidden) ? hidden : [],
        shown: Array.isArray(shown) ? shown : [],
        compactHidden: Array.isArray(compactHidden) ? compactHidden : undefined,
        columnWeights: columnWeights ?? {},
        resized: resized === true,
      };
    }
  } catch {
    // A list can operate when browser storage is unavailable.
  }
  return defaultPreferences;
}

// Tabela principal de listagens com colunas configuráveis e paginação do servidor.
export default function MainTable<Row>({ label, preferenceKey, filters, page, rows, columns, rowKey, empty, onRowOpen, expandRow, toolbarActions, rowActions, mainAction, createButton, moreFilters, overview, totalNote }: {
  label: string; preferenceKey: string; filters?: ReactNode; page: PageSummary;
  rows: Row[]; columns: TableColumn<Row>[]; rowKey: (row: Row) => string | number; empty: string;
  // Dois cliques na linha, quando ela não tem botão de edição.
  onRowOpen?: (row: Row) => void;
  expandRow?: (row: Row) => ExpandedRows<Row> | undefined;
  toolbarActions?: ReactNode;
  // Menu das linhas marcadas, à direita de Colunas.
  rowActions?: ReactNode;
  // Ação principal de telas sem cadastro, no lugar de Cadastrar.
  mainAction?: ReactNode;
  // Aparência de Cadastrar quando a tela o chama por outro nome. Continua abrindo a aba Cadastro.
  createButton?: { label: string; tone: 'primary' | 'success'; iconClass: string };
  // Linhas de outra origem na mesma lista, fora da contagem paginada.
  totalNote?: string;
  // Filtros avançados, numa faixa recolhível acima dos totais. Use `CollapsePanel`.
  moreFilters?: ReactNode;
  // Totais do filtro inteiro, acima da tabela. Use `Overview`.
  overview?: ReactNode;
}) {
  const create = useContext(RecordListContext);
  const { props, url, navigate } = usePage<SessionProps>();
  const key = `prospera.table.${props.auth.user?.id ?? 'local'}.${preferenceKey}`;
  const [preferences, setPreferences] = useState(() => readPreferences(key));
  const [tableWidth, setTableWidth] = useState(Infinity);
  const compact = tableWidth <= compactTableWidth;
  const [demoWeights, setDemoWeights] = useState<Record<string,number>>();
  const tableViewport = useRef<HTMLDivElement>(null);
  const drag = useRef<ResizeState | null>(null);
  const defaultCompactHidden = columns.some((column) => column.compact)
    ? columns.filter((column) => !column.compact && !column.locked).map((column) => column.id)
    : [];
  const hidden = compact ? preferences.compactHidden ?? defaultCompactHidden : columns.filter((column) => preferences.hidden.includes(column.id)
    || ((column.optional || tableWidth <= (column.hideBelow ?? 0)) && !preferences.shown?.includes(column.id))).map((column) => column.id);
  const orderedColumns = [
    ...columns.filter((column) => column.id !== 'actions'),
    ...columns.filter((column) => column.id === 'actions'),
  ];
  const visible = orderedColumns.filter((column) => column.locked || !hidden.includes(column.id));
  const resized = !compact && Boolean(demoWeights || preferences.resized);
  // Todas se ajustam, menos a última e as travadas, como Ações e a caixa de marcar.
  const resizable = (column?: TableColumn<Row>) => column !== undefined && !column.locked && column !== visible[visible.length - 1];
  const hasFixedWidth = (column: TableColumn<Row>) => !resizable(column) || (!resized && (column.fixed || column === visible[0]));
  const fixedWidthOf = (column: TableColumn<Row>) =>
    compact ? column.compactWidth ?? Math.min(78, column.width) : column.width;
  const fixedWidth = visible.reduce(
    (total, column) => total + (hasFixedWidth(column) ? fixedWidthOf(column) : 0),
    0,
  );
  // Colunas opcionais ligadas não espremem as outras: o que passa da largura rola dentro da tabela.
  const minimumWidth = !compact && visible.some((column) => column.optional)
    ? visible.reduce((total, column) => total + column.width, 0) : 0;
  const weightOf = (column: TableColumn<Row>) => {
    const saved = demoWeights?.[column.id] ?? preferences.columnWeights[column.id];
    return !compact && Number.isFinite(saved) && saved > 0 ? saved : column.width;
  };
  const availableWeight = visible.reduce(
    (total, column) => total + (hasFixedWidth(column) ? 0 : weightOf(column)),
    0,
  );

  useLayoutEffect(() => {
    const viewport = tableViewport.current;
    if (!viewport) return;

    const update = () => setTableWidth(viewport.clientWidth);
    update();
    const observer = new ResizeObserver(update);
    observer.observe(viewport);
    return () => observer.disconnect();
  }, []);

  useEffect(() => {
    const timer = window.setTimeout(() => {
      try {
        localStorage.setItem(key, JSON.stringify(preferences));
      } catch {
        // Preferences remain available for the current view.
      }
    }, 150);
    return () => window.clearTimeout(timer);
  }, [key, preferences]);

  function measurePair(handle: HTMLSpanElement, left: TableColumn<Row>, right: TableColumn<Row>): ColumnPair | undefined {
    const header = handle.closest('th');
    const neighbor = header?.nextElementSibling;
    if (!header || !neighbor) return;
    const headers = [...header.parentElement!.children];

    return {
      leftId: left.id,
      rightId: right.id,
      leftWidth: header.getBoundingClientRect().width,
      rightWidth: neighbor.getBoundingClientRect().width,
      widths: Object.fromEntries(visible.flatMap((column, index) => resizable(column)
        ? [[column.id, headers[index].getBoundingClientRect().width]] : [])),
    };
  }

  function resize(pair: ColumnPair, delta: number) {
    // A coluna que cresce tira da vizinha e, quando ela chega ao mínimo, das seguintes. O total não muda.
    const ids = Object.keys(pair.widths);
    const left = ids.indexOf(pair.leftId);
    const widths = { ...pair.widths };
    const grows = delta > 0 ? pair.leftId : pair.rightId;
    const donors = delta > 0 ? ids.slice(left + 1) : ids.slice(0, left + 1).reverse();
    let missing = Math.abs(delta);
    for (const id of donors) {
      const given = Math.min(missing, Math.max(0, widths[id] - minimumColumnWidth));
      widths[id] -= given;
      widths[grows] += given;
      missing -= given;
    }
    setPreferences((current) => ({ ...current, resized: true, columnWeights: { ...current.columnWeights, ...widths } }));
  }

  function startResize(event: PointerEvent<HTMLSpanElement>, left: TableColumn<Row>, right: TableColumn<Row>) {
    if (event.button !== 0) return;
    const pair = measurePair(event.currentTarget, left, right);
    if (!pair) return;
    event.currentTarget.setPointerCapture(event.pointerId);
    drag.current = { pointerId: event.pointerId, x: event.clientX, pair };
    event.preventDefault();
  }

  useEffect(() => {
    const root = tableViewport.current?.closest('.business-list');
    if (!root) return;
    let timer: number | undefined;
    const stop = () => { window.clearInterval(timer); setDemoWeights(undefined); };
    const demonstrate = (event: Event) => {
      stop();
      if (!(event as CustomEvent<{active:boolean}>).detail.active || compact) return;
      const handle = event.target as HTMLSpanElement;
      const left = columns.find(column => column.id === handle.closest('th')?.dataset.column);
      const right = columns.find(column => column.id === (handle.closest('th')?.nextElementSibling as HTMLElement | null)?.dataset.column);
      if (!left || !right) return;
      const pair = measurePair(handle, left, right);
      if (!pair) return;
      let tick = 0;
      const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
      const advance = () => {
        tick += 1;
        const delta = Math.min(64, pair.rightWidth * .3) * tick / 8;
        setDemoWeights({ ...pair.widths, [left.id]: pair.leftWidth + delta, [right.id]: pair.rightWidth - delta });
        window.dispatchEvent(new Event('prospera:tour-layout'));
        if (tick >= 8) window.clearInterval(timer);
      };
      if (reduced) { tick = 7; advance(); }
      else timer = window.setInterval(advance, 70);
    };
    root.addEventListener('business-list:resize-demo', demonstrate);
    return () => { root.removeEventListener('business-list:resize-demo', demonstrate); window.clearInterval(timer); };
  }, [columns, compact, preferences]);

  function pageHref(number: number) {
    const target = new URL(page.first_page_url, window.location.origin);
    target.searchParams.set('page', String(number));
    return target.pathname + target.search;
  }

  function changePageSize(size: string) {
    const next = new URL(url, window.location.origin);
    next.searchParams.delete('page');
    next.searchParams.set('per_page', size);
    void navigate(next.pathname + next.search, { preserveScroll: true });
  }

  function setColumnVisibility(id: string, checked: boolean) {
    const next = checked ? hidden.filter((hiddenId) => hiddenId !== id) : [...hidden, id];
    setPreferences((current) => compact ? { ...current, compactHidden: next } : {
      ...current,
      hidden: checked ? current.hidden.filter((hiddenId) => hiddenId !== id) : [...current.hidden, id],
      shown: checked ? [...current.shown ?? [], id] : current.shown?.filter((shownId) => shownId !== id),
    });
  }

  function cells(row: Row, nested = false) {
    return visible.map((column) => {
      const content = <div className="business-list__cell">{column.render(row)}</div>;
      return <td key={column.id} data-column={column.id} data-tour={column.id === 'actions' ? 'business-row-actions' : undefined}>
        {nested ? <div className="business-list__branch-cell">
          <div className="business-list__branch-inner">{content}</div>
        </div> : content}
      </td>;
    });
  }

  return (
    <CardBox className="business-list" data-tour="business-list">
      {filters && <div className="business-list__filters" data-tour="business-filters">{filters}</div>}
      {(moreFilters || overview) && <div className="business-list__panels">{moreFilters}{overview}</div>}
      <div className="business-list__frame">
        <MainTableHeader total={page.total} note={totalNote} actions={<>
            {toolbarActions && <div className="business-list__toolbar-extra">{toolbarActions}</div>}
            <div className="business-list__columns" data-tour="business-columns">
              <SelectChecklist label="Colunas" options={orderedColumns.map((column) => ({
                id: column.id,
                label: column.label,
                checked: column.locked || !hidden.includes(column.id),
                disabled: column.locked || (visible.length === 1 && visible[0].id === column.id),
              }))}
                onChange={setColumnVisibility} />
            </div>
            {rowActions && <div className="business-list__columns">{rowActions}</div>}
            {mainAction}
            {create && <div data-tour="business-create">
              <Button className="business-list__create" tone={createButton?.tone ?? 'primary'} labelIconClass={createButton?.iconClass ?? 'fa fa-plus'}
                disabled={create.disabled} onClick={(event) => create.open(event.currentTarget)}>{createButton?.label ?? 'Cadastrar'}</Button>
            </div>}
        </>} />
        <div ref={tableViewport} className="business-list__table" data-tour="business-table" role="region" aria-label={label}>
          <Table hover condensed headerTone="primary" style={minimumWidth ? { minWidth: minimumWidth } : undefined}>
            <colgroup>{visible.map((column) => {
              const share = availableWeight > 0 ? weightOf(column) / availableWeight : 0;
              const width = hasFixedWidth(column)
                ? fixedWidthOf(column)
                : `calc(${share} * (max(100cqw, ${minimumWidth}px) - ${fixedWidth}px))`;
              return <col key={column.id} style={{ width }} />;
            })}</colgroup>
            <thead>
              <tr>{visible.map((column, index) => {
                const neighbor = visible[index + 1];
                return (
                  <th key={column.id} scope="col" data-column={column.id}>
                    {column.heading ?? <span className="business-list__heading" title={column.label}>{column.label}</span>}
                    {!compact && resizable(column) && resizable(neighbor) && (
                      <span className="business-list__resize" data-tour="business-resize" role="separator" tabIndex={0} aria-orientation="vertical"
                        aria-label={`Redimensionar colunas ${column.label} e ${neighbor.label}`}
                        aria-valuenow={Math.round(100 * weightOf(column) / (weightOf(column) + weightOf(neighbor)))}
                        onPointerDown={(event) => startResize(event, column, neighbor)}
                        onPointerMove={(event) => {
                          const current = drag.current;
                          if (current?.pointerId === event.pointerId) resize(current.pair, event.clientX - current.x);
                        }}
                        onLostPointerCapture={() => { drag.current = null; }}
                        onKeyDown={(event) => {
                          if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
                          event.preventDefault();
                          const pair = measurePair(event.currentTarget, column, neighbor);
                          if (pair) resize(pair, event.key === 'ArrowRight' ? 10 : -10);
                        }} />
                    )}
                  </th>
                );
              })}</tr>
            </thead>
            <tbody>
              {rows.length ? rows.map((row) => {
                const expanded = expandRow?.(row);
                return <Fragment key={rowKey(row)}>
                  <tr className={expanded ? 'business-list__expanded-parent' : undefined}
                    onDoubleClick={onRowOpen && ((event) => { if (isRowDoubleClick(event)) onRowOpen(row); })}>{cells(row)}</tr>
                  {expandRow && <MainTableBranch branch={expanded} columnCount={visible.length}
                    rowKey={rowKey} renderCells={cells} />}
                </Fragment>;
              }) : <tr><td className="business-list__empty" colSpan={Math.max(1, visible.length)}>{empty}</td></tr>}
            </tbody>
          </Table>
        </div>
        <MainTablePagination total={page.total} from={page.from} to={page.to}
          currentPage={page.current_page} lastPage={page.last_page} pageSize={page.per_page}
          onPageSizeChange={changePageSize} toPage={pageHref}
          first={page.prev_page_url ? page.first_page_url : undefined}
          previous={page.prev_page_url ?? undefined}
          next={page.next_page_url ?? undefined}
          last={page.next_page_url ? page.last_page_url : undefined} />
      </div>
    </CardBox>
  );
}
