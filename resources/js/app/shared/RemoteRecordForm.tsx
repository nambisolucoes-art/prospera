import { useContext, useEffect, useState, type ComponentType } from 'react';
import Button from '@/components/Button/Button';
import { RecordFormContext } from '@/components/PageTabs/RecordTabsContext';
import { ApiPageContext, useApiPage } from '@/hooks/useApiPage';
import { apiRequest } from '@/utils/apiRequest';
import { contextualUrl } from '@/utils/organizationContext';

export default function RemoteRecordForm<Props extends object>({ href, form: Form, onCancel, initialData }: {
  href: string;
  form: ComponentType<Props>;
  onCancel: () => void;
  initialData?: (loading: boolean) => NoInfer<Props>;
}) {
  const page = useApiPage();
  const record = useContext(RecordFormContext);
  const endpoint = contextualUrl(href, page.url);
  const [result, setResult] = useState<{ data: Props } | { error: string }>();
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    const request = new AbortController();
    setResult(undefined);
    void apiRequest<Props & { redirect?: string }>(endpoint, { signal: request.signal })
      .then((data) => {
        if (request.signal.aborted) return;
        if (data.redirect) {
          setResult({ error: 'O cadastro não está disponível neste contexto.' });
          return;
        }
        setResult({ data });
      })
      .catch((error: unknown) => {
        if (!request.signal.aborted) setResult({
          error: error instanceof Error ? error.message : 'Não foi possível carregar o cadastro.',
        });
      });
    return () => request.abort();
  }, [endpoint, attempt]);

  async function refresh() {
    const data = await apiRequest<Props>(endpoint);
    setResult({ data });
  }

  const error = result && 'error' in result ? result.error : undefined;
  const data = result && 'data' in result ? result.data : initialData?.(!result);
  const feedback = error ? <>
    <p role="alert" className="formField__error">{error}</p>
    <Button tone="primary" onClick={() => {
      setResult(undefined);
      setAttempt((current) => current + 1);
    }}>Tentar novamente</Button>
  </> : !result && !initialData && <p role="status">Carregando cadastro…</p>;

  if (data) return <ApiPageContext.Provider value={{ ...page, url: endpoint }}>
    <RecordFormContext.Provider value={record ? { ...record, refresh } : null}>
      {feedback}
      <Form {...data} />
    </RecordFormContext.Provider>
  </ApiPageContext.Provider>;

  return <>
    {feedback}
    <Button tone="white" onClick={onCancel}>Cancelar</Button>
  </>;
}
