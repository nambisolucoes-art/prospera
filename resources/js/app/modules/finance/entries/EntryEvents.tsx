import { useEffect, useState } from 'react';
import BusyRegion from '@/components/BusyRegion/BusyRegion';
import FactList from '@/components/FactList/FactList';
import FormTable from '@/components/FormTable/FormTable';
import Modal from '@/components/Modal/Modal';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import { formatDate, formatTimestamp } from '@/utils/businessDates';
import { formatCents, formatMoney, toCents } from '@/utils/money';
import RenegotiationDetails from './RenegotiationDetails';
import { checkText } from './settlementMath';
import { useEntryScope, type Direction, type EntryDetails, type EntryRow, type SettlementDetails } from './Entry.types';

export type EntryEvent = 'paid' | 'renegotiated' | 'generated' | 'reversed';
type Shown = { kind: EntryEvent; icon: string; label: string };

export const moved = (row: EntryRow) => toCents(row.renegotiated) > 0;

function eventsOf(row: EntryRow, direction: Direction): Shown[] {
  const receiving = direction === 'receivable';
  return [
    row.settlements > 0 && { kind: 'paid', icon: 'fa-check-square-o', label: receiving ? 'Informações do recebimento' : 'Informações do pagamento' },
    // Um ícone só: a janela mostra de onde a dívida veio e para onde foi.
    row.deal_id !== null && row.status !== 'canceled' && { kind: moved(row) ? 'renegotiated' : 'generated', icon: 'fa-exchange',
      label: moved(row) ? 'Renegociado' : 'Gerado por renegociação' },
    row.reversed && { kind: 'reversed', icon: 'fa-undo', label: 'Com baixa estornada' },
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
  : payment.purchase ? `${payment.purchase.card}, ${payment.purchase.installments}x` : payment.check ? checkText(payment.check) : payment.account ?? '';

// Formas de uma ou mais operações, uma por linha.
function Payments({ title, rows }: { title: string; rows: SettlementDetails[] }) {
  const lines = rows.flatMap((row) => row.payments.map((payment) => ({ ...payment, on: row.effective_on })));
  return <FormTable label={title} title={title} striped columnCount={4} header={<>
    <th scope="col" className="form-table__short">Data</th><th scope="col">Forma</th><th scope="col">Conta, cartão ou cheque</th><th scope="col" className="form-table__amount">Valor</th></>}>
    {lines.map((line) => <tr key={line.id}><td>{formatDate(line.on)}</td>
      <td>{line.method}{line.reference && <small className="entry-marks">{line.card || line.purchase ? 'Recibo' : 'Referência'} {line.reference}</small>}</td>
      <td>{place(line)}{line.check && <small className="entry-marks">Bom para {formatDate(line.check.good_on)}, {line.check.status_label.toLowerCase()}</small>}</td><td>{formatMoney(line.amount)}</td></tr>)}
  </FormTable>;
}

function EventDetails({ entry, row, event }: { entry: EntryDetails; row: EntryRow; event: EntryEvent }) {
  const { direction } = useEntryScope();
  const part = (settlement: SettlementDetails) => settlement.installments.find(({ installment_id: id }) => id === row.id);
  const empty = <p>Não há mais registro valendo. Atualize a listagem.</p>;

  if (event === 'paid') {
    const rows = entry.settlements.filter((settlement) => !settlement.reversal && part(settlement));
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
  const rows = entry.settlements.filter((settlement) => settlement.reversal && part(settlement));
  if (!rows.length) return empty;
  return <FormTable label="Baixas estornadas" title="Baixas estornadas" striped columnCount={4} header={<>
    <th scope="col" className="form-table__short">Data da baixa</th><th scope="col" className="form-table__amount">Valor</th><th scope="col">Motivo do estorno</th><th scope="col">Estornado por</th></>}>
    {rows.map((settlement) => <tr key={settlement.id}><td>{formatDate(settlement.effective_on)}</td><td>{formatMoney(settlement.total)}</td>
      <td>{settlement.reversal?.reason}{settlement.replaced_by && <small className="entry-marks">Corrigida pela operação {settlement.replaced_by}</small>}</td>
      <td>{settlement.reversal?.by}<small className="entry-marks">{settlement.reversal && formatTimestamp(settlement.reversal.at)}</small></td></tr>)}
  </FormTable>;
}

const titles: Record<Exclude<EntryEvent, 'paid'>, string> = {
  renegotiated: 'Informações da renegociação', generated: 'Informações da renegociação', reversed: 'Informações do estorno',
};

export function EntryEventDialog({ row, event, undoing, onSaved, onClose }: {
  row: EntryRow; event: EntryEvent;
  // Já abre no estorno da renegociação.
  undoing?: boolean; onSaved: () => Promise<unknown>; onClose: () => void;
}) {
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
      : entry ? event === 'renegotiated' || event === 'generated'
        ? <RenegotiationDetails entry={entry} role={event} installment={row.id} undoing={undoing} onSaved={onSaved} onClose={onClose} /> : <EventDetails entry={entry} row={row} event={event} /> : <BusyRegion busy label="Carregando" />}
  </Modal>;
}
