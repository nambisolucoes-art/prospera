import { useCountUp } from '@/hooks/useCountUp';
import { formatCents } from '@/utils/money';
import './CountedAmount.css';

// Valor que conta até o total ao abrir a tela e, a cada filtro, do anterior até o novo. O leitor de tela recebe só o valor final.
export default function CountedAmount({ cents }: { cents: number }) {
  return <>
    <span aria-hidden="true">{formatCents(useCountUp(cents))}</span>
    <span className="counted-amount__spoken">{formatCents(cents)}</span>
  </>;
}
