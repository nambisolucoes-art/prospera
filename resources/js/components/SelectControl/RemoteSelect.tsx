import { useEffect, useState } from 'react';
import { Select } from '@/components/MainForm/FormFields';
import type { FormFieldProps } from '@/components/FormField/FormField';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import type { SelectControlProps, SelectOption } from './SelectControl';

// Seletor com busca no servidor, para cadastros que podem ter milhares de registros.
export default function RemoteSelect<Option extends SelectOption>({
  source, minimum = 0, emptyText, value, onChange, ...props
}: Pick<SelectControlProps<Option>, 'required' | 'disabled' | 'renderOption' | 'renderValue' | 'menuAction' | 'menuTourTarget'> & {
  label: string;
  info?: string;
  source: string;
  // O que fazer quando a busca não encontra nada.
  emptyText?: string;
  // Letras necessárias antes da primeira busca.
  minimum?: number;
  value: Option | null;
  onChange: (option: Option | null) => void;
  error?: string;
  layout?: FormFieldProps['layout'];
}) {
  const resolve = useContextUrl();
  const [query, setQuery] = useState<string>();
  const [result, setResult] = useState<{ query: string; options: Option[]; failed?: boolean }>();
  const ready = query !== undefined && query.trim().length >= minimum;

  useEffect(() => {
    if (!ready) return;
    const request = new AbortController();
    const timer = window.setTimeout(() => {
      apiRequest<{ options: Option[] }>(resolve(`${source}?q=${encodeURIComponent(query)}`), { signal: request.signal })
        .then(({ options }) => setResult({ query, options }))
        .catch(() => { if (!request.signal.aborted) setResult({ query, options: [], failed: true }); });
    }, query ? 250 : 0);
    return () => { window.clearTimeout(timer); request.abort(); };
  }, [query, ready, source, resolve]);

  const loaded = ready && result?.query === query;
  return <Select {...props} searchable value={value?.value ?? ''} current={value ?? undefined} onSearch={setQuery}
    options={loaded ? result.options : []} loadingMenu={ready && !loaded}
    emptyText={!ready && minimum > 0 ? `Digite ao menos ${minimum} letras ou números.`
      : result?.failed ? 'Não foi possível buscar. Tente de novo.' : emptyText}
    onChange={(next) => onChange(result?.options.find((option) => option.value === next) ?? null)} />;
}
