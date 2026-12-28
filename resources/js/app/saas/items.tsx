import { useCallback, useEffect, useRef, useState } from 'react';
import BusinessList from '@/components/BusinessList/BusinessList';
import BusinessListSearch from '@/components/BusinessList/BusinessListSearch';
import { useBusinessListFilters } from '@/components/BusinessList/useBusinessListFilters';
import Button from '@/components/Button/Button';
import CardBox from '@/components/CardBox/CardBox';
import SelectChecklist from '@/components/SelectControl/SelectChecklist';
import SelectControl from '@/components/SelectControl/SelectControl';
import StatusLabel from '@/components/StatusLabel/StatusLabel';
import { useApiPage } from '@/hooks/useApiPage';
import type { SessionProps } from '@/types/Session.types';
import { apiRequest } from '@/utils/apiRequest';
import { contextualUrl } from '@/utils/organizationContext';
import ItemEditor from './ItemEditor';
import SaasLayout from './SaasLayout';
import type { CompanyOption, EditorData, ItemPage, ItemRow } from './ItemCatalog.types';
import './ItemCatalog.css';

const currency = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const companyPath = (code: string) => '@/empresa/' + code + '/itens';

type Editor = { data: EditorData; readOnly: boolean; base: string; companyName: string };
type Mode = Editor | 'create' | null;

function CreateForm({ companies, selected, endpoint, onClose }: {
  companies: CompanyOption[]; selected: string[]; endpoint: (code: string) => string; onClose: () => void;
}) {
  const [codes, setCodes] = useState(selected.length === 1 ? selected : []);
  const [form, setForm] = useState<{ code: string; data: EditorData }>();
  const [failure, setFailure] = useState('');
  const primary = codes[0];

  useEffect(() => {
    if (!primary) return;
    const request = new AbortController();
    setFailure('');
    void apiRequest<EditorData>(endpoint(primary) + '/cadastro', { signal: request.signal })
      .then((data) => { if (!request.signal.aborted) setForm({ code: primary, data }); })
      .catch((error: unknown) => {
        if (!request.signal.aborted) setFailure(error instanceof Error ? error.message : 'Não foi possível abrir o cadastro.');
      });
    return () => request.abort();
  }, [primary, endpoint]);

  function selector(confirmDiscard = () => true) {
    return <CardBox className="items-companies" data-tour="items-company">
      <SelectChecklist label="Empresas do cadastro" menuLabel="Empresas do cadastro"
        options={[
          { id: '*', label: 'Selecionar todas', checked: codes.length === companies.length },
          ...companies.map((company) => ({
            id: company.code, label: company.name, checked: codes.includes(company.code),
          })),
        ]} onChange={(code, checked) => {
          let next: string[];
          if (code === '*') next = checked
            ? [...codes, ...companies.filter((company) => !codes.includes(company.code)).map((company) => company.code)]
            : [];
          else next = checked ? [...codes, code] : codes.filter((current) => current !== code);
          if (next[0] !== primary && !confirmDiscard()) return;
          setCodes(next);
        }} />
      {codes.length > 0 && <p>{codes.map((code) => companies.find((company) => company.code === code)?.name).join(', ')}</p>}
      {codes.length > 1 && <p>Plano de contas, rateio e unidades serão configurados para {companies.find((company) =>
        company.code === primary)?.name}. Nas demais, esses campos podem ser preenchidos na edição.</p>}
    </CardBox>;
  }

  if (primary && form?.code === primary) {
    return <ItemEditor key={primary} data={form.data} base={endpoint(primary)} readOnly={false}
      onClose={onClose} companies={codes.slice(1)} companyFields={selector} />;
  }

  return <>
    {selector()}
    {failure && <p role="alert" className="formField__error">{failure}</p>}
    {primary && !failure && <p role="status">Carregando cadastro…</p>}
    <Button tone="white" onClick={onClose}>Cancelar</Button>
  </>;
}

