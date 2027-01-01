import { useState } from 'react';
import Link from '@/components/AppLink/AppLink';
import MainTable, { type PageSummary } from '@/components/MainTable/MainTable';
import MainTableSearch from '@/components/MainTable/MainTableSearch';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import Button from '@/components/Button/Button';
import Label from '@/components/Label/Label';
import SelectControl from '@/components/SelectControl/SelectControl';
import StatusLabel from '@/components/StatusLabel/StatusLabel';
import { useApiPage } from '@/hooks/useApiPage';
import AccountForm from '@/app/platform/accounts/account-editor.screen';
import CompanyForm from '@/app/modules/organization/companies/company-form.screen';
import EstablishmentForm from '@/app/modules/organization/establishments/establishment-form.screen';
import CompanyPreview from '@/app/modules/organization/companies/CompanyPreview';
import EstablishmentLabels from '@/app/modules/organization/establishments/EstablishmentLabels';
import EstablishmentPreview from '@/app/modules/organization/establishments/EstablishmentPreview';
import type { Classification } from './Organization.types';
import RemoteRecordForm from '@/app/shared/RemoteRecordForm';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import { useRecordDetails } from '@/app/shared/useRecordDetails';
import '@/styles/footable-icons.css';
import './Organization.css';

type Company = {
  id: number; name: string; trade_name: string | null; active: boolean;
  can_view: boolean; can_update: boolean; can_add_establishments: boolean;
};
type Establishment = Omit<Company, 'can_add_establishments'> & {
  is_primary: boolean; classification: Classification; company_name: string;
};
type Page<Row> = PageSummary & { data: Row[] };
type Row = { kind: 'account'; name: string } | { kind: 'company'; data: Company } | { kind: 'establishment'; data: Establishment; nested?: boolean };
type Preview = { kind: 'company' | 'establishment'; row: { id: number; name: string }; trigger: HTMLElement };

const path = '@/configuracoes/organizacao';
const emptyPage: PageSummary = {
  total: 0, from: null, to: null, current_page: 1, last_page: 1, per_page: 25,
  first_page_url: path, last_page_url: path, prev_page_url: null, next_page_url: null,
};

function UnitPages({ page }: { page: PageSummary }) {
  if (page.last_page <= 1) return null;

  return <nav className="organization-tree__pagination" aria-label="Páginas de estabelecimentos">
    {page.prev_page_url && <Link href={page.prev_page_url} preserveScroll>Anterior</Link>}
    <span>Página {page.current_page} de {page.last_page}</span>
    {page.next_page_url && <Link href={page.next_page_url} preserveScroll>Próxima</Link>}
  </nav>;
}

