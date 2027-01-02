import { useLayoutEffect, useRef, useState } from 'react';
import { useApiPage, type NavigationOptions } from '@/hooks/useApiPage';
import { ApiError, apiRequest, type ApiErrors } from '@/utils/apiRequest';
import { discardUnsavedChanges } from '@/utils/leaveGuard';
import { contextualUrl } from '@/utils/organizationContext';

type Values = Record<string, string | number | boolean | File | null>;
export type SubmitOptions = NavigationOptions & {
  successHref?: string;
  beforeNavigate?: () => Promise<void>;
  // Recebe o que o servidor devolveu.
  afterSave?: (result: Record<string, unknown>) => Promise<void>;
  onSuccess?: () => void;
  onError?: (errors: ApiErrors) => void;
};
type Method = 'get' | 'post' | 'patch' | 'put' | 'delete';

export function useApiForm<T extends Values>(initial: T) {
  const defaults = useRef(initial);
  const busy = useRef(false);
  const mounted = useRef(false);
  useLayoutEffect(() => {
    mounted.current = true;
    return () => { mounted.current = false; };
  }, []);
  const { url: pageUrl, navigate } = useApiPage();
  const [data, setValues] = useState(initial);
  const [errors, setErrors] = useState<ApiErrors>({});
  const [processing, setProcessing] = useState(false);
  const [recentlySuccessful, setRecentlySuccessful] = useState(false);
  // O registro mudou no servidor depois de aberto: salvar de novo não resolve, só recarregar.
  const [conflict, setConflict] = useState(false);

  function setData<K extends keyof T>(key: K, value: T[K]) {
    setValues((current) => ({ ...current, [key]: value }));
  }

  function clearErrors(...keys: string[]) {
    if (!keys.length) setConflict(false);
    setErrors((current) => keys.length
      ? Object.fromEntries(Object.entries(current).filter(([key]) => !keys.includes(key))) : {});
  }

  // Corrigida uma linha da ficha, os avisos dela saem. `items.` limpa todos os itens.
  function clearErrorsUnder(prefix: string) {
    setErrors((current) => Object.fromEntries(Object.entries(current).filter(([key]) => !key.startsWith(prefix))));
  }

  function resetAndClearErrors() {
    setValues(defaults.current);
    setErrors({});
    setRecentlySuccessful(false);
  }

  async function submit(method: Method, address: string, options: SubmitOptions = {}, submitted?: FormData | Record<string, unknown>) {
    if (busy.current) return;
    busy.current = true;
    setProcessing(true);
    setRecentlySuccessful(false);
    setErrors({});
    setConflict(false);

    try {
      const json = submitted && !(submitted instanceof FormData) ? JSON.stringify(submitted) : undefined;
      // O destino é fixado pela página que montou o formulário, nunca pela unidade aberta em outra aba.
      const endpoint = contextualUrl(address, pageUrl);
      const body = submitted instanceof FormData ? submitted : new FormData();
      if (!submitted) Object.entries(data).forEach(([key, value]) => {
        if (value !== null) body.append(key, value instanceof File ? value : String(value));
      });
      if (method === 'get') {
        const url = new URL(endpoint, location.origin);
        for (const [key, value] of body) if (typeof value === 'string') url.searchParams.append(key, value);
        if (!await navigate(url.href, options)) return;
      } else {
        // Laravel reads multipart data on POST, including method overrides for update and delete forms.
        if (method !== 'post' && !json) body.set('_method', method.toUpperCase());
        const result = await apiRequest<Record<string, unknown> & { redirect?: string }>(endpoint, json
          ? { method: method.toUpperCase(), body: json, headers: { 'Content-Type': 'application/json' } } : { method: 'POST', body });
        if (!mounted.current) return;
        await options.beforeNavigate?.();
        if (options.afterSave) {
          await options.afterSave(result);
        } else {
          const destination = result.redirect ?? options.successHref ?? pageUrl;
          const samePage = new URL(destination, location.origin).href === new URL(pageUrl, location.origin).href;
          // Gravado e de saída para outra tela: não há o que perguntar.
          if (!samePage) discardUnsavedChanges();
          if (!await navigate(destination, { replace: samePage, preserveScroll: samePage, ...options })) return;
        }
      }
      if (mounted.current) setRecentlySuccessful(true);
      if (!options.afterSave || mounted.current) options.onSuccess?.();
    } catch (error) {
      if (!mounted.current) return;
      if (error instanceof ApiError && (error.status === 401 || error.status === 419)) {
        await navigate('/login', { replace: true });
        return;
      }
      const fields = error instanceof ApiError && Object.keys(error.errors).length
        ? error.errors : { _form: error instanceof Error ? error.message : 'Não foi possível concluir a operação.' };
      setErrors(fields);
      setConflict(error instanceof ApiError && error.status === 409);
      options.onError?.(fields);
    } finally {
      busy.current = false;
      if (mounted.current) setProcessing(false);
    }
  }

  return {
    data, errors, conflict, processing, recentlySuccessful, setData, clearErrors, clearErrorsUnder, resetAndClearErrors, submit,
    post: (url: string, options?: SubmitOptions) => void submit('post', url, options),
    delete: (url: string, options?: SubmitOptions) => void submit('delete', url, options),
  };
}
