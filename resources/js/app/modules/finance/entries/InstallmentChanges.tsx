import { formatDate, formatTimestamp } from '@/utils/businessDates';
import { formatMoney } from '@/utils/money';
import type { EntryDetails } from './Entry.types';

// Histórico de vencimentos editados.
export default function InstallmentChanges({ entry }: { entry: EntryDetails }) {
  const changed = entry.installments.filter(({ changes }) => changes.length > 0);
  if (!changed.length) return null;
  return <div className="entry-changes">
    <strong>Mudanças de vencimento</strong>
    <ul className="list-unstyled entry-details">
      {changed.flatMap((installment) => installment.changes.map((change) => <li key={change.id}>
        Parcela {installment.sequence}: de {formatDate(change.from)} para {formatDate(change.to)}, saldo {formatMoney(change.balance)}
        {change.undone && ' (desfeita)'}. {change.user}, {formatTimestamp(change.at)}.
      </li>))}
    </ul>
  </div>;
}
