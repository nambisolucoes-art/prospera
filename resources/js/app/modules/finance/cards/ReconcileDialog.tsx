import { useState, type FormEvent } from 'react';
import CompactButton from '@/components/CompactButton/CompactButton';
import { Field } from '@/components/MainForm/FormFields';
import { MainFormActions } from '@/components/MainForm/MainForm';
import Modal from '@/components/Modal/Modal';
import { useApiForm } from '@/hooks/useApiForm';
import { warn } from '@/utils/toast';
import AcknowledgeField from '@/app/modules/finance/shared/AcknowledgeField';
import { useSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import { receivableName, receivablesPath, type ClearingData, type ClearingSelection } from './CardClearing.types';
import { depositFrom, depositPayload, dropReceivables, newDeposit, type DepositState } from './clearingMath';
import ClearingDeposit from './ClearingDeposit';
import { useClearingData } from './useClearingData';
import '@/app/modules/finance/entries/Entries.css';
import './Cards.css';

function Editor({ data, operation, onClose, onSaved, onReload }: {
  data: ClearingData; operation?: number; onClose: () => void; onSaved: () => Promise<unknown>; onReload: () => Promise<void>;
}) {
  const submission = useSubmissionKey();
  const form = useApiForm({});
  const { errors } = form;
  const [state, setState] = useState<DepositState>(() => data.deposit ? depositFrom(data.deposit, data.receivables) : newDeposit(data.receivables.map(({ id }) => id)));
  const [restore, setRestore] = useState<DepositState>();
  const [reason, setReason] = useState('');
  const impeded = data.deposit ? [] : data.receivables.filter(({ impediment }) => impediment);
  const removed = data.receivables.length - state.ids.length;

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    event.stopPropagation();
    if (impeded.length) return warn('Há recebível que não pode ser conciliado. Desmarque na listagem para continuar.');
    const confirmation = Object.fromEntries(new FormData(event.currentTarget));
    void form.submit('post', `${receivablesPath}/depositos`, { afterSave: async () => { await onSaved(); onClose(); } }, {
      deposits: [depositPayload(state, data)], submission_key: submission, acknowledged: confirmation.acknowledged === '1',
      ...(operation ? { replaces_id: operation, replace_reason: reason } : {}),
    });
  }

  return <form className="business-form" noValidate onSubmit={submit}>
    {impeded.length > 0 && <div role="alert" className="clearing__impeded">
      {impeded.map((row) => <p key={row.id} className="formField__error">{receivableName(row)}: {row.impediment}</p>)}
    </div>}
    <ClearingDeposit state={state} data={data} account={data.deposit?.account ?? data.receivables[0].account} field="deposits.0" errors={errors} onChange={(next) => { setState(next); form.clearErrors(); }}
      onRemove={state.ids.length > 1 ? (id) => { setRestore(state); setState(dropReceivables(state, [id])); form.clearErrors(); } : undefined} />
    {restore && removed > 0 && <p className="entry-links"><span className="formField__hint">{removed === 1 ? '1 recebível retirado.' : `${removed} recebíveis retirados.`}</span>
      <CompactButton icon="fa-undo" onClick={() => { setState(restore); setRestore(undefined); form.clearErrors(); }}>Desfazer</CompactButton></p>}
    {operation && <Field label="Motivo da correção" required maxLength={500} value={reason} error={errors.replace_reason}
      onChange={(event) => setReason(event.target.value)} />}
    <AcknowledgeField errors={errors} />
    {errors._form && <p className="formField__error" role="alert">{errors._form}</p>}
    {form.conflict && <p className="entry-links business-form__control-start"><CompactButton icon="fa-refresh"
      onClick={() => { void onReload().then(() => form.clearErrors()); }}>Atualizar valores</CompactButton>
      <span className="formField__hint">O que você preencheu continua aqui.</span></p>}
    <MainFormActions inline processing={form.processing} submit="Conciliar" tone="success" onCancel={onClose} />
  </form>;
}

// Registra um depósito como ele está no banco, quando não bate com o previsto. Serve aos recebíveis em aberto e ao depósito já registrado.
export default function ReconcileDialog({ selection, onClose, onSaved }: {
  selection: ClearingSelection | { operation: number }; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const { data, failure, reload } = useClearingData(selection);
  const mixed = data && !data.deposit && new Set(data.receivables.map(({ group }) => group)).size > 1;
  return <Modal open bootstrap manageFocus form size="large" title="Conciliar depósito" onClose={onClose}>
    {failure || mixed ? <p role="alert" className="formField__error">{failure || 'Estes recebíveis são de operadoras ou contas diferentes. Selecione só os de um depósito.'}</p>
      : !data ? <p role="status">Carregando...</p> : <Editor data={data} operation={'operation' in selection ? selection.operation : undefined} onClose={onClose} onSaved={onSaved} onReload={reload} />}
  </Modal>;
}
