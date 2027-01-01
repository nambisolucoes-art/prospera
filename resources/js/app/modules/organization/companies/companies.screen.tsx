import { useRef, useState } from 'react';
import MainTable, {
  type PageSummary,
} from '@/components/MainTable/MainTable';
import MainTableSearch from '@/components/MainTable/MainTableSearch';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import Button from '@/components/Button/Button';
import SelectControl from '@/components/SelectControl/SelectControl';
import StatusLabel from '@/components/StatusLabel/StatusLabel';
import { useApiPage } from '@/hooks/useApiPage';
import type { SessionProps } from '@/types/Session.types';
import CompanyForm from './company-form.screen';
import RemoteRecordForm from '@/app/shared/RemoteRecordForm';
import { useRecordDetails } from '@/app/shared/useRecordDetails';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import CompanyPreview from './CompanyPreview';
import PromoteCompanyDialog from './PromoteCompanyDialog';
import TableLabel from '@/components/TableLabel/TableLabel';
import type { CompanyRow } from '@/app/modules/organization/Organization.types';
export default function Companies({
  companies,
  filters,
}: {
  companies: PageSummary & { data: CompanyRow[] };
  filters: { search: string; status: string };
}) {
  const record = useRecordDetails();
  const { auth } = useApiPage<SessionProps>().props;
  const writable = auth.inspection_mode !== 'read-only';
  const can = (action: string) =>
    auth.permissions.includes(`account.companies.${action}`);
  const [preview, setPreview] = useState<CompanyRow>();
  const [promoting, setPromoting] = useState<CompanyRow>();
  const trigger = useRef<HTMLElement | null>(null);
  const { query, setQuery, submit, apply } = useMainTableFilters('@/empresas', filters.search);
  return (
    <ModuleLayout
      tenant
      title="Empresas"
      records recordDetails={record.details} onCloseRecord={record.close}
      registration={writable && can('create') ? { render: (close) => (
        <RemoteRecordForm form={CompanyForm} href={'@/empresas/cadastrar'} onCancel={close} />
      ) } : undefined}
    >
      <div data-tour="companies-list">
        <MainTable
          label="Empresas"
          preferenceKey="companies"
          page={companies}
          rows={companies.data}
          rowKey={(company) => company.id}
          empty={filters.search || filters.status ? 'Nenhuma empresa encontrada.' : 'Nenhuma empresa cadastrada.'}
          filters={<>
            <MainTableSearch tour="companies-search" label="Buscar empresas" placeholder="Buscar por nome, código ou CNPJ"
              value={query} onChange={setQuery} onSubmit={submit} maxLength={100} />
            <div data-tour="companies-status">
              <SelectControl id="companies-status-filter" label="Situação" value={filters.status}
                onChange={(value) => apply({ status: value })}
                options={[{ value: '', label: 'Todas as situações' }, { value: 'active', label: 'Ativas' }, { value: 'inactive', label: 'Inativas' }]} />
            </div>
          </>}
          columns={[
            {
              id: 'actions',
              label: 'Ações',
              width: 130,
              compactWidth: 116,
              locked: true,
              render: (company) => (
                <div className="business-list__actions">
                  {can('view') && (
                    <Button
                      iconOnly
                      tone="primary"
                      leftIconClass="fa fa-info"
                      title="Visualizar cadastro"
                      aria-label={`Visualizar empresa ${company.name}`}
                      aria-haspopup="dialog"
                      onClick={(event) => {
                        trigger.current = event.currentTarget;
                        setPreview(company);
                      }}
                    />
                  )}
                  {writable && can('update') && (
                    <Button
                      onClick={(event) => record.remote(event.currentTarget, CompanyForm, `@/empresas/${company.id}/editar`)}
                      iconOnly
                      tone="primary"
                      rowEdit leftIconClass="fa fa-pencil"
                      title="Editar cadastro"
                      aria-label={`Editar empresa ${company.name}`}
                    />
                  )}
                  {writable && can('promote') && company.active && !company.is_primary && (
                    <Button
                      iconOnly
                      tone="primary"
                      leftIconClass="fa fa-star-o"
                      title="Definir como empresa principal"
                      aria-label={`Definir ${company.name} como empresa principal`}
                      aria-haspopup="dialog"
                      onClick={() => setPromoting(company)}
                    />
                  )}
                </div>
              ),
            },
            {
              id: 'name',
              label: 'Razão social ou nome',
              width: 260,
              compact: true,
              render: (company) => <strong title={company.name}>{company.name}</strong>,
            },
            {
              id: 'trade_name',
              label: 'Nome fantasia',
              hideBelow: 800,
              width: 200,
              render: (company) => company.trade_name || 'Não informado',
            },
            {
              id: 'document',
              label: 'CNPJ ou CPF',
              width: 170,
              render: (company) => company.document_label ?? 'Não informado',
            },
            {
              id: 'establishments',
              label: 'Estabelecimentos',
              hideBelow: 800,
              width: 140,
              render: (company) => company.establishments_count ?? 0,
            },
            {
              id: 'active',
              label: 'Situação',
              width: 230,
              compact: true,
              render: (company) => <>
                <StatusLabel active={company.active} />
                {company.is_primary && <> <TableLabel tone="primary">Principal</TableLabel></>}
              </>,
            },
          ]}
        />
      </div>
      {promoting && <PromoteCompanyDialog company={promoting} onClose={() => setPromoting(undefined)} />}
      {preview && (
        <CompanyPreview
          company={preview}
          onClose={() => {
            setPreview(undefined);
            requestAnimationFrame(() => trigger.current?.focus());
          }}
        />
      )}
    </ModuleLayout>
  );
}
