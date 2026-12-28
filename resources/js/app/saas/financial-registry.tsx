import { useEffect, useState } from 'react';
import Button from '@/components/Button/Button';
import CardBox from '@/components/CardBox/CardBox';
import Label from '@/components/Label/Label';
import NestableRow from '@/components/NestableRow/NestableRow';
import { useContextUrl } from '@/hooks/useContextUrl';
import { useApiPage } from '@/hooks/useApiPage';
import { apiRequest } from '@/utils/apiRequest';
import RegistryEditor, { type RegistryEdit, type RegistryEntry } from './RegistryEditor';
import SaasLayout from './SaasLayout';
import '@/components/BusinessList/BusinessList.css';
import './Organization.css';

type Company = { code: string; name: string; create: boolean; update: boolean; delete: boolean };
type BranchPage = { data: RegistryEntry[]; current_page: number; last_page: number };
type BranchProps = {
  base: string;
  company: Company;
  revision: number;
  edit: (value: RegistryEdit) => void;
};

function Expand({ expanded, name, toggle }: { expanded: boolean; name: string; toggle: () => void }) {
  return <span className="organization-tree__controls">
    <Button iconOnly tone="white" leftIconClass={expanded ? 'fa fa-minus' : 'fa fa-plus'}
      aria-expanded={expanded} aria-label={(expanded ? 'Recolher ' : 'Expandir ') + name} onClick={toggle} />
  </span>;
}

function Branch({ base, company, revision, edit, parent }: BranchProps & { parent?: number }) {
  const [page, setPage] = useState(1);
  const [data, setData] = useState<BranchPage>();
  const [failure, setFailure] = useState('');
  const [expanded, setExpanded] = useState<number[]>([]);

  useEffect(() => {
    const request = new AbortController();
    const params = new URLSearchParams({ page: String(page) });
    if (parent !== undefined) params.set('parent', String(parent));
    setFailure('');
    void apiRequest<BranchPage>(base + '?' + params, { signal: request.signal }).then((result) => {
      if (request.signal.aborted) return;
      if (page > result.last_page) setPage(result.last_page);
      else setData(result);
    }).catch((error: unknown) => {
      if (!request.signal.aborted) {
        setData(undefined);
        setFailure(error instanceof Error ? error.message : 'Não foi possível abrir este grupo.');
      }
    });
    return () => request.abort();
  }, [base, page, parent, revision]);

  if (failure) return <p role="alert" className="organization-tree__empty">{failure}</p>;
  if (!data) return <p role="status" className="organization-tree__empty">Carregando…</p>;
  if (!data.data.length) return <p className="organization-tree__empty">Nenhum registro neste grupo.</p>;

  return <>
    <ul className="organization-tree__branch">
      {data.data.map((entry) => {
        const open = expanded.includes(entry.id);
        return <li key={entry.id}>
          <NestableRow className="organization-tree__row">
            {!entry.analytical && <Expand name={entry.name} expanded={open} toggle={() => setExpanded((current) =>
              open ? current.filter((id) => id !== entry.id) : [...current, entry.id])} />}
            <div className="organization-tree__entry">
              <strong>{entry.name}</strong><Label variant="inverse">{entry.analytical ? 'Analítico' : 'Sintético'}</Label>
            </div>
            <div className="business-list__actions organization-tree__actions">
              {company.create && !entry.analytical && <Button tone="primary" iconOnly leftIconClass="fa fa-plus"
                aria-label={'Adicionar filho em ' + entry.name} onClick={() => edit({ base, parent: entry })} />}
              {company.update && <Button tone="primary" iconOnly leftIconClass="fa fa-pencil"
                aria-label={'Editar ' + entry.name} onClick={() => edit({ base, entry })} />}
              {company.delete && <Button tone="danger" iconOnly leftIconClass="fa fa-trash"
                aria-label={'Excluir ' + entry.name} onClick={() => edit({ base, entry, remove: true })} />}
            </div>
          </NestableRow>
          {!entry.analytical && open && <Branch base={base} company={company} revision={revision} edit={edit} parent={entry.id} />}
        </li>;
      })}
    </ul>
    {data.last_page > 1 && <nav className="organization-tree__pagination" aria-label="Páginas do grupo">
      <Button tone="white" disabled={page <= 1} onClick={() => setPage(page - 1)}>Anterior</Button>
      <span>Página {page} de {data.last_page}</span>
      <Button tone="white" disabled={page >= data.last_page} onClick={() => setPage(page + 1)}>Próxima</Button>
    </nav>}
  </>;
}

export default function FinancialRegistry({ kind, companies }: { kind: 'plan' | 'center'; companies: Company[] }) {
  const { props: { auth } } = useApiPage();
  const resolve = useContextUrl();
  const [expanded, setExpanded] = useState<string[]>(companies.length === 1 ? [companies[0].code] : []);
  const [edit, setEdit] = useState<RegistryEdit>();
  const [revision, setRevision] = useState(0);
  const title = kind === 'plan' ? 'Plano de contas' : 'Centros de custo';
  const segment = kind === 'plan' ? 'plano-de-contas' : 'centros-de-custo';
  const readOnly = auth.inspection_mode === 'read-only';

  return <SaasLayout tenant title={title} breadcrumb={[{ label: 'Cadastros' }, { label: title }]}>
    <CardBox className="organization-tree" data-tour="financial-registry-tree">
      {companies.length === 0 && <p className="organization-tree__empty">Nenhuma empresa da área de trabalho disponível.</p>}
      {companies.map((company) => {
        const base = resolve('@/empresa/' + company.code + '/' + segment);
        const open = expanded.includes(company.code);
        const permissions = readOnly ? { ...company, create: false, update: false, delete: false } : company;
        return <div key={company.code}>
          <NestableRow className="organization-tree__row">
            <Expand name={company.name} expanded={open} toggle={() => setExpanded((current) =>
              open ? current.filter((code) => code !== company.code) : [...current, company.code])} />
            <div className="organization-tree__entry"><strong>{company.name}</strong></div>
            {permissions.create && <Button tone="primary" iconOnly leftIconClass="fa fa-plus"
              aria-label={'Adicionar em ' + company.name} onClick={() => {
                if (!open) setExpanded((current) => [...current, company.code]);
                setEdit({ base });
              }} />}
          </NestableRow>
          {open && <Branch base={base} company={permissions} edit={setEdit} revision={revision} />}
        </div>;
      })}
    </CardBox>
    {edit && <RegistryEditor edit={edit} onClose={() => setEdit(undefined)} onSave={() => {
      setEdit(undefined);
      setRevision((current) => current + 1);
    }} />}
  </SaasLayout>;
}
