import Modal from '@/components/Modal/Modal';
import ReverseDialog from '@/app/modules/finance/movements/ReverseDialog';
import type { AccountOption } from '@/app/modules/finance/shared/Finance.types';
import CreditRefundDialog from './CreditRefundDialog';
import PurchaseScheduleDialog from './PurchaseScheduleDialog';
import { billsPath, type ChargeRow } from './CorporateCard.types';
import { usePurchase } from './usePurchase';

export type ChargeAction = 'schedule' | 'refund' | 'reverse-refund' | 'reverse-opening';

function Schedule({ row, onClose, onSaved }: { row: ChargeRow; onClose: () => void; onSaved: () => Promise<unknown> }) {
  const { purchase, failure, load } = usePurchase(row.purchase_id);
  if (purchase) return <PurchaseScheduleDialog purchase={purchase} onClose={onClose} onSaved={async () => { await Promise.all([load(), onSaved()]); }} />;
  return <Modal open bootstrap manageFocus title="Ajustar agenda" onClose={onClose}>
    {failure ? <p role="alert" className="formField__error">{failure}</p> : <p role="status">Carregando...</p>}</Modal>;
}

// Ações de uma parcela ou de um crédito do cartão.
export default function ChargeActionDialog({ row, action, accounts, today, onClose, onSaved }: {
  row: ChargeRow; action: ChargeAction; accounts: AccountOption[]; today: string; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const done = async () => { await onSaved(); onClose(); };
  if (action === 'schedule') return <Schedule row={row} onClose={onClose} onSaved={onSaved} />;
  if (action === 'refund') return <CreditRefundDialog row={row} accounts={accounts} today={today} onClose={onClose} onSaved={done} />;
  if (action === 'reverse-refund') return <ReverseDialog title="Estornar reembolso" action={`${billsPath}/reembolsos/${row.refund_operation_id}/estornar`} onClose={onClose} onSaved={done} />;
  return <ReverseDialog title="Estornar compras anteriores" action={`${billsPath}/cargas/${row.opening_operation_id}/estornar`} onClose={onClose} onSaved={done}>
    <p>Todas as parcelas carregadas junto com esta são estornadas.</p></ReverseDialog>;
}
