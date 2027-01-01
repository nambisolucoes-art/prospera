import { useEffect, useState } from 'react';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import type { SelectOption } from './SelectControl';

type Request = { query: string; page: number };
type Result<Option> = { request: Request; options: Option[]; more: boolean; failed?: boolean };

// Opções buscadas ao abrir a lista, a cada abertura, e aos poucos conforme a rolagem.
export function useRemoteOptions<Option extends SelectOption>(source: string) {
  const resolve = useContextUrl();
  const [request, setRequest] = useState<Request>();
  const [result, setResult] = useState<Result<Option>>();

  useEffect(() => {
    if (!request) return;
    const abort = new AbortController();
    const { query, page } = request;
    const timer = window.setTimeout(() => {
      apiRequest<{ options: Option[]; more?: boolean }>(resolve(`${source}?${new URLSearchParams({ q: query, page: String(page) })}`), { signal: abort.signal })
        .then(({ options, more = false }) => setResult((current) => ({
          request, more, options: page === 1 ? options : [...current?.options ?? [], ...options],
        })))
        .catch(() => {
          if (!abort.signal.aborted) setResult((current) => ({ request, more: false, failed: true, options: page === 1 ? [] : current?.options ?? [] }));
        });
    }, query && page === 1 ? 250 : 0);
    return () => { window.clearTimeout(timer); abort.abort(); };
  }, [request, source, resolve]);

  const pending = result?.request !== request;
  const loading = pending && request?.page === 1;
  return {
    options: loading ? [] : result?.options ?? [], loading, loadingMore: pending && !loading, failed: Boolean(result?.failed),
    query: request?.query ?? '',
    search: (query: string) => setRequest({ query, page: 1 }),
    loadMore: () => { if (request && !pending && result?.more) setRequest({ query: request.query, page: request.page + 1 }); },
  };
}
