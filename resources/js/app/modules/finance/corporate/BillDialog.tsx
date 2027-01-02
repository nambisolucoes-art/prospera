import Link from '@/components/AppLink/AppLink';
import FactList from '@/components/FactList/FactList';
import FormTable from '@/components/FormTable/FormTable';
import Modal from '@/components/Modal/Modal';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { formatDate, formatTimestamp } from '@/utils/businessDates';
import { formatCents, formatMoney, toCents } from '@/utils/money';
import DueDate from '@/app/modules/finance/shared/DueDate';
import { billStatuses, chargeStatuses } from './CorporateCard.types';
import { useBill } from './useBill';
import '@/app/modules/finance/entries/Entries.css';
import '@/app/modules/finance/cards/Cards.css';

// Composição e pagamentos da fatura. Só informa: pagar, estornar e desfazer ficam em Cartões a pagar.
export default function BillDialog({ id, onClose }: { id: number; onClose: () => void }) {
  const resolve = useContextUrl();
  const { props: { auth } } = useApiPage();
  const { bill, failure } = useBill(id);
  const difference = bill?.printed_total ? toCents(bill.printed_total) - toCents(bill.total) : 0;
  return <Modal open bootstrap manageFocus size="large" title={bill ? `Fatura ${bill.reference}, ${bill.card}` : 'Fatura'} onClose={onClose}>
    {failure && <p role="alert" className="formField__error">{failure}</p>}
    {!bill && !failure && <p role="status">Carregando...</p>}
    {bill && <>
      <FactList facts={[
        ['Situação', <TableLabel tone={billStatuses[bill.status][1]}>{billStatuses[bill.status][0]}</TableLabel>],
        ['Descrição', bill.description], ['Lançamento', bill.entry && (auth.permissions.includes('account.payables.view')
          ? <Link href={resolve(`@/financeiro/contas-a-pagar?parcela=${bill.entry.installment_id}`)}>{bill.entry.number}</Link> : bill.entry.number)], ['Fechamento', formatDate(bill.closed_on)], ['Vencimento', <DueDate on={bill.due_on} late={bill.overdue} />],
        ['Total', formatMoney(bill.total)], ['Pago', toCents(bill.paid) > 0 && formatMoney(bill.paid)], ['Falta pagar', !bill.reopened && formatMoney(bill.open)],
        ['Total do banco', bill.printed_total && `${formatMoney(bill.printed_total)}${difference !== 0 ? `, diferença de ${formatCents(difference)}` : ', confere'}`],
        ['Faturada por', `${bill.user}, ${formatTimestamp(bill.registered_at)}`],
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
        <th scope="col" className="entry-cell--wide">Data</th><th scope="col" className="deposit-item">Conta</th><th scope="col" className="entry-cell--end">Valor</th><th scope="col">Situação</th>
      </>}>{bill.payments.map((row) => <tr key={row.operation_id} className={row.reversal ? 'entry-row--reversed' : undefined}>
        <td className="entry-cell--wide">{formatDate(row.effective_on)}</td>
        <td>{row.account}<small className="entry-marks"><span className="text-nowrap">{formatDate(row.effective_on)},</span> {[`operação ${row.number}`, row.bills > 1 && `saída de ${formatMoney(row.outflow)} para ${row.bills} faturas`, row.reference && `referência ${row.reference}`,
          row.notes, row.user, row.reversal && `estornado por ${row.reversal.by}: ${row.reversal.reason}`].filter(Boolean).join(', ')}</small></td>
        <td className="entry-cell--end">{formatMoney(row.amount)}</td>
        <td><TableLabel tone={row.reversal ? 'danger' : 'success'}>{row.reversal ? 'Estornado' : 'Registrado'}</TableLabel></td>
      </tr>)}</FormTable></div>}
    </>}
  </Modal>;
}
