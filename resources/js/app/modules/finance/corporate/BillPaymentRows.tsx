import { useEffect, useMemo, useState } from 'react';
import MainTableBranch from '@/components/MainTable/MainTableBranch';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatMoney } from '@/utils/money';
import { billsPath } from './CorporateCard.types';

type Row = { id: number; card: string; reference: string; due_on: string; amount: string };

// Faturas pagas por uma saída da conta, abertas abaixo da linha do extrato.
export default function BillPaymentRows({ operation, open, onBill }: { operation: number; open: boolean; onBill: (id: number) => void }) {
  const resolve = useContextUrl();
  const [bills, setBills] = useState<Row[]>();
  const [failure, setFailure] = useState('');
  const pending = open && !bills;
  useEffect(() => {
    if (!pending) return;
    const request = new AbortController();
    apiRequest<{ bills: Row[] }>(resolve(`${billsPath}/pagamentos/${operation}`), { signal: request.signal })
      .then((result) => { setFailure(''); setBills(result.bills); }, (error: Error) => { if (!request.signal.aborted) setFailure(error.message); });
    return () => request.abort();
  }, [operation, pending, resolve]);
  const branch = useMemo(() => open ? { rows: bills ?? [], footer: bills ? undefined : failure || 'Carregando faturas.' } : undefined, [bills, failure, open]);
  const cell = (content: React.ReactNode) => <div className="business-list__branch-cell"><div className="business-list__branch-inner">{content}</div></div>;
  return <MainTableBranch branch={branch} columnCount={4} rowKey={(row) => row.id} renderCells={(row) => <>
    <td>{cell('')}</td>
    <td>{cell(<><button type="button" className="statement__origin" aria-haspopup="dialog" onClick={() => onBill(row.id)}>Fatura {row.reference}</button> {row.card}, vence em {formatDate(row.due_on)}</>)}</td>
    <td className="statement__amount">{cell(formatMoney(row.amount))}</td><td className="statement__amount">{cell('')}</td>
  </>} />;
}
