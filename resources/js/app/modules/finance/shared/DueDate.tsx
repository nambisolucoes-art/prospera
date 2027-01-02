import { formatDate } from '@/utils/businessDates';
import './DueDate.css';

// Vencido não é situação: quem está em aberto depois do prazo só ganha a data em vermelho.
export default function DueDate({ on, late }: { on: string; late: boolean }) {
  return late ? <span className="due-date--late" title="Vencido" aria-label={`${formatDate(on)}, vencido`}>{formatDate(on)}</span> : <>{formatDate(on)}</>;
}
