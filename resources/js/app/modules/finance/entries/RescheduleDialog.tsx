import { useId, useState } from 'react';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import FactList from '@/components/FactList/FactList';
import MainForm, { MainFormActions } from '@/components/MainForm/MainForm';
import { DateField, Field } from '@/components/MainForm/FormFields';
import Modal from '@/components/Modal/Modal';
import { formatDate } from '@/utils/businessDates';
import { formatMoney } from '@/utils/money';
import ConflictReload, { useCurrentEntry } from './ConflictReload';
import { useEntryScope, type EntryDetails, type InstallmentDetails } from './Entry.types';

// Novo vencimento do saldo, na mesma parcela. Com `undo`, volta ao anterior.
export default function RescheduleDialog({ entry: opened, installment: chosen, undo = false, onSaved, onClose }: {
  entry: EntryDetails; installment: InstallmentDetails; undo?: boolean; onSaved: () => Promise<void>; onClose: () => void;
}) {
  const id = useId();
  const { text, options } = useEntryScope();
  const [correction, setCorrection] = useState(false);
  const { entry, reload } = useCurrentEntry(opened);
  const installment = entry.installments.find(({ id: row }) => row === chosen.id) ?? chosen;
  const last = installment.changes.find(({ undoable }) => undoable);
  return <Modal open bootstrap manageFocus form title={undo ? 'Desfazer mudança de vencimento' : 'Mudar vencimento do saldo'} onClose={onClose}>
    <MainForm action={`${text.path}/${entry.id}/parcelas/${installment.id}/${undo ? 'desfazer-reparcelamento' : 'reparcelar'}`}
      options={{ afterSave: async () => { await onSaved(); onClose(); } }}>
      {({ errors, processing, ...form }) => <>
        <p className="entry-dialog__subject">{entry.counterparty.label}, lançamento {entry.number}, parcela {installment.sequence}/{entry.last_sequence}</p>
        <div className="entry-dialog__facts"><FactList facts={[
          ['Saldo em aberto', formatMoney(installment.balance)],
          ['Vencimento atual', formatDate(installment.due_on)],
          ['O que muda', !undo && 'Só o vencimento do saldo. Valor e baixas ficam iguais, e nenhuma parcela é criada.'],
          ['Volta para', undo && last && formatDate(last.from)],
        ]} /></div>
        <input type="hidden" name="version" value={entry.version} />
        {!undo && <DateField label="Novo vencimento" name="due_on" required min={correction ? entry.issued_on : options.today} error={errors.due_on} />}
        {!undo && !installment.has_history && <div className="business-form__control-start entry-toggle">
          <ChoiceControl type="checkbox" tone="primary" id={id} checked={correction} onChange={setCorrection} label="O vencimento foi digitado errado" />
          {correction && <p className="formField__hint">Aceita data passada e não marca a parcela como reparcelada.</p>}
          {errors.correction && <p role="alert" className="formField__error">{errors.correction}</p>}
        </div>}
        <input type="hidden" name="correction" value={correction ? '1' : '0'} />
        <Field label="Motivo" name="reason" required maxLength={500} error={errors.reason} />
        <ConflictReload form={form} onReload={reload} />
        <MainFormActions inline processing={processing} onCancel={onClose} submit={undo ? 'Desfazer' : undefined} tone={undo ? 'danger' : undefined} />
      </>}
    </MainForm>
  </Modal>;
}
