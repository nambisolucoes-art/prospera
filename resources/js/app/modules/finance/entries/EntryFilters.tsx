import { useState, type ReactNode } from 'react';
import CollapsePanel from '@/components/CollapsePanel/CollapsePanel';
import Button from '@/components/Button/Button';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import DatePicker from '@/components/DatePicker/DatePicker';
import MainTableSearch from '@/components/MainTable/MainTableSearch';
import type { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import MoneyInput from '@/components/MoneyInput/MoneyInput';
import PeriodFilter from '@/components/PeriodFilter/PeriodFilter';
import ChecklistFilter from '@/components/SelectControl/ChecklistFilter';
import SearchFilter from '@/components/SelectControl/SearchFilter';
import SelectControl from '@/components/SelectControl/SelectControl';
import TextInput from '@/components/TextInput/TextInput';
import { personColumns } from '@/app/modules/finance/shared/selectColumns';
import { wording, type CounterpartyOption, type EntriesPage, type EntryFilters as Filters } from './Entry.types';

const advanced: (keyof Filters)[] = ['competence_from', 'competence_to', 'method', 'plan', 'center', 'description', 'counterparty',
  'counterparty_status', 'tag', 'item', 'seller', 'paid_method', 'account', 'due', 'value_from', 'value_to', 'mark'];

function Group({ title, children }: { title: string; children: ReactNode }) {
  return <fieldset className="entry-filters__group"><legend>{title}</legend><div>{children}</div></fieldset>;
}

// Texto e valores só filtram ao sair do campo ou com Enter, para não consultar a cada tecla.
function Committed({ onCommit, children }: { onCommit: () => void; children: ReactNode }) {
  return <div onBlur={onCommit} onKeyDown={(event) => { if (event.key === 'Enter') { event.preventDefault(); onCommit(); } }}>{children}</div>;
}

type Props = { page: Exclude<EntriesPage, { pending: true }>; list: ReturnType<typeof useMainTableFilters> };

export default function EntryFilters({ page, list: { query, setQuery, submit, apply } }: Props) {
  const { direction, filters } = page;
  const text = wording[direction];

  // Por cancelamento só há parcelas canceladas: uma situação que as exclui deixaria a lista vazia.
  function changeDate(date_type: string) {
    apply({ date_type, ...(date_type === 'canceled' && !filters.status.includes('canceled') ? { status: '' } : {}) });
  }

  return <>
    <MainTableSearch label={`Buscar em ${text.title}`} placeholder="Descrição, contraparte, CPF, CNPJ ou documento" value={query} onChange={setQuery}
      onSubmit={submit} maxLength={120} />
    <ChecklistFilter label="Situação" placeholder="Todas as situações" all="Todas" value={filters.status} onChange={(status) => apply({ status })} options={[
      { value: 'open', label: 'Em aberto' }, { value: 'partial', label: 'Parciais' }, { value: 'settled', label: 'Quitadas' },
      { value: 'renegotiated', label: 'Renegociadas' }, { value: 'canceled', label: 'Canceladas' },
    ]} />
    <SelectControl id="entries-date" label="Data de" value={filters.date_type} onChange={changeDate} options={[
      { value: 'due', label: 'Por vencimento' }, { value: 'issued', label: 'Por emissão' }, { value: 'settled', label: `Por ${text.settlement}` },
      { value: 'renegotiated', label: 'Por renegociação' }, { value: 'canceled', label: 'Por cancelamento' },
    ]} />
    <PeriodFilter id="entries" from={filters.from} to={filters.to} onChange={apply} />
    {page.card_bills && <div className="entry-filters__bills"><ChoiceControl type="checkbox" tone="primary" single={false} id="entries-bills" label="Incluir faturas de cartão"
      checked={filters.bills === '1'} onChange={(checked) => apply({ bills: checked ? '1' : '' })} /></div>}
  </>;
}

export function EntryMoreFilters({ page, list: { apply } }: Props) {
  const { direction, filters, options, selected } = page;
  const text = wording[direction];
  const receiving = direction === 'receivable';
  const active = advanced.filter((key) => filters[key]).length;
  const [description, setDescription] = useState(filters.description);
  const [value, setValue] = useState({ from: filters.value_from, to: filters.value_to });
  const references = (kind: 'plan' | 'center', label: string) => [{ value: '', label }, ...options.references
    .filter((reference) => reference.kind === kind).map(({ id, code, name }) => ({ value: String(id), label: `${code} ${name}` }))];
  const amount = (input: string) => /[1-9]/.test(input) ? input : '';
  const commit = (changes: Partial<Filters>) => {
    if (Object.entries(changes).some(([key, next]) => filters[key as keyof Filters] !== next)) apply(changes as Record<string, string>);
  };

  function clear() {
    setDescription('');
    setValue({ from: '', to: '' });
    apply(Object.fromEntries([...advanced, 'value_type'].map((key) => [key, ''])));
  }

  return <CollapsePanel title="Mais filtros" defaultOpen={active > 0} tourTarget="business-more-filters"
    summary={active > 0 && <small>{active === 1 ? '1 em uso' : `${active} em uso`}</small>}>
    <div className="entry-filters">
      <Group title={receiving ? 'Cliente' : 'Fornecedor'}>
        <SearchFilter<CounterpartyOption> id="entries-counterparty" label={receiving ? 'Cliente' : 'Fornecedor'} placeholder={receiving ? 'Todos os clientes' : 'Todos os fornecedores'}
          columns={personColumns} source={`${text.path}/filtros/contrapartes`} value={selected.counterparty} onChange={(counterparty) => apply({ counterparty })} />
        <SelectControl id="entries-counterparty-status" label="Situação do cadastro" value={filters.counterparty_status} onChange={(counterparty_status) => apply({ counterparty_status })}
          options={[{ value: '', label: 'Ativos e inativos' }, { value: 'active', label: 'Só ativos' }, { value: 'inactive', label: 'Só inativos' }]} />
        <SelectControl id="entries-tag" label="Etiqueta" searchable value={filters.tag} onChange={(tag) => apply({ tag })}
          options={[{ value: '', label: 'Etiqueta' }, ...options.tags]} />
      </Group>
      <Group title={receiving ? 'Recebimento' : 'Pagamento'}>
        <SelectControl id="entries-due" label="Prazo" value={filters.due} onChange={(due) => apply({ due })}
          options={[{ value: '', label: 'Vencidas e a vencer' }, { value: 'overdue', label: 'Só vencidas' }, { value: 'upcoming', label: 'Só a vencer' }]} />
        <SelectControl id="entries-method" label="Forma prevista" searchable value={filters.method} onChange={(method) => apply({ method })}
          options={[{ value: '', label: 'Forma prevista' }, ...options.methods]} />
        <SelectControl id="entries-paid-method" label={`Forma do ${text.settlement}`} searchable value={filters.paid_method} onChange={(paid_method) => apply({ paid_method })}
          options={[{ value: '', label: 'Forma usada' }, ...options.methods]} />
        <SelectControl id="entries-account" label="Caixa ou banco" searchable value={filters.account} onChange={(account) => apply({ account })}
          options={[{ value: '', label: 'Caixa ou banco' }, ...options.accounts]} />
      </Group>
      <Group title="Valor e competência">
        <SelectControl id="entries-value-type" label="Valor usado no filtro" value={filters.value_type} onChange={(value_type) => apply({ value_type })}
          options={[{ value: 'amount', label: 'Valor da parcela' }, { value: 'balance', label: 'Saldo' }, { value: 'paid', label: `Valor ${text.paid.toLowerCase()}` }]} />
        <Committed onCommit={() => commit({ value_from: amount(value.from) })}><MoneyInput id="entries-value-from" aria-label="Valor de" placeholder="De" value={value.from}
          onValueChange={(from) => setValue((current) => ({ ...current, from }))} /></Committed>
        <Committed onCommit={() => commit({ value_to: amount(value.to) })}><MoneyInput id="entries-value-to" aria-label="Valor até" placeholder="Até" value={value.to}
          onValueChange={(to) => setValue((current) => ({ ...current, to }))} /></Committed>
        <DatePicker id="entries-competence-from" month label="Competência inicial" placeholder="Competência de" value={filters.competence_from}
          onChange={(competence_from) => apply({ competence_from })} />
        <DatePicker id="entries-competence-to" month label="Competência final" placeholder="Competência até" value={filters.competence_to}
          onChange={(competence_to) => apply({ competence_to })} />
      </Group>
      <Group title="Lançamento">
        <ChecklistFilter label="Ocorrência" placeholder="Ocorrência" value={filters.mark} onChange={(mark) => apply({ mark })} options={[
          { value: 'generated', label: 'Geradas por renegociação' }, { value: 'reversed', label: 'Com baixa estornada' },
        ]} />
        <Committed onCommit={() => commit({ description: description.trim() })}><TextInput id="entries-description" aria-label="Descrição do lançamento, da parcela ou do item" placeholder="Descrição"
          maxLength={120} value={description} onChange={(event) => setDescription(event.target.value)} /></Committed>
        <SearchFilter id="entries-item" label="Item" placeholder="Item" source={`${text.path}/filtros/itens`} value={selected.item} onChange={(item) => apply({ item })} />
        <SelectControl id="entries-plan" label="Plano de contas" searchable value={filters.plan} onChange={(plan) => apply({ plan })}
          options={references('plan', 'Plano de contas')} />
        <SelectControl id="entries-center" label="Centro de custos" searchable value={filters.center} onChange={(center) => apply({ center })}
          options={references('center', 'Centro de custos')} />
        {receiving && <SelectControl id="entries-seller" label="Vendedor" searchable value={filters.seller} onChange={(seller) => apply({ seller })}
          options={[{ value: '', label: 'Vendedor' }, ...options.sellers]} />}
      </Group>
      {active > 0 && <Button className="entry-filters__clear" tone="white" size="sm" onClick={clear}>Limpar estes filtros</Button>}
    </div>
  </CollapsePanel>;
}
