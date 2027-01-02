import { useState } from 'react';
import { Select } from '@/components/MainForm/FormFields';
import Modal from '@/components/Modal/Modal';
import { formatDate } from '@/utils/businessDates';
import { formatMoney } from '@/utils/money';
import ReverseDialog from '@/app/modules/finance/movements/ReverseDialog';
import type { AccountOption } from '@/app/modules/finance/shared/Finance.types';
import PayBillsDialog from './PayBillsDialog';
import { billsPath, type BillDetails } from './CorporateCard.types';
import { useBill } from './useBill';

const titles = { pay: 'Pagar fatura', payment: 'Estornar pagamento', reopen: 'Desfazer fechamento' } as const;
export type BillAction = keyof typeof titles;

function PaymentReversal({ bill, onClose, onSaved }: { bill: BillDetails; onClose: () => void; onSaved: () => Promise<void> }) {
  const payments = bill.payments.filter(({ reversal }) => !reversal);
  const [chosen, setChosen] = useState(payments.length === 1 ? String(payments[0].operation_id) : '');
  const payment = payments.find(({ operation_id }) => String(operation_id) === chosen);
  return <ReverseDialog title={titles.payment} action={`${billsPath}/pagamentos/${chosen}/estornar`} submitDisabled={!payment} onClose={onClose} onSaved={onSaved}>
    <Select label="Pagamento" required value={chosen} onChange={setChosen} options={[...(payments.length === 1 ? [] : [{ value: '', label: 'Selecione' }]),
      ...payments.map((row) => ({ value: String(row.operation_id), label: `${formatDate(row.effective_on)}, ${formatMoney(row.outflow)}, ${row.account}` }))]} />
    {/* A mesma saída pode ter pagado outras faturas, que esta pessoa não marcou. */}
    {payment && payment.bills > 1 && <p className="formField__hint business-form__control-start entry-hint">Esta saída pagou {payment.bills} faturas, e todas voltam a dever.</p>}
  </ReverseDialog>;
}

// Ações de uma fatura: pagar, estornar um pagamento e desfazer o fechamento.
export default function BillActionDialog({ id, action, accounts, today, onClose, onSaved }: {
  id: number; action: BillAction; accounts: AccountOption[]; today: string; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const { bill, failure } = useBill(id);
  const done = async () => { await onSaved(); onClose(); };
  if (!bill) return <Modal open bootstrap manageFocus title={titles[action]} onClose={onClose}>
    {failure ? <p role="alert" className="formField__error">{failure}</p> : <p role="status">Carregando...</p>}</Modal>;
  if (action === 'pay') return <PayBillsDialog bills={[bill]} accounts={accounts} account={bill.payment_account_id} today={today} onClose={onClose} onSaved={onSaved} />;
  if (action === 'payment') return <PaymentReversal bill={bill} onClose={onClose} onSaved={done} />;
  return <ReverseDialog title={`${titles.reopen}, fatura ${bill.reference}`} submit="Desfazer" reasonLabel="Motivo" action={`${billsPath}/faturas/${id}/desfazer`} onClose={onClose} onSaved={done} />;
}
