import { useEffect, useState } from 'react';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import { receivablesPath, type Deposit } from './CardClearing.types';

export function useDeposit(operation: number) {
  const resolve = useContextUrl();
  const [deposit, setDeposit] = useState<Deposit>();
  const [failure, setFailure] = useState('');
  useEffect(() => {
    const request = new AbortController();
    apiRequest<Deposit>(resolve(`${receivablesPath}/depositos/${operation}`), { signal: request.signal })
      .then(setDeposit, (error: Error) => { if (!request.signal.aborted) setFailure(error.message); });
    return () => request.abort();
  }, [operation, resolve]);
  return { deposit, failure };
}
