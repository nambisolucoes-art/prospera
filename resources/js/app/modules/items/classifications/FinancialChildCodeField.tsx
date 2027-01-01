import { useEffect, useId, useState } from 'react';
import FormField from '@/components/FormField/FormField';
import TextInput from '@/components/TextInput/TextInput';
import { apiRequest } from '@/utils/apiRequest';
import './FinancialChildCodeField.css';

export default function FinancialChildCodeField({ base, parentId, prefix, suggestion, error, onBlocked }: {
  base: string; parentId: number; prefix: string; suggestion: string; error?: string; onBlocked: (blocked: boolean) => void;
}) {
  const id = useId();
  const [entered, setEntered] = useState<string | null>(null);
  const [invalidInput, setInvalidInput] = useState(false);
  const [duplicate, setDuplicate] = useState('');
  const segment = entered ?? (suggestion.startsWith(prefix) ? suggestion.slice(prefix.length) : '');

  useEffect(() => {
    if (!entered) return;
    const request = new AbortController();
    const timeout = window.setTimeout(() => {
      void apiRequest<{ exists: boolean }>(base + '/' + parentId + '/codigo-filho/' + entered, { signal: request.signal })
        .then(({ exists }) => {
          if (!request.signal.aborted) setDuplicate(exists ? entered : '');
        })
        .catch(() => {});
    }, 180);
    return () => {
      window.clearTimeout(timeout);
      request.abort();
    };
  }, [base, entered, parentId]);

  const blocked = invalidInput || Boolean(duplicate && duplicate === segment);
  useEffect(() => onBlocked(blocked), [blocked, onBlocked]);

  const message = invalidInput ? 'Digite apenas um número de 1 a 15 dígitos, sem zero à esquerda.'
    : duplicate && duplicate === segment ? 'Já existe um registro com esse código.' : error;

  return <FormField id={id} label="Código" layout="horizontal" error={message} passiveLabel>
    <input type="hidden" name="code" value={segment ? prefix + segment : ''} />
    <div className="financial-child-code">
      <TextInput aria-label="Prefixo do código" value={prefix} readOnly tabIndex={-1} />
      <TextInput id={id} aria-label="Número do filho" value={segment} inputMode="numeric" invalid={Boolean(message)}
        aria-describedby={message ? id + '-error' : undefined}
        onChange={(event) => {
          const value = event.target.value;
          const valid = value === '' || /^[1-9][0-9]{0,14}$/.test(value);
          setInvalidInput(!valid);
          if (valid) {
            setDuplicate('');
            setEntered(value);
          }
        }} />
    </div>
  </FormField>;
}
