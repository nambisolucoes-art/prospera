import Link from '@/components/AppLink/AppLink';
import FactList from '@/components/FactList/FactList';
import Modal from '@/components/Modal/Modal';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { formatDate } from '@/utils/businessDates';
import { formatMoney } from '@/utils/money';
import PurchaseCharges from './PurchaseCharges';
import { chargeLabel, creditValue, type ChargeRow } from './CorporateCard.types';
import { usePurchase } from './usePurchase';

// Parcela ou crédito do cartão, com a compra inteira. Só informa: as ações ficam na listagem.
export default function ChargeDialog({ row, onClose }: { row: ChargeRow & { purchase_id: number }; onClose: () => void }) {
  const resolve = useContextUrl();
  const { props: { auth } } = useApiPage();
  const { purchase, failure } = usePurchase(row.purchase_id);
  // A agenda pode ter mudado depois que a lista abriu: vale o que acabou de chegar.
  const current = purchase && [...purchase.charges, ...purchase.credits].find(({ id }) => id === row.id);
  const status = chargeLabel(current?.status ?? row.status, row.credit);
  return <Modal open bootstrap manageFocus size="large" title={row.credit ? 'Crédito no cartão' : 'Compra no cartão'} onClose={onClose}>
    <FactList facts={[
      ['Situação', <TableLabel tone={status[1]}>{status[0]}</TableLabel>], ['Cartão', row.card], ['Fornecedor', row.supplier],
      [row.credit ? 'Crédito em' : 'Compra em', formatDate(row.purchased_on)], ['Recibo', row.receipt],
      ['Valor', row.credit ? `${formatMoney(creditValue(row))} a favor da empresa` : purchase && `${formatMoney(purchase.total)} em ${row.installments}x`],
      ['Lançamento', row.entry_number && (row.installment_id && auth.permissions.includes('account.payables.view')
        ? <Link href={resolve(`@/financeiro/contas-a-pagar?status=all&parcela=${row.installment_id}`)}>{row.entry_number}</Link> : row.entry_number)],
      ['Fatura', row.bill], ['Origem', row.opening_operation_id && 'Compra anterior ao sistema'],
    ]} />
    {failure && <p role="alert" className="formField__error">{failure}</p>}
    {!purchase && !failure && <p role="status">Carregando...</p>}
    {purchase && <PurchaseCharges listed purchase={purchase} />}
  </Modal>;
}
