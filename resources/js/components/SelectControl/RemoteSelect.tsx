import { Select } from '@/components/MainForm/FormFields';
import type { FormFieldProps } from '@/components/FormField/FormField';
import type { SelectControlProps, SelectOption } from './SelectControl';
import { useRemoteOptions } from './useRemoteOptions';

// Seletor com busca no servidor, para cadastros que podem ter milhares de registros. Só consulta quando é aberto.
export default function RemoteSelect<Option extends SelectOption>({
  source, emptyText, value, onChange, ...props
}: Pick<SelectControlProps<Option>, 'required' | 'disabled' | 'renderOption' | 'renderValue' | 'columns' | 'menuAction' | 'menuTourTarget'> & {
  label: string;
  info?: string;
  source: string;
  // O que fazer quando a busca não encontra nada.
  emptyText?: string;
  value: Option | null;
  onChange: (option: Option | null) => void;
  error?: string;
  layout?: FormFieldProps['layout'];
}) {
  const remote = useRemoteOptions<Option>(source);
  return <Select<Option> {...props} searchable value={value?.value ?? ''} current={value ?? undefined} onSearch={remote.search}
    options={remote.options} loadingMenu={remote.loading} loadingMore={remote.loadingMore} onEndReached={remote.loadMore}
    emptyText={remote.failed ? 'Não foi possível buscar. Tente de novo.' : emptyText}
    onChange={(next) => onChange(remote.options.find((option) => option.value === next) ?? null)} />;
}
