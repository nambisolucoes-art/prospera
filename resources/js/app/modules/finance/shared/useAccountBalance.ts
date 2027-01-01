import { useEffect, useState } from 'react';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';

// Saldo de uma conta no fim do dia. Nulo enquanto carrega ou quando o cargo não pode ver saldo.
export function useAccountBalance(account: string, on: string): string | null {
  const resolve = useContextUrl();
  const { props: { auth } } = useApiPage();
  const allowed = auth.permissions.includes('account.financial-balances.view');
  const url = allowed && account && on ? resolve(`@/financeiro/contas/${account}/saldo?on=${on}`) : '';
  const [loaded, setLoaded] = useState<{ url: string; balance: string }>();
  useEffect(() => {
    if (!url) return;
    const request = new AbortController();
    apiRequest<{ balance: string }>(url, { signal: request.signal })
      .then(({ balance }) => setLoaded({ url, balance })).catch(() => undefined);
    return () => request.abort();
  }, [url]);
  return loaded && loaded.url === url ? loaded.balance : null;
}
