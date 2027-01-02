import { useState } from 'react';
import ActionMenu from '@/components/ActionMenu/ActionMenu';
import Button from '@/components/Button/Button';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import CollapsePanel from '@/components/CollapsePanel/CollapsePanel';
import MainTable from '@/components/MainTable/MainTable';
import MainTableSearch from '@/components/MainTable/MainTableSearch';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import Overview, { percentOf } from '@/components/Overview/Overview';
import PeriodFilter from '@/components/PeriodFilter/PeriodFilter';
import SelectControl from '@/components/SelectControl/SelectControl';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { useMediaQuery } from '@/hooks/useMediaQuery';
import { formatDate } from '@/utils/businessDates';
import { formatMoney, toCents } from '@/utils/money';
import { warn } from '@/utils/toast';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import FinancePending from '@/app/modules/finance/shared/FinancePending';
import DueDate from '@/app/modules/finance/shared/DueDate';
import { receivableName, receivableStatuses, receivablesPath, type ClearingSelection, type ReceivableRow, type ReceivablesPage } from './CardClearing.types';
import CompensateDialog from './CompensateDialog';
import CorrectionDialog from './CorrectionDialog';
import ReceivableDialog from './ReceivableDialog';
import ReconcileDialog from './ReconcileDialog';
import UndoClearingDialog from './UndoClearingDialog';
import '@/app/modules/finance/entries/Entries.css';
import './Cards.css';

type Dialog = { mode: 'clear' | 'reconcile'; selection: ClearingSelection | { operation: number } } | { mode: 'view'; id: number }
  | { mode: 'correct' | 'reverse'; operation: number };

function RowStatus({ row }: { row: ReceivableRow }) {
  const [label, tone] = receivableStatuses[row.status];
  return <TableLabel tone={tone}>{label}</TableLabel>;
}

