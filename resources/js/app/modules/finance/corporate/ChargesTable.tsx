import { formatDate } from '@/utils/businessDates';
import { formatMoney, toCents } from '@/utils/money';
import FormTable from '@/components/FormTable/FormTable';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useMediaQuery } from '@/hooks/useMediaQuery';
import type { ReactNode } from 'react';
import { chargeLabel, type PurchaseCharge } from './CorporateCard.types';

// Parcelas e créditos de uma compra no cartão da empresa.
export default function ChargesTable({ title, charges, credit = false, action, aside }: {
  title: string; charges: PurchaseCharge[]; credit?: boolean; action?: (charge: PurchaseCharge) => ReactNode; aside?: ReactNode;
}) {
  const acts = Boolean(action);
  // Na menor largura, a situação vai para baixo do vencimento.
  const narrow = useMediaQuery('(max-width: 420px)');
  const status = (row: PurchaseCharge) => <><TableLabel tone={chargeLabel(row.status, credit)[1]}>{chargeLabel(row.status, credit)[0]}</TableLabel>
    {row.bill && <small className="entry-marks">Fatura {row.bill}</small>}</>;
  return <FormTable label={title} title={title} aside={aside} columnCount={(acts ? 6 : 5) - (narrow ? 1 : 0)} header={<>
    <th scope="col">{credit ? 'Crédito' : 'Parcela'}</th><th scope="col" className="entry-cell--wide">Fecha em</th><th scope="col">Vence em</th>
    <th scope="col" className="entry-cell--end">Valor</th>{!narrow && <th scope="col">Situação</th>}{acts && <th scope="col" className="entry-cell--actions">Ações</th>}
  </>}>{charges.map((row) => <tr key={row.id}>
    <td>{row.sequence}</td><td className="entry-cell--wide">{formatDate(row.closing_on)}</td><td><span className="text-nowrap">{formatDate(row.due_on)}</span>{narrow && <> {status(row)}</>}</td>
    <td className="entry-cell--end">{formatMoney(row.amount)}{toCents(row.cancelled) > 0 && <small className="entry-marks">Cancelado {formatMoney(row.cancelled)}</small>}</td>
    {!narrow && <td>{status(row)}</td>}
    {acts && <td className="entry-cell--actions">{action?.(row)}</td>}
  </tr>)}</FormTable>;
}
