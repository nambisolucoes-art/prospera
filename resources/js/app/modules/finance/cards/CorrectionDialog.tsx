import { useState, type FormEvent } from 'react';
import { DateField, Field, MoneyField } from '@/components/MainForm/FormFields';
import { MainFormActions } from '@/components/MainForm/MainForm';
import Modal from '@/components/Modal/Modal';
import { useApiForm } from '@/hooks/useApiForm';
import { formatCents, fromCents } from '@/utils/money';
import AcknowledgeField from '@/app/modules/finance/shared/AcknowledgeField';
import { useSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import { receivableName, receivablesPath, type ClearingData } from './CardClearing.types';
import { depositFrom, depositNumbers, depositPayload, shareFee } from './clearingMath';
import { useClearingData } from './useClearingData';
import '@/app/modules/finance/entries/Entries.css';
import './Cards.css';

function Editor({ data, operation, onClose, onSaved }: {
  data: ClearingData & { deposit: NonNullable<ClearingData['deposit']> }; operation: number; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const submission = useSubmissionKey();
  const form = useApiForm({});
  const { errors } = form;
  const { deposit } = data;
  // Parte do que foi registrado, e o líquido acompanha a taxa. Nada mais muda aqui.
  const [state, setState] = useState(() => ({ ...depositFrom(deposit, data.receivables), amount: undefined, rest: undefined }));
  const [reason, setReason] = useState('');
  const numbers = depositNumbers(state, data);
  const field = (name: string) => errors[`deposits.0.${name}`];
  const others = [...new Set(Object.entries(errors).filter(([key]) => !['deposits.0.effective_on', 'deposits.0.fee_reason', 'replace_reason', 'acknowledged'].includes(key)
    && !key.endsWith('.fee')).map(([, message]) => message))];

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    event.stopPropagation();
    const confirmation = Object.fromEntries(new FormData(event.currentTarget));
    void form.submit('post', `${receivablesPath}/depositos`, { afterSave: async () => { await onSaved(); onClose(); } }, {
      // A taxa digitada aqui já é a cobrada, e o motivo da correção explica a diferença.
      deposits: [depositPayload({ ...state, confirmed: true, reason: reason || state.reason }, data)], submission_key: submission,
      acknowledged: confirmation.acknowledged === '1', replaces_id: operation, replace_reason: reason,
    });
  }

  return <form className="business-form" noValidate onSubmit={submit}>
    <p className="clearing__title"><strong>{deposit.items.length === 1 ? receivableName(deposit.items[0]) : `${deposit.items.length} recebíveis`}</strong>, {deposit.operator}, na conta {deposit.account}</p>
    <div className="clearing__fields">
      <DateField label="Data da compensação" layout="stacked" required max={data.today} value={numbers.on} error={field('effective_on')} onChange={(on) => { setState({ ...state, on }); form.clearErrors(); }} />
      <div><MoneyField label="Taxa cobrada" layout="stacked" value={fromCents(numbers.fee)} error={Object.entries(errors).find(([key]) => key.endsWith('.fee'))?.[1]}
        onValueChange={(fee) => { setState({ ...state, ...shareFee(state, numbers, fee), amount: undefined, rest: undefined }); form.clearErrors(); }} />
        <p className="formField__hint clearing__hint">Prevista: {formatCents(numbers.expected)}</p></div>
      <Field label="Motivo da correção" layout="stacked" required maxLength={500} value={reason} error={errors.replace_reason ?? field('fee_reason')}
        onChange={(event) => { setReason(event.target.value); form.clearErrors('replace_reason', 'deposits.0.fee_reason'); }} />
    </div>
    <dl className="entry-summary" aria-live="polite">
      <div><dt>Valor bruto</dt><dd>{formatCents(numbers.open)}</dd></div><div><dt>Taxa</dt><dd>{formatCents(numbers.fee)}</dd></div>
      {numbers.discounted > 0 && <div><dt>Estornos</dt><dd>{formatCents(numbers.discounted)}</dd></div>}
      {numbers.pending > 0 && <div><dt>Continua a receber</dt><dd>{formatCents(numbers.pending)}</dd></div>}
      <div><dt>Líquido</dt><dd>{formatCents(numbers.amount)}</dd></div>
    </dl>
    {deposit.items.some(({ sale_reversed: reversed }) => !reversed) && <p className="formField__hint">Se o banco mostra outro valor, use Conciliar depósito, em Ações.</p>}
    <AcknowledgeField errors={errors} />
    {others.map((message) => <p key={message} className="formField__error" role="alert">{message}</p>)}
    <MainFormActions inline processing={form.processing} submit="Salvar correção" tone="success" onCancel={onClose} />
  </form>;
}

// Corrige data e taxa de uma compensação. O que não se explica por elas vai para a conciliação.
export default function CorrectionDialog({ operation, onClose, onSaved }: {
  operation: number; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const { data, failure } = useClearingData({ operation });
  return <Modal open bootstrap manageFocus form size="large" title="Corrigir compensação" onClose={onClose}>
    {failure ? <p role="alert" className="formField__error">{failure}</p> : !data?.deposit ? <p role="status">Carregando...</p>
      : <Editor data={{ ...data, deposit: data.deposit }} operation={operation} onClose={onClose} onSaved={onSaved} />}
  </Modal>;
}