export default function Organization({ account, companies, focusedCompany, establishments, expandedCompany, branches = {}, filters }: {
  account: { name: string };
  companies: Page<Company> | null;
  focusedCompany: Company | null;
  establishments: Page<Establishment> | null;
  expandedCompany: number | null;
  branches?: Record<number, Page<Establishment>>;
  filters: { search: string; status: string };
}) {
  const { props: { auth }, url } = useApiPage();
  const can = (permission: string) => auth.permissions.includes(permission);
  const writable = auth.inspection_mode !== 'read-only';
  const canCreateCompany = writable && can('account.companies.create');
  const canCreateUnit = writable && can('account.establishments.create');
  const [preview, setPreview] = useState<Preview>();
  const record = useRecordDetails();
  const { query, setQuery, submit, apply } = useMainTableFilters(path, filters.search);
  const companyRows = [...(focusedCompany ? [focusedCompany] : []), ...(companies?.data ?? [])];
  const rows: Row[] = [
    { kind: 'account', name: account.name },
    ...(companies
      ? companyRows.map((data): Row => ({ kind: 'company', data }))
      : (establishments?.data ?? []).map((data): Row => ({ kind: 'establishment', data }))),
  ];
  const branchFor = (companyId: number) =>
    branches[companyId] ?? (companyId === expandedCompany ? establishments : null);
  const opened = companyRows.filter((company) => branchFor(company.id)).map((company) => company.id);
  const allExpanded = companyRows.length > 0 && opened.length === companyRows.length;
  const canExpand = can('account.establishments.list');

  function branchHref(next: 'all' | number[]) {
    const params = new URL(url, window.location.origin).searchParams;
    for (const key of ['unidades', 'unidade_empresa', 'nivel', 'expandir', 'expandidas', 'recolhida']) params.delete(key);
    if (!focusedCompany) params.delete('empresa');
    if (next === 'all') params.set('expandir', '1');
    else if (next.length > 0) params.set('expandidas', next.join(','));
    else if (focusedCompany) params.set('expandidas', '0');
    else params.set('recolhida', '1');
    return path + '?' + params;
  }

  function closePreview() {
    const control = preview?.trigger;
    setPreview(undefined);
    requestAnimationFrame(() => control?.focus({ preventScroll: true }));
  }

  function rowActions(kind: 'company' | 'establishment', row: Company | Establishment) {
    const label = row.trade_name || row.name;
    const segment = kind === 'company' ? 'empresas' : 'estabelecimentos';
    const noun = kind === 'company' ? 'empresa' : 'estabelecimento';
    return <div className="business-list__actions">
      {row.can_view && <Button iconOnly tone="primary" leftIconClass="fa fa-info"
        aria-label={`Visualizar ${noun} ${label}`} aria-haspopup="dialog"
        onClick={(event) => setPreview({ kind, row, trigger: event.currentTarget })} />}
      {writable && row.can_update && <Button iconOnly tone="primary" rowEdit leftIconClass="fa fa-pencil"
        aria-label={`Editar ${noun} ${label}`} onClick={(event) => {
          const href = `@/${segment}/${row.id}/editar?origem=organizacao`;
          if (kind === 'company') record.remote(event.currentTarget, CompanyForm, href);
          else record.remote(event.currentTarget, EstablishmentForm, href);
        }} />}
      {'can_add_establishments' in row && writable && row.active && row.can_add_establishments &&
        <Button iconOnly tone="primary" leftIconClass="fa fa-plus"
          aria-label={`Cadastrar estabelecimento em ${label}`} onClick={(event) => record.remote(
            event.currentTarget, EstablishmentForm, `@/estabelecimentos/cadastrar?empresa=${row.id}&origem=organizacao`,
          )} />}
    </div>;
  }

  function expanded(row: Row) {
    if (row.kind !== 'company') return undefined;
    const page = branchFor(row.data.id);
    if (!page) return undefined;

    return {
      rows: page.data.map((data): Row => ({ kind: 'establishment', data, nested: true })),
      footer: page.data.length === 0
        ? <span>Nenhum estabelecimento cadastrado.</span>
        : page.last_page > 1 ? <UnitPages page={page} /> : undefined,
    };
  }

  return <ModuleLayout tenant title="Organização" records recordDetails={record.details} onCloseRecord={record.close}
    registration={canCreateCompany || canCreateUnit ? { render: (close) => canCreateCompany
      ? <RemoteRecordForm href="@/empresas/cadastrar?origem=organizacao" form={CompanyForm} onCancel={close} />
      : <RemoteRecordForm href="@/estabelecimentos/cadastrar?origem=organizacao" form={EstablishmentForm} onCancel={close} />,
    } : undefined}>
    {can('account.institutional.view') && <div>
      <Button tone="white" href="@/institucional">Perfis institucionais</Button>
    </div>}
    <MainTable<Row> label="Organização" preferenceKey="organization" page={companies ?? establishments ?? emptyPage}
      rows={rows} rowKey={(row) => row.kind === 'account' ? 'account' : `${row.kind}-${row.data.id}`} empty="Nenhum registro encontrado."
      expandRow={expanded}
      toolbarActions={canExpand && companyRows.length > 0 && (
        <Link className="button button--white business-list__toolbar-action" preserveScroll
          href={branchHref(allExpanded ? [] : 'all')} data-tour="organization-expand-all">
          {allExpanded ? 'Recolher tudo' : 'Expandir tudo'}
        </Link>
      )}
      filters={<>
        <MainTableSearch tour="organization-search" label="Buscar na organização"
          placeholder={companies ? 'Buscar empresa por nome, código ou documento' : 'Buscar estabelecimento por nome ou código'}
          value={query} onChange={setQuery} onSubmit={submit} maxLength={100} />
        <SelectControl id="organization-status" label="Situação" value={filters.status}
          onChange={(status) => apply({ status, unidades: '' })}
          options={[{ value: '', label: 'Todas as situações' }, { value: 'active', label: 'Ativos' }, { value: 'inactive', label: 'Inativos' }]} />
      </>}
      columns={[
        { id: 'name', label: 'Nome', width: 260, compact: true, render: (row) => {
          if (row.kind === 'account') return <div data-tour="organization-account">
            <strong>{row.name}</strong>
            <span className="organization-table__kind">Conta contratante</span>
          </div>;
          const label = row.data.trade_name || row.data.name;
          const isExpanded = row.kind === 'company' && Boolean(branchFor(row.data.id));
          if (row.kind === 'establishment') return <div
            className={row.nested ? 'organization-table__unit organization-table__unit--nested' : 'organization-table__unit'}
            data-tour="organization-establishments">
            <strong>{label}</strong>
            <span className="organization-table__kind">{row.nested ? 'Estabelecimento' : row.data.company_name}</span>
            <span className="organization-table__unit-labels">
              <EstablishmentLabels classification={row.data.classification} primary={row.data.is_primary} />
            </span>
          </div>;
          return <div className="organization-table__name" data-tour="organization-companies">
            {canExpand &&
              <Link className="organization-table__toggle" preserveScroll aria-expanded={isExpanded}
                aria-label={`${isExpanded ? 'Recolher' : 'Expandir'} estabelecimentos de ${label}`}
                href={branchHref(isExpanded ? opened.filter((id) => id !== row.data.id) : [...opened, row.data.id])}>
                <span aria-hidden="true" />
              </Link>}
            <strong title={label}>{label}</strong>
            <span className="organization-table__kind">Empresa</span>
          </div>;
        } },
        { id: 'type', label: 'Tipo', width: 230, render: (row) => <Label variant="inverse">
          {row.kind === 'account' ? 'Conta contratante' : row.kind === 'company' ? 'Empresa' : 'Estabelecimento'}
        </Label> },
        { id: 'status', label: 'Situação', width: 150, render: (row) => row.kind === 'account'
          ? null : <StatusLabel active={row.data.active} masculine={row.kind === 'establishment'} /> },
        { id: 'actions', label: 'Ações', width: 128, compactWidth: 120, locked: true, render: (row) => row.kind === 'account'
          ? <div className="business-list__actions">
              {writable && can('account.account-data.update') &&
                <Button iconOnly tone="primary" rowEdit leftIconClass="fa fa-pencil" aria-label="Editar dados da conta"
                  onClick={(event) => record.remote(event.currentTarget, AccountForm, '@/editar?origem=organizacao')} />}
            </div>
          : rowActions(row.kind, row.data) },
      ]} />
    {preview?.kind === 'company' && <CompanyPreview company={preview.row} onClose={closePreview} />}
    {preview?.kind === 'establishment' && <EstablishmentPreview establishment={preview.row} onClose={closePreview} />}
  </ModuleLayout>;
}
