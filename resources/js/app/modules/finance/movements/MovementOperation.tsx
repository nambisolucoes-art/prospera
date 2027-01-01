import { useState } from 'react';
import Button from '@/components/Button/Button';
import FactList from '@/components/FactList/FactList';
import Modal from '@/components/Modal/Modal';
import { formatDate, formatTimestamp } from '@/utils/businessDates';
import { formatMoney } from '@/utils/money';
import type { AccountOption } from '@/app/modules/finance/shared/Finance.types';
import MovementDialog, { type MovementRow } from './MovementDialog';
import ReverseDialog from './ReverseDialog';

export type MovementAbilities = Record<'balance' | 'transfer' | 'reverse_transfer' | 'opening' | 'reverse_opening'
  | 'adjustment' | 'reverse_adjustment', boolean>;
type Mode = 'view' | 'reverse' | 'correct';
const groups = { transfer: 'transfer', opening_balance: 'opening', adjustment: 'adjustment' } as const;

export const movementReversible = (row: MovementRow, abilities: MovementAbilities) =>
  !row.reversed && abilities[`reverse_${groups[row.kind]}`];
export const movementCorrectable = (row: MovementRow, abilities: MovementAbilities) =>
  movementReversible(row, abilities) && abilities[groups[row.kind]];

// Detalhe de uma operação entre contas, com correção e estorno. Usado na listagem e no extrato.
export default function MovementOperation({ row, mode: initial = 'view', accounts, today, abilities, writable, onClose }: {
  row: MovementRow; mode?: Mode; accounts: AccountOption[]; today: string; abilities: MovementAbilities;
  writable: boolean; onClose: () => void;
}) {
  const [mode, setMode] = useState<Mode>(initial);
  const name = `${row.type.toLowerCase()} ${row.number}`;

  if (mode === 'correct') return <MovementDialog kind={row.kind} accounts={accounts} today={today} replaces={row} onClose={onClose} />;
  if (mode === 'reverse') return <ReverseDialog title={`Estornar ${name}`}
    action={`@/financeiro/movimentacoes/${row.id}/estornar`} onClose={onClose}>
    <p>Use o estorno só para erro de registro. Ele vale na data original, {formatDate(row.date)}, e muda os saldos desde então.</p>
  </ReverseDialog>;
  return <Modal open bootstrap manageFocus title={`${row.type} ${row.number}`} onClose={onClose} footer={(dismiss) => <>
    <Button tone="white" onClick={() => void dismiss()}>Fechar</Button>
    {writable && movementReversible(row, abilities) && <Button tone="danger" onClick={() => setMode('reverse')}>Estornar</Button>}
    {writable && movementCorrectable(row, abilities) && <Button tone="primary" onClick={() => setMode('correct')}>Corrigir</Button>}
  </>}>
    {row.outdated && <p className="formField__hint">Conferência anterior a movimento retroativo. Conte de novo para confirmar o saldo.</p>}
    <FactList facts={[
      ['Data', formatDate(row.date)], ['Origem', row.source], ['Destino', row.target], ['Valor', formatMoney(row.amount)],
      ['Saldo contado', row.counted && formatMoney(row.counted)],
      ['Saldo no sistema', row.computed && formatMoney(row.computed)],
      ['Documento', row.document], ['Descrição', row.description], ['Motivo', row.reason],
      ['Registrada por', `${row.user}, em ${formatTimestamp(row.registered_at)}`],
      ['Corrige a operação', row.replaces && String(row.replaces)],
      ['Corrigida pela operação', row.replaced_by && String(row.replaced_by)],
      ['Estornada por', row.reversed && `${row.reversed_by}, em ${formatTimestamp(row.reversed_at)}`],
      ['Motivo do estorno', row.reversal_reason],
    ]} />
  </Modal>;
}
