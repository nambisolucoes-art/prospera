import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import Button from '@/components/Button/Button';
import ActionMenu from '@/components/ActionMenu/ActionMenu';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import MaskedAmount from '@/components/MaskedAmount/MaskedAmount';
import MainTable from '@/components/MainTable/MainTable';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import Overview, { percentOf } from '@/components/Overview/Overview';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { useMediaQuery } from '@/hooks/useMediaQuery';
import { formatDate, formatMonth } from '@/utils/businessDates';
import { formatMoney, toCents } from '@/utils/money';
import { warn } from '@/utils/toast';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import { useRecordDetails } from '@/app/shared/useRecordDetails';
import FinancePending from '@/app/modules/finance/shared/FinancePending';
import BillActionDialog from '@/app/modules/finance/corporate/BillActionDialog';
import BillDialog from '@/app/modules/finance/corporate/BillDialog';
import BillLabel from '@/app/modules/finance/corporate/BillLabel';
import CardName from '@/app/modules/finance/corporate/CardName';
import { billsPath, type BillRow } from '@/app/modules/finance/corporate/CorporateCard.types';
import DueDate from '@/app/modules/finance/shared/DueDate';
import EntryFilters, { EntryMoreFilters } from './EntryFilters';
import EntryExport from './EntryExport';
import EntryEvents, { EntryEventDialog, moved, type EntryEvent } from './EntryEvents';
import EntryForm, { DuplicateRecord, EntryRecord } from './EntryForm';
import { RenegotiationRecord } from './RenegotiationForm';
import QuickSettlementForm from './QuickSettlementForm';
import ReverseBatchDialog from './ReverseBatchDialog';
import SettlementChoice from './SettlementChoice';
import CancelEntryDialog from './CancelEntryDialog';
import SettlementRecord, { SettlementSummary, type SettlementOutcome, type SettlementStep } from './SettlementRecord';
import { EntryContext, statusLabels, wording, type EntriesPage, type EntryRow } from './Entry.types';
import './Entries.css';

type Line = EntryRow | BillRow;
const isBill = (row: Line): row is BillRow => 'key' in row;

