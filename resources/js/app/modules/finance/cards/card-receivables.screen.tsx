import { useState } from 'react';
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
import { useMediaQuery } from '@/hooks/useMediaQuery';
import { formatDate } from '@/utils/businessDates';
import { formatCents, formatMoney, toCents } from '@/utils/money';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import FinancePending from '@/app/modules/finance/shared/FinancePending';
import { receivableName, receivableStatuses, receivablesPath, type ReceivableRow, type ReceivablesPage } from './CardClearing.types';
import CardOpeningDialog from './CardOpeningDialog';
import ClearingDialog, { type ClearingSelection } from './ClearingDialog';
import DepositDialog from './DepositDialog';
import ReceivableDialog from './ReceivableDialog';
import '@/app/modules/finance/entries/Entries.css';
import './Cards.css';

type Dialog = { mode: 'clear'; selection: ClearingSelection } | { mode: 'view'; id: number } | { mode: 'deposit'; operation: number } | { mode: 'opening' };

function RowStatus({ row }: { row: ReceivableRow }) {
  const [label, tone] = receivableStatuses[row.status];
  return <TableLabel tone={row.overdue ? 'danger' : tone}>{row.overdue ? row.status === 'partial' ? 'Parcial atrasado' : 'Atrasado' : label}</TableLabel>;
}

