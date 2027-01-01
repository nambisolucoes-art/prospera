import FactList from '@/components/FactList/FactList';
import Modal from '@/components/Modal/Modal';
import { formatDate, formatTimestamp } from '@/utils/businessDates';
import { formatMoney } from '@/utils/money';
import type { MovementRow } from './Movement.types';

// Só informa. Corrigir e estornar ficam na coluna Ações da listagem.
export default function MovementDetails({ row, onClose }: { row: MovementRow; onClose: () => void }) {
  const transfer = row.kind === 'transfer';
  return <Modal open bootstrap manageFocus title={`${row.type} ${row.number}`} onClose={onClose}>
    {row.outdated && <p className="formField__hint">Conferência anterior a movimento retroativo.</p>}
    <FactList facts={[
      ['Data', formatDate(row.date)], ['Conta de origem', row.source], [transfer ? 'Conta de destino' : 'Conta', row.target],
      ['Tipo de movimentação', row.direction && (row.direction === 'credit' ? 'Crédito' : 'Débito')],
      ['Valor', formatMoney(row.amount.replace('-', ''))],
      ['Saldo contado', row.counted && formatMoney(row.counted)],
      ['Saldo no sistema', row.computed && formatMoney(row.computed)],
      ['Número do documento', row.document], ['Descrição', row.description], ['Motivo', row.reason],
      ['Registrada por', `${row.user}, em ${formatTimestamp(row.registered_at)}`],
      ['Corrige a operação', row.replaces && String(row.replaces)],
      ['Corrigida pela operação', row.replaced_by && String(row.replaced_by)],
      ['Estornada por', row.reversed && `${row.reversed_by}, em ${formatTimestamp(row.reversed_at)}`],
      ['Motivo do estorno', row.reversal_reason],
    ]} />
  </Modal>;
}
