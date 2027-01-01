import { useCallback, useEffect, useState } from 'react';
import Link from '@/components/AppLink/AppLink';
import Button from '@/components/Button/Button';
import FactList from '@/components/FactList/FactList';
import FormTable from '@/components/FormTable/FormTable';
import Modal from '@/components/Modal/Modal';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import { formatDate, formatTimestamp } from '@/utils/businessDates';
import { formatCents, formatMoney, toCents } from '@/utils/money';
import ReverseDialog from '@/app/modules/finance/movements/ReverseDialog';
import type { AccountOption } from '@/app/modules/finance/shared/Finance.types';
import PayBillsDialog from './PayBillsDialog';
import { billsPath, billStatuses, chargeStatuses, type BillDetails, type BillPayment } from './CorporateCard.types';
import '@/app/modules/finance/entries/Entries.css';
import '@/app/modules/finance/cards/Cards.css';

type Mode = { kind: 'view' } | { kind: 'pay' } | { kind: 'reopen' } | { kind: 'reverse'; payment: BillPayment };

// Composição da fatura, pagamentos e desfazer fechamento. Serve à listagem, ao extrato e a Contas a pagar.
export default function BillDialog({ id, paying = false, accounts, today, onClose, onSaved }: {
  // Abre direto no pagamento.
  id: number; paying?: boolean; accounts: AccountOption[]; today: string; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const resolve = useContextUrl();
  const { props: { auth } } = useApiPage();
  const writable = auth.inspection_mode !== 'read-only';
  const can = (ability: string) => writable && auth.permissions.includes(`account.card-bills.${ability}`);
  const [bill, setBill] = useState<BillDetails>();
  const [failure, setFailure] = useState('');
  const [mode, setMode] = useState<Mode>({ kind: paying ? 'pay' : 'view' });
  const load = useCallback((signal?: AbortSignal) => apiRequest<BillDetails>(resolve(`${billsPath}/faturas/${id}`), { signal })
    .then(setBill, (error: Error) => { if (!signal?.aborted) setFailure(error.message); }), [id, resolve]);
  useEffect(() => {
    const request = new AbortController();
    void load(request.signal);
    return () => request.abort();
  }, [load]);
  const back = () => setMode({ kind: 'view' });
  const saved = async () => { await Promise.all([load(), onSaved()]); back(); };

  if (bill && mode.kind === 'pay') return <PayBillsDialog bills={[bill]} accounts={accounts} account={bill.payment_account_id} today={today} onClose={back} onSaved={saved} />;
  if (bill && mode.kind === 'reopen') return <ReverseDialog title={`Desfazer fatura ${bill.reference}`} submit="Desfazer" action={`${billsPath}/faturas/${id}/desfazer`} onClose={back} onSaved={saved}>
    <p>As {bill.items} parcelas voltam a faturar, e a fatura continua no histórico como desfeita. Nenhum dinheiro se move.</p></ReverseDialog>;
  if (mode.kind === 'reverse') return <ReverseDialog title={`Estornar pagamento ${mode.payment.number}`} action={`${billsPath}/pagamentos/${mode.payment.operation_id}/estornar`}
    onClose={back} onSaved={saved}>
    <p>{formatMoney(mode.payment.outflow)} voltam para {mode.payment.account}{mode.payment.bills > 1 ? `, e as ${mode.payment.bills} faturas pagas nesta saída voltam a dever` : ', e a fatura volta a dever'}.
      A operação continua no histórico.</p></ReverseDialog>;

  const active = bill?.payments.filter(({ reversal }) => !reversal) ?? [];
  const difference = bill?.printed_total ? toCents(bill.printed_total) - toCents(bill.total) : 0;
  return <Modal open bootstrap manageFocus size="large" title={bill ? `Fatura ${bill.reference}, ${bill.card}` : 'Fatura'} onClose={onClose} footer={<>
    <Button tone="white" onClick={onClose}>Fechar</Button>
    {bill && !bill.reopened && can('reopen') && <Button tone="danger" disabled={active.length > 0} title={active.length ? 'Estorne os pagamentos antes.' : undefined}
      onClick={() => setMode({ kind: 'reopen' })}>Desfazer fechamento</Button>}
    {bill && !bill.reopened && toCents(bill.open) > 0 && can('pay') && <Button tone="primary" onClick={() => setMode({ kind: 'pay' })}>Pagar</Button>}
  </>}>
    {failure && <p role="alert" className="formField__error">{failure}</p>}
    {!bill && !failure && <p role="status">Carregando...</p>}
    {bill && <>
      <FactList facts={[
        ['Situação', <TableLabel tone={bill.overdue ? 'danger' : billStatuses[bill.status][1]}>{bill.overdue ? 'Vencida' : billStatuses[bill.status][0]}</TableLabel>],
        ['Descrição', bill.description], ['Fechamento', formatDate(bill.closed_on)], ['Vencimento', formatDate(bill.due_on)],
        ['Total', formatMoney(bill.total)], ['Pago', toCents(bill.paid) > 0 && formatMoney(bill.paid)], ['Falta pagar', !bill.reopened && formatMoney(bill.open)],
        ['Total do banco', bill.printed_total && `${formatMoney(bill.printed_total)}${difference !== 0 ? `, diferença de ${formatCents(difference)}` : ', confere'}`],
        ['Fechada por', `${bill.user}, ${formatTimestamp(bill.registered_at)}`],
        ['Desfeita', bill.reopened && `${bill.reopened.by}, ${formatTimestamp(bill.reopened.at)}. Motivo: ${bill.reopened.reason}`],
      ]} />
      <FormTable label="Parcelas da fatura" title="Compras e créditos" columnCount={5} header={<>
        <th scope="col" className="entry-cell--wide">Data</th><th scope="col" className="deposit-item">Fornecedor</th><th scope="col" className="entry-cell--wide">Parcela</th>
        <th scope="col" className="entry-cell--wide">Recibo</th><th scope="col" className="entry-cell--end">Valor</th>
      </>}>{bill.charges.map((row) => <tr key={row.id}>
        <td className="entry-cell--wide">{formatDate(row.purchased_on)}</td>
        <td>{row.entry_number && row.installment_id && auth.permissions.includes('account.payables.view')
          ? <Link href={resolve(`@/financeiro/contas-a-pagar?status=all&parcela=${row.installment_id}`)}>{row.supplier}</Link> : row.supplier}
          <small className="entry-marks">{[row.credit && 'Crédito', row.entry_number && `Lançamento ${row.entry_number}`, bill.reopened && `Hoje: ${chargeStatuses[row.status][0]}`].filter(Boolean).join(', ')}</small></td>
        <td className="entry-cell--wide">{row.credit ? '' : `${row.sequence}/${row.installments}`}</td><td className="entry-cell--wide">{row.receipt}</td>
        <td className="entry-cell--end">{formatMoney(row.amount)}</td>
      </tr>)}</FormTable>
      {bill.payments.length > 0 && <div className="bill-payments"><FormTable label="Pagamentos da fatura" title="Pagamentos" columnCount={4} header={<>
        <th scope="col" className="entry-cell--wide">Data</th><th scope="col" className="deposit-item">Conta</th><th scope="col" className="entry-cell--end">Valor</th><th scope="col" className="entry-cell--actions">Ações</th>
      </>}>{bill.payments.map((row) => <tr key={row.operation_id} className={row.reversal ? 'entry-row--reversed' : undefined}>
        <td className="entry-cell--wide">{formatDate(row.effective_on)}</td>
        <td>{row.account}<small className="entry-marks"><span className="text-nowrap">{formatDate(row.effective_on)},</span> {[`operação ${row.number}`, row.bills > 1 && `saída de ${formatMoney(row.outflow)} para ${row.bills} faturas`, row.reference && `referência ${row.reference}`,
          row.notes, row.user, row.reversal && `estornado por ${row.reversal.by}: ${row.reversal.reason}`].filter(Boolean).join(', ')}</small></td>
        <td className="entry-cell--end">{formatMoney(row.amount)}</td>
        <td className="entry-cell--actions">{!row.reversal && can('reverse') && <Button tone="danger" iconOnly leftIconClass="fa fa-undo" title="Estornar" aria-haspopup="dialog"
          aria-label={`Estornar pagamento ${row.number}`} onClick={() => setMode({ kind: 'reverse', payment: row })} />}{row.reversal && <TableLabel tone="danger">Estornado</TableLabel>}</td>
      </tr>)}</FormTable></div>}
    </>}
  </Modal>;
}