function CardReceivables({ rows, totals, filters, terminals, accounts, today, limit, abilities }: Exclude<ReceivablesPage, { pending: true }>) {
  const { url, navigate, props: { auth } } = useApiPage();
  const writable = auth.inspection_mode !== 'read-only';
  // Na menor largura, o valor vai para junto do cliente.
  const narrow = useMediaQuery('(max-width: 360px)');
  const canClear = writable && abilities.clear;
  const { query, setQuery, submit, apply } = useMainTableFilters(receivablesPath, filters.search);
  const [dialog, setDialog] = useState<Dialog>();
  const active = [filters.terminal, filters.account, filters.from, filters.to, !['', 'due'].includes(filters.date_type)].filter(Boolean).length;
  // A seleção vale para o filtro em que foi feita e atravessa as páginas dele.
  const scope = JSON.stringify(filters);
  const [chosen, setChosen] = useState<{ scope: string; ids: number[]; all: boolean; nets: Record<number, number> }>({ scope, ids: [], all: false, nets: {} });
  const selected = chosen.scope === scope ? chosen : { scope, ids: [], all: false, nets: {} };
  const selectable = rows.data.filter((row) => toCents(row.open) > 0);
  const checked = (row: ReceivableRow) => selected.all ? toCents(row.open) > 0 : selected.ids.includes(row.id);
  const pageChecked = selectable.length > 0 && selectable.every(checked);
  const count = selected.all ? totals.open_count : selected.ids.length;
  const base = selected.all ? [] : selected.ids;
  // Guarda o líquido de cada repasse marcado, porque a seleção atravessa as páginas.
  const choose = (ids: number[]) => setChosen({ scope, ids, all: false, nets: { ...selected.nets, ...Object.fromEntries(rows.data.map(({ id, expected }) => [id, toCents(expected)])) } });
  const chosenNet = selected.ids.reduce((sum, id) => sum + (selected.nets[id] ?? 0), 0);
  const [open, cleared] = [totals.open, totals.cleared].map(toCents);
  const showsCleared = !['', 'overdue', 'pending'].includes(filters.status);
  const close = () => setDialog(undefined);
  const saved = async () => {
    choose([]);
    await navigate(url, { replace: true, preserveScroll: true });
  };
  const clear = (selection: ClearingSelection) => setDialog({ mode: 'clear', selection });

  return <ModuleLayout tenant title="Cartões a receber">
    <MainTable label="Cartões a receber" preferenceKey="card-receivables" page={rows} rows={rows.data} rowKey={(row) => row.id}
      empty={filters.search && !filters.status ? 'Nenhum repasse a receber nesta busca. Os já compensados aparecem em Todos.' : 'Nenhum repasse encontrado.'}
      moreFilters={<CollapsePanel title="Mais filtros" defaultOpen={active > 0} tourTarget="business-more-filters"
        summary={active > 0 && <small>{active === 1 ? '1 em uso' : `${active} em uso`}</small>}><div className="entry-filters">
        <SelectControl id="card-receivables-terminal" label="Maquineta" searchable value={filters.terminal} onChange={(terminal) => apply({ terminal })}
          options={[{ value: '', label: 'Todas as maquinetas' }, ...terminals]} />
        {accounts.length > 1 && <SelectControl id="card-receivables-account" label="Conta de depósito" searchable value={filters.account}
          onChange={(account) => apply({ account })} options={[{ value: '', label: 'Todas as contas' }, ...accounts]} />}
        <SelectControl id="card-receivables-date" label="Data de" value={filters.date_type} onChange={(date_type) => apply({ date_type })} options={[
          { value: 'due', label: 'Por previsão' }, { value: 'cleared', label: 'Por depósito' }, { value: 'sold', label: 'Por venda' },
        ]} />
        <PeriodFilter id="card-receivables" from={filters.from} to={filters.to} onChange={apply} />
      </div></CollapsePanel>}
      overview={totals.open !== undefined && <Overview preferenceKey="card-receivables" cards={[
        { title: 'A receber', cents: open, iconClass: 'md md-credit-card', tone: 'warning', progress: {
          label: 'Repasses', note: String(totals.open_count), parts: [{ percent: percentOf(open, showsCleared ? open + cleared : open), tone: 'warning' }] } },
        { title: 'Previsto até hoje', cents: toCents(totals.expected), iconClass: 'md md-event-available', tone: 'info', progress: {
          label: 'Do a receber', parts: [{ percent: percentOf(toCents(totals.expected), open), tone: 'info' }] } },
        // Entre os que ainda faltam receber, a soma seria só a parte já depositada dos parciais.
        ...(showsCleared ? [{ title: 'Compensado', cents: cleared, iconClass: 'md md-done-all', tone: 'success' as const, progress: {
          label: 'Do total', parts: [{ percent: percentOf(cleared, open + cleared), tone: 'success' as const }] } }] : []),
      ]} />}
      toolbarActions={writable && <>
        {canClear && count > 0 && <Button className="business-list__toolbar-action" tone="success" aria-haspopup="dialog" title="Líquido previsto dos repasses marcados"
          onClick={() => clear(selected.all ? { filters, count } : { ids: selected.ids })}>Compensar ({count}){!selected.all && `, líquido ${formatCents(chosenNet)}`}</Button>}
        {canClear && pageChecked && !selected.all && totals.open_count > count && totals.open_count <= limit && <Button className="business-list__toolbar-action"
          tone="white" onClick={() => setChosen({ scope, ids: [], all: true, nets: {} })}>Selecionar todos ({totals.open_count})</Button>}
        {count > 0 && <Button className="business-list__toolbar-action" tone="white" onClick={() => choose([])} aria-label="Limpar seleção">Limpar</Button>}
        {count === 0 && abilities.import && <Button className="business-list__toolbar-action" tone="white" aria-haspopup="dialog"
          onClick={() => setDialog({ mode: 'opening' })}>Repasses anteriores</Button>}
      </>}
      filters={<>
        <MainTableSearch label="Buscar cartões a receber" placeholder="Cliente, recibo, documento ou depósito" value={query} onChange={setQuery} onSubmit={submit} maxLength={120} />
        <SelectControl id="card-receivables-status" label="Situação" value={filters.status} onChange={(status) => apply({ status })} options={[
          { value: '', label: 'A receber' }, { value: 'overdue', label: 'Atrasados' }, { value: 'pending', label: 'Parciais' },
          { value: 'cleared', label: 'Compensados' }, { value: 'canceled', label: 'Cancelados' }, { value: 'reversed', label: 'Estornados' }, { value: 'all', label: 'Todos' },
        ]} />
        {filters.sale && <Button tone="white" onClick={() => apply({ sale: '', status: '' })}>Ver todas as vendas</Button>}
      </>}
      columns={[
        ...(canClear ? [{
          id: 'select', label: 'Selecionar', width: 44, compactWidth: 38, locked: true,
          heading: <ChoiceControl type="checkbox" tone="primary" single id="card-receivables-all" aria-label="Selecionar os repasses desta página" disabled={!selectable.length}
            checked={pageChecked} onChange={(on) => choose(on ? [...new Set([...base, ...selectable.map(({ id }) => id)])]
              : base.filter((id) => !selectable.some((row) => row.id === id)))} />,
          render: (row: ReceivableRow) => toCents(row.open) > 0 && <ChoiceControl type="checkbox" tone="primary" single id={`card-receivable-${row.id}`}
            aria-label={`Selecionar repasse de ${receivableName(row)}`} checked={checked(row)} onChange={(on) => {
              const current = selected.all ? selectable.map(({ id }) => id) : selected.ids;
              choose(on ? [...current, row.id] : current.filter((id) => id !== row.id));
            }} />,
        }] : []),
        { id: 'due', label: 'Previsão', width: 104, fixed: true, render: (row) => formatDate(row.due_on) },
        { id: 'counterparty', label: 'Cliente', width: 200, compact: true, compactWidth: 90, render: (row) => <>
          <span title={row.counterparty ?? undefined}>{row.counterparty ?? 'Sem identificação'}</span>
          <small className="compact-note">{narrow && <>{formatMoney(row.open)}, </>}{formatDate(row.due_on)}, {row.sequence}/{row.installments} <RowStatus row={row} /></small></> },
        { id: 'installment', label: 'Repasse', width: 92, hideBelow: 760, fixed: true, render: (row) => `${row.sequence}/${row.installments}` },
        { id: 'terminal', label: 'Maquineta', width: 130, hideBelow: 900, render: (row) => row.terminal },
        { id: 'receipt', label: 'Recibo', width: 110, hideBelow: 1250, render: (row) => row.receipt ?? '' },
        { id: 'sold', label: 'Venda', width: 100, fixed: true, optional: true, render: (row) => formatDate(row.sold_on) },
        { id: 'account', label: 'Conta', width: 130, optional: true, render: (row) => row.account },
        { id: 'cleared', label: 'Depósito em', width: 110, fixed: true, optional: filters.status !== 'cleared', render: (row) => row.cleared_on && formatDate(row.cleared_on) },
        { id: 'gross', label: 'Valor', width: 110, hideBelow: 620, fixed: true, render: (row) => formatMoney(row.gross) },
        { id: 'fee', label: 'Taxa prevista', width: 126, hideBelow: 1000, fixed: true, render: (row) => formatMoney(row.fee) },
        { id: 'net', label: 'Líquido', width: 110, hideBelow: 1250, fixed: true, render: (row) => formatMoney(row.net) },
        { id: 'open', label: 'Falta receber', width: 126, compact: !narrow, compactWidth: 98, fixed: true, render: (row) => formatMoney(row.open) },
        { id: 'status', label: 'Situação', width: 138, fixed: true, render: (row) => <><RowStatus row={row} />
          {row.nature && <small className="entry-marks" title={row.nature}>{row.nature}</small>}
          {toCents(row.cancelled) > 0 && row.status !== 'canceled' && <small className="entry-marks">Cancelado {formatMoney(row.cancelled)}</small>}</> },
        { id: 'actions', label: 'Ações', width: 84, compactWidth: 76, locked: true, render: (row) => <div className="business-list__actions">
          {canClear && toCents(row.open) > 0 && <Button tone="success" iconOnly leftIconClass="fa fa-money" title="Compensar" aria-haspopup="dialog"
            aria-label={`Compensar repasse de ${receivableName(row)}`} onClick={() => clear({ ids: [row.id] })} />}
          {abilities.view && <Button tone="primary" iconOnly rowEdit leftIconClass="fa fa-info" title="Visualizar" aria-haspopup="dialog"
            aria-label={`Abrir repasse de ${receivableName(row)}`} onClick={() => setDialog({ mode: 'view', id: row.id })} />}
        </div> },
      ]} />
    {dialog?.mode === 'clear' && <ClearingDialog selection={dialog.selection} onClose={close} onSaved={saved} />}
    {dialog?.mode === 'view' && <ReceivableDialog id={dialog.id} abilities={abilities} writable={writable} onClose={close} onSaved={saved}
      onDeposit={(operation) => setDialog({ mode: 'deposit', operation })} onClear={() => clear({ ids: [dialog.id] })} />}
    {dialog?.mode === 'deposit' && <DepositDialog operation={dialog.operation} onClose={close} onSaved={saved} />}
    {dialog?.mode === 'opening' && <CardOpeningDialog terminals={terminals} today={today} onClose={close} onSaved={saved} />}
  </ModuleLayout>;
}

export default function CardReceivablesScreen(props: ReceivablesPage) {
  return props.pending ? <FinancePending title="Cartões a receber" /> : <CardReceivables {...props} />;
}
