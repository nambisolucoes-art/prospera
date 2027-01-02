import { useState, type FormEvent } from 'react';
import { DateField, Field, Select } from '@/components/MainForm/FormFields';
import { MainFormActions } from '@/components/MainForm/MainForm';
import Modal from '@/components/Modal/Modal';
import { useApiForm } from '@/hooks/useApiForm';
import { useApiPage } from '@/hooks/useApiPage';
import { formatCents, toCents } from '@/utils/money';
import AcknowledgeField from '@/app/modules/finance/shared/AcknowledgeField';
import { useSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import { useCheckOptions } from './CheckFields';
import { checkName, checksPath, type CheckOperation, type CheckRow } from './Check.types';
import '@/app/modules/finance/entries/Entries.css';

const operations = {
  deposit: { title: 'Depositar', path: 'depositar', date: 'Data do depósito', account: 'Conta bancária', tone: 'success' },
  clear: { title: 'Compensar', path: 'compensar', date: 'Data da compensação', account: '', tone: 'success' },
  transfer: { title: 'Transferir', path: 'transferir', date: 'Data da transferência', account: 'Conta de destino', tone: 'success' },
  return: { title: 'Devolver', path: 'devolver', date: 'Data da devolução', account: '', tone: 'danger' },
  lose: { title: 'Registrar perda', path: 'extraviar', date: 'Data da perda', account: '', tone: 'danger' },
  reverse: { title: 'Estornar', path: 'estornar', date: '', account: '', tone: 'danger' },
} as const;
const submits: Record<CheckOperation, string> = {
  deposit: 'Depositar', clear: 'Compensar', transfer: 'Transferir', return: 'Devolver', lose: 'Registrar perda', reverse: 'Estornar',
};
const own = (row: CheckRow) => row.kind === 'own';

// O que muda no financeiro, só quando não é óbvio pelo nome da operação.
function effect(operation: CheckOperation, rows: CheckRow[], reopens: boolean) {
  const used = rows.some(({ status }) => status !== 'registered');
  const estorno = rows.every(({ status }) => status !== 'registered')
    ? 'A baixa é estornada, e o título volta a ficar em aberto.'
    : 'Nos cheques já usados, a baixa é estornada, e o título volta a ficar em aberto.';
  if (operation === 'return' && used) return reopens ? estorno : 'O cheque volta para a carteira.';
  if (operation === 'lose' && used) return estorno;
  if (operation === 'reverse') return 'Só a última operação é desfeita. O histórico continua.';
  return '';
}

// Uma operação para um ou vários cheques. Ou todos são gravados, ou nenhum.
export default function CheckOperationDialog({ operation, rows, today, onClose, onSaved }: {
  operation: CheckOperation; rows: CheckRow[]; today: string; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const settings = operations[operation];
  const submission = useSubmissionKey();
  const { props: { auth } } = useApiPage();
  const form = useApiForm({});
  const { errors } = form;
  const { options, failure } = useCheckOptions(settings.account !== '');
  const [account, setAccount] = useState('');
  const [on, setOn] = useState(today);
  const [reference, setReference] = useState('');
  const [reason, setReason] = useState('');
  // Voltar para a carteira só vale para o de terceiro que já saiu dela. Reabrir o título estorna a baixa dele.
  const portfolio = rows.every((row) => !own(row) && ['deposited', 'cleared', 'endorsed'].includes(row.status));
  const reopen = !portfolio || auth.permissions.includes('account.receivables.reverse');
  const [outcome, setOutcome] = useState<'portfolio' | 'reopen'>(portfolio ? 'portfolio' : 'reopen');
  const undoes = operation === 'return' || operation === 'lose' || operation === 'reverse';
  const known = ['effective_on', 'financial_account_id', 'reference', 'reason', 'outcome', 'acknowledged'];
  const refusals = [...new Set(Object.entries(errors).filter(([key]) => !known.includes(key)).map(([, message]) => message))];
  const note = effect(operation, rows, outcome === 'reopen');

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    event.stopPropagation();
    const acknowledged = new FormData(event.currentTarget).get('acknowledged') === '1';
    void form.submit('post', `${checksPath}/${settings.path}`, { afterSave: async () => { await onSaved(); onClose(); } }, {
      checks: rows.map(({ id }) => id), submission_key: submission, acknowledged,
      ...(settings.date ? { effective_on: on } : {}), ...(settings.account ? { financial_account_id: account } : {}),
      ...(operation === 'deposit' || operation === 'clear' ? { reference } : {}), ...(undoes ? { reason } : {}),
      ...(operation === 'return' ? { outcome } : {}),
    });
  }

  return <Modal open bootstrap manageFocus form onClose={onClose}
    title={`${settings.title} ${operation === 'lose' ? (rows.length === 1 ? 'do ' : 'de ') : ''}${rows.length === 1 ? checkName(rows[0]) : `${rows.length} cheques`}`}>
    {failure ? <p role="alert" className="formField__error">{failure}</p> : settings.account && !options ? <p role="status">Carregando...</p>
      : <form className="business-form" noValidate onSubmit={submit}>
        {settings.account && options && <Select label={settings.account} required searchable placeholder="Selecione" value={account} error={errors.financial_account_id}
          options={operation === 'deposit' ? options.bank_accounts : options.cash_accounts} onChange={setAccount} />}
        {operation === 'return' && portfolio && reopen && <Select label="Destino" required value={outcome} error={errors.outcome}
          options={[{ value: 'portfolio', label: 'Voltar para a carteira' }, { value: 'reopen', label: 'Reabrir o título' }]}
          onChange={(next) => setOutcome(next as 'portfolio' | 'reopen')} />}
        {settings.date && <DateField label={settings.date} required max={today} value={on} error={errors.effective_on} onChange={setOn} />}
        {(operation === 'deposit' || operation === 'clear') && <Field label="Referência" maxLength={60} value={reference} error={errors.reference}
          onChange={({ target }) => setReference(target.value)} />}
        {undoes && <Field label="Motivo" required maxLength={500} value={reason} error={errors.reason} onChange={({ target }) => setReason(target.value)} />}
        {note && <p className="formField__hint business-form__control-start">{note}</p>}
        <dl className="entry-summary" aria-label="Total da operação">
          <div><dt>Cheques</dt><dd>{rows.length}</dd></div>
          <div><dt>Total</dt><dd>{formatCents(rows.reduce((total, { amount }) => total + toCents(amount), 0))}</dd></div>
        </dl>
        <AcknowledgeField errors={errors} />
        {refusals.map((message) => <p key={message} className="formField__error" role="alert">{message}</p>)}
        <MainFormActions inline processing={form.processing} submit={submits[operation]} tone={settings.tone} onCancel={onClose} />
      </form>}
  </Modal>;
}
