import { useState } from 'react';
import CompactButton from '@/components/CompactButton/CompactButton';
import { formatDate, formatTimestamp } from '@/utils/businessDates';
import { formatMoney } from '@/utils/money';
import RescheduleDialog from './RescheduleDialog';
import { useEntryScope, type EntryDetails, type InstallmentDetails } from './Entry.types';

const kinds = { reschedule: 'Reparcelada', correction: 'Vencimento corrigido', undo: 'Mudança desfeita' };

// Histórico de vencimentos. Só a última mudança, sem baixa depois dela, pode ser desfeita.
export default function InstallmentChanges({ entry, disabled, onSaved }: {
  entry: EntryDetails; disabled: boolean; onSaved: () => Promise<void>;
}) {
  const { abilities, writable } = useEntryScope();
  const [undoing, setUndoing] = useState<InstallmentDetails>();
  const changed = entry.installments.filter(({ changes }) => changes.length > 0);
  if (!changed.length) return null;
  return <div className="entry-changes">
    <strong>Mudanças de vencimento</strong>
    <ul className="list-unstyled entry-details">
      {changed.flatMap((installment) => installment.changes.map((change) => <li key={change.id}>
        <span>Parcela {installment.sequence}: {kinds[change.kind]} de {formatDate(change.from)} para {formatDate(change.to)}, saldo
          {' '}{formatMoney(change.balance)}{change.undone && ' (desfeita)'}. {change.user}, {formatTimestamp(change.at)}. Motivo: {change.reason}</span>
        {change.undoable && writable && abilities.reschedule && <CompactButton icon="fa-undo" aria-haspopup="dialog" disabled={disabled}
          title={disabled ? 'Salve as alterações antes.' : undefined} onClick={() => setUndoing(installment)}>Desfazer</CompactButton>}
      </li>))}
    </ul>
    {undoing && <RescheduleDialog undo entry={entry} installment={undoing} onSaved={onSaved} onClose={() => setUndoing(undefined)} />}
  </div>;
}