function CardReceivables({ rows, totals, filters, terminals, accounts, limit, abilities }: Exclude<ReceivablesPage, { pending: true }>) {
  const resolve = useContextUrl();
  const { url, navigate, props: { auth } } = useApiPage();
  const writable = auth.inspection_mode !== 'read-only';
  // Na menor largura, o valor vai para junto do cliente.
  const narrow = useMediaQuery('(max-width: 360px)');
  const canClear = writable && abilities.clear;
  const canUndo = writable && abilities.reverse && abilities.view;
  const { query, setQuery, submit, apply } = useMainTableFilters(receivablesPath, filters.search);
  const [dialog, setDialog] = useState<Dialog>();
  const active = [filters.due, filters.terminal, filters.account, filters.from, filters.to, !['', 'due'].includes(filters.date_type), filters.order].filter(Boolean).length;
  // A seleção vale para o filtro em que foi feita e atravessa as páginas dele.
  const scope = JSON.stringify(filters);
  const [chosen, setChosen] = useState<{ scope: string; rows: ReceivableRow[]; all: boolean }>({ scope, rows: [], all: false });
  const selected = chosen.scope === scope ? chosen : { scope, rows: [], all: false };
  const isOpen = (row: ReceivableRow) => toCents(row.open) > 0;
  const picked = selected.all ? rows.data.filter(isOpen) : selected.rows;
  const checked = (row: ReceivableRow) => picked.some(({ id }) => id === row.id);
  const pageChecked = rows.data.length > 0 && rows.data.every(checked);
  const count = selected.all ? totals.open_count : picked.length;
  const choose = (next: ReceivableRow[]) => setChosen({ scope, rows: next, all: false });
  const without = (gone: ReceivableRow[]) => picked.filter(({ id }) => !gone.some((row) => row.id === id));
  const [open, cleared] = [totals.open, totals.cleared].map(toCents);
  const showsCleared = !['open', 'pending'].includes(filters.status) && !filters.due;
  const close = () => setDialog(undefined);
  const saved = async () => {
    choose([]);
    await navigate(url, { replace: true, preserveScroll: true });
  };
  const clear = (selection: ClearingSelection) => setDialog({ mode: 'clear', selection });
  // Dois cliques abrem o título. Sem acesso a ele, abrem a informação do recebível.
  function openRow(row: ReceivableRow) {
    if (row.installment_id && auth.permissions.includes('account.receivables.view')) void navigate(resolve(`@/financeiro/contas-a-receber?parcela=${row.installment_id}`));
    else if (abilities.view) setDialog({ mode: 'view', id: row.id });
  }

  // Nada é compensado em parte: o que não serve é apontado, e a seleção continua como está.
  function clearChosen() {
    if (!count) return warn('Selecione pelo menos um recebível para compensar.');
    const refused = picked.filter((row) => !isOpen(row));
    if (refused.length) {
      const names = refused.slice(0, 3).map(receivableName).join('; ') + (refused.length > 3 ? ` e mais ${refused.length - 3}` : '');
      return warn(`${refused.every(({ status }) => status === 'cleared') ? 'Já compensado' : 'Não há o que compensar em'}: ${names}. Desmarque para continuar.`);
    }
    if (count > limit) return warn(`Selecione até ${limit} recebíveis por vez.`);
    clear(selected.all ? { filters, count } : { ids: picked.map(({ id }) => id) });
  }

  // Em aberto, registra o depósito como está no banco. Já compensado, acerta o depósito registrado.
  function reconcile() {
    if (!count) return warn('Selecione os recebíveis do depósito que deseja conciliar.');
    if (count > limit) return warn(`Selecione até ${limit} recebíveis por vez.`);
    // O estorno se desconta no depósito de outros recebíveis, e não no que pagou a venda.
    if (picked.every(({ status }) => status === 'reversed')) return warn('Selecione os recebíveis em aberto do depósito em que a operadora descontou este estorno.');
    if (!selected.all && new Set(picked.map(({ account }) => account)).size > 1) return warn('Estes recebíveis são depositados em contas diferentes. Selecione só os de um depósito.');
    if (selected.all || picked.every(isOpen)) return setDialog({ mode: 'reconcile', selection: selected.all ? { filters, count } : { ids: picked.map(({ id }) => id) } });
    const [{ deposit_id: operation }] = picked;
    if (operation === null || picked.some((row) => row.deposit_id !== operation)) return warn('Selecione recebíveis em aberto, ou já compensados no mesmo depósito.');
    setDialog({ mode: 'reconcile', selection: { operation } });
  }

  function changeDeposit(start: 'correct' | 'reverse') {
    if (!picked.length) return warn(`Selecione o recebível com a compensação que deseja ${start === 'correct' ? 'corrigir' : 'desfazer'}.`);
    const missing = picked.find((row) => row.deposit_id === null);
    if (missing) return warn(`${receivableName(missing)} ainda não foi compensado.`);
    if (picked.some((row) => row.deposit_id !== picked[0].deposit_id)) return warn('Selecione recebíveis do mesmo depósito.');
    setDialog({ mode: start, operation: picked[0].deposit_id! });
  }

  return <ModuleLayout tenant title="Cartões a receber" records="list">
    <MainTable label="Cartões a receber" preferenceKey="card-receivables" page={rows} rows={rows.data} rowKey={(row) => row.id} onRowOpen={openRow}
      empty="Nenhum recebível encontrado."
      moreFilters={<CollapsePanel title="Mais filtros" defaultOpen={active > 0} tourTarget="business-more-filters"
        summary={active > 0 && <small>{active === 1 ? '1 em uso' : `${active} em uso`}</small>}><div className="entry-filters">
        <SelectControl id="card-receivables-due" label="Prazo" value={filters.due} onChange={(due) => apply({ due })}
          options={[{ value: '', label: 'Atrasados e a vencer' }, { value: 'overdue', label: 'Só atrasados' }, { value: 'upcoming', label: 'Só a vencer' }]} />
        <SelectControl id="card-receivables-terminal" label="Maquineta" searchable value={filters.terminal} onChange={(terminal) => apply({ terminal })}
          options={[{ value: '', label: 'Todas as maquinetas' }, ...terminals]} />
        {accounts.length > 1 && <SelectControl id="card-receivables-account" label="Conta de depósito" searchable value={filters.account}
          onChange={(account) => apply({ account })} options={[{ value: '', label: 'Todas as contas' }, ...accounts]} />}
        <SelectControl id="card-receivables-date" label="Data de" value={filters.date_type} onChange={(date_type) => apply({ date_type })} options={[
          { value: 'due', label: 'Por previsão' }, { value: 'cleared', label: 'Por depósito' }, { value: 'sold', label: 'Por pagamento' },
        ]} />
        <SelectControl id="card-receivables-order" label="Ordem" value={filters.order} onChange={(order) => apply({ order })} options={[
          { value: '', label: 'Pagamento mais recente' }, { value: 'due', label: 'Previsão mais próxima' },
        ]} />
        <PeriodFilter id="card-receivables" from={filters.from} to={filters.to} onChange={apply} />
      </div></CollapsePanel>}
      overview={totals.open !== undefined && <Overview preferenceKey="card-receivables" cards={[
        { title: 'A receber', cents: open, iconClass: 'md md-credit-card', tone: 'warning', progress: {
          label: 'Recebíveis', note: String(totals.open_count), parts: [{ percent: percentOf(open, showsCleared ? open + cleared : open), tone: 'warning' }] } },
        { title: 'Previsto até hoje', cents: toCents(totals.expected), iconClass: 'md md-event-available', tone: 'info', progress: {
          label: 'Do a receber', parts: [{ percent: percentOf(toCents(totals.expected), open), tone: 'info' }] } },
        // Entre os que ainda faltam receber, a soma seria só a parte já depositada dos parciais.
        ...(showsCleared ? [{ title: 'Compensado', cents: cleared, iconClass: 'md md-done-all', tone: 'success' as const, progress: {
          label: 'Do total', parts: [{ percent: percentOf(cleared, open + cleared), tone: 'success' as const }] } }] : []),
      ]} />}
      toolbarActions={canClear && !selected.all && rows.data.some(isOpen) && rows.data.filter(isOpen).every(checked) && totals.open_count > count && totals.open_count <= limit
        && <Button className="business-list__toolbar-action" tone="white" onClick={() => setChosen({ scope, rows: [], all: true })}>Selecionar todos ({totals.open_count})</Button>}
      rowActions={(canClear || canUndo) && <ActionMenu actions={[
        ...(canClear ? [{ label: 'Conciliar depósito', onSelect: reconcile }] : []),
        ...(canClear && canUndo ? [{ label: 'Corrigir compensação', onSelect: () => changeDeposit('correct') }] : []),
        ...(canUndo ? [{ label: 'Desfazer compensação', onSelect: () => changeDeposit('reverse') }] : []),
      ]} />}
      mainAction={canClear && <Button className="business-list__create" tone="success" labelIconClass="fa fa-money" aria-haspopup="dialog" onClick={clearChosen}>
        Compensar{count > 0 && ` (${count})`}</Button>}
      filters={<>
        <MainTableSearch label="Buscar cartões a receber" placeholder="Cliente, recibo, documento ou depósito" value={query} onChange={setQuery} onSubmit={submit} maxLength={120} />
        <SelectControl id="card-receivables-status" label="Situação" value={filters.status} onChange={(status) => apply({ status })} options={[
          { value: '', label: 'Todos' }, { value: 'open', label: 'A receber' }, { value: 'pending', label: 'Parciais' },
          { value: 'cleared', label: 'Compensados' }, { value: 'reversed', label: 'Estornados' },
          { value: 'adjustment', label: 'Estornos a descontar' },
        ]} />
        {filters.sale && <Button tone="white" onClick={() => apply({ sale: '', status: '' })}>Ver todas as vendas</Button>}
      </>}
      columns={[
        ...(canClear || canUndo ? [{
          id: 'select', label: 'Selecionar', width: 44, compactWidth: 38, locked: true,
          heading: <ChoiceControl type="checkbox" tone="primary" single id="card-receivables-all" aria-label="Selecionar os recebíveis desta página" disabled={!rows.data.length}
            checked={pageChecked} onChange={(on) => choose([...without(rows.data), ...(on ? rows.data : [])])} />,
          render: (row: ReceivableRow) => <ChoiceControl type="checkbox" tone="primary" single id={`card-receivable-${row.id}`}
            aria-label={`Selecionar recebível de ${receivableName(row)}`} checked={checked(row)} onChange={(on) => {
              if (selected.all) warn('A seleção ficou só com os recebíveis desta página.');
              choose([...without([row]), ...(on ? [row] : [])]);
            }} />,
        }] : []),
        { id: 'sold', label: 'Pagamento', width: 108, hideBelow: 620, fixed: true, render: (row) => formatDate(row.sold_on) },
        { id: 'counterparty', label: 'Cliente', width: 200, compact: true, compactWidth: 90, render: (row) => <>
          <span title={row.counterparty ?? undefined}>{row.counterparty ?? 'Sem identificação'}</span>
          <small className="compact-note compact-note--wide">{narrow && <>{formatMoney(row.open)}, </>}<DueDate on={row.due_on} late={row.overdue} />, {row.sequence}/{row.installments}, {row.terminal}</small>
          <small className="compact-note"><RowStatus row={row} /></small></> },
        { id: 'installment', label: 'Parcela', width: 86, hideBelow: 760, fixed: true, render: (row) => `${row.sequence}/${row.installments}` },
        { id: 'due', label: 'Previsão', width: 104, hideBelow: 700, fixed: true, render: (row) => <DueDate on={row.due_on} late={row.overdue} /> },
        { id: 'terminal', label: 'Maquineta', width: 200, hideBelow: 900, render: (row) => <span title={row.terminal}>{row.terminal}</span> },
        { id: 'receipt', label: 'Recibo', width: 110, hideBelow: 1250, render: (row) => row.receipt ?? '' },
        { id: 'account', label: 'Conta', width: 130, optional: true, render: (row) => row.account },
        { id: 'cleared', label: 'Depósito em', width: 106, fixed: true, optional: filters.status !== 'cleared', render: (row) => row.cleared_on && formatDate(row.cleared_on) },
        { id: 'gross', label: 'Valor', width: 102, hideBelow: 1100, fixed: true, render: (row) => formatMoney(row.gross) },
        { id: 'fee', label: 'Taxa prevista', width: 124, hideBelow: 1200, fixed: true, render: (row) => formatMoney(row.fee) },
        { id: 'net', label: 'Líquido', width: 110, hideBelow: 1250, fixed: true, render: (row) => formatMoney(row.net) },
        { id: 'open', label: 'Falta receber', width: 124, compact: !narrow, compactWidth: 98, fixed: true, render: (row) => formatMoney(row.open) },
        { id: 'status', label: 'Situação', width: 126, fixed: true, render: (row) => <><RowStatus row={row} />
          {row.nature && <small className="entry-marks" title={row.nature}>{row.nature}</small>}
          {toCents(row.adjustment) > 0 && <small className="entry-marks">A descontar {formatMoney(row.adjustment)}</small>}</> },
        { id: 'actions', label: 'Ações', width: 72, compactWidth: 56, locked: true, render: (row) => <div className="business-list__actions">
          {abilities.view && <Button tone="primary" iconOnly leftIconClass="fa fa-info" title="Visualizar" aria-haspopup="dialog"
            aria-label={`Abrir recebível de ${receivableName(row)}`} onClick={() => setDialog({ mode: 'view', id: row.id })} />}
        </div> },
      ]} />
    {dialog?.mode === 'clear' && !('operation' in dialog.selection) && <CompensateDialog selection={dialog.selection} onClose={close} onSaved={saved} />}
    {dialog?.mode === 'reconcile' && <ReconcileDialog selection={dialog.selection} onClose={close} onSaved={saved} />}
    {dialog?.mode === 'correct' && <CorrectionDialog operation={dialog.operation} onClose={close} onSaved={saved} />}
    {dialog?.mode === 'reverse' && <UndoClearingDialog operation={dialog.operation} onClose={close} onSaved={saved} />}
    {dialog?.mode === 'view' && <ReceivableDialog id={dialog.id} onClose={close} />}
  </ModuleLayout>;
}

export default function CardReceivablesScreen(props: ReceivablesPage) {
  return props.pending ? <FinancePending title="Cartões a receber" /> : <CardReceivables {...props} />;
}
