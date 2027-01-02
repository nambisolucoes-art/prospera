import { useEffect, useState } from 'react';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import { billsPath, type BillDetails } from './CorporateCard.types';

export function useBill(id: number) {
  const resolve = useContextUrl();
  const [bill, setBill] = useState<BillDetails>();
  const [failure, setFailure] = useState('');
  useEffect(() => {
    const request = new AbortController();
    apiRequest<BillDetails>(resolve(`${billsPath}/faturas/${id}`), { signal: request.signal })
      .then(setBill, (error: Error) => { if (!request.signal.aborted) setFailure(error.message); });
    return () => request.abort();
  }, [id, resolve]);
  return { bill, failure };
}
