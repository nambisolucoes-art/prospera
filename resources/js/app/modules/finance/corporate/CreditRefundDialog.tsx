import { useState } from 'react';
import { DateField, Field, MoneyField, Select } from '@/components/MainForm/FormFields';
import MainForm, { MainFormActions } from '@/components/MainForm/MainForm';
import Modal from '@/components/Modal/Modal';
import AcknowledgeField from '@/app/modules/finance/shared/AcknowledgeField';
import { useSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import type { AccountOption } from '@/app/modules/finance/shared/Finance.types';
import { formatMoney } from '@/utils/money';
import { billsPath, creditValue, type ChargeRow } from './CorporateCard.types';

// O emissor devolveu em dinheiro um crédito que ainda não entrou em fatura.
export default function CreditRefundDialog({ row, accounts, today, onClose, onSaved }: {
  row: ChargeRow; accounts: AccountOption[]; today: string; onClose: () => void; onSaved: () => Promise<void>;
}) {
  const submission = useSubmissionKey();
  const [on, setOn] = useState(today);
  const [amount, setAmount] = useState(creditValue(row));
  return <Modal open bootstrap manageFocus form title="Receber reembolso do cartão" onClose={onClose}>
    <MainForm action={`${billsPath}/creditos/${row.id}/reembolso`} options={{ preserveScroll: true, afterSave: onSaved }}>
      {({ errors, processing }) => <>
        <p className="entry-dialog__subject">{row.card}, crédito de {formatMoney(creditValue(row))}{row.supplier && `, ${row.supplier}`}</p>
        <input type="hidden" name="submission_key" value={submission} />
        <DateField label="Data do recebimento" name="effective_on" required min={row.purchased_on} max={today} value={on} onChange={setOn} error={errors.effective_on} />
        <Select label="Caixa ou banco" name="financial_account_id" required searchable defaultValue={accounts.length === 1 ? accounts[0].value : ''}
          error={errors.financial_account_id} options={[{ value: '', label: 'Selecione' }, ...accounts]} />
        <MoneyField label="Valor recebido" name="amount" required value={amount} onValueChange={setAmount} error={errors.amount} />
        <p className="formField__hint business-form__control-start entry-hint">O que não foi reembolsado continua como crédito para a próxima fatura.</p>
        <Field label="Referência" name="reference" maxLength={60} error={errors.reference} />
        <AcknowledgeField errors={errors} />
        {errors._form && <p role="alert" className="formField__error">{errors._form}</p>}
        <MainFormActions inline processing={processing} onCancel={onClose} />
      </>}
    </MainForm>
  </Modal>;
}
