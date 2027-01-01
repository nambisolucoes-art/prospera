import { useId, useState } from 'react';
import Button from '@/components/Button/Button';
import { Field, MoneyField, Select } from '@/components/MainForm/FormFields';
import RemoteSelect from '@/components/SelectControl/RemoteSelect';
import TableLabel from '@/components/TableLabel/TableLabel';
import type { ApiErrors } from '@/utils/apiRequest';
import { formatCents, fromCents, toCents } from '@/utils/money';
import ItemAllocationTable from '@/app/modules/items/catalog/ItemAllocationTable';
import type { Rate } from '@/app/modules/items/catalog/ItemCatalog.types';
import { useEntryScope, type ItemOption } from './Entry.types';
import type { ItemState } from './entryMath';

const sameAllocation = (left: Rate[], right: Rate[]) => left.length === right.length
  && left.every((rate) => right.some((other) => other.center_id === rate.center_id && Number(other.percent) === Number(rate.percent)));
const itemErrors = ['plan_id', 'allocation'];
const moreErrors = ['description', 'document_number', 'complement', 'seller_id'];

// Campos de um item, na própria ficha ou na janela de edição quando há vários.
export default function EntryItemFields({ state, amounts, errors, prefix, perItemCharges, generalDiscount, onChange }: {
  state: ItemState;
  amounts: { gross: number; discount: number; charges: number; net: number };
  errors: ApiErrors;
  prefix: string;
  perItemCharges: boolean;
  generalDiscount: boolean;
  onChange: (change: Partial<ItemState>) => void;
}) {
  const id = useId();
  const { options, abilities, direction, text } = useEntryScope();
  const [classifying, setClassifying] = useState(false);
  const [more, setMore] = useState(Boolean(state.document_number || state.complement || state.seller_id));
  const error = (name: string) => errors[prefix + name];
  const failed = (names: string[]) => names.some((name) => Object.keys(errors).some((key) => key.startsWith(prefix + name)));
  const plans = options.references.filter(({ kind }) => kind === 'plan');
  const centers = options.references.filter(({ kind }) => kind === 'center');
  const plan = plans.find((reference) => String(reference.id) === state.plan_id);
  const missing = state.item !== null && ((options.requirements.plan_required && !state.plan_id)
    || (options.requirements.cost_center_required && !state.allocation.length));
  const classificationOpen = classifying || missing || failed(itemErrors);
  const moreOpen = more || failed(moreErrors);
  const defaults = state.item && 'plan_id' in state.item ? state.item : null;
  const changed = defaults !== null && (String(defaults.plan_id ?? '') !== state.plan_id || !sameAllocation(defaults.allocation, state.allocation));
  const centerName = (centerId: string) => centers.find((reference) => String(reference.id) === centerId)?.name ?? 'centro inativo';
  const planLocked = !abilities.classify && Boolean(defaults?.plan_id) && String(defaults?.plan_id) === state.plan_id;

  function choose(item: ItemOption | null) {
    onChange({
      // Valor já informado antes de escolher o item continua.
      item, description: item?.label ?? '', unit_price: !state.item && toCents(state.unit_price) > 0 ? state.unit_price : item?.price ?? '0.00',
      plan_id: String(item?.plan_id ?? ''), allocation: item?.allocation ?? [],
    });
  }

  return <>
    <RemoteSelect<ItemOption> label="Item" required source={`${text.path}/itens`} value={state.item} onChange={choose}
      emptyText={`Nenhum item encontrado. Só aparecem os ativos marcados como Item de ${direction === 'receivable' ? 'receita' : 'despesa'}.`}
      error={error('item_id')} renderOption={(option) => <>{option.label}{option.code && <small className="entry-option__note"> {option.code}</small>}</>}
      renderValue={(option) => option.label} />
    <Field label="Quantidade" required compact inputMode="decimal" maxLength={12} value={state.quantity} error={error('quantity')}
      controlAside={state.item?.unit && <span className="entry-unit">{state.item.unit}</span>}
      onChange={(event) => onChange({ quantity: event.target.value })} />
    <MoneyField label="Valor unitário" required value={state.unit_price} error={error('unit_price')}
      onValueChange={(unit_price) => onChange({ unit_price })} />
    <MoneyField label="Desconto" value={generalDiscount ? fromCents(amounts.discount) : state.discount} readOnly={generalDiscount}
      error={!generalDiscount && amounts.gross > 0 && amounts.discount > amounts.gross ? 'O desconto não pode passar do valor do item.' : error('discount')}
      onValueChange={(discount) => onChange({ discount })} />
    {perItemCharges && direction === 'payable' && <>
      <MoneyField label="Frete" value={state.freight} error={error('freight')} onValueChange={(freight) => onChange({ freight })} />
      <MoneyField label="Outros custos" value={state.other_costs} error={error('other_costs')} onValueChange={(other_costs) => onChange({ other_costs })} />
      <MoneyField label="Outras despesas" value={state.other_expenses} error={error('other_expenses')}
        onValueChange={(other_expenses) => onChange({ other_expenses })} />
    </>}
    <dl className="business-form__control-start entry-facts">
      <div><dt>Total do item</dt><dd>{formatCents(Math.max(0, amounts.net))}</dd></div>
      <div><dt>Plano de contas</dt><dd>{plan ? `${plan.code} ${plan.name}` : state.plan_id ? 'Conta inativa' : 'Não informado'}</dd></div>
      <div><dt>Centro de custos</dt><dd>{state.allocation.length
        ? state.allocation.map((rate) => `${centerName(rate.center_id)} ${Number(rate.percent).toLocaleString('pt-BR')}%`).join(', ')
        : 'Não informado'}</dd></div>
    </dl>
    <div className="business-form__control-start entry-links">
      {!missing && <Button tone="white" size="sm" aria-expanded={classificationOpen} onClick={() => setClassifying(!classifying)}>Alterar classificação</Button>}
      <Button tone="white" size="sm" aria-expanded={moreOpen} onClick={() => setMore(!more)}>Mais opções do item</Button>
      {changed && <TableLabel tone="info">Alterado neste lançamento</TableLabel>}
    </div>
    {classificationOpen && <>
      <Select label="Plano de contas" searchable required={options.requirements.plan_required} disabled={planLocked} value={state.plan_id}
        placeholder={state.plan_id && !plan ? 'Conta inativa' : 'Selecione'} error={error('plan_id')}
        options={[{ value: '', label: 'Não informado' }, ...plans.map(({ id: value, code, name }) => ({ value: String(value), label: `${code} ${name}` }))]}
        onChange={(plan_id) => onChange({ plan_id })} />
      <ItemAllocationTable rates={state.allocation} centers={centers} linked={[]} disabled={false} loading={false} readOnly={false}
        required={options.requirements.cost_center_required} label="Rateio do item" name={prefix + 'allocation'} errors={errors}
        error={error('allocation')} amount={amounts.net} onChange={(allocation) => onChange({ allocation })} />
    </>}
    {moreOpen && <div className="entry-more" id={id}>
      <Field label="Descrição" maxLength={180} value={state.description} error={error('description')}
        onChange={(event) => onChange({ description: event.target.value })} />
      <Field label="Documento do item" maxLength={60} value={state.document_number} error={error('document_number')}
        onChange={(event) => onChange({ document_number: event.target.value })} />
      <Field label="Complemento" maxLength={255} value={state.complement} error={error('complement')}
        onChange={(event) => onChange({ complement: event.target.value })} />
      <Select label={direction === 'receivable' ? 'Vendedor' : 'Responsável'} searchable value={state.seller_id} error={error('seller_id')}
        options={[{ value: '', label: 'Não informado' }, ...options.sellers]} onChange={(seller_id) => onChange({ seller_id })} />
    </div>}
  </>;
}
