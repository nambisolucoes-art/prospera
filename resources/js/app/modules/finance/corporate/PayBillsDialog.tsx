import { useState, type FormEvent } from 'react';
import { DateField, Field, MoneyField, Select } from '@/components/MainForm/FormFields';
import { MainFormActions } from '@/components/MainForm/MainForm';
import Modal from '@/components/Modal/Modal';
import { useApiForm } from '@/hooks/useApiForm';
import { formatDate } from '@/utils/businessDates';
import { formatCents, formatMoney, toCents } from '@/utils/money';
import AcknowledgeField from '@/app/modules/finance/shared/AcknowledgeField';
import { useAccountBalance } from '@/app/modules/finance/shared/useAccountBalance';
import { useSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import type { AccountOption } from '@/app/modules/finance/shared/Finance.types';
import { billsPath, type BillRow } from './CorporateCard.types';
import '@/app/modules/finance/cards/Cards.css';

export type BillToPay = Pick<BillRow, 'card' | 'reference' | 'due_on' | 'open' | 'card_id'> & { id: number };

// Uma saída da conta paga uma ou várias faturas, no todo ou em parte.
export default function PayBillsDialog({ bills, accounts, account: suggested, today, onClose, onSaved }: {
  bills: BillToPay[]; accounts: AccountOption[]; account?: string | null; today: string; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const form = useApiForm({});
  const { errors } = form;
  const submission = useSubmissionKey();
  const [account, setAccount] = useState(accounts.some(({ value }) => value === suggested) ? suggested! : accounts.length === 1 ? accounts[0].value : '');
  const [on, setOn] = useState(today);
  const [reference, setReference] = useState('');
  const [notes, setNotes] = useState('');
  const [amounts, setAmounts] = useState<Record<number, string>>(() => Object.fromEntries(bills.map(({ id, open }) => [id, open])));
  const balance = useAccountBalance(account, on);
  const total = bills.reduce((sum, { id }) => sum + toCents(amounts[id]), 0);
  const open = bills.reduce((sum, row) => sum + toCents(row.open), 0);

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    event.stopPropagation();
    const confirmation = Object.fromEntries(new FormData(event.currentTarget));
    void form.submit('post', `${billsPath}/pagamentos`, { afterSave: async () => { await onSaved(); onClose(); } }, {
      financial_account_id: account || null, effective_on: on, reference: reference || null, notes: notes || null, submission_key: submission,
      acknowledged: confirmation.acknowledged === '1', bills: bills.map(({ id }) => ({ id, amount: amounts[id] })),
    });
  }

  return <Modal open bootstrap manageFocus form size="large" title={bills.length === 1 ? 'Pagar fatura' : `Pagar ${bills.length} faturas`} onClose={onClose}>
    <form className="business-form" noValidate onSubmit={submit}>
      <DateField label="Data do pagamento" required max={today} value={on} onChange={setOn} error={errors.effective_on} />
      <Select label="Caixa ou banco" required searchable value={account} error={errors.financial_account_id} onChange={setAccount}
        options={[{ value: '', label: 'Selecione' }, ...accounts]} />
      {balance !== null && <p className="formField__hint business-form__control-start entry-hint">Saldo: {formatMoney(balance)}</p>}
      {bills.map((bill, index) => <div key={bill.id}>
        <MoneyField label={bills.length === 1 ? 'Pagar agora' : `${bill.card}, ${bill.reference}`} required value={amounts[bill.id]} error={errors[`bills.${index}.amount`] ?? errors[`bills.${index}.id`]}
          onValueChange={(value) => setAmounts({ ...amounts, [bill.id]: value })} />
        <p className="formField__hint business-form__control-start entry-hint">{bills.length === 1 && `${bill.card}, fatura ${bill.reference}. `}Vence em {formatDate(bill.due_on)}, falta pagar {formatMoney(bill.open)}</p>
      </div>)}
      <Field label="Referência" maxLength={60} value={reference} error={errors.reference} onChange={(event) => setReference(event.target.value)} />
      <Field label="Observações" maxLength={500} value={notes} error={errors.notes} onChange={(event) => setNotes(event.target.value)} />
      <dl className="entry-summary" aria-live="polite">
        <div><dt>Sai da conta</dt><dd>{formatCents(total)}</dd></div>
        <div><dt>Continua em aberto</dt><dd>{formatCents(Math.max(0, open - total))}</dd></div>
      </dl>
      <AcknowledgeField errors={errors} />
      {(errors.bills ?? errors._form) && <p role="alert" className="formField__error">{errors.bills ?? errors._form}</p>}
      <MainFormActions inline processing={form.processing} onCancel={onClose} submit="Pagar" />
    </form>
  </Modal>;
}
