import Modal from '@/components/Modal/Modal';
import { formatDate } from '@/utils/businessDates';
import { formatMoney } from '@/utils/money';
import ReverseDialog from '@/app/modules/finance/movements/ReverseDialog';
import { receivableName, receivablesPath } from './CardClearing.types';
import { useDeposit } from './useDeposit';

export default function UndoClearingDialog({ operation, onClose, onSaved }: {
  operation: number; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const { deposit, failure } = useDeposit(operation);
  if (!deposit) return <Modal open bootstrap manageFocus title="Desfazer compensação" onClose={onClose}>
    {failure ? <p role="alert" className="formField__error">{failure}</p> : <p role="status">Carregando...</p>}</Modal>;
  const alone = deposit.items.length === 1;
  return <ReverseDialog title="Desfazer compensação" submit="Desfazer compensação"
    action={`${receivablesPath}/depositos/${operation}/estornar`} onClose={onClose} onSaved={async () => { await onSaved(); onClose(); }}>
    <p>Depósito {deposit.number}, {formatMoney(deposit.deposited)} em {formatDate(deposit.date)}, com {alone ? receivableName(deposit.items[0]) : `${deposit.items.length} recebíveis`}.
      {alone ? ' Ele volta' : ' Todos voltam'} a ficar a receber, a taxa é cancelada{deposit.refund_entries.length > 0 && ', a devolução descontada volta a ficar em aberto'}, e o registro continua no histórico.</p>
  </ReverseDialog>;
}
