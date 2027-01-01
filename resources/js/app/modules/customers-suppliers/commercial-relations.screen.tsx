import { useRef, useState } from 'react';
import MainTable, { type PageSummary } from '@/components/MainTable/MainTable';
import MainTableSearch from '@/components/MainTable/MainTableSearch';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import Button from '@/components/Button/Button';
import SelectControl from '@/components/SelectControl/SelectControl';
import StatusLabel from '@/components/StatusLabel/StatusLabel';
import TagLabel from '@/components/TagLabel/TagLabel';
import TagMarquee from '@/components/TagMarquee/TagMarquee';
import { useApiForm } from '@/hooks/useApiForm';
import { useApiPage } from '@/hooks/useApiPage';
import type { SessionProps } from '@/types/Session.types';
import { contextualUrl } from '@/utils/organizationContext';
import PersonPreview from '@/app/modules/people/PersonPreview';
import CommercialRegistration from './commercial-registration.screen';
import RemoteRecordForm from '@/app/shared/RemoteRecordForm';
import { useRecordDetails } from '@/app/shared/useRecordDetails';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import './CommercialRelations.css';
import '@/app/modules/people/Directory.css';

type Role = 'customer' | 'supplier';
type Company = { id: number; code: string; name: string; can_create: boolean };
type Relation = {
  id: number;
  person_id: number;
  name: string;
  email: string | null;
  tags: { id: number; name: string; color: string }[];
  document: string;
  active: boolean;
  company: { id: number; code: string; name: string; active: boolean };
  can_activate: boolean;
  can_deactivate: boolean;
  can_view: boolean;
  can_edit: boolean;
};

const copy = {
  customer: { title: 'Clientes', singular: 'cliente', segment: 'clientes', empty: 'Nenhum cliente nas empresas desta área de trabalho.' },
  supplier: { title: 'Fornecedores', singular: 'fornecedor', segment: 'fornecedores', empty: 'Nenhum fornecedor nas empresas desta área de trabalho.' },
};

