import CollapsePanel from '@/components/CollapsePanel/CollapsePanel';
import { Field, MoneyField, Select } from '@/components/MainForm/FormFields';
import RemoteSelect from '@/components/SelectControl/RemoteSelect';
import TotalCards from '@/components/TotalCards/TotalCards';
import type { ApiErrors } from '@/utils/apiRequest';
import { formatCents, fromCents, toCents } from '@/utils/money';
import ItemAllocationTable from '@/app/modules/items/catalog/ItemAllocationTable';
import { itemColumns } from '@/app/modules/finance/shared/selectColumns';
import { useEntryScope, type ItemOption } from './Entry.types';
import type { ItemState } from './entryMath';

// Campos de um item, na janela de adicionar ou editar.
export default function EntryItemFields({ state, amounts, errors, perItemCharges, generalDiscount, onChange }: {
  state: ItemState;
  amounts: { gross: number; discount: number; charges: number; net: number };
  errors: ApiErrors;
  perItemCharges: boolean;
  generalDiscount: boolean;
  onChange: (change: Partial<ItemState>) => void;
}) {
  const { options, abilities, direction, text } = useEntryScope();
  const failed = (...names: string[]) => Object.keys(errors).some((key) => names.some((name) => key.startsWith(name)));
  const plans = options.references.filter(({ kind }) => kind === 'plan');
  const centers = options.references.filter(({ kind }) => kind === 'center');
  const plan = plans.find((reference) => String(reference.id) === state.plan_id);
  const defaults = state.item && 'plan_id' in state.item ? state.item : null;
  const planLocked = !abilities.classify && Boolean(defaults?.plan_id) && String(defaults?.plan_id) === state.plan_id;
  const charges = perItemCharges && direction === 'payable';

  function choose(item: ItemOption | null) {
    onChange({
      // Valor já informado antes de escolher o item continua.
      item, description: item?.label ?? '', unit_price: !state.item && toCents(state.unit_price) > 0 ? state.unit_price : item?.price ?? '0.00',
      plan_id: String(item?.plan_id ?? ''), allocation: item?.allocation ?? [],
    });
  }

  return <>
    <div className="form-grid">
      <div data-span="6"><RemoteSelect<ItemOption> label="Item" layout="stacked" required source={`${text.path}/itens`} value={state.item} onChange={choose}
        columns={itemColumns} emptyText={`Nenhum item encontrado. Só aparecem os ativos marcados como Item de ${direction === 'receivable' ? 'receita' : 'despesa'}.`}
        error={errors.item_id} /></div>
      <div data-span="3"><Field label={state.item?.unit ? `Quantidade (${state.item.unit})` : 'Quantidade'} layout="stacked" required inputMode="decimal" maxLength={12}
        value={state.quantity} error={errors.quantity} onChange={(event) => onChange({ quantity: event.target.value })} /></div>
      <div data-span="3"><MoneyField label="Valor unitário" layout="stacked" required value={state.unit_price} error={errors.unit_price}
        onValueChange={(unit_price) => onChange({ unit_price })} /></div>
      <div data-span="6"><Select label="Plano de contas" layout="stacked" searchable required={options.requirements.plan_required} disabled={planLocked} value={state.plan_id}
        placeholder={state.plan_id && !plan ? 'Conta inativa' : 'Selecione'} error={errors.plan_id}
        options={[{ value: '', label: 'Não informado' }, ...plans.map(({ id, code, name }) => ({ value: String(id), label: `${code} ${name}` }))]}
        onChange={(plan_id) => onChange({ plan_id })} /></div>
      <div data-span="6"><Select label={direction === 'receivable' ? 'Vendedor' : 'Responsável'} layout="stacked" searchable value={state.seller_id} error={errors.seller_id}
        options={[{ value: '', label: 'Não informado' }, ...options.sellers]} onChange={(seller_id) => onChange({ seller_id })} /></div>
      <div data-span="4"><Field label="Descrição" layout="stacked" maxLength={180} value={state.description} error={errors.description}
        onChange={(event) => onChange({ description: event.target.value })} /></div>
      <div data-span="4"><Field label="Documento" layout="stacked" maxLength={60} value={state.document_number} error={errors.document_number}
        onChange={(event) => onChange({ document_number: event.target.value })} /></div>
      <div data-span="4"><Field label="Complemento" layout="stacked" maxLength={255} value={state.complement} error={errors.complement}
        onChange={(event) => onChange({ complement: event.target.value })} /></div>
    </div>
    <CollapsePanel title="Outros valores" defaultOpen={toCents(state.discount) > 0 || charges} forced={failed('discount', 'freight', 'other_')}
      summary={amounts.discount > 0 && <small>Desconto de {formatCents(amounts.discount)}</small>}>
      <div className="form-grid entry-panel">
        <div data-span="3"><MoneyField label="Desconto" layout="stacked" value={generalDiscount ? fromCents(amounts.discount) : state.discount} readOnly={generalDiscount}
          error={errors.discount} info={generalDiscount ? 'Vem do desconto geral do lançamento.' : undefined} onValueChange={(discount) => onChange({ discount })} /></div>
        {charges && <>
          <div data-span="3"><MoneyField label="Frete" layout="stacked" value={state.freight} error={errors.freight} onValueChange={(freight) => onChange({ freight })} /></div>
          <div data-span="3"><MoneyField label="Outros custos" layout="stacked" value={state.other_costs} error={errors.other_costs}
            onValueChange={(other_costs) => onChange({ other_costs })} /></div>
          <div data-span="3"><MoneyField label="Outras despesas" layout="stacked" value={state.other_expenses} error={errors.other_expenses}
            onValueChange={(other_expenses) => onChange({ other_expenses })} /></div>
        </>}
      </div>
    </CollapsePanel>
    <CollapsePanel title="Centros de custos" defaultOpen forced={failed('allocation')}
      summary={state.allocation.length > 0 && <small>{state.allocation.length} {state.allocation.length === 1 ? 'informado' : 'informados'}</small>}>
      <div className="entry-panel">
        <ItemAllocationTable rates={state.allocation} centers={centers} linked={[]} disabled={false} loading={false} readOnly={false}
          required={options.requirements.cost_center_required} label="Centros de custos do item" name="allocation" errors={errors}
          error={errors.allocation} amount={Math.max(0, amounts.net)} onChange={(allocation) => onChange({ allocation })} />
      </div>
    </CollapsePanel>
    <TotalCards totals={[
      { label: 'Total bruto', value: formatCents(amounts.gross) }, { label: 'Total líquido', value: formatCents(Math.max(0, amounts.net)) },
    ]} />
  </>;
}
