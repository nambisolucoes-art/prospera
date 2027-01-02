import { useEffect, useState } from 'react';
import MainForm, { MainFormActions } from '@/components/MainForm/MainForm';
import { Field, Select } from '@/components/MainForm/FormFields';
import Modal from '@/components/Modal/Modal';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import { formatMoney } from '@/utils/money';
import ConflictReload, { useCurrentEntry } from './ConflictReload';
import { useEntryScope, type EntryDetails } from './Entry.types';

function CancelForm({ entry: opened, onSaved, onClose }: {
  entry: EntryDetails; onSaved: () => Promise<void>; onClose: () => void;
}) {
  const { text } = useEntryScope();
  const { entry, reload } = useCurrentEntry(opened);
  const linked = entry.related.find((row) => row.relation === 'freight' && !row.canceled);
  return <MainForm action={`${text.path}/${entry.id}/cancelar`} options={{ afterSave: async () => { await onSaved(); onClose(); } }}>
    {({ errors, processing, ...form }) => <>
      <p>O lançamento de {formatMoney(entry.net)} sai dos totais e continua no histórico.</p>
      <input type="hidden" name="version" value={entry.version} />
      {linked && <Select label={`Despesa de frete ${linked.number}`} name="freight_entry_action" required error={errors.freight_entry_action}
        options={[{ value: '', label: 'Selecione' }, { value: 'keep', label: 'Manter' }, { value: 'cancel', label: 'Cancelar também' }]} />}
      <Field label="Motivo" name="reason" required maxLength={500} error={errors.reason} />
      <ConflictReload form={form} onReload={reload} />
      <MainFormActions inline processing={processing} onCancel={onClose} tone="danger" submit="Cancelar lançamento" />
    </>}
  </MainForm>;
}

// Cancela o lançamento inteiro, a partir da listagem.
export default function CancelEntryDialog({ id, number, onSaved, onClose }: {
  id: number; number: number; onSaved: () => Promise<void>; onClose: () => void;
}) {
  const url = useContextUrl()(`${useEntryScope().text.path}/${id}`);
  const [entry, setEntry] = useState<EntryDetails>();
  const [failure, setFailure] = useState('');
  useEffect(() => {
    const request = new AbortController();
    apiRequest<EntryDetails>(url, { signal: request.signal }).then(setEntry)
      .catch(() => { if (!request.signal.aborted) setFailure('Não foi possível carregar. Feche e tente de novo.'); });
    return () => request.abort();
  }, [url]);
  return <Modal open bootstrap manageFocus form title={`Cancelar lançamento ${number}`} onClose={onClose}>
    {failure ? <p role="alert" className="formField__error">{failure}</p> : entry ? <CancelForm entry={entry} onSaved={onSaved} onClose={onClose} />
      : <p role="status">Carregando...</p>}
  </Modal>;
}