// Clientes e Fornecedores (E07): projeção das relações das empresas das unidades da URL.
export default function CommercialRelations({ role, relations, companies, filters }: {
  role: Role;
  relations: PageSummary & { data: Relation[] };
  companies: Company[];
  filters: { search: string; status: string; company: string };
}) {
  const record = useRecordDetails();
  const { props, url } = useApiPage<SessionProps>();
  const text = copy[role];
  const writable = props.auth.inspection_mode !== 'read-only';
  const canRegister = companies.some((company) => company.can_create);
  const registrationUrl = contextualUrl(`~/${text.segment}/cadastrar`, url);
  const { query, setQuery, submit, apply } = useMainTableFilters(`~/${text.segment}`, filters.search);
  const trigger = useRef<HTMLElement | null>(null);
  const [preview, setPreview] = useState<Relation>();
  const status = useApiForm({});
  const base = (relation: Relation) => `@/empresa/${relation.company.code}/${text.segment}/${relation.id}`;
  const close = (reset: () => void) => {
    reset();
    trigger.current?.focus();
  };

  return (
    <ModuleLayout
      tenant
      title={text.title}
      breadcrumb={[{ label: text.title }]}
      records recordDetails={record.details} onCloseRecord={record.close}
      registration={writable && canRegister ? { render: (close) => (
        <RemoteRecordForm form={CommercialRegistration} href={registrationUrl} onCancel={close} />
      ) } : undefined}
    >
      <div className="commercial-relations__directory" data-tour="commercial-list">
        <MainTable
          label={text.title}
          preferenceKey={`commercial-${role}`}
          page={relations}
          rows={relations.data}
          rowKey={(relation) => relation.id}
          empty={filters.search || filters.status || filters.company ? 'Nenhuma relação encontrada.' : text.empty}
          filters={<>
            <MainTableSearch tour="commercial-search" label={`Buscar ${text.title.toLowerCase()}`}
              placeholder="Nome, e-mail, CPF ou CNPJ" value={query} onChange={setQuery} onSubmit={submit} />
            <div data-tour="commercial-status"><SelectControl id="commercial-status" label="Situação" value={filters.status}
              options={[{ value: '', label: 'Todas as situações' }, { value: 'active', label: 'Ativos' }, { value: 'inactive', label: 'Inativos' }]}
              onChange={(value) => apply({ status: value })} /></div>
            {companies.length > 1 && (
              <div data-tour="commercial-company"><SelectControl id="commercial-company" label="Empresa" value={filters.company}
                options={[{ value: '', label: 'Todas as empresas' }, ...companies.map((company) => ({ value: company.code, label: company.name }))]}
                onChange={(value) => apply({ empresa: value })} /></div>
            )}
          </>}
          columns={[
            {
              id: 'actions',
              label: 'Ações',
              width: 130,
              compactWidth: 116,
              locked: true,
              render: (relation) => (
                <div className="business-list__actions">
                  {relation.can_view && (
                    <Button iconOnly tone="primary" leftIconClass="fa fa-info" title="Visualizar cadastro"
                      aria-label={`Visualizar ${text.singular} ${relation.name}`} aria-haspopup="dialog"
                      onClick={(event) => { trigger.current = event.currentTarget; setPreview(relation); }} />
                  )}
                  {writable && relation.company.active && relation.can_edit && (
                    <Button iconOnly tone="primary" rowEdit leftIconClass="fa fa-pencil" title={`Editar ${text.singular}`}
                      aria-label={`Editar ${text.singular} ${relation.name} em ${relation.company.name}`}
                      onClick={(event) => record.remote(event.currentTarget, CommercialRegistration, contextualUrl(`~/${text.segment}/${relation.company.code}/${relation.id}/editar`, url))} />
                  )}
                  {writable && relation.company.active && (
                    relation.active && relation.can_deactivate ? (
                      <Button iconOnly tone="danger" leftIconClass="fa fa-ban" title={`Inativar ${text.singular}`}
                        aria-label={`Inativar ${text.singular} ${relation.name} em ${relation.company.name}`} disabled={status.processing}
                        onClick={() => status.submit('patch', `${base(relation)}/inativar`, { preserveScroll: true })} />
                    ) : !relation.active && relation.can_activate && (
                      <Button iconOnly tone="success" leftIconClass="fa fa-check" title={`Ativar ${text.singular}`}
                        aria-label={`Ativar ${text.singular} ${relation.name} em ${relation.company.name}`} disabled={status.processing}
                        onClick={() => status.submit('patch', `${base(relation)}/ativar`, { preserveScroll: true })} />
                    )
                  )}
                </div>
              ),
            },
            {
              id: 'name',
              label: 'Nome',
              width: 220,
              compact: true,
              render: (relation) => (
                <>
                  <strong title={relation.name}>{relation.name}</strong>
                  {companies.length > 1 && (
                    <span className="commercial-relations__compact-company">{relation.company.name}</span>
                  )}
                </>
              ),
            },
            { id: 'document', label: 'CPF ou CNPJ', width: 170, render: (relation) => relation.document },
            ...(companies.length > 1 ? [{ id: 'company', label: 'Empresa', width: 180, render: (relation: Relation) => relation.company.name }] : []),
            { id: 'status', label: 'Situação', width: 110, compact: true, render: (relation) => <StatusLabel active={relation.active} masculine /> },
            {
              id: 'tags', label: 'Etiquetas', width: 200,
              render: (relation) => relation.tags.length > 0
                ? <TagMarquee>{relation.tags.map((tag) => <TagLabel key={tag.id} name={tag.name} color={tag.color} />)}</TagMarquee>
                : 'Não informado',
            },
            { id: 'email', label: 'E-mail', width: 220, render: (relation) => relation.email ?? 'Não informado' },
          ]}
        />
      </div>
      {status.errors._form && <p className="formField__error" role="alert">{status.errors._form}</p>}
      {preview && (
        <PersonPreview name={preview.name} endpoint={`${base(preview)}/visualizar`}
          onClose={() => close(() => setPreview(undefined))} />
      )}
    </ModuleLayout>
  );
}
