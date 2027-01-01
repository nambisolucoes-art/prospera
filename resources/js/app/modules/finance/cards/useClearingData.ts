import { useEffect, useState } from 'react';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import { receivablesPath, type ClearingData, type ClearingSelection } from './CardClearing.types';

// Saldo e taxa prevista dos recebíveis escolhidos, ou de um depósito já registrado, como se ele fosse desfeito.
export function useClearingData(selection: ClearingSelection | { operation: number }) {
  const resolve = useContextUrl();
  const [data, setData] = useState<ClearingData>();
  const [failure, setFailure] = useState('');
  const load = (ids?: number[]) => 'operation' in selection
    ? apiRequest<ClearingData>(resolve(`${receivablesPath}/depositos/${selection.operation}/corrigir`))
    : apiRequest<ClearingData>(resolve(`${receivablesPath}/preparar`), {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(ids ? { ids } : selection),
    });

  useEffect(() => {
    let active = true;
    load().then((next) => { if (active) setData(next); }, (error: Error) => { if (active) setFailure(error.message); });
    return () => { active = false; };
    // A seleção não muda com a janela aberta.
  }, []);

  return { data, failure, reload: () => load(data?.receivables.map(({ id }) => id)).then(setData) };
}
