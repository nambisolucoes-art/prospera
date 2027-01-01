import { useEffect, useState } from 'react';
import BusyRegion from '@/components/BusyRegion/BusyRegion';
import FactList from '@/components/FactList/FactList';
import FormTable from '@/components/FormTable/FormTable';
import Modal from '@/components/Modal/Modal';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import { formatDate, formatTimestamp } from '@/utils/businessDates';
import { formatCents, formatMoney, toCents } from '@/utils/money';
import { refundOutcomes, useEntryScope, type Direction, type EntryDetails, type EntryRow, type SettlementDetails } from './Entry.types';

export type EntryEvent = 'paid' | 'rescheduled' | 'refunded' | 'reversed' | 'withheld';
type Shown = { kind: EntryEvent; icon: string; label: string };

function eventsOf(row: EntryRow, direction: Direction): Shown[] {
  const receiving = direction === 'receivable';
  return [
    row.settlements > 0 && { kind: 'paid', icon: 'fa-check-square-o', label: receiving ? 'Informações do recebimento' : 'Informações do pagamento' },
    row.rescheduled && { kind: 'rescheduled', icon: 'fa-calendar', label: 'Renegociada' },
    (row.refunded || row.undone || row.origin === 'refund') && {
      kind: 'refunded', icon: 'fa-reply', label: row.origin === 'refund' ? 'Devolução' : row.undone ? receiving ? 'Venda cancelada' : 'Compra cancelada' : 'Com devolução',
    },
    row.reversed && { kind: 'reversed', icon: 'fa-undo', label: 'Com baixa estornada' },
    row.withheld && { kind: 'withheld', icon: 'fa-credit-card', label: 'A descontar pela operadora' },
  ].filter((event): event is Shown => Boolean(event));
}

// Ícones do que já aconteceu com a parcela. A situação fica só na coluna dela.
export default function EntryEvents({ row, onOpen }: { row: EntryRow; onOpen?: (row: EntryRow, event: EntryEvent) => void }) {
  const { direction } = useEntryScope();
  const events = eventsOf(row, direction);
  return events.length > 0 && <span className="entry-events">{events.map(({ kind, icon, label }) => onOpen
    ? <button key={kind} type="button" className="entry-event" data-event={kind} title={label} aria-haspopup="dialog"
      aria-label={`${label}, parcela ${row.sequence} de ${row.counterparty}`} onClick={() => onOpen(row, kind)}><i className={`fa ${icon}`} aria-hidden="true" /></button>
    : <span key={kind} className="entry-event" data-event={kind} title={label} role="img" aria-label={label}><i className={`fa ${icon}`} aria-hidden="true" /></span>)}</span>;
}

const place = (payment: SettlementDetails['payments'][number]) => payment.card ? `${payment.card.terminal}, ${payment.card.installments}x`
  : payment.purchase ? `${payment.purchase.card}, ${payment.purchase.installments}x` : payment.account ?? '';

// Formas de uma ou mais operações, uma por linha.
function Payments({ title, rows }: { title: string; rows: SettlementDetails[] }) {
  const lines = rows.flatMap((row) => row.payments.map((payment) => ({ ...payment, on: row.effective_on })));
  const withheld = rows.reduce((sum, row) => sum + toCents(row.withheld), 0);
  return <FormTable label={title} title={title} striped columnCount={4} header={<>
    <th scope="col" className="form-table__short">Data</th><th scope="col">Forma</th><th scope="col">Caixa, banco ou cartão</th><th scope="col" className="form-table__amount">Valor</th></>}>
    {lines.map((line) => <tr key={line.id}><td>{formatDate(line.on)}</td>
      <td>{line.method}{line.reference && <small className="entry-marks">{line.card || line.purchase ? 'Recibo' : 'Referência'} {line.reference}</small>}</td>
      <td>{place(line)}</td><td>{formatMoney(line.amount)}</td></tr>)}
    {withheld > 0 && <tr><td /><td>A descontar pela operadora</td><td /><td>{formatCents(withheld)}</td></tr>}
  </FormTable>;
}