export default function Items({ companies, creatable, items, filters, abilities }: ItemPage) {
  const { url, navigate, props: session } = useApiPage<SessionProps>();
  const base = new URL(url, window.location.origin).pathname;
  const accountBase = session.account_context?.base ?? '';
  const endpoint = useCallback((code: string) => contextualUrl(companyPath(code), accountBase), [accountBase]);
  const { query, setQuery, submit, apply } = useBusinessListFilters(base, filters.search);
  const [mode, setMode] = useState<Mode>(null);
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState('');
  const pending = useRef<AbortController | null>(null);
  const trigger = useRef<HTMLElement | null>(null);
  const listActions = useRef<HTMLDivElement>(null);
  const editorHeading = useRef<HTMLHeadingElement>(null);
  const scrollPosition = useRef(0);
  const writable = session.auth.inspection_mode !== 'read-only';

  useEffect(() => () => pending.current?.abort(), []);
  useEffect(() => {
    if (mode) editorHeading.current?.focus();
  }, [mode]);

  function enter(next: Mode, control: HTMLElement) {
    trigger.current = control;
    scrollPosition.current = window.scrollY;
    setMode(next);
  }

  function close() {
    setMode(null);
    requestAnimationFrame(() => {
      window.scrollTo(0, scrollPosition.current);
      const control = trigger.current?.isConnected ? trigger.current : listActions.current?.querySelector('button');
      control?.focus({ preventScroll: true });
    });
  }

  async function open(row: ItemRow, control: HTMLElement, readOnly = false) {
    if (pending.current) return;
    const request = new AbortController();
    pending.current = request;
    setBusy(true);
    setFailure('');
    try {
      const owner = endpoint(row.company_code);
      const path = owner + '/' + row.id + (readOnly ? '/visualizar' : '/editar');
      const data = await apiRequest<EditorData>(path, { signal: request.signal });
      if (!request.signal.aborted) enter({ data, readOnly, base: owner, companyName: row.company_name }, control);
    } catch (error) {
      if (!request.signal.aborted) setFailure(error instanceof Error ? error.message : 'Não foi possível abrir o item.');
    } finally {
      if (pending.current === request) {
        pending.current = null;
        setBusy(false);
      }
    }
  }

  async function changeStatus(row: ItemRow) {
    if (pending.current) return;
    const request = new AbortController();
    pending.current = request;
    setBusy(true);
    setFailure('');
    try {
      await apiRequest(endpoint(row.company_code) + '/' + row.id + (row.active ? '/inativar' : '/ativar'), {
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
    <SaasLayout tenant title="Itens" breadcrumb={[
      { label: 'Cadastros' }, { label: 'Itens' }, ...(companies.length === 1 ? [{ label: companies[0].name }] : []),
    ]} actions={!mode && writable && creatable.length > 0 && <div ref={listActions} className="items-actions">
      <Button tone="primary" labelIconClass="fa fa-plus" disabled={busy}
        onClick={(event) => enter('create', event.currentTarget)}>Cadastrar</Button>
    </div>}>
      {failure && <p className="formField__error" role="alert">{failure}</p>}
      <div hidden={mode !== null} inert={mode !== null}>
        <BusinessList
          label="Itens" page={items} rows={items.data} rowKey={(row) => row.id}
          preferenceKey="items" empty="Nenhum item encontrado na área de trabalho."
          filters={<>
            <BusinessListSearch tour="items-search" label="Buscar itens" placeholder="Descrição ou código"
              value={query} onChange={setQuery} onSubmit={submit} maxLength={120} />
            <SelectControl id="items-status" label="Situação" value={filters.status} onChange={(status) => apply({ status })}
              options={[{ value: '', label: 'Todas as situações' }, { value: 'active', label: 'Ativos' },
                { value: 'inactive', label: 'Inativos' }]} />
            <SelectControl id="items-usage" label="Utilização" value={filters.usage} onChange={(usage) => apply({ usage })}
              options={[{ value: '', label: 'Todas as utilizações' }, { value: 'revenue', label: 'Receita' },
                { value: 'expense', label: 'Despesa' }, { value: 'controls_stock', label: 'Controla estoque' }]} />
            <SelectControl id="items-order" label="Ordenação" value={filters.sort} onChange={(sort) => apply({ sort })}
              options={[{ value: 'description-asc', label: 'Descrição crescente' },
                { value: 'description-desc', label: 'Descrição decrescente' },
                { value: 'code-asc', label: 'Código crescente' }, { value: 'code-desc', label: 'Código decrescente' }]} />
          </>}
          columns={[
            { id: 'actions', label: 'Ações', locked: true, width: 120, render: (row) =>
              <div className="business-list__actions">
                {abilities[row.company_code]?.view && <Button tone="primary" iconOnly leftIconClass="fa fa-info" disabled={busy}
                  aria-label={'Visualizar ' + row.description} onClick={(event) => {
                    void open(row, event.currentTarget, true);
                  }} />}
                {writable && abilities[row.company_code]?.update && <Button tone="primary" iconOnly leftIconClass="fa fa-pencil" disabled={busy}
                  aria-label={'Editar ' + row.description} onClick={(event) => {
                    void open(row, event.currentTarget);
                  }} />}
                {writable && (row.active ? abilities[row.company_code]?.deactivate : abilities[row.company_code]?.activate) &&
                  <Button tone={row.active ? 'danger' : 'success'} iconOnly disabled={busy}
                    leftIconClass={row.active ? 'fa-ban' : 'fa-check'}
                    aria-label={(row.active ? 'Inativar ' : 'Ativar ') + row.description}
                    onClick={() => void changeStatus(row)} />}
              </div> },
            { id: 'code', label: 'Código', width: 110, render: (row) => row.code ?? '' },
            { id: 'description', label: 'Descrição', width: 280, compact: true, render: (row) => row.description },
            ...(companies.length > 1 ? [{
              id: 'company', label: 'Empresa', width: 180, render: (row: ItemRow) => row.company_name,
            }] : []),
            { id: 'unit', label: 'Unidade', width: 90, render: (row) => row.unit },
            { id: 'sale_price', label: 'Preço de venda', width: 120, render: (row) => currency.format(Number(row.sale_price)) },
            { id: 'reference_cost', label: 'Custo de referência', width: 140, render: (row) => currency.format(Number(row.reference_cost)) },
            { id: 'active', label: 'Situação', width: 100, render: (row) =>
              <StatusLabel active={row.active} masculine /> },
          ]} />
      </div>
      {mode && <section aria-labelledby="items-context-heading">
        <h2 id="items-context-heading" tabIndex={-1} ref={editorHeading}>
          {mode === 'create' ? 'Cadastrar item' : (mode.readOnly ? 'Visualizar item' : 'Editar item')}
        </h2>
        {mode === 'create'
          ? <CreateForm companies={creatable} endpoint={endpoint} onClose={close}
            selected={companies.filter((company) => abilities[company.code]?.create).map((company) => company.code)} />
          : <>
            <p>{mode.companyName}</p>
            <ItemEditor {...mode} onClose={close} />
          </>}
      </section>}
    </SaasLayout>
  );
}
