import Modal from '@/components/Modal/Modal';
import './Entries.css';

// Com mais de uma parcela marcada, a pessoa escolhe como quitar.
export default function SettlementChoice({ count, onQuick, onManual, onClose }: {
  count: number; onQuick: () => void; onManual: () => void; onClose: () => void;
}) {
  return <Modal open bootstrap manageFocus title="Opção de quitação" onClose={onClose}>
    <p className="entry-dialog__subject">Como deseja quitar as {count} parcelas selecionadas?</p>
    <div className="settlement-choice">
      <button type="button" data-initial-focus onClick={onQuick}><strong>Quitação rápida</strong>
        <span>Quita o saldo inteiro de todas de uma vez, com a mesma data, forma e conta.</span></button>
      <button type="button" onClick={onManual}><strong>Quitação manual</strong>
        <span>Abre um título por vez. Aceita valor parcial, cartão, mais de uma forma, desconto, juros e multa.</span></button>
    </div>
  </Modal>;
}