function EventDetails({ entry, row, event }: { entry: EntryDetails; row: EntryRow; event: EntryEvent }) {
  const { direction } = useEntryScope();
  const installment = entry.installments.find(({ id }) => id === row.id);
  const part = (settlement: SettlementDetails) => settlement.installments.find(({ installment_id: id }) => id === row.id);
  const empty = <p>Não há mais registro valendo. Atualize a listagem.</p>;

  if (event === 'paid') {
    const rows = entry.settlements.filter((settlement) => !settlement.reversal && part(settlement) && (settlement.purpose === 'settlement' || entry.origin === 'refund'));
    if (!rows.length) return empty;
    const sum = (key: 'principal' | 'discount' | 'interest' | 'fine') => rows.reduce((total, settlement) => total + toCents(part(settlement)?.[key]), 0);
    const extra = (key: 'discount' | 'interest' | 'fine') => sum(key) > 0 && formatCents(sum(key));
    const others = [...new Set(rows.flatMap(({ installments }) => installments.map(({ sequence }) => sequence)))].sort((first, second) => first - second);
    return <>
      <FactList facts={[
        [direction === 'receivable' ? 'Recebido na parcela' : 'Pago na parcela', formatCents(sum('principal') - sum('discount') + sum('interest') + sum('fine'))],
        ['Desconto', extra('discount')], ['Juros', extra('interest')], ['Multa', extra('fine')],
        ['Saldo', toCents(row.balance) > 0 && formatMoney(row.balance)],
        ['Registrado por', [...new Set(rows.map(({ user }) => user))].join(', ')],
        ['Observações', rows.map(({ notes }) => notes).filter(Boolean).join('; ')],
      ]} />
      <Payments title={direction === 'receivable' ? 'Recebimentos' : 'Pagamentos'} rows={rows} />
      {others.length > 1 && <p className="formField__hint">Os valores da tabela cobrem as parcelas {others.join(', ')}.</p>}
    </>;
  }
  if (event === 'rescheduled') {
    if (!installment?.changes.length) return empty;
    return <>
      <FactList facts={[['Vencimento original', formatDate(installment.original_due_on)], ['Vencimento atual', formatDate(installment.due_on)], ['Valor', formatMoney(installment.amount)]]} />
      <FormTable label="Mudanças de vencimento" title="Mudanças de vencimento" striped columnCount={4} header={<>
        <th scope="col">De</th><th scope="col">Para</th><th scope="col" className="form-table__amount">Saldo</th><th scope="col">Motivo</th></>}>
        {installment.changes.map((change) => <tr key={change.id}><td>{formatDate(change.from)}</td><td>{formatDate(change.to)}</td><td>{formatMoney(change.balance)}</td>
          <td>{change.reason}<small className="entry-marks">{change.undone ? 'Desfeita. ' : change.kind === 'correction' ? 'Correção de digitação. ' : change.kind === 'undo' ? 'Volta ao vencimento anterior. ' : ''}{change.user}, {formatTimestamp(change.at)}</small></td></tr>)}
      </FormTable>
    </>;
  }
  if (event === 'refunded') {
    const rows = entry.settlements.filter(({ purpose, reversal }) => purpose === 'refund' && !reversal);
    const source = entry.related.find(({ relation }) => relation === 'refunded');
    if (!rows.length) return source ? <FactList facts={[['Lançamento de origem', String(source.number)], ['Valor', formatMoney(entry.net)]]} /> : empty;
    return <>{rows.map((settlement) => <div key={settlement.id} className="entry-event__block">
      <FactList facts={[
        ['O que aconteceu', refundOutcomes[source ? source.direction : direction][settlement.refund_scope ?? 'owed']], ['Motivo', settlement.notes],
        ['Lançamento de origem', source && String(source.number)], ['Registrado por', `${settlement.user}, ${formatTimestamp(settlement.registered_at)}`],
      ]} />
      <Payments title="Formas da devolução" rows={[settlement]} />
    </div>)}</>;
  }
  if (event === 'reversed') {
    const rows = entry.settlements.filter((settlement) => settlement.reversal && part(settlement));
    if (!rows.length) return empty;
    return <FormTable label="Baixas estornadas" title="Baixas estornadas" striped columnCount={4} header={<>
      <th scope="col" className="form-table__short">Data da baixa</th><th scope="col" className="form-table__amount">Valor</th><th scope="col">Motivo do estorno</th><th scope="col">Estornado por</th></>}>
      {rows.map((settlement) => <tr key={settlement.id}><td>{formatDate(settlement.effective_on)}</td><td>{formatMoney(settlement.total)}</td>
        <td>{settlement.reversal?.reason}{settlement.replaced_by && <small className="entry-marks">Corrigida pela operação {settlement.replaced_by}</small>}</td>
        <td>{settlement.reversal?.by}<small className="entry-marks">{settlement.reversal && formatTimestamp(settlement.reversal.at)}</small></td></tr>)}
    </FormTable>;
  }
  return <FactList facts={[['Operadora', entry.withheld_by], ['Valor em aberto', formatMoney(row.balance)], ['Quando sai', 'No depósito em que a operadora descontar']]} />;
}

const titles: Record<Exclude<EntryEvent, 'paid'>, string> = {
  rescheduled: 'Informações da renegociação', refunded: 'Informações da devolução', reversed: 'Informações do estorno', withheld: 'A descontar pela operadora',
};

export function EntryEventDialog({ row, event, onClose }: { row: EntryRow; event: EntryEvent; onClose: () => void }) {
  const { text, direction } = useEntryScope();
  const url = useContextUrl()(`${text.path}/${row.entry_id}`);
  const [entry, setEntry] = useState<EntryDetails>();
  const [failure, setFailure] = useState('');
  useEffect(() => {
    const request = new AbortController();
    apiRequest<EntryDetails>(url, { signal: request.signal }).then(setEntry)
      .catch(() => { if (!request.signal.aborted) setFailure('Não foi possível carregar. Feche e tente de novo.'); });
    return () => request.abort();
  }, [url]);
  return <Modal open bootstrap manageFocus title={event === 'paid' ? direction === 'receivable' ? 'Informações do recebimento' : 'Informações do pagamento' : titles[event]}
    onClose={onClose}>
    <p className="entry-dialog__subject">{row.title}, parcela {row.sequence}/{row.count}, {row.counterparty}</p>
    {failure ? <p role="alert" className="formField__error">{failure}</p>
      : entry ? <EventDetails entry={entry} row={row} event={event} /> : <BusyRegion busy label="Carregando" />}
  </Modal>;
}
