import { useEffect, useState } from 'react';
import Button from '@/components/Button/Button';
import CardBox from '@/components/CardBox/CardBox';
import Label from '@/components/Label/Label';
import MainTableSearch from '@/components/MainTable/MainTableSearch';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import { natureLabels, registryTypeLabel, resultLabels } from './FinancialRegistryFields';
import FinancialBranchDisclosure from './FinancialBranchDisclosure';
import FinancialRegistryExport from './FinancialRegistryExport';
import NestableRow from '@/components/NestableRow/NestableRow';
import { useContextUrl } from '@/hooks/useContextUrl';
import { useApiPage } from '@/hooks/useApiPage';
import { apiRequest } from '@/utils/apiRequest';
import { editRowOnDoubleClick } from '@/utils/editRowOnDoubleClick';
import ItemRegistryEditor, { type RegistryEdit, type RegistryEntry } from '@/app/modules/items/ItemRegistryEditor';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import { useRecordDetails } from '@/app/shared/useRecordDetails';
import '@/components/MainTable/MainTable.css';
import '@/styles/footable-icons.css';
import '@/app/modules/organization/Organization.css';
import './FinancialRegistryTree.css';

type Abilities = Record<'create' | 'update' | 'delete' | 'activate' | 'deactivate', boolean>;
type BranchPage = { data: RegistryEntry[]; ancestors?: RegistryEntry[]; current_page: number; last_page: number };
type SearchBranches = Map<number | null, RegistryEntry[]>;
type Expansion = { all: boolean; exceptions: Set<number> };

const expandedSearch: Expansion = { all: true, exceptions: new Set() };
type BranchProps = {
  base: string;
  kind: 'plan' | 'center';
  abilities: Abilities;
  revision: number;
  isExpanded: (id: number) => boolean;
  toggle: (id: number) => void;
  edit: (control: HTMLElement, value: RegistryEdit) => void;
};
const readOnlyAbilities: Abilities = { create: false, update: false, delete: false, activate: false, deactivate: false };

const natureIcons = {
  asset: 'ti-wallet',
  liability: 'ti-credit-card',
  equity: 'ti-layers',
  result: 'ti-bar-chart',
} satisfies Record<keyof typeof natureLabels, string>;

const resultIcons = {
  revenue: 'ti-arrow-circle-up',
  expense: 'ti-arrow-circle-down',
  cost: 'ti-receipt',
} satisfies Record<keyof typeof resultLabels, string>;

function FinancialClassificationIcons({ nature, result_classification: classification }: RegistryEntry) {
  if (!nature) return <span>Configuração pendente</span>;

  const natureTitle = 'Natureza: ' + natureLabels[nature];
  const classificationTitle = classification ? 'Classificação: ' + resultLabels[classification] : '';

  return <span className="financial-tree__classifications">
    <span role="img" aria-label={natureTitle} title={natureTitle}
      className={'financial-tree__icon financial-tree__icon--' + nature}>
      <i className={natureIcons[nature]} aria-hidden="true" />
    </span>
    {classification && <span role="img" aria-label={classificationTitle} title={classificationTitle}
      className={'financial-tree__icon financial-tree__icon--' + classification}>
      <i className={resultIcons[classification]} aria-hidden="true" />
    </span>}
  </span>;
}

function Expand({ expanded, name, toggle }: { expanded: boolean; name: string; toggle: () => void }) {
  return <button type="button" className="organization-table__toggle financial-tree__toggle"
    aria-expanded={expanded} aria-label={(expanded ? 'Recolher ' : 'Expandir ') + name} onClick={toggle}>
    <span aria-hidden="true" />
  </button>;
}

function groupSearchResults(page: BranchPage): SearchBranches {
  const entries = new Map((page.ancestors ?? []).map((entry) => [entry.id, entry]));
  for (const match of page.data) entries.set(match.id, match);

  const branches: SearchBranches = new Map();
  for (const entry of entries.values()) {
    const parentId = entry.parent_id ?? null;
    const superior = parentId === null ? undefined : entries.get(parentId);
    const row = superior ? {
      ...entry, parent_name: superior.name, parent_code: superior.code, parent_nature: superior.nature,
      parent_result_classification: superior.result_classification,
    } : entry;
    const siblings = branches.get(parentId) ?? [];
    siblings.push(row);
    branches.set(parentId, siblings);
  }
  for (const siblings of branches.values()) siblings.sort((a, b) =>
    (a.code?.length ?? 0) - (b.code?.length ?? 0) || (a.code ?? '').localeCompare(b.code ?? ''));

  return branches;
}

