import MainForm, { MainFormActions } from '@/components/MainForm/MainForm';
import { Field, Select } from '@/components/MainForm/FormFields';
import Modal from '@/components/Modal/Modal';
import { formatMoney } from '@/utils/money';
import ConflictReload, { useCurrentEntry } from './ConflictReload';
import { useEntryScope, type EntryDetails } from './Entry.types';

export default function CancelEntryDialog({ entry: opened, linked, onSaved, onClose }: {
  entry: EntryDetails; linked?: EntryDetails['related'][number]; onSaved: () => Promise<void>; onClose: () => void;
}) {
  const { text } = useEntryScope();
  const { entry, reload } = useCurrentEntry(opened);
  return <Modal open bootstrap manageFocus form title={`Cancelar lançamento ${entry.number}`} onClose={onClose}>
    <MainForm action={`${text.path}/${entry.id}/cancelar`} options={{ afterSave: async () => { await onSaved(); onClose(); } }}>
      {({ errors, processing, ...form }) => <>
        <p>O lançamento de {formatMoney(entry.net)} sai dos totais e continua no histórico.</p>
        <input type="hidden" name="version" value={entry.version} />
        {linked && <Select label={`Despesa de frete ${linked.number}`} name="freight_entry_action" required error={errors.freight_entry_action}
          options={[{ value: '', label: 'Selecione' }, { value: 'keep', label: 'Manter' }, { value: 'cancel', label: 'Cancelar também' }]} />}
        <Field label="Motivo" name="reason" required maxLength={500} error={errors.reason} />
        <ConflictReload form={form} onReload={reload} />
        <MainFormActions inline processing={processing} onCancel={onClose} tone="danger" submit="Cancelar lançamento" />
      </>}
    </MainForm>
  </Modal>;
}
