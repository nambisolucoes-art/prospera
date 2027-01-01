import { useEffect, useState } from 'react';
import { useContextUrl } from '@/hooks/useContextUrl';
import { ApiError, apiRequest, type ApiErrors } from '@/utils/apiRequest';

type Result<Row> = { request: string; rows: Row[]; errors: ApiErrors };
export type Simulation<Row> = {
  // Resposta do que está na tela agora. Ausente enquanto calcula.
  current?: Result<Row>;
  // Linhas da resposta anterior, para a tela não pular enquanto a nova não chega.
  previous: Row[];
  loading: boolean;
};

// O servidor calcula datas, taxas e centavos: a tela mostra a mesma conta que será gravada. Sem pedido, nada é buscado.
export function useSimulation<Row>(path: string, request: string, failure: string): Simulation<Row> {
  const url = useContextUrl()(path);
  const [result, setResult] = useState<Result<Row>>();
  useEffect(() => {
    if (!request) return;
    const abort = new AbortController();
    const timer = window.setTimeout(() => {
      apiRequest<{ rows: Row[] }>(url, { method: 'POST', body: request, headers: { 'Content-Type': 'application/json' }, signal: abort.signal })
        .then(({ rows }) => setResult({ request, rows, errors: {} }))
        .catch((error: unknown) => {
          if (!abort.signal.aborted) setResult({
            request, rows: [], errors: error instanceof ApiError && Object.keys(error.errors).length ? error.errors : { card: failure },
          });
        });
    }, 250);
    return () => { window.clearTimeout(timer); abort.abort(); };
  }, [request, url, failure]);
  const current = request && result?.request === request ? result : undefined;
  return { current, previous: result?.rows ?? [], loading: request !== '' && !current };
}
