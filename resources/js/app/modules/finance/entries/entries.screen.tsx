import { useEffect, useMemo, useState, type ReactNode } from 'react';
import Button from '@/components/Button/Button';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import DatePicker from '@/components/DatePicker/DatePicker';
import MainTable from '@/components/MainTable/MainTable';
import MainTableSearch from '@/components/MainTable/MainTableSearch';
import MainTableTotals from '@/components/MainTable/MainTableTotals';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import PeriodFilter from '@/components/PeriodFilter/PeriodFilter';
import SelectControl from '@/components/SelectControl/SelectControl';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useApiPage } from '@/hooks/useApiPage';
import { formatDate, formatMonth } from '@/utils/businessDates';
import { formatMoney, toCents } from '@/utils/money';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import { useRecordDetails } from '@/app/shared/useRecordDetails';
import FinancePending from '@/app/modules/finance/shared/FinancePending';
import BillDialog from '@/app/modules/finance/corporate/BillDialog';
import BillLabel from '@/app/modules/finance/corporate/BillLabel';
import CardName from '@/app/modules/finance/corporate/CardName';
import { billsPath, type BillRow } from '@/app/modules/finance/corporate/CorporateCard.types';
import EntryForm, { EntryRecord } from './EntryForm';
import SettlementDialog from './SettlementDialog';
import { EntryContext, statusLabels, wording, type Direction, type EntriesPage, type EntryRow } from './Entry.types';
import './Entries.css';

type Line = EntryRow | BillRow;
const isBill = (row: Line): row is BillRow => 'key' in row;

function RowStatus({ row }: { row: EntryRow }) {
  return <span className="entry-labels">
    <TableLabel tone={row.overdue ? 'danger' : statusLabels[row.status].tone}>{row.overdue
      ? row.status === 'partial' ? 'Parcial vencida' : 'Vencida' : statusLabels[row.status].label}</TableLabel>
  </span>;
}

function marks(row: EntryRow, direction: Direction) {
  return [row.rescheduled && 'Reparcelada', row.undone ? direction === 'receivable' ? 'Venda cancelada' : 'Compra cancelada' : row.refunded && 'Com devolução', row.reversed && 'Com baixa estornada', row.origin === 'refund' && 'Devolução', row.withheld && 'A descontar pela operadora'].filter(Boolean).join(', ');
}

