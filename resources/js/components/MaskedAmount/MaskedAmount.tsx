import { formatMoney, toCents } from '@/utils/money';
import './MaskedAmount.css';

// Valor em reais. Nulo significa que o servidor não enviou o valor, por falta de permissão.
export default function MaskedAmount({ value, signed = false }: { value: string | null; signed?: boolean }) {
  if (value === null) return <span className="masked-amount" aria-label="Valor oculto">R$ ••••••</span>;
  const cents = toCents(value);
  const tone = signed && cents !== 0 ? (cents > 0 ? 'in' : 'out') : undefined;
  return <span className="masked-amount" data-tone={tone}>{formatMoney(value)}</span>;
}
