import TableLabel from '@/components/TableLabel/TableLabel';
import { billStatuses, type BillRow } from './CorporateCard.types';

export default function BillLabel({ row }: { row: Pick<BillRow, 'status' | 'overdue'> }) {
  return <TableLabel tone={row.overdue ? 'danger' : billStatuses[row.status][1]}>{row.overdue ? row.status === 'partial' ? 'Parcial vencida' : 'Vencida'
    : billStatuses[row.status][0]}</TableLabel>;
}
