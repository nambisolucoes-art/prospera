import { useEffect, useState } from 'react';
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
import { formatMoney, toCents } from '@/utils/money';
import ReverseDialog from '@/app/modules/finance/movements/ReverseDialog';
import { receivableName, receivableOrigin, receivablesPath, type Deposit } from './CardClearing.types';
import ClearingDialog from './ClearingDialog';
import './Cards.css';

// Composição de um depósito da operadora, com correção e estorno. Serve ao extrato, à ficha e à listagem.
export default function DepositDialog({ operation, onClose, onSaved }: {
  operation: number; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const resolve = useContextUrl();
  const { props: { auth } } = useApiPage();
  const can = (ability: string) => auth.permissions.includes(`account.${ability}`);
  const [deposit, setDeposit] = useState<Deposit>();
  const [failure, setFailure] = useState('');
  const [mode, setMode] = useState<'view' | 'correct' | 'reverse'>('view');
  useEffect(() => {
    const request = new AbortController();
    apiRequest<Deposit>(resolve(`${receivablesPath}/depositos/${operation}`), { signal: request.signal })
      .then(setDeposit, (error: Error) => { if (!request.signal.aborted) setFailure(error.message); });
    return () => request.abort();
  }, [operation, resolve]);
  const saved = async () => { await onSaved(); onClose(); };
  const writable = auth.inspection_mode !== 'read-only' && deposit && !deposit.reversal && can('card-receivables.reverse');
  const payable = (number: number, installment: number) => can('payables.view')
    ? <Link href={resolve(`@/financeiro/contas-a-pagar?status=all&parcela=${installment}`)}>lançamento {number}</Link> : `lançamento ${number}`;

  if (mode === 'correct') return <ClearingDialog selection={{ correct: operation }} onClose={() => setMode('view')} onSaved={saved} />;
  if (mode === 'reverse' && deposit) return <ReverseDialog title={`Estornar depósito ${deposit.number}`}
    action={`${receivablesPath}/depositos/${operation}/estornar`} onClose={() => setMode('view')} onSaved={saved}>
    <p>{formatMoney(deposit.deposited)} de {formatDate(deposit.date)}. Os repasses voltam a ficar a receber, a taxa é cancelada, e a operação
      continua no histórico.</p>
  </ReverseDialog>;

  return <Modal open bootstrap manageFocus size="large" title={deposit ? `Depósito ${deposit.number}` : 'Depósito'} onClose={onClose}
    footer={<><Button tone="white" onClick={onClose}>Fechar</Button>
      {writable && can('card-receivables.clear') && <Button tone="primary" onClick={() => setMode('correct')}>Corrigir</Button>}
      {writable && <Button tone="danger" onClick={() => setMode('reverse')}>Estornar</Button>}</>}>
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
      <FormTable label="Repasses do depósito" title="Repasses" columnCount={6} header={<>
        <th scope="col" className="deposit-item">Repasse</th><th scope="col" className="entry-cell--end entry-cell--wide">Bruto</th>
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
