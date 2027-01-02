import { useCallback, useEffect, useState } from 'react';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import { billsPath, type CorporatePurchase } from './CorporateCard.types';

export function usePurchase(id: number) {
  const resolve = useContextUrl();
  const [purchase, setPurchase] = useState<CorporatePurchase>();
  const [failure, setFailure] = useState('');
  const load = useCallback((signal?: AbortSignal) => apiRequest<CorporatePurchase>(resolve(`${billsPath}/compras/${id}`), { signal })
    .then(setPurchase, (error: Error) => { if (!signal?.aborted) setFailure(error.message); }), [id, resolve]);
  useEffect(() => {
    const request = new AbortController();
    void load(request.signal);
    return () => request.abort();
  }, [load]);
  return { purchase, failure, load };
}