function Entries(page: Exclude<EntriesPage, { pending: true }>) {
  const { direction, rows, totals, filters, options, abilities } = page;
  const text = wording[direction];
  const { url, navigate, props: { auth } } = useApiPage();
  const writable = auth.inspection_mode !== 'read-only';
  const record = useRecordDetails();
  const { query, setQuery, submit, apply } = useMainTableFilters(text.path, filters.search);
  const advanced = Boolean(filters.competence_from || filters.competence_to || filters.method || filters.plan || filters.center);
  const [more, setMore] = useState(advanced);
  const [focus, setFocus] = useState(page.focus?.installment_id);
  const [settling, setSettling] = useState<EntryRow>();
  const [bill, setBill] = useState<{ id: number; paying: boolean }>();
  const canOpen = abilities.view;
  const canEdit = writable && abilities.update;
  const scope = useMemo(() => ({
    direction, options, abilities, writable, focus, reload: () => navigate(url, { replace: true, preserveScroll: true }),
  }), [direction, options, abilities, writable, focus, navigate, url]);
  const references = (kind: 'plan' | 'center', label: string) => [{ value: '', label }, ...options.references
    .filter((reference) => reference.kind === kind).map(({ id, code, name }) => ({ value: String(id), label: `${code} ${name}` }))];

  function open(control: HTMLElement, entry: number, installment: number) {
    setFocus(installment);
    record.remote(control, EntryRecord, `${text.path}/${entry}`);
  }

  // O encargo lançado na conferência nasce na fatura que está sendo conferida, e a conferência continua depois.
  const charge = useMemo(() => {
    const values = new URLSearchParams(url.split('?')[1]);
    const [cycle, on, amount] = [values.get('ciclo') ?? '', values.get('em') ?? '', values.get('valor') ?? ''];
    const dated = [cycle, on].every((value) => /^\d{4}-\d{2}-\d{2}$/.test(value)) && /^\d+\.\d{2}$/.test(amount);
    return page.charge && { ...page.charge, bill: dated ? { cycle, on, amount, back: `${billsPath}?conferir=${page.charge.card_id}&ciclo=${cycle}` } : undefined };
  }, [page.charge, url]);
  useEffect(() => {
    if (charge && writable) record.open(document.body, () => <EntryForm charge={charge} />);
  }, [charge?.card_id]);

  // Endereço direto de uma parcela, usado pelo extrato.
  const direct = page.focus;
  useEffect(() => {
    if (direct && canOpen) open(document.body, direct.entry_id, direct.installment_id);
    // Só na chegada: voltar à listagem não reabre a ficha.
  }, [direct?.installment_id]);

  const bills = page.card_bills;
  // As faturas entram só na primeira página, na ordem do vencimento. A paginação e os totais são das parcelas.
  const lines: Line[] = rows.current_page === 1 && bills?.rows.length
    ? [...rows.data, ...bills.rows].sort((first, second) => first.due_on.localeCompare(second.due_on)) : rows.data;
  const entryCell = (render: (row: EntryRow) => ReactNode) => (row: Line) => isBill(row) ? '' : render(row);

  return <EntryContext.Provider value={scope}>
    <ModuleLayout tenant title={text.title} records recordDetails={record.details} onCloseRecord={(restore?: boolean) => {
      record.close(restore);
      if (charge?.bill && restore !== false) void navigate(charge.bill.back);
    }}
      registration={writable && abilities.create ? { render: () => <EntryForm /> } : undefined}>
      <MainTable label={text.title} preferenceKey={`financial-${direction}s`} page={rows} rows={lines} rowKey={(row) => isBill(row) ? row.key : row.id}
        totalNote={bills?.count ? `e ${bills.count} ${bills.count === 1 ? 'fatura' : 'faturas'}` : undefined}
        empty="Nenhuma parcela encontrada."
        filters={<>
          <MainTableSearch label={`Buscar em ${text.title}`} placeholder="Contraparte, CPF, CNPJ, documento ou número" value={query} onChange={setQuery}
            onSubmit={submit} maxLength={120} />
          <SelectControl id="entries-status" label="Situação" value={filters.status} onChange={(status) => apply({ status })} options={[
            { value: '', label: 'A vencer e vencidas' }, { value: 'overdue', label: 'Vencidas' }, { value: 'open', label: 'Em aberto' },
            { value: 'partial', label: 'Parciais' }, { value: 'settled', label: 'Quitadas' }, { value: 'rescheduled', label: 'Reparceladas' }, { value: 'refunded', label: 'Com devolução' },
            { value: 'reversed', label: 'Com baixa estornada' },
            { value: 'canceled', label: 'Canceladas' }, { value: 'all', label: 'Todas' },
          ]} />
          <SelectControl id="entries-date" label="Data de" value={filters.date_type} onChange={(date_type) => apply({ date_type })} options={[
            { value: 'due', label: 'Por vencimento' }, { value: 'issued', label: 'Por emissão' }, { value: 'settled', label: `Por ${text.settlement}` },
          ]} />
          <PeriodFilter id="entries" from={filters.from} to={filters.to} onChange={apply} />
          {bills && <div className="entry-filters__bills"><ChoiceControl type="checkbox" tone="primary" single={false} id="entries-bills" label="Incluir faturas de cartão"
            checked={filters.bills === '1'} onChange={(checked) => apply({ bills: checked ? '1' : '' })} /></div>}
          <Button className="entry-filters__more" tone="white" aria-expanded={more} onClick={() => setMore(!more)}>{more ? 'Menos filtros' : 'Mais filtros'}</Button>
          {more && <div className="entry-filters">
            <DatePicker id="entries-competence-from" month label="Competência inicial" placeholder="Competência de" value={filters.competence_from}
              onChange={(competence_from) => apply({ competence_from })} />
            <DatePicker id="entries-competence-to" month label="Competência final" placeholder="Competência até" value={filters.competence_to}
              onChange={(competence_to) => apply({ competence_to })} />
            <SelectControl id="entries-method" label="Forma prevista" searchable value={filters.method} onChange={(method) => apply({ method })}
              options={[{ value: '', label: 'Todas as formas' }, ...options.methods]} />
            <SelectControl id="entries-plan" label="Plano de contas" searchable value={filters.plan} onChange={(plan) => apply({ plan })}
              options={references('plan', 'Todo o plano de contas')} />
            <SelectControl id="entries-center" label="Centro de custos" searchable value={filters.center} onChange={(center) => apply({ center })}
              options={references('center', 'Todos os centros de custos')} />
          </div>}
        </>}
        columns={[
          { id: 'due', label: 'Vencimento', width: 118, render: (row) => formatDate(row.due_on) },
          { id: 'competence', label: 'Competência', width: 130, hideBelow: 1100, render: entryCell((row) => formatMonth(row.competence)) },
          { id: 'counterparty', label: 'Contraparte', width: 200, compact: true, compactWidth: 90, render: (row) => isBill(row) ? <>
            <CardName prefix="Fatura " name={row.card} note={row.description} />
            <small className="compact-note">{row.reference && `${row.reference}, `}vence {formatDate(row.due_on)} <BillLabel row={row} /></small></> : <>
            <span title={row.counterparty}>{row.counterparty}</span>
            <small className="compact-note">{formatDate(row.due_on)}, {row.sequence}/{row.count}{row.document && `, ${row.document}`} <RowStatus row={row} />{marks(row, direction) && ` ${marks(row, direction)}`}</small>
          </> },
          { id: 'installment', label: 'Parcela', width: 130, hideBelow: 760, render: (row) => isBill(row) ? row.reference ?? `Fecha ${formatDate(row.closed_on).slice(0, 5)}` : <span title={row.description ?? undefined}>
            {row.sequence}/{row.count}{row.description && ` ${row.description}`}</span> },
          { id: 'document', label: 'Documento', width: 115, hideBelow: 900, render: entryCell((row) => row.document ?? '') },
          { id: 'method', label: 'Forma prevista', width: 130, hideBelow: 1200, render: entryCell((row) => row.method ?? '') },
          { id: 'issued', label: 'Emissão', width: 100, optional: true, render: entryCell((row) => formatDate(row.issued_on)) },
          { id: 'last', label: 'Última baixa', width: 120, optional: true, render: entryCell((row) => row.last_on
            && `${formatDate(row.last_on)}${row.settlements > 1 ? ` (${row.settlements})` : ''}`) },
          { id: 'charges', label: 'Acréscimos', width: 110, fixed: true, optional: true, align: 'end', render: entryCell((row) => formatMoney(row.charges)) },
          { id: 'discount', label: 'Descontos', width: 110, fixed: true, optional: true, align: 'end', render: entryCell((row) => formatMoney(row.discount)) },
          { id: 'paid', label: text.paid, width: 110, fixed: true, optional: true, align: 'end', render: (row) => formatMoney(row.paid) },
          { id: 'accounts', label: 'Contas utilizadas', width: 150, optional: true, render: entryCell((row) => row.accounts) },
          { id: 'amount', label: 'Valor', width: 115, hideBelow: 620, fixed: true, align: 'end', render: (row) => formatMoney(isBill(row) ? row.total : row.amount) },
          { id: 'balance', label: 'Saldo', width: 115, compact: true, compactWidth: 92, fixed: true, align: 'end', render: (row) => formatMoney(isBill(row) ? row.id === null ? row.total : row.open : row.balance) },
          { id: 'status', label: 'Situação', width: 125, fixed: true, render: (row) => isBill(row) ? <BillLabel row={row} /> : <><RowStatus row={row} />{marks(row, direction) && <small className="entry-marks" title={marks(row, direction)}>{marks(row, direction)}</small>}</> },
          { id: 'actions', label: 'Ações', width: 96, compactWidth: 82, locked: true, render: (row) => {
            if (isBill(row)) return <div className="business-list__actions">
              {writable && auth.permissions.includes('account.card-bills.pay') && auth.permissions.includes('account.card-bills.view') && toCents(row.open) > 0 && <Button tone="success"
                iconOnly leftIconClass="fa fa-money" title="Pagar fatura" aria-haspopup="dialog" aria-label={`Pagar fatura ${row.reference} de ${row.card}`}
                onClick={() => setBill({ id: row.id!, paying: true })} />}
              {auth.permissions.includes('account.card-bills.view') && row.id !== null && <Button tone="primary" iconOnly rowEdit leftIconClass="fa fa-info" title="Ver fatura" aria-haspopup="dialog"
                aria-label={`Abrir fatura ${row.reference} de ${row.card}`} onClick={() => setBill({ id: row.id!, paying: false })} />}
              {row.id === null && <Button tone="primary" iconOnly rowEdit leftIconClass="fa fa-list" title="Ver em Cartões a pagar" aria-label={`Ver o ciclo de ${row.card} em Cartões a pagar`}
                onClick={() => void navigate(`${billsPath}?card=${row.card_id}&status=cycle`)} />}
            </div>;
            const subject = `parcela ${row.sequence} de ${row.counterparty}`;
            return <div className="business-list__actions" data-tour="entry-actions">
              {writable && abilities.settle && abilities.view && toCents(row.balance) > 0 && <Button tone="success" iconOnly leftIconClass="fa fa-money" title={text.settle}
                aria-label={`${text.settle} ${subject}`} aria-haspopup="dialog" onClick={() => setSettling(row)} />}
              {canOpen && <Button tone="primary" iconOnly rowEdit leftIconClass={canEdit && row.status !== 'canceled' ? 'fa fa-pencil' : 'fa fa-info'}
                title={canEdit && row.status !== 'canceled' ? 'Editar' : 'Visualizar'} aria-label={`Abrir ${subject}`}
                onClick={(event) => open(event.currentTarget, row.entry_id, row.id)} />}
            </div>;
          } },
        ]}
        totals={<MainTableTotals label="Totais do filtro" items={[
          { label: 'Previsto', value: formatMoney(totals.forecast) },
          { label: 'Em aberto', value: formatMoney(totals.open) },
          { label: 'Vencido', value: formatMoney(totals.overdue) },
          { label: text.paid, value: formatMoney(totals.paid) },
          ...(toCents(totals.charges) > 0 ? [{ label: 'Acréscimos', value: formatMoney(totals.charges) }] : []),
          ...(toCents(totals.discount) > 0 ? [{ label: 'Descontos', value: formatMoney(totals.discount) }] : []),
          { label: 'Geral', value: formatMoney(totals.total) },
          ...(bills?.total && bills.count > 0 ? [{ label: `Faturas a pagar (${bills.count}), à parte`, value: formatMoney(bills.total) }] : []),
        ]} />} />
      {bill && <BillDialog {...bill} accounts={options.accounts} today={options.today} onClose={() => setBill(undefined)} onSaved={scope.reload} />}
      {settling && <SettlementDialog entryId={settling.entry_id} installment={settling.id} onSaved={scope.reload} onClose={() => setSettling(undefined)} />}
    </ModuleLayout>
  </EntryContext.Provider>;
}

export default function EntriesScreen(props: EntriesPage) {
  return props.pending ? <FinancePending title={wording[props.direction].title} /> : <Entries key={props.direction} {...props} />;
}
