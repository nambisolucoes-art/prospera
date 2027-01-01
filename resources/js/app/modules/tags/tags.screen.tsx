import { tagModules } from './tagModules';
import { useContextUrl } from '@/hooks/useContextUrl';
import { useRef, useState } from 'react';
import MainTable, {
  type PageSummary,
} from '@/components/MainTable/MainTable';
import MainTableSearch from '@/components/MainTable/MainTableSearch';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import Button from '@/components/Button/Button';
import TagLabel from '@/components/TagLabel/TagLabel';
import SelectControl from '@/components/SelectControl/SelectControl';
import { useApiPage } from '@/hooks/useApiPage';
import type { SessionProps } from '@/types/Session.types';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import { useRecordDetails } from '@/app/shared/useRecordDetails';
import { AccessPreview } from '@/app/modules/access/AccessList';
import type { TagRow } from '@/app/modules/people/Directory.types';
import TagEditor from './TagEditor';
import JsonForm from '@/components/JsonForm/JsonForm';
import Modal from '@/components/Modal/Modal';
import StatusLabel from '@/components/StatusLabel/StatusLabel';
import CardBox from '@/components/CardBox/CardBox';
export default function Tags({
  tags,
  filters,
  formOpen = false,
  tag = null,
  canList = true,
}: {
  tags: PageSummary & { data: TagRow[] };
  filters: { search: string; module: string; status: string };
  formOpen?: boolean;
  tag?: TagRow | null;
  canList?: boolean;
}) {
  const to = useContextUrl();
  const {
    navigate,
    props: { auth },
  } = useApiPage<SessionProps>();
  const record = useRecordDetails();
  const [directVersion, setDirectVersion] = useState(0);
  const closeDirectEditor = () => { void navigate(canList ? '@/etiquetas' : '@', { replace: true }); };
  const [deleting, setDeleting] = useState<TagRow>();
  const [preview, setPreview] = useState<TagRow>();
  const trigger = useRef<HTMLElement | null>(null);
  const writable = auth.inspection_mode !== 'read-only';
  const can = (action: string) =>
    auth.permissions.includes(`account.tags.${action}`);
  const { query, setQuery, submit, apply } = useMainTableFilters('@/etiquetas', filters.search);
  return (
    <ModuleLayout
      tenant
      title="Etiquetas"
      records={canList && !formOpen} recordDetails={record.details} onCloseRecord={record.close}
      registration={canList && !formOpen && writable && can('create') ? { render: (close) =>
        <TagEditor tag={null} onClose={close} />,
      } : undefined}
    >
      {canList ? (
        <div data-tour="tags-list">
          <MainTable
            label="Etiquetas"
            preferenceKey="tags"
            page={tags}
            rows={tags.data}
            rowKey={(tag) => tag.id}
            empty={filters.search || filters.module || filters.status ? 'Nenhuma etiqueta encontrada.' : 'Nenhuma etiqueta cadastrada.'}
            filters={<>
              <MainTableSearch tour="tags-search" label="Buscar etiquetas" placeholder="Buscar por nome"
                value={query} onChange={setQuery} onSubmit={submit} maxLength={100} />
              <div data-tour="tags-module">
                <SelectControl id="tags-module-filter" label="Módulo" value={filters.module}
                  onChange={(value) => apply({ module: value })}
                  options={[{ value: '', label: 'Todos os módulos' }, ...tagModules]} />
              </div>
              <div data-tour="tags-status">
                <SelectControl id="tags-status-filter" label="Situação" value={filters.status}
                  onChange={(value) => apply({ status: value })}
                  options={[{ value: '', label: 'Todas as situações' }, { value: 'active', label: 'Ativas' }, { value: 'inactive', label: 'Inativas' }]} />
              </div>
            </>}
            columns={[
              {
                id: 'actions',
                label: 'Ações',
                width: 130,
                compactWidth: 112,
                locked: true,
                render: (tag) => (
                  <div className="business-list__actions">
                    {can('view') && (
                      <Button
                        iconOnly
                        tone="primary"
                        leftIconClass="fa fa-info"
                        title="Visualizar cadastro"
                        aria-label={`Visualizar etiqueta ${tag.name}`}
                        onClick={(event) => {
                          trigger.current = event.currentTarget;
                          setPreview(tag);
                        }}
                      />
                    )}
                    {writable && can('update') && !tag.system_key && (
                      <Button
                        iconOnly
                        tone="primary"
                        rowEdit leftIconClass="fa fa-pencil"
                        title="Editar cadastro"
                        aria-label={`Editar etiqueta ${tag.name}`}
                        onClick={(event) => record.open(event.currentTarget, (close) =>
                          <TagEditor tag={tag} onClose={close} />,
                        )}
                      />
                    )}
                    {writable && can('delete') && !tag.system_key && (
                      <Button
                        iconOnly
                        tone="danger"
                        leftIconClass="fa fa-eraser"
                        title={tag.people_count || tag.commercial_assigned ? 'Etiqueta vinculada: use Editar cadastro para inativar' : 'Excluir etiqueta'}
                        aria-label={`Excluir etiqueta ${tag.name}`}
                        disabled={Boolean(tag.people_count || tag.commercial_assigned)}
                        aria-haspopup="dialog"
                        onClick={(event) => {
                          trigger.current = event.currentTarget;
                          setDeleting(tag);
                        }}
                      />
                    )}
                  </div>
                ),
              },
              {
                id: 'name',
                label: 'Etiqueta',
                width: 220,
                compact: true,
                render: (tag) => (
                  <TagLabel
                    name={tag.name}
                    color={tag.color}
                    special={Boolean(tag.system_key)}
                  />
                ),
              },
              {
                id: 'active',
                label: 'Situação',
                width: 120,
                compact: true,
                render: (tag) => <StatusLabel active={tag.active} />,
              },
              {
                id: 'module',
                label: 'Módulo',
                width: 150,
                render: (tag) => tag.system_key
                  ? 'Sistema'
                  : tagModules.find((module) => module.value === tag.module)?.label ?? 'Cadastro anterior',
              },
            ]}
          />
        </div>
      ) : (
        <CardBox>
          <p>Use Cadastrar para incluir uma etiqueta nesta conta.</p>
        </CardBox>
      )}
      {deleting && (
        <Modal open bootstrap manageFocus size="small" title="Excluir etiqueta" onClose={() => { setDeleting(undefined); trigger.current?.focus(); }}>
          <JsonForm action={`@/etiquetas/${deleting.id}`} method="delete" onSuccess={() => { setDeleting(undefined); trigger.current?.focus(); }} options={{ preserveScroll: true }}>
            {({ processing }) => (
              <>
                <p>Excluir a etiqueta {deleting.name}? Esta ação não pode ser desfeita.</p>
                <div className="business-form__actions-inline">
                  <Button tone="white" disabled={processing} onClick={() => { setDeleting(undefined); trigger.current?.focus(); }}>Cancelar</Button>
                  <Button type="submit" tone="danger" disabled={processing}>Excluir</Button>
                </div>
              </>
            )}
          </JsonForm>
        </Modal>
      )}
      {formOpen && <TagEditor key={directVersion} tag={tag} onClose={closeDirectEditor}
        onSave={() => setDirectVersion((version) => version + 1)} />}
      {preview && (
        <AccessPreview
          base={to('@/etiquetas')}
          size="default"
          row={preview}
          onClose={() => {
            setPreview(undefined);
            trigger.current?.focus();
          }}
        />
      )}
    </ModuleLayout>
  );
}
