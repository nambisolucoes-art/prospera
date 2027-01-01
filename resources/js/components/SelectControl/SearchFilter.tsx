import type { ReactNode } from 'react';
import SelectControl, { type SelectOption, type SelectControlProps } from './SelectControl';
import { useRemoteOptions } from './useRemoteOptions';

// Filtro de listagem com busca no servidor. Nas fichas, use `RemoteSelect`.
export default function SearchFilter<Option extends SelectOption>({ id, label, placeholder, source, value, columns, onChange, renderOption, renderValue }: {
  id: string; label: string; source: string; value: Option | null;
  // Texto sem filtro, também a opção que o desfaz.
  placeholder: string;
  columns?: SelectControlProps<Option>['columns'];
  onChange: (value: string) => void;
  renderOption?: (option: Option) => ReactNode;
  renderValue?: (option: Option) => ReactNode;
}) {
  const remote = useRemoteOptions<Option>(source);
  const none = { value: '', label: placeholder } as Option;
  return <SelectControl<Option> id={id} label={label} searchable value={value?.value ?? ''} current={value ?? none} onSearch={remote.search} columns={columns}
    options={[...(value && !remote.query && !remote.loading ? [none] : []), ...remote.options]} loadingMenu={remote.loading}
    loadingMore={remote.loadingMore} onEndReached={remote.loadMore}
    emptyText={remote.failed ? 'Não foi possível buscar. Tente de novo.' : undefined}
    renderOption={renderOption} renderValue={renderValue} onChange={onChange} />;
}
