import Modal from '@/components/Modal/Modal';
import ReverseDialog from '@/app/modules/finance/movements/ReverseDialog';
import { formatMoney, toCents } from '@/utils/money';
import { billsPath } from './CorporateCard.types';
import { useBill } from './useBill';

// Desfaz o faturamento inteiro: o pagamento é estornado, o título é cancelado, e as compras voltam a ficar em aberto.
export default function UndoInvoiceDialog({ id, onClose, onSaved }: { id: number; onClose: () => void; onSaved: () => Promise<unknown> }) {
  const { bill, failure } = useBill(id);
  if (!bill) return <Modal open bootstrap manageFocus title="Desfazer faturamento" onClose={onClose}>
    {failure ? <p role="alert" className="formField__error">{failure}</p> : <p role="status">Carregando...</p>}</Modal>;
  const extras = bill.entry ? toCents(bill.entry.extras) : 0;
  const payments = bill.payments.filter(({ reversal }) => !reversal);
  return <ReverseDialog title={`Desfazer faturamento, fatura ${bill.reference}`} submit="Desfazer" reasonLabel="Motivo" action={`${billsPath}/faturas/${id}/desfazer`}
    onClose={onClose} onSaved={async () => { await onSaved(); onClose(); }}>
    <p>{payments.length > 0 ? 'O pagamento é estornado, e as compras voltam a ficar em aberto.' : 'As compras voltam a ficar em aberto.'}
      {payments.some(({ bills }) => bills > 1) && ' O mesmo pagamento cobriu outra fatura, que volta a ter valor em aberto.'}</p>
    {bill.entry && <p>O lançamento {bill.entry.number} de Contas a pagar é cancelado e continua no histórico.</p>}
    {bill.entry && extras > 0 && <>
      <p><strong>Ele também tem {formatMoney(bill.entry.extras)} em itens incluídos depois do faturamento, que serão cancelados junto.</strong></p>
      <input type="hidden" name="extras" value={bill.entry.extras} />
    </>}
  </ReverseDialog>;
}
