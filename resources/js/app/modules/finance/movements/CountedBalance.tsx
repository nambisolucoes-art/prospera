import { useState } from 'react';
import MoneyInput from '@/components/MoneyInput/MoneyInput';
import SelectControl from '@/components/SelectControl/SelectControl';
import './CountedBalance.css';

// Contagem informada pelo operador. O servidor calcula a diferença, para mais ou para menos.
export default function CountedBalance({ id, initial, invalid, signed, onChange }: {
  id: string; initial?: string; invalid: boolean;
  // Só conta que aceita saldo negativo pergunta o sinal.
  signed: boolean;
  onChange: (value: string) => void;
}) {
  const [negative, setNegative] = useState(initial?.startsWith('-') ? '-' : '');
  const [amount, setAmount] = useState(initial?.replace('-', '') ?? '');
  const sign = signed ? negative : '';
  return <div className="counted-balance">
    <MoneyInput id={id} aria-label="Saldo contado" allowZero defaultValue={amount} invalid={invalid} required
      onValueChange={(value) => { setAmount(value); onChange(value && sign + value); }} />
    {signed && <SelectControl id={id + '-sign'} label="Sinal do saldo" value={negative}
      onChange={(next) => { setNegative(next); onChange(amount && next + amount); }} options={[
        { value: '', label: 'Positivo' }, { value: '-', label: 'Negativo' },
      ]} />}
    <input type="hidden" name="counted_balance" value={amount && sign + amount} />
  </div>;
}
