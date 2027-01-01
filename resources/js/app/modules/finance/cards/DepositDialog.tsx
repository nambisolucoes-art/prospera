import Link from '@/components/AppLink/AppLink';
import FactList from '@/components/FactList/FactList';
import FormTable from '@/components/FormTable/FormTable';
import Modal from '@/components/Modal/Modal';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { formatDate, formatTimestamp } from '@/utils/businessDates';
import { formatMoney, toCents } from '@/utils/money';
import { receivableName, receivableOrigin } from './CardClearing.types';
import { useDeposit } from './useDeposit';
import './Cards.css';

// Composição de um depósito da operadora. Só informa: corrigir e desfazer ficam nas ações de Cartões a receber.
export default function DepositDialog({ operation, onClose }: { operation: number; onClose: () => void }) {
  const resolve = useContextUrl();
  const { props: { auth } } = useApiPage();
  const { deposit, failure } = useDeposit(operation);
  const can = (ability: string) => auth.permissions.includes(`account.${ability}`);
  const payable = (number: number, installment: number) => can('payables.view')
    ? <Link href={resolve(`@/financeiro/contas-a-pagar?status=all&parcela=${installment}`)}>lançamento {number}</Link> : `lançamento ${number}`;

  return <Modal open bootstrap manageFocus size="large" title={deposit ? `Depósito ${deposit.number}` : 'Depósito'} onClose={onClose}>
    {failure && <p role="alert" className="formField__error">{failure}</p>}
    {!deposit && !failure && <p role="status">Carregando...</p>}
    {deposit && <>
      <FactList facts={[
        ['Situação', deposit.reversal ? <TableLabel tone="danger">Estornado</TableLabel> : <TableLabel tone="success">Registrado</TableLabel>],
        ['Operadora', deposit.operator], ['Data', formatDate(deposit.date)], ['Conta', deposit.account], ['Referência', deposit.reference],
        ['Valor bruto', formatMoney(deposit.gross)],
        ['Taxa', toCents(deposit.fee) > 0 && <>{formatMoney(deposit.fee)}{deposit.fee_entry && <>, {payable(deposit.fee_entry.number, deposit.fee_entry.installment_id)}</>}</>],
        ['Taxa prevista', deposit.fee !== deposit.expected_fee && `${formatMoney(deposit.expected_fee)}. Motivo da diferença: ${deposit.fee_reason}`],
        ['Devoluções', deposit.refund_entries.length > 0 && deposit.refund_entries.map((refund, index) => <span key={refund.entry_id}>
          {index > 0 && '; '}{formatMoney(refund.amount)}, {payable(refund.number, refund.installment_id)}</span>)],
        ['Depositado', formatMoney(deposit.deposited)],
        ['Registrado por', `${deposit.user}, ${formatTimestamp(deposit.registered_at)}`],
        ['Correção', [deposit.replaces && `Substitui o depósito ${deposit.replaces}`, deposit.replaced_by && `Substituído pelo ${deposit.replaced_by}`].filter(Boolean).join('. ')],
        ['Estorno', deposit.reversal && `${deposit.reversal.by}, ${formatTimestamp(deposit.reversal.at)}. Motivo: ${deposit.reversal.reason}`],
      ]} />
      <FormTable label="Recebíveis do depósito" title="Recebíveis" columnCount={6} header={<>
        <th scope="col" className="deposit-item">Recebível</th><th scope="col" className="entry-cell--end entry-cell--wide">Bruto</th>
        <th scope="col" className="entry-cell--end entry-cell--wide">Taxa</th><th scope="col" className="entry-cell--end entry-cell--wide">Devolução</th>
        <th scope="col" className="entry-cell--end">Líquido</th><th scope="col" className="entry-cell--end entry-cell--wide">Ficou a receber</th>
      </>}>{deposit.items.map((item) => <tr key={item.receivable_id}>
        <td>{receivableName(item)}<small className="entry-marks">Previsto para {formatDate(item.due_on)}, {item.terminal}, {receivableOrigin(item)}
          {item.nature && `. Ficaram ${formatMoney(item.pending)} a receber: ${item.nature}${item.note ? `, ${item.note}` : ''}`}</small></td>
        <td className="entry-cell--end entry-cell--wide">{formatMoney(item.gross)}</td><td className="entry-cell--end entry-cell--wide">{formatMoney(item.fee)}</td>
        <td className="entry-cell--end entry-cell--wide">{formatMoney(item.refund)}</td><td className="entry-cell--end">{formatMoney(item.net)}</td>
        <td className="entry-cell--end entry-cell--wide">{formatMoney(item.pending)}</td>
      </tr>)}</FormTable>
    </>}
  </Modal>;
}
