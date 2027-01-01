import { useEffect, useMemo, useState, type ReactNode } from 'react';
import Button from '@/components/Button/Button';
import MainTable from '@/components/MainTable/MainTable';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import Overview, { percentOf } from '@/components/Overview/Overview';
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
import EntryFilters, { EntryMoreFilters } from './EntryFilters';
import EntryExport from './EntryExport';
import EntryEvents, { EntryEventDialog, type EntryEvent } from './EntryEvents';
import EntryForm, { EntryRecord } from './EntryForm';
import SettlementDialog from './SettlementDialog';
import { EntryContext, statusLabels, wording, type EntriesPage, type EntryRow } from './Entry.types';
import './Entries.css';

type Line = EntryRow | BillRow;
const isBill = (row: Line): row is BillRow => 'key' in row;

function RowStatus({ row }: { row: EntryRow }) {
  return <span className="entry-labels">
    <TableLabel tone={row.overdue ? 'danger' : statusLabels[row.status].tone}>{row.overdue
      ? row.status === 'partial' ? 'Parcial vencida' : 'Vencida' : statusLabels[row.status].label}</TableLabel>
  </span>;
}

function Entries(page: Exclude<EntriesPage, { pending: true }>) {
  const { direction, rows, totals, options, abilities } = page;
  const text = wording[direction];
  const { url, navigate, props: { auth } } = useApiPage();
  const writable = auth.inspection_mode !== 'read-only';
  const record = useRecordDetails();
  const list = useMainTableFilters(text.path, page.filters.search);
  const [focus, setFocus] = useState(page.focus?.installment_id);
  const [settling, setSettling] = useState<EntryRow>();
  const [bill, setBill] = useState<{ id: number; paying: boolean }>();
  const [event, setEvent] = useState<{ row: EntryRow; event: EntryEvent }>();
  const canOpen = abilities.view;
  const showEvent = canOpen ? (row: EntryRow, kind: EntryEvent) => setEvent({ row, event: kind }) : undefined;
  const canEdit = writable && abilities.update;
  const scope = useMemo(() => ({
    direction, options, abilities, writable, focus, reload: () => navigate(url, { replace: true, preserveScroll: true }),
  }), [direction, options, abilities, writable, focus, navigate, url]);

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
  // As faturas entram só na primeira página, na mesma ordem: a última alteração primeiro. A paginação e os totais são das parcelas.
  const lines: Line[] = rows.current_page === 1 && bills?.rows.length
    ? [...rows.data, ...bills.rows].sort((first, second) => second.changed_at.localeCompare(first.changed_at)) : rows.data;
  // Recebido mais em aberto fecha o total geral, por isso a proporção parte dele.
  const [forecast, outstanding, overdue, settled, charges, discount] = [
    totals.forecast, totals.open, totals.overdue, totals.paid, totals.charges, totals.discount,
  ].map(toCents);
  const upcoming = outstanding - overdue;
  const share = (cents: number) => percentOf(cents, toCents(totals.total));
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
        overview={<Overview preferenceKey={`financial-${direction}s`} cards={[
          { title: 'Total previsto', cents: forecast, iconClass: 'md md-event-note', tone: 'info',
            progress: { label: 'Do total', parts: [{ percent: share(forecast), tone: 'info' }] } },
          { title: 'Em aberto', cents: outstanding, iconClass: 'md md-schedule', tone: 'warning',
            progress: { label: 'Do total', parts: [{ percent: share(outstanding), tone: 'warning' }] } },
          { title: text.paid, cents: settled, iconClass: 'md md-done-all', tone: 'success',
            progress: { label: 'Do total', parts: [{ percent: share(settled), tone: 'success' }] } },
          { title: 'Acréscimos', cents: charges, iconClass: 'md md-trending-up', tone: 'purple',
            progress: { label: 'Do previsto', parts: [{ percent: percentOf(charges, forecast), tone: 'purple' }] } },
          { title: 'Descontos', cents: discount, iconClass: 'md md-trending-down', tone: 'pink',
            progress: { label: 'Do previsto', parts: [{ percent: percentOf(discount, forecast), tone: 'pink' }] } },
          { title: 'Total geral', cents: toCents(totals.total), iconClass: 'md md-attach-money', tone: 'primary', progress: {
            label: 'Parcelas', note: String(rows.total), parts: [
              { percent: share(settled), tone: 'success' }, { percent: share(upcoming), tone: 'warning' }, { percent: share(overdue), tone: 'danger' },
            ] } },
        ]} details={[
          ...(bills?.total && bills.pending > 0 ? [{ label: `Faturas a pagar (${bills.pending}), à parte`, value: formatMoney(bills.total) }] : []),
        ]} />}
        toolbarActions={abilities.export && rows.total > 0 && <EntryExport page={page} />}
        filters={<EntryFilters page={page} list={list} />}
        moreFilters={<EntryMoreFilters page={page} list={list} />}
        columns={[
          { id: 'title', label: 'Descrição', width: 180, compact: true, compactWidth: 90, render: (row) => isBill(row) ? <>
            <CardName prefix="Fatura " name={row.card} note={row.description} />
            <small className="compact-note">{row.reference && `${row.reference}, `}vence {formatDate(row.due_on)} <BillLabel row={row} /></small></> : <>
            <span title={[row.title, row.description].filter(Boolean).join(', ')}>{row.title}{row.description && `, ${row.description}`}</span>
            <small className="entry-party">{row.counterparty}<span>, vence {formatDate(row.due_on)}</span></small>
            <span className="entry-events--inline"><EntryEvents row={row} onOpen={showEvent} /></span>
            <small className="compact-note">{row.counterparty}, {formatDate(row.due_on)}, {row.sequence}/{row.count} <RowStatus row={row} /> <EntryEvents row={row} onOpen={showEvent} /></small>
          </> },
          { id: 'counterparty', label: 'Contraparte', width: 180, hideBelow: 1040, render: (row) => isBill(row) ? row.id === null && `Fecha em ${formatDate(row.closed_on)}`
            : <span title={row.counterparty}>{row.counterparty}</span> },
          { id: 'installment', label: 'Parcela', width: 84, fixed: true, hideBelow: 820, render: (row) => isBill(row) ? row.reference : `${row.sequence}/${row.count}` },
          { id: 'document', label: 'Documento', width: 115, hideBelow: 1180, render: entryCell((row) => row.document ?? '') },
          { id: 'issued', label: 'Emissão', width: 104, fixed: true, hideBelow: 1400, render: entryCell((row) => formatDate(row.issued_on)) },
          { id: 'due', label: 'Vencimento', width: 112, fixed: true, hideBelow: 740, render: (row) => formatDate(row.due_on) },
          { id: 'competence', label: 'Competência', width: 122, fixed: true, hideBelow: 1300, render: entryCell((row) => formatMonth(row.competence)) },
          { id: 'last', label: 'Última baixa', width: 122, fixed: true, hideBelow: 1400, render: entryCell((row) => row.last_on
            && `${formatDate(row.last_on)}${row.settlements > 1 ? ` (${row.settlements})` : ''}`) },
          { id: 'method', label: 'Forma prevista', width: 130, hideBelow: 1500, render: entryCell((row) => row.method ?? '') },
          { id: 'accounts', label: 'Contas utilizadas', width: 150, optional: true, render: entryCell((row) => row.accounts) },
          { id: 'amount', label: 'Valor', width: 115, hideBelow: 935, fixed: true, render: (row) => formatMoney(isBill(row) ? row.total : row.amount) },
          { id: 'charges', label: 'Acréscimos', width: 110, fixed: true, optional: true, render: entryCell((row) => formatMoney(row.charges)) },
          { id: 'discount', label: 'Descontos', width: 110, fixed: true, optional: true, render: entryCell((row) => formatMoney(row.discount)) },
          { id: 'paid', label: text.paid, width: 110, fixed: true, optional: true, render: (row) => formatMoney(row.paid) },
          { id: 'balance', label: 'Saldo', width: 115, compact: true, compactWidth: 92, fixed: true, render: (row) => formatMoney(isBill(row) ? row.id === null ? row.total : row.open : row.balance) },
          { id: 'status', label: 'Situação', width: 112, fixed: true, render: (row) => isBill(row) ? <BillLabel row={row} /> : <RowStatus row={row} /> },
          { id: 'events', label: 'Ocorrências', width: 116, fixed: true, hideBelow: 615, render: entryCell((row) => <EntryEvents row={row} onOpen={showEvent} />) },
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
        ]} />
      {bill && <BillDialog {...bill} accounts={options.accounts} today={options.today} onClose={() => setBill(undefined)} onSaved={scope.reload} />}
      {event && <EntryEventDialog {...event} onClose={() => setEvent(undefined)} />}
      {settling && <SettlementDialog entryId={settling.entry_id} installment={settling.id} onSaved={scope.reload} onClose={() => setSettling(undefined)} />}
    </ModuleLayout>
  </EntryContext.Provider>;
}

export default function EntriesScreen(props: EntriesPage) {
  return props.pending ? <FinancePending title={wording[props.direction].title} /> : <Entries key={props.direction} {...props} />;
}
