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

export default function MoneyInput({
  name, defaultValue, currency = 'BRL', disabled, ...props
}: Omit<TextInputProps, 'value' | 'onChange' | 'type' | 'defaultValue'> & {
  defaultValue?: string | number;
  currency?: keyof typeof formats;
}) {
  const { symbol, decimal, group } = formats[currency];
  const input = useRef<HTMLInputElement>(null);
  const caret = useRef<number | null>(null);
  const [text, setText] = useState(() => {
    const { whole, fraction } = splitAmount(String(defaultValue ?? ''), '.');
    return displayAmount(whole, whole ? (fraction ?? '').padEnd(2, '0') : undefined, decimal, group);
  });
  const { whole, fraction } = splitAmount(text, decimal);
  const amount = (whole || '0') + '.' + (fraction ?? '').padEnd(2, '0');

  useLayoutEffect(() => {
    if (caret.current === null) return;
    input.current?.setSelectionRange(caret.current, caret.current);
    caret.current = null;
  }, [text]);

  return <>
    <InputGroup leadingText={symbol}>
      <TextInput {...props} ref={input} disabled={disabled} inputMode="decimal" value={text}
        onFocus={(event) => {
          if (props.readOnly) return;
          if (amount === '0.00') {
            setText('');
          } else {
            event.currentTarget.select();
          }
        }}
        onChange={(event) => {
          const field = event.currentTarget;
          const next = splitAmount(field.value, decimal);
          if (next.whole.length > 12) return;
          const formatted = displayAmount(next.whole, next.fraction, decimal, group);
          const tail = field.value.slice(field.selectionStart ?? field.value.length).replace(/\D/g, '').length;
          let position = formatted.length;
          for (let remaining = tail; remaining > 0 && position > 0; position--) {
            if (/\d/.test(formatted[position - 1])) remaining--;
          }
          if (formatted !== text) caret.current = position;
          setText(formatted);
        }}
        onPaste={(event) => {
          const field = event.currentTarget;
          if (field.selectionStart !== 0 || field.selectionEnd !== field.value.length) return;
          const pasted = event.clipboardData.getData('text').trim().replace(/^(R\$|\$)\s*/, '');
          if (!/^\d+(?:[.,]\d{1,2})?$/.test(pasted)) return;
          const { whole, fraction } = splitAmount(pasted.replace(/[.,]/, decimal), decimal);
          event.preventDefault();
          if (whole.length <= 12) setText(displayAmount(whole, fraction, decimal, group));
        }}
        onBlur={() => {
          setText(displayAmount(whole, (fraction ?? '').padEnd(2, '0'), decimal, group));
        }} />
    </InputGroup>
    {name && <input type="hidden" name={name} value={amount} disabled={disabled} />}
  </>;
}