function Branch({ depth = 0, parent, search = '', ...branch }: BranchProps & {
  depth?: number; parent?: number; search?: string;
}) {
  const { base, abilities, revision } = branch;
  const [page, setPage] = useState(1);
  const [data, setData] = useState<BranchPage>();
  const [failure, setFailure] = useState('');

  useEffect(() => {
    const request = new AbortController();
    const params = new URLSearchParams({ page: String(page) });
    if (parent !== undefined) params.set('parent', String(parent));
    if (search) params.set('search', search);
    setFailure('');
    void apiRequest<BranchPage>(base + '/registros?' + params, { signal: request.signal }).then((result) => {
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
  }, [base, page, parent, search, abilities, revision]);

  if (failure) return <p role="alert" className="organization-tree__empty">{failure}</p>;
  if (!data) return <p role="status" className="organization-tree__empty">Carregando…</p>;
  if (!data.data.length) return <p className="organization-tree__empty">
    {search ? 'Nenhum registro encontrado.' : 'Nenhum registro neste grupo.'}
  </p>;

  const filtered = search ? groupSearchResults(data) : undefined;
  const entries = filtered ? filtered.get(null) ?? [] : data.data;

  return <>
    <BranchRows {...branch} depth={depth} entries={entries} filtered={filtered} />
    {data.last_page > 1 && <nav className="organization-tree__pagination" aria-label="Páginas do grupo">
      <Button tone="white" disabled={page <= 1} onClick={() => setPage(page - 1)}>Anterior</Button>
      <span>Página {page} de {data.last_page}</span>
      <Button tone="white" disabled={page >= data.last_page} onClick={() => setPage(page + 1)}>Próxima</Button>
    </nav>}
  </>;
}

function BranchRows({ depth, entries, filtered, ...branch }: BranchProps & {
  depth: number; entries: RegistryEntry[]; filtered?: SearchBranches;
}) {
  const { base, kind, abilities, isExpanded, toggle, edit } = branch;
  return <ul className="financial-tree__branch" data-indent={depth > 0 && depth <= 6 ? true : undefined}>
    {entries.map((entry) => {
      const children = filtered?.get(entry.id);
      const canExpand = !entry.analytical && (!filtered || Boolean(children?.length));
      const open = canExpand && isExpanded(entry.id);
      const childBlock = !entry.active ? 'Ative o registro para incluir filhos.'
        : kind === 'plan' && !entry.nature ? 'Defina a natureza antes de incluir filhos.' : undefined;
      return <li key={entry.id}>
        <NestableRow className={'organization-tree__row financial-tree__row' + (entry.analytical ? '' : ' financial-tree__row--group')}
          onDoubleClick={(event) => editRowOnDoubleClick(event, '.financial-tree__row')}>
          {!canExpand
            ? <span className="financial-tree__spacer" aria-hidden="true" />
            : <Expand name={entry.name} expanded={open} toggle={() => toggle(entry.id)} />}
          <div className="organization-tree__entry">
            <strong>{entry.code} {entry.name}</strong>
            <span className="financial-tree__column">
              <Label variant="inverse">{registryTypeLabel(Boolean(entry.analytical))}</Label>
            </span>
            <span className="financial-tree__column">
              <Label variant={entry.active ? 'success' : 'danger'}>{entry.active ? 'Ativa' : 'Inativa'}</Label>
            </span>
            {kind === 'plan' && <span className="financial-tree__column"><FinancialClassificationIcons {...entry} /></span>}
          </div>
          <div className="business-list__actions organization-tree__actions">
            {abilities.create && !entry.analytical && <Button tone="primary" iconOnly leftIconClass="fa fa-plus"
              disabled={Boolean(childBlock)} title={childBlock}
              aria-label={'Adicionar filho em ' + entry.name} onClick={(event) => edit(event.currentTarget, { base, kind, parent: entry })} />}
            {abilities.update && <Button tone="primary" iconOnly rowEdit leftIconClass="fa fa-pencil"
              aria-label={'Editar ' + entry.name} onClick={(event) => edit(event.currentTarget, { base, kind, entry })} />}
            {abilities.delete && !entry.protected_root && <Button tone="danger" iconOnly leftIconClass="fa fa-eraser"
              aria-label={'Excluir ' + entry.name} onClick={(event) => edit(event.currentTarget, { base, kind, entry, remove: true })} />}
          </div>
        </NestableRow>
        {canExpand && <FinancialBranchDisclosure open={open}>
          {filtered
            ? <BranchRows {...branch} entries={children ?? []} filtered={filtered} depth={depth + 1} />
            : <Branch {...branch} parent={entry.id} depth={depth + 1} />}
        </FinancialBranchDisclosure>}
      </li>;
    })}
  </ul>;
}

export default function FinancialRegistry({ kind, abilities, edit_entry: entry }: {
  kind: 'plan' | 'center'; abilities: Abilities; edit_entry?: RegistryEntry | null;
}) {
  const resolve = useContextUrl();
  const { navigate, url } = useApiPage();
  const base = resolve(kind === 'plan' ? '@/plano-de-contas' : '@/centros-de-custo');
  const title = kind === 'plan' ? 'Plano de contas' : 'Centros de custos';

  if (entry) {
    const returnToTree = () => { void navigate(base, { replace: true }); };
    return <ModuleLayout tenant title={title}>
      <ItemRegistryEditor key={entry.id} inline edit={{
        base, kind, entry, canChangeStatus: entry.active ? abilities.deactivate : abilities.activate,
      }} onClose={returnToTree} onSave={returnToTree} />
    </ModuleLayout>;
  }

  const search = new URL(url, window.location.origin).searchParams.get('search')?.trim().slice(0, 120) ?? '';
  return <RegistryTree key={base} base={base} kind={kind} title={title} abilities={abilities} search={search} />;
}

function RegistryTree({ base, kind, title, abilities, search }: {
  base: string; kind: BranchProps['kind']; title: string; abilities: Abilities; search: string;
}) {
  const { props: { auth } } = useApiPage();
  const { query, setQuery, submit } = useMainTableFilters(base, search);
  const [edit, setEdit] = useState<RegistryEdit>();
  const [exportFailure, setExportFailure] = useState('');
  const [revision, setRevision] = useState(0);
  const [originalExpansion, setOriginalExpansion] = useState<Expansion>(() => ({ all: false, exceptions: new Set() }));
  const [searchExpansion, setSearchExpansion] = useState<{ term: string; state: Expansion }>();
  const expansion = !search ? originalExpansion
    : searchExpansion?.term === search ? searchExpansion.state : expandedSearch;

  function setExpansion(next: Expansion) {
    if (search) setSearchExpansion({ term: search, state: next });
    else setOriginalExpansion(next);
  }
  const record = useRecordDetails();
  const readOnly = auth.inspection_mode === 'read-only';
  const permissions = readOnly ? readOnlyAbilities : abilities;

  function openEditor(trigger: HTMLElement, value: RegistryEdit) {
    if (value.remove) setEdit(value);
    else record.open(trigger, (close) => <ItemRegistryEditor edit={{ ...value, canChangeStatus: value.entry && !value.entry.active ? permissions.activate : permissions.deactivate }}
      onClose={close} onSave={refreshTree} />);
  }

  function refreshTree() {
    setRevision((value) => value + 1);
  }

  function toggleGroup(id: number) {
    const next = new Set(expansion.exceptions);
    if (next.has(id)) next.delete(id);
    else next.add(id);
    setExpansion({ all: expansion.all, exceptions: next });
  }

  return <ModuleLayout tenant title={title} records recordDetails={record.details} onCloseRecord={record.close}
    registration={permissions.create ? { render: (close) => <ItemRegistryEditor edit={{ base, kind, canChangeStatus: permissions.deactivate }} onClose={close} onSave={refreshTree} /> } : undefined}>
    <CardBox className="organization-tree financial-tree" data-tour="financial-registry-tree">
      <div className="financial-tree__toolbar">
        <MainTableSearch label={'Buscar em ' + title.toLowerCase()} placeholder="Buscar por código ou nome"
          value={query} onChange={setQuery} onSubmit={submit} maxLength={120} tour="financial-registry-search" />
        <div className="financial-tree__toolbar-actions" data-tour="financial-registry-expand">
          <Button tone="inverse" size="sm" iconOnly leftIconClass="fa fa-plus-circle"
            title="Expandir tudo" aria-label="Expandir tudo"
            disabled={expansion.all && expansion.exceptions.size === 0}
            onClick={() => setExpansion({ all: true, exceptions: new Set() })} />
          <Button tone="inverse" size="sm" iconOnly leftIconClass="fa fa-minus-circle"
            title="Recolher tudo" aria-label="Recolher tudo"
            disabled={!expansion.all && expansion.exceptions.size === 0}
            onClick={() => setExpansion({ all: false, exceptions: new Set() })} />
        </div>
        <FinancialRegistryExport base={base} search={search} onFailure={setExportFailure} />
      </div>
      {exportFailure && <p role="alert" className="organization-tree__empty">{exportFailure}</p>}
      <Branch key={search} base={base} kind={kind} abilities={permissions} revision={revision} edit={openEditor} search={search}
        isExpanded={(id) => expansion.all !== expansion.exceptions.has(id)} toggle={toggleGroup} />
    </CardBox>
    {edit && <ItemRegistryEditor edit={edit} onClose={() => setEdit(undefined)} onSave={() => {
      setEdit(undefined);
      refreshTree();
    }} />}
  </ModuleLayout>;
}