function RowStatus({ row }: { row: EntryRow }) {
  return <span className="entry-labels">
    <TableLabel tone={statusLabels[row.status].tone}>{statusLabels[row.status].label}</TableLabel>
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
  const [bill, setBill] = useState<{ id: number; paying: boolean }>();
  const [event, setEvent] = useState<{ row: EntryRow; event: EntryEvent; undoing?: boolean }>();
  // Cada parcela é marcada por si, e as ações valem só para as marcadas.
  const [selected, setSelected] = useState<number[]>([]);
  // Aba do fluxo em andamento, aberta por uma ação da listagem.
  const [process, setProcess] = useState<'settlement' | 'renegotiation'>();
  const [choosing, setChoosing] = useState<HTMLElement>();
  const [reversing, setReversing] = useState<number[]>();
  const [canceling, setCanceling] = useState<{ id: number; number: number }>();
  const sequence = useRef<{ steps: SettlementStep[]; done: SettlementOutcome[] }>(undefined);
  const [summary, setSummary] = useState<{ steps: SettlementStep[]; done: SettlementOutcome[] }>();
  const resolve = useContextUrl();
  const canRenegotiate = writable && abilities.view && abilities.reschedule;
  const canSettle = writable && abilities.view && abilities.settle;
  const canReverse = writable && abilities.view && abilities.reverse;
  const canCancel = writable && abilities.view && abilities.cancel;
  // Na ordem em que foram marcadas: é a ordem da sequência e das páginas impressas.
  const chosen = selected.flatMap((id) => rows.data.find((row) => row.id === id) ?? []);
  // No menor celular o saldo vai para baixo da descrição, e a coluna dele sai.
  const tiny = useMediaQuery('(max-width: 360px)');
  const canOpen = abilities.view;
  const showEvent = canOpen ? (row: EntryRow, kind: EntryEvent) => setEvent({ row, event: kind }) : undefined;
  const canEdit = writable && abilities.update;
  const scope = useMemo(() => ({
    direction, options, abilities, writable, focus, reload: () => navigate(url, { replace: true, preserveScroll: true }),
    settle: (control: HTMLElement, { id: entry, number }: { id: number; number: number }, installment?: number) => settle(control, [{ entry, number, counterparty: '', installments: installment ? [installment] : [] }]),
  }), [direction, options, abilities, writable, focus, navigate, url]);

  function open(control: HTMLElement, entry: number, installment: number) {
    setFocus(installment);
    setProcess(undefined);
    record.remote(control, EntryRecord, `${text.path}/${entry}`);
  }

  function settle(control: HTMLElement, steps: SettlementStep[]) {
    sequence.current = { steps, done: [] };
    setProcess('settlement');
    record.open(control, () => <SettlementRecord key={steps.map(({ entry }) => entry).join()} steps={steps}
      onProgress={(done) => { sequence.current = { steps, done }; }} />);
  }

  const without = (row: EntryRow) => `A parcela ${row.sequence} do lançamento ${row.number}`;

  function clear(control: HTMLElement) {
    if (!chosen.length) return warn(direction === 'receivable' ? 'Selecione as parcelas que deseja quitar.' : 'Selecione as parcelas que deseja pagar.');
    const refused = chosen.find(({ balance }) => toCents(balance) <= 0);
    if (refused) return warn(`${without(refused)} ${refused.status === 'canceled' ? 'está cancelada' : moved(refused) ? 'foi renegociada' : 'já está quitada'}.`);
    if (chosen.length > 1) return setChoosing(control);
    manual(control);
  }

  // Parcelas do mesmo lançamento ficam juntas em um passo.
  function manual(control: HTMLElement) {
    const steps: SettlementStep[] = [];
    for (const row of chosen) {
      const step = steps.find(({ entry }) => entry === row.entry_id);
      if (step) step.installments.push(row.id);
      else steps.push({ entry: row.entry_id, number: row.number, counterparty: row.counterparty, installments: [row.id] });
    }
    setSelected([]);
    settle(control, steps);
  }

  function quick(control: HTMLElement) {
    sequence.current = undefined;
    setProcess('settlement');
    record.remote(control, QuickSettlementForm, `${text.path}/lote/quitacao?parcelas=${chosen.map(({ id }) => id).join(',')}`);
    setSelected([]);
  }

  function reverse() {
    if (!chosen.length) return warn('Selecione as parcelas com a baixa que deseja estornar.');
    const refused = chosen.find(({ settlements }) => !settlements);
    if (refused) return warn(`${without(refused)} não tem baixa a estornar.`);
    setReversing(chosen.map(({ id }) => id));
  }

  // O cancelamento vale para o lançamento inteiro, e não desfaz baixa.
  function cancelEntry() {
    if (!chosen.length) return warn('Selecione o lançamento que deseja cancelar.');
    const [row] = chosen;
    if (chosen.some(({ entry_id: id }) => id !== row.entry_id)) return warn('Selecione um só lançamento para cancelar.');
    if (row.status === 'canceled') return warn(`O lançamento ${row.number} já está cancelado.`);
    if (row.origin === 'card_fee') return warn('A taxa de cartão é cancelada ao desfazer a compensação.');
    if (row.origin === 'renegotiated' || row.deal_id !== null) return warn('Estorne a renegociação antes de cancelar.');
    if (chosen.some(({ settlements }) => settlements > 0)) return warn(`O lançamento ${row.number} tem baixa. Estorne antes de cancelar.`);
    setCanceling({ id: row.entry_id, number: row.number });
  }

  function duplicate(control: HTMLElement) {
    if (!chosen.length) return warn('Selecione o lançamento que deseja duplicar.');
    if (chosen.some(({ entry_id: id }) => id !== chosen[0].entry_id)) return warn('Selecione um só lançamento para duplicar.');
    if (chosen[0].origin === 'renegotiated') return warn('Este título nasceu de uma renegociação. Duplique o lançamento original.');
    if (!['manual', 'freight'].includes(chosen[0].origin)) return warn('Taxa de cartão não é duplicada.');
    setProcess(undefined);
    setSelected([]);
    record.remote(control, DuplicateRecord, `${text.path}/${chosen[0].entry_id}`);
  }

  function print(document: string) {
    if (!chosen.length) return warn('Selecione o que deseja imprimir.');
    const refused = document === 'recibo' && chosen.find(({ settlements }) => !settlements);
    if (refused) return warn(`${without(refused)} não tem ${text.settlement} registrado.`);
    window.open(resolve(`${text.path}/imprimir/${document}?parcelas=${chosen.map(({ id }) => id).join(',')}`), '_blank', 'noopener');
  }

  function renegotiate(control: HTMLElement) {
    if (!chosen.length) return warn('Selecione as parcelas que deseja renegociar.');
    if (chosen.some(({ entry_id: id }) => id !== chosen[0].entry_id)) return warn('Selecione parcelas do mesmo lançamento.');
    const refused = chosen.find(({ renegotiable }) => !renegotiable);
    if (refused) return warn(moved(refused) ? `A parcela ${refused.sequence} já foi renegociada.`
      : refused.status === 'canceled' ? 'Este lançamento está cancelado.' : toCents(refused.balance) > 0 ? 'Taxa de cartão não é renegociada.'
        : `A parcela ${refused.sequence} não tem saldo a renegociar.`);
    setProcess('renegotiation');
    setSelected([]);
    record.remote(control, RenegotiationRecord, `${text.path}/${chosen[0].entry_id}/renegociacao?parcelas=${chosen.map(({ id }) => id).join(',')}`);
  }

  function undoRenegotiation() {
    if (!chosen.length) return warn('Selecione a parcela da renegociação que deseja estornar.');
    if (chosen.some(({ deal_id: deal }) => deal === null)) return warn('Só parcelas renegociadas ou geradas por renegociação podem ser estornadas.');
    if (chosen.some(({ deal_id: deal }) => deal !== chosen[0].deal_id)) return warn('Selecione parcelas da mesma renegociação.');
    setEvent({ row: chosen[0], event: moved(chosen[0]) ? 'renegotiated' : 'generated', undoing: true });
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
    <ModuleLayout tenant title={text.title} records recordDetails={record.details}
      recordProcesses={[...(canSettle ? [{ label: 'Quitação', active: process === 'settlement' }] : []), ...(canRenegotiate ? [{ label: 'Renegociação', active: process === 'renegotiation' }] : [])]} onCloseRecord={(restore?: boolean) => {
      record.close(restore);
      const { steps, done } = sequence.current ?? { steps: [], done: [] };
      sequence.current = undefined;
      if (steps.length > 1 && done.length) {
        setSummary({ steps, done });
        // Ao parar no meio, a listagem ainda não sabe das baixas já salvas.
        if (done.length < steps.length) void scope.reload();
      }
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
          ...(bills?.total && bills.pending > 0 ? [{ label: `Faturas a pagar (${bills.pending}), à parte`, value: <MaskedAmount counted value={bills.total} /> }] : []),
        ]} />}
        toolbarActions={abilities.export && rows.total > 0 && <EntryExport page={page} />}
        rowActions={canOpen && <ActionMenu tourTarget="entry-title-actions" actions={[
          ...(canSettle ? [{ label: text.clear, onSelect: clear }] : []), ...(canReverse ? [{ label: 'Estornar baixa', onSelect: reverse }] : []),
          ...(canRenegotiate ? [{ label: 'Renegociar', onSelect: renegotiate }, { label: 'Estornar renegociação', onSelect: undoRenegotiation }] : []),
          ...(writable && abilities.create ? [{ label: text.copy, onSelect: duplicate }] : []),
          ...(canCancel ? [{ label: 'Cancelar lançamento', onSelect: cancelEntry }] : []),
          { label: text.proof, onSelect: () => print('recibo') }, { label: 'Demonstrativo, uma via', onSelect: () => print('demonstrativo') },
          { label: 'Demonstrativo, duas vias', onSelect: () => print('demonstrativo-duas-vias') },
        ]} />}
        filters={<EntryFilters page={page} list={list} />}
        moreFilters={<EntryMoreFilters page={page} list={list} />}
        columns={[
          ...(canOpen ? [{ id: 'select', label: 'Selecionar', width: 44, compactWidth: 34, locked: true, heading: <ChoiceControl type="checkbox" tone="primary" single id="entries-all" aria-label="Selecionar as parcelas desta página" disabled={!rows.data.length}
              checked={rows.data.length > 0 && chosen.length === rows.data.length} onChange={(on) => setSelected(on ? rows.data.map(({ id }) => id) : [])} />,
            render: (row: Line) => !isBill(row) && <ChoiceControl type="checkbox" tone="primary" single id={`entry-${row.id}`} checked={selected.includes(row.id)}
              aria-label={`Selecionar o lançamento ${row.number}, parcela ${row.sequence} de ${row.counterparty}`} onChange={(on) => setSelected((current) => on ? [...current, row.id] : current.filter((id) => id !== row.id))} /> }] : []),
          { id: 'title', label: 'Descrição', width: 180, compact: true, compactWidth: 90, render: (row) => isBill(row) ? <>
            <CardName prefix="Fatura " name={row.card} note={row.description} />
            <small className="compact-note">{tiny && `${formatMoney(row.id === null ? row.total : row.open)}, `}{row.reference && `${row.reference}, `}vence <DueDate on={row.due_on} late={row.overdue} /> <BillLabel row={row} /></small></> : <>
            <span title={[row.title, row.description].filter(Boolean).join(', ')}>{row.title}{row.description && `, ${row.description}`}</span>
            <small className="entry-party">{row.counterparty}<span className="entry-party__number">, {row.sequence}/{row.count}</span><span className="entry-party__due">, vence <DueDate on={row.due_on} late={row.overdue} /></span></small>
            <span className="entry-events--inline"><EntryEvents row={row} onOpen={showEvent} /></span>
            <small className="compact-note">{tiny && `${formatMoney(row.balance)}, `}{row.counterparty}, <DueDate on={row.due_on} late={row.overdue} />, {row.sequence}/{row.count} <RowStatus row={row} /> <EntryEvents row={row} onOpen={showEvent} /></small>
          </> },
          { id: 'counterparty', label: 'Contraparte', width: 180, hideBelow: 1040, render: (row) => isBill(row) ? row.id === null && `Fecha em ${formatDate(row.closed_on)}`
            : <span title={row.counterparty}>{row.counterparty}</span> },
          { id: 'installment', label: 'Parcela', width: 84, fixed: true, hideBelow: 820, render: (row) => isBill(row) ? row.reference : `${row.sequence}/${row.count}` },
          { id: 'document', label: 'Documento', width: 115, fixed: true, hideBelow: 1180, render: entryCell((row) => row.document ?? '') },
          { id: 'issued', label: 'Emissão', width: 104, fixed: true, hideBelow: 1400, render: entryCell((row) => formatDate(row.issued_on)) },
          { id: 'due', label: 'Vencimento', width: 112, fixed: true, hideBelow: 740, render: (row) => <DueDate on={row.due_on} late={row.overdue} /> },
          { id: 'competence', label: 'Competência', width: 122, fixed: true, hideBelow: 1700, render: entryCell((row) => formatMonth(row.competence)) },
          { id: 'last', label: 'Última baixa', width: 122, fixed: true, hideBelow: 1400, render: entryCell((row) => row.last_on
            && `${formatDate(row.last_on)}${row.settlements > 1 ? ` (${row.settlements})` : ''}`) },
          { id: 'method', label: 'Forma prevista', width: 130, hideBelow: 1800, render: entryCell((row) => row.method ?? '') },
          { id: 'accounts', label: 'Contas utilizadas', width: 150, optional: true, render: entryCell((row) => row.accounts) },
          { id: 'amount', label: 'Valor', width: 128, hideBelow: 935, fixed: true, render: (row) => fullMoney(isBill(row) ? row.total : row.amount) },
          { id: 'charges', label: 'Acréscimos', width: 110, fixed: true, optional: true, render: entryCell((row) => formatMoney(row.charges)) },
          { id: 'discount', label: 'Descontos', width: 110, fixed: true, optional: true, render: entryCell((row) => formatMoney(row.discount)) },
          { id: 'paid', label: text.paid, width: 110, fixed: true, optional: true, render: (row) => formatMoney(row.paid) },
          { id: 'balance', label: 'Saldo', width: 128, compact: !tiny, compactWidth: 104, fixed: true, render: (row) => fullMoney(isBill(row) ? row.id === null ? row.total : row.open : row.balance) },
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
              {canSettle && toCents(row.balance) > 0 && <Button tone="success" iconOnly leftIconClass="fa fa-money" title={text.settle}
                aria-label={`${text.settle} ${subject}`} onClick={(event) => settle(event.currentTarget, [{ entry: row.entry_id, number: row.number, counterparty: row.counterparty, installments: [row.id] }])} />}
              {canOpen && <Button tone="primary" iconOnly rowEdit leftIconClass={canEdit && row.status !== 'canceled' ? 'fa fa-pencil' : 'fa fa-info'}
                title={canEdit && row.status !== 'canceled' ? 'Editar' : 'Visualizar'} aria-label={`Abrir ${subject}`}
                onClick={(event) => open(event.currentTarget, row.entry_id, row.id)} />}
            </div>;
          } },
        ]} />
      {bill?.paying && <BillActionDialog id={bill.id} action="pay" accounts={options.accounts} today={options.today} onClose={() => setBill(undefined)} onSaved={scope.reload} />}
      {bill && !bill.paying && <BillDialog id={bill.id} onClose={() => setBill(undefined)} />}
      {event && <EntryEventDialog {...event} onSaved={async () => { setSelected([]); await scope.reload(); }} onClose={() => setEvent(undefined)} />}
      {choosing && <SettlementChoice count={chosen.length} onClose={() => setChoosing(undefined)}
        onQuick={() => { setChoosing(undefined); quick(choosing); }} onManual={() => { setChoosing(undefined); manual(choosing); }} />}
      {reversing && <ReverseBatchDialog installments={reversing} onClose={() => setReversing(undefined)} onSaved={async () => { setSelected([]); await scope.reload(); }} />}
      {canceling && <CancelEntryDialog {...canceling} onClose={() => setCanceling(undefined)} onSaved={async () => { setSelected([]); await scope.reload(); }} />}
      {summary && <SettlementSummary {...summary} direction={direction} onClose={() => setSummary(undefined)} />}
    </ModuleLayout>
  </EntryContext.Provider>;
}

// A dica mostra o valor inteiro quando a coluna não comporta.
const fullMoney = (value: string) => <span title={formatMoney(value)}>{formatMoney(value)}</span>;

export default function EntriesScreen(props: EntriesPage) {
  return props.pending ? <FinancePending title={wording[props.direction].title} /> : <Entries key={props.direction} {...props} />;
}
