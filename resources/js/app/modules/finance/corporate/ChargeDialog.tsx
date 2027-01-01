import { useCallback, useEffect, useState } from 'react';
import Link from '@/components/AppLink/AppLink';
import Button from '@/components/Button/Button';
import FactList from '@/components/FactList/FactList';
import Modal from '@/components/Modal/Modal';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatMoney } from '@/utils/money';
import ReverseDialog from '@/app/modules/finance/movements/ReverseDialog';
import type { AccountOption } from '@/app/modules/finance/shared/Finance.types';
import CreditRefundDialog from './CreditRefundDialog';
import PurchaseCharges from './PurchaseCharges';
import { billsPath, chargeLabel, type BillAbilities, type ChargeRow, type CorporatePurchase } from './CorporateCard.types';

// Parcela ou crédito do cartão, com a compra inteira e as ações que ainda cabem.
export default function ChargeDialog({ row, accounts, today, abilities, writable, onBill, onClose, onSaved }: {
  row: ChargeRow; accounts: AccountOption[]; today: string; abilities: BillAbilities; writable: boolean;
  onBill: (id: number) => void; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const resolve = useContextUrl();
  const { props: { auth } } = useApiPage();
  const [purchase, setPurchase] = useState<CorporatePurchase>();
  const [failure, setFailure] = useState('');
  const [mode, setMode] = useState<'view' | 'refund' | 'reverse-refund' | 'reverse-opening'>('view');
  const load = useCallback((signal?: AbortSignal) => apiRequest<CorporatePurchase>(resolve(`${billsPath}/compras/${row.purchase_id}`), { signal })
    .then(setPurchase, (error: Error) => { if (!signal?.aborted) setFailure(error.message); }), [resolve, row.purchase_id]);
  useEffect(() => {
    const request = new AbortController();
    void load(request.signal);
    return () => request.abort();
  }, [load]);
  const done = async () => { await onSaved(); onClose(); };
  const back = () => setMode('view');

  if (mode === 'refund') return <CreditRefundDialog row={row} accounts={accounts} today={today} onClose={back} onSaved={done} />;
  if (mode === 'reverse-refund') return <ReverseDialog title="Estornar reembolso" action={`${billsPath}/reembolsos/${row.refund_operation_id}/estornar`} onClose={back} onSaved={done}>
    <p>{formatMoney(row.original)} saem da conta, e o crédito volta a ficar disponível para a próxima fatura.</p></ReverseDialog>;
  if (mode === 'reverse-opening') return <ReverseDialog title="Estornar compras anteriores" action={`${billsPath}/cargas/${row.opening_operation_id}/estornar`} onClose={back} onSaved={done}>
    <p>Todas as parcelas carregadas junto com esta deixam de ser devidas. Use só para erro de registro.</p></ReverseDialog>;

  // A agenda pode ter mudado nesta janela: vale o que acabou de chegar.
  const current = purchase && [...purchase.charges, ...purchase.credits].find(({ id }) => id === row.id);
  const status = chargeLabel(current?.status ?? row.status, row.credit);
  return <Modal open bootstrap manageFocus size="large" title={row.credit ? 'Crédito no cartão' : 'Compra no cartão'} onClose={onClose} footer={<>
    <Button tone="white" onClick={onClose}>Fechar</Button>
    {row.bill_id && <Button tone="white" onClick={() => onBill(row.bill_id!)}>Ver fatura {row.bill}</Button>}
    {writable && row.credit && row.open && abilities.refund_credit && <Button tone="primary" onClick={() => setMode('refund')}>Receber reembolso</Button>}
    {writable && row.refund_operation_id && abilities.reverse && <Button tone="danger" onClick={() => setMode('reverse-refund')}>Estornar reembolso</Button>}
    {writable && row.opening_operation_id && row.status !== 'cancelled' && !row.credit && abilities.import && <Button tone="danger" onClick={() => setMode('reverse-opening')}>Estornar carga</Button>}
  </>}>
    <FactList facts={[
      ['Situação', <TableLabel tone={status[1]}>{status[0]}</TableLabel>], ['Cartão', row.card], ['Fornecedor', row.supplier],
      [row.credit ? 'Crédito em' : 'Compra em', formatDate(row.purchased_on)], ['Recibo', row.receipt],
      ['Valor', row.credit ? `${formatMoney(row.original)} a favor da empresa` : purchase && `${formatMoney(purchase.total)} em ${row.installments}x`],
      ['Lançamento', row.entry_number && (row.installment_id && auth.permissions.includes('account.payables.view')
        ? <Link href={resolve(`@/financeiro/contas-a-pagar?status=all&parcela=${row.installment_id}`)}>{row.entry_number}</Link> : row.entry_number)],
      ['Origem', row.opening_operation_id && 'Compra anterior ao sistema'],
    ]} />
    {failure && <p role="alert" className="formField__error">{failure}</p>}
    {!purchase && !failure && <p role="status">Carregando...</p>}
    {purchase && <PurchaseCharges listed purchase={purchase} writable={writable} onSaved={async () => { await Promise.all([load(), onSaved()]); }} />}
  </Modal>;
}
