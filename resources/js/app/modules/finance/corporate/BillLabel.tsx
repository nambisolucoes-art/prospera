import TableLabel from '@/components/TableLabel/TableLabel';
import { billStatuses, type BillRow } from './CorporateCard.types';

export default function BillLabel({ row }: { row: Pick<BillRow, 'status'> }) {
  return <TableLabel tone={billStatuses[row.status][1]}>{billStatuses[row.status][0]}</TableLabel>;
}
