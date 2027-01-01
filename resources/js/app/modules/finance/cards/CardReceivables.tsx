import { useState } from 'react';
import Link from '@/components/AppLink/AppLink';
import CompactButton from '@/components/CompactButton/CompactButton';
import FormTable from '@/components/FormTable/FormTable';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { formatDate, formatTimestamp } from '@/utils/businessDates';
import { formatMoney } from '@/utils/money';
import type { CardSale } from '@/app/modules/finance/entries/Entry.types';
import { receivableStatuses } from './CardClearing.types';
import CardScheduleDialog from './CardScheduleDialog';
import './Cards.css';

// Repasses previstos de uma venda no cartão, com o histórico da agenda.
export default function CardReceivables({ sale, writable, onSaved }: { sale: CardSale; writable: boolean; onSaved: () => Promise<unknown> }) {
  const { props: { auth } } = useApiPage();
  const resolve = useContextUrl();
  const [adjusting, setAdjusting] = useState(false);
  const adjustable = writable && auth.permissions.includes('account.card-receivables.reschedule') && sale.receivables.some(({ status }) => status === 'open');
  return <div className="card-receivables">
    <FormTable label={`Repasses de ${sale.terminal}`} title="Repasses da operadora" columnCount={5} header={<>
      <th scope="col">Data</th><th scope="col" className="entry-cell--end">Valor</th><th scope="col" className="entry-cell--end entry-cell--wide">Taxa prevista</th>
      <th scope="col" className="entry-cell--end entry-cell--wide">Líquido</th><th scope="col">Situação</th>
    </>}>{sale.receivables.map((row) => <tr key={row.id}>
      <td>{formatDate(row.due_on)}</td><td className="entry-cell--end">{formatMoney(row.gross)}</td>
      <td className="entry-cell--end entry-cell--wide">{formatMoney(row.fee)}</td><td className="entry-cell--end entry-cell--wide">{formatMoney(row.net)}</td>
      <td><TableLabel tone={receivableStatuses[row.status][1]}>{receivableStatuses[row.status][0]}</TableLabel></td>
    </tr>)}</FormTable>
    {adjustable && <CompactButton icon="fa-calendar" aria-haspopup="dialog" onClick={() => setAdjusting(true)}>Ajustar agenda</CompactButton>}
    {auth.permissions.includes('account.card-receivables.list') && <Link href={resolve(`@/financeiro/cartoes-a-receber?status=all&sale=${sale.id}`)}>Ver em Cartões a receber</Link>}
    {sale.revisions.length > 0 && <ul className="list-unstyled entry-changes" aria-label="Mudanças da agenda">{sale.revisions.map((revision) => <li key={revision.id}>
      <span>Agenda ajustada por {revision.user}, {formatTimestamp(revision.at)}. De {describe(revision.before)} para {describe(revision.after)}. Motivo: {revision.reason}</span>
    </li>)}</ul>}
    {adjusting && <CardScheduleDialog sale={sale} onClose={() => setAdjusting(false)} onSaved={onSaved} />}
  </div>;
}

function describe(rows: { due_on: string; gross: string }[]) {
  return rows.map((row) => `${formatDate(row.due_on)} ${formatMoney(row.gross)}`).join(', ');
}
