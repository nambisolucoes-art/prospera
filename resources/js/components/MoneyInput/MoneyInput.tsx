import { useLayoutEffect, useRef, useState } from 'react';
import InputGroup from '@/components/InputGroup/InputGroup';
import TextInput, { type TextInputProps } from '@/components/TextInput/TextInput';

const formats = {
  BRL: { symbol: 'R$', decimal: ',', group: '.' },
  USD: { symbol: '$', decimal: '.', group: ',' },
};

function splitAmount(text: string, decimal: string) {
  const [whole, fraction] = text.split(decimal, 2);
  return {
    whole: whole.replace(/\D/g, '').replace(/^0+(?=\d)/, ''),
    fraction: fraction?.replace(/\D/g, '').slice(0, 2),
  };
}

function displayAmount(whole: string, fraction: string | undefined, decimal: string, group: string) {
  if (!whole && fraction === undefined) return '';
  const grouped = (whole || '0').replace(/\B(?=(\d{3})+(?!\d))/g, group);
  return fraction === undefined ? grouped : grouped + decimal + fraction;
}

function displaySettledAmount(whole: string, fraction: string | undefined, decimal: string, group: string) {
  const cents = (fraction ?? '').padEnd(2, '0');
  if ((!whole || whole === '0') && cents === '00') return '';
  return displayAmount(whole, cents === '00' ? undefined : cents, decimal, group);
}

export default function MoneyInput({
  name, value, defaultValue, currency = 'BRL', disabled, allowZero = false, onValueChange, ...props
}: Omit<TextInputProps, 'value' | 'onChange' | 'type' | 'defaultValue'> & {
  defaultValue?: string | number;
  // Valor decimal controlado. Muda o texto só quando difere do que já está digitado.
  value?: string;
  currency?: keyof typeof formats;
  // Zero é uma resposta: aparece como 0,00, e o campo vazio segue vazio para o servidor recusar.
  allowZero?: boolean;
  // Recebe o valor decimal a cada mudança, para totais ao vivo.
  onValueChange?: (amount: string) => void;
}) {
  const { symbol, decimal, group } = formats[currency];
  const input = useRef<HTMLInputElement>(null);
  const caret = useRef<number | null>(null);
  const [text, setText] = useState(() => {
    const { whole, fraction } = splitAmount(String(value ?? defaultValue ?? ''), '.');
    return settle(whole, fraction);
  });

  function settle(whole: string, fraction: string | undefined) {
    if (!allowZero) return displaySettledAmount(whole, fraction, decimal, group);
    return whole || fraction ? displayAmount(whole, (fraction ?? '').padEnd(2, '0'), decimal, group) : '';
  }

  const { whole, fraction } = splitAmount(text, decimal);
  const amount = decimalOf(text);

  function decimalOf(value: string) {
    if (allowZero && !value) return '';
    const parts = splitAmount(value, decimal);
    return (parts.whole || '0') + '.' + (parts.fraction ?? '').padEnd(2, '0');
  }

  function update(next: string) {
    setText(next);
    onValueChange?.(decimalOf(next));
  }

  useLayoutEffect(() => {
    if (value === undefined) return;
    const next = splitAmount(value, '.');
    const target = settle(next.whole, next.fraction);
    if (decimalOf(target) !== decimalOf(text)) setText(target);
    // O texto digitado só cede quando o valor de fora muda.
  }, [value]);

  useLayoutEffect(() => {
    if (caret.current === null) return;
    input.current?.setSelectionRange(caret.current, caret.current);
    caret.current = null;
  }, [text]);

  return <>
    <InputGroup leadingText={symbol}>
      <TextInput {...props} data-field={name} ref={input} disabled={disabled} inputMode="decimal" value={text}
        onChange={(event) => {
          const field = event.currentTarget;
          const next = splitAmount(field.value, decimal);
          if (next.whole.length > 12) return;
          const formatted = displayAmount(next.whole, next.fraction, decimal, group);
          const selection = field.selectionStart ?? field.value.length;
          const tail = field.value.slice(selection).replace(/\D/g, '').length;
          let position = formatted.length;
          for (let remaining = tail; remaining > 0 && position > 0; position--) {
            if (/\d/.test(formatted[position - 1])) remaining--;
          }
          if (selection <= field.value.indexOf(decimal)) {
            position = Math.min(position, formatted.indexOf(decimal));
          }
          if (formatted !== text) caret.current = position;
          update(formatted);
        }}
        onPaste={(event) => {
          const field = event.currentTarget;
          if (field.selectionStart !== 0 || field.selectionEnd !== field.value.length) return;
          const pasted = event.clipboardData.getData('text').trim().replace(/^(R\$|\$)\s*/, '');
          if (!/^\d+(?:[.,]\d{1,2})?$/.test(pasted)) return;
          const { whole, fraction } = splitAmount(pasted.replace(/[.,]/, decimal), decimal);
          event.preventDefault();
          if (whole.length <= 12) update(displayAmount(whole, fraction, decimal, group));
        }}
        onBlur={() => {
          setText(settle(whole, fraction));
        }} />
    </InputGroup>
    {name && <input type="hidden" name={name} value={amount} disabled={disabled} />}
  </>;
}
