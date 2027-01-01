import { useEffect, useRef, useState, type ComponentProps } from 'react';
import MainTable from '@/components/MainTable/MainTable';
import MainTableSearch from '@/components/MainTable/MainTableSearch';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import Button from '@/components/Button/Button';
import SelectControl from '@/components/SelectControl/SelectControl';
import StatusLabel from '@/components/StatusLabel/StatusLabel';
import { useApiPage } from '@/hooks/useApiPage';
import type { SessionProps } from '@/types/Session.types';
import { apiRequest } from '@/utils/apiRequest';
import RemoteRecordForm from '@/app/shared/RemoteRecordForm';
import { useRecordDetails } from '@/app/shared/useRecordDetails';
import ItemEditor from './ItemEditor';
import ItemPreview from './ItemPreview';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import type { ItemPage, ItemRow } from './ItemCatalog.types';
import './ItemCatalog.css';

const currency = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

export default function Items({ items, filters, abilities }: ItemPage) {
  const { url, navigate, props: session } = useApiPage<SessionProps>();
  const base = new URL(url, window.location.origin).pathname;
  const { query, setQuery, submit, apply } = useMainTableFilters(base, filters.search);
  const record = useRecordDetails();
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState('');
  const [preview, setPreview] = useState<{ row: ItemRow; trigger: HTMLButtonElement }>();
  const pending = useRef<AbortController | null>(null);
  const writable = session.auth.inspection_mode !== 'read-only';

  useEffect(() => () => pending.current?.abort(), []);

  async function changeStatus(row: ItemRow) {
    if (pending.current) return;
    const request = new AbortController();
    pending.current = request;
    setBusy(true);
    setFailure('');
    try {
      await apiRequest(base + '/' + row.id + (row.active ? '/inativar' : '/ativar'), {
        method: 'PATCH', signal: request.signal,
      });
      if (!request.signal.aborted) await navigate(url, { replace: true, preserveScroll: true });
    } catch (error) {
      if (!request.signal.aborted) setFailure(error instanceof Error ? error.message : 'Não foi possível atualizar o item.');
    } finally {
      if (pending.current === request) {
        pending.current = null;
        setBusy(false);
      }
    }
  }

  return (
    <ModuleLayout tenant title="Itens" records
      registration={writable && abilities.create ? {
        disabled: busy,
        render: (close) => <RemoteRecordForm
          href="@/itens/cadastrar"
          form={ItemEditor}
          initialData={(loading): ComponentProps<typeof ItemEditor> => ({
            optionsState: loading ? 'loading' : 'unavailable',
            units: [],
            references: [],
            can_activate: false,
            can_deactivate: abilities.deactivate,
          })}
          onCancel={close}
        />,
      } : undefined}
      recordDetails={record.details} onCloseRecord={record.close}>
      {failure && <p className="formField__error" role="alert">{failure}</p>}
      <MainTable
        label="Itens" page={items} rows={items.data} rowKey={(row) => row.id}
        preferenceKey="items" empty="Nenhum item encontrado."
        filters={<>
          <MainTableSearch tour="items-search" label="Buscar itens" placeholder="Descrição ou código"
            value={query} onChange={setQuery} onSubmit={submit} maxLength={120} />
          <SelectControl id="items-status" label="Situação" value={filters.status} onChange={(status) => apply({ status })}
            options={[{ value: '', label: 'Todas as situações' }, { value: 'active', label: 'Ativos' },
            { value: 'inactive', label: 'Inativos' }]} />
          <SelectControl id="items-usage" label="Utilização" value={filters.usage} onChange={(usage) => apply({ usage })}
            options={[{ value: '', label: 'Todas as utilizações' }, { value: 'revenue', label: 'Receita' },
            { value: 'expense', label: 'Despesa' }]} />
          <SelectControl id="items-order" label="Ordenação" value={filters.sort} onChange={(sort) => apply({ sort })}
            options={[{ value: 'description-asc', label: 'Descrição crescente' },
            { value: 'description-desc', label: 'Descrição decrescente' },
            { value: 'code-asc', label: 'Código crescente' }, { value: 'code-desc', label: 'Código decrescente' }]} />
        </>}
        columns={[
          {
            id: 'actions', label: 'Ações', locked: true, width: 130, compactWidth: 116, render: (row) =>
              <div className="business-list__actions" data-tour="items-actions">
                {abilities.view && <Button tone="primary" iconOnly leftIconClass="fa fa-info" disabled={busy}
                  title="Visualizar cadastro" aria-label={'Visualizar ' + row.description} aria-haspopup="dialog"
                  onClick={(event) => setPreview({ row, trigger: event.currentTarget })} />}
                {writable && abilities.update && <Button tone="primary" iconOnly rowEdit leftIconClass="fa fa-pencil" disabled={busy}
                  title="Editar cadastro" aria-label={'Editar ' + row.description} onClick={(event) => {
                    record.remote(event.currentTarget, ItemEditor, base + '/' + row.id + '/editar');
                  }} />}
                {writable && (row.active ? abilities.deactivate : abilities.activate) &&
                  <Button tone={row.active ? 'danger' : 'success'} iconOnly disabled={busy}
                    leftIconClass={row.active ? 'fa fa-ban' : 'fa fa-check'}
                    title={row.active ? 'Inativar item' : 'Ativar item'}
                    aria-label={(row.active ? 'Inativar ' : 'Ativar ') + row.description}
                    onClick={() => void changeStatus(row)} />}
              </div>
          },
          { id: 'code', label: 'Código', width: 110, render: (row) => row.code ?? '' },
          { id: 'description', label: 'Descrição', width: 280, compact: true, render: (row) => row.description },
          { id: 'unit', label: 'Unidade', width: 90, render: (row) => row.unit },
          { id: 'sale_price', label: 'Preço de venda', width: 120, render: (row) => currency.format(Number(row.sale_price)) },
          { id: 'reference_cost', label: 'Custo de referência', width: 140, render: (row) => currency.format(Number(row.reference_cost)) },
          {
            id: 'active', label: 'Situação', width: 100, render: (row) =>
              <StatusLabel active={row.active} masculine />
          },
        ]} />
      {preview && <ItemPreview description={preview.row.description} endpoint={base + '/' + preview.row.id + '/visualizar'}
        onClose={() => {
          setPreview(undefined);
          preview.trigger.focus({ preventScroll: true });
        }} />}
    </ModuleLayout>
  );
}
