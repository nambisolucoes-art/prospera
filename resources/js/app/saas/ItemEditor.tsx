import { useEffect, useRef, useState, type ReactNode } from 'react';
import BusinessForm, { BusinessFormActions, BusinessFormSection } from '@/components/BusinessForm/BusinessForm';
import { Field, Select } from '@/components/BusinessForm/BusinessFormFields';
import Button from '@/components/Button/Button';
import CardBox from '@/components/CardBox/CardBox';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import { usePendingFormNavigation } from '@/hooks/usePendingFormNavigation';
import { apiRequest } from '@/utils/apiRequest';
import ItemFinancialFields from './ItemFinancialFields';
import type { EditorData, Rate, SharedItem } from './ItemCatalog.types';

function SharedItemSearch({ base, units, onSelect }: {
  base: string; units: EditorData['units']; onSelect: (item?: SharedItem) => void;
}) {
  const [search, setSearch] = useState('');
  const [matches, setMatches] = useState<SharedItem[]>([]);
  const [message, setMessage] = useState('');
  const [selected, setSelected] = useState<SharedItem>();
  const request = useRef<AbortController | null>(null);
  useEffect(() => () => request.current?.abort(), []);

  async function find() {
    request.current?.abort();
    const pending = new AbortController();
    request.current = pending;
    setMessage('Buscando itens…');
    setMatches([]);
    try {
      const query = new URLSearchParams({ search: search.trim() });
      const result = await apiRequest<{ matches: SharedItem[] }>(base + '/buscar-compartilhados?' + query,
        { signal: pending.signal });
      if (pending.signal.aborted) return;
      setMatches(result.matches);
      setMessage(result.matches.length === 0 ? 'Nenhum item disponível para vincular.' : '');
    } catch (error) {
      if (!pending.signal.aborted) setMessage(error instanceof Error ? error.message : 'A busca falhou.');
    }
  }

  const options = selected && !matches.some((item) => item.id === selected.id) ? [selected, ...matches] : matches;

  return <BusinessFormSection title="Reutilizar item da conta">
    <Field label="Buscar item existente" value={search} maxLength={120}
      onChange={(event) => setSearch(event.target.value)}
      onKeyDown={(event) => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        if (search.trim().length >= 2) void find();
      }}
      action={<Button onClick={() => void find()} disabled={search.trim().length < 2} tone="primary"
        iconOnly leftIconClass="fa fa-search" aria-label="Buscar item existente" />} />
    {options.length > 0 && <Select label="Item existente" value={String(selected?.id ?? '')} onChange={(next) => {
      const item = options.find((option) => String(option.id) === next);
      setSelected(item);
      onSelect(item);
    }} options={[{ value: '', label: 'Cadastrar uma nova ficha' }, ...options.map((item) => ({
      value: String(item.id), label: item.description + ' (' + (units.find((unit) => unit.value === item.unit)?.label ?? '') + ')',
    }))]} />}
    {message && <p className="business-form__control-start" role="status">{message}</p>}
  </BusinessFormSection>;
}

export default function ItemEditor({ data, base, readOnly, onClose, companies, companyFields }: {
  data: EditorData; base: string; readOnly: boolean; onClose: () => void;
  companies?: string[]; companyFields?: (confirmDiscard: () => boolean) => ReactNode;
}) {
  const { item } = data;
  const [shared, setShared] = useState<SharedItem>();
  const [description, setDescription] = useState(item?.description ?? '');
  const [unit, setUnit] = useState(item?.unit ?? data.units.find((option) => option.value === 'UN')?.value ?? data.units[0]?.value ?? '');
  const [active, setActive] = useState(item?.active ?? true);
  const [revenue, setRevenue] = useState(item?.revenue ?? false);
  const [expense, setExpense] = useState(item?.expense ?? false);
  const [stock, setStock] = useState(item?.controls_stock ?? false);
  const [revenuePlan, setRevenuePlan] = useState(String(item?.revenue_plan_id ?? ''));
  const [expensePlan, setExpensePlan] = useState(String(item?.expense_plan_id ?? ''));
  const [revenueRates, setRevenueRates] = useState<Rate[]>(() => (item?.revenue_allocation ?? [])
    .map((row) => ({ center_id: String(row.center_id), percent: row.percent })));
  const [expenseRates, setExpenseRates] = useState<Rate[]>(() => (item?.expense_allocation ?? [])
    .map((row) => ({ center_id: String(row.center_id), percent: row.percent })));
  const [units, setUnits] = useState(item?.establishment_ids ?? []);
  const form = usePendingFormNavigation();
  const sharedLocked = readOnly || Boolean(shared) || !data.can_edit_shared;

  function close() {
    if (form.confirmDiscard()) onClose();
  }

  function selectShared(next?: SharedItem) {
    form.markDirty();
    setShared(next);
    if (next) {
      setDescription(next.description);
      setUnit(next.unit);
    }
  }

  return <CardBox>
    <BusinessForm action={item ? base + '/' + item.id : base} method={item ? 'patch' : 'post'}
      data-tour="items-editor" onChange={form.markDirty}
      options={{ beforeNavigate: form.markSaved }} onSuccess={onClose}>
      {({ errors, processing }) => <>
        {companyFields?.(form.confirmDiscard)}
        {companies?.map((code) => <input type="hidden" key={code} name="additional_companies[]" value={code} />)}
        {!item && <SharedItemSearch base={base} units={data.units} onSelect={selectShared} />}
        {shared && <input name="catalog_item_id" type="hidden" value={shared.id} />}
        <BusinessFormSection title="Dados gerais"
          note="A descrição e a unidade de medida pertencem à ficha compartilhada da conta.">
          <Field label="Descrição" name="description" value={description} readOnly={sharedLocked}
            onChange={(event) => setDescription(event.target.value)} required maxLength={180} error={errors.description} />
          {sharedLocked ? <>
            <Field label="Unidade de medida" value={data.units.find((option) => option.value === unit)?.label ?? unit} readOnly />
            <input name="unit" type="hidden" value={unit} />
          </> : <Select label="Unidade de medida" name="unit" value={unit} onChange={(next) => {
            setUnit(next); form.markDirty();
          }} required error={errors.unit}
            options={[{ value: '', label: 'Selecione' }, ...data.units]} />}
          <Field label="Código interno" name="code" defaultValue={item?.code ?? ''} readOnly={readOnly}
            maxLength={60} error={errors.code} />
          <Field label="Preço de venda" name="sale_price" inputMode="decimal" defaultValue={item?.sale_price ?? '0.00'}
            readOnly={readOnly} error={errors.sale_price} />
          <Field label="Custo de referência" name="reference_cost" inputMode="decimal"
            defaultValue={item?.reference_cost ?? '0.00'} readOnly={readOnly} error={errors.reference_cost} />
          <input name="active" type="hidden" value={active ? '1' : '0'} />
          <div className="business-form__control-start">
            <ChoiceControl type="checkbox" tone="primary" id="item-active" label="Ativo" checked={active}
              disabled={readOnly || (item?.active === false ? !data.can_activate : !data.can_deactivate)}
              onChange={setActive} />
          </div>
        </BusinessFormSection>
        <BusinessFormSection title="Utilização nesta empresa">
          <div className="business-form__control-start items-choices">
            {([
              ['revenue', 'Item de receita', revenue, setRevenue],
              ['expense', 'Item de despesa', expense, setExpense],
              ['controls_stock', 'Controla estoque', stock, setStock],
            ] as const).map(([name, label, checked, change]) => <div key={name}>
              <input name={name} type="hidden" value={checked ? '1' : '0'} />
              <ChoiceControl type="checkbox" tone="primary" id={'item-' + name} label={label}
                checked={checked} disabled={readOnly} onChange={change} />
            </div>)}
          </div>
        </BusinessFormSection>
        {data.units.length === 0 && <p role="status">Cadastre uma unidade em Unidades de medida.</p>}
        {errors.financial && <p role="alert" className="formField__error">{errors.financial}</p>}
        {revenue && <ItemFinancialFields kind="revenue" plan={revenuePlan} rates={revenueRates}
          references={data.references} disabled={readOnly} errors={errors} onPlan={(value) => {
            setRevenuePlan(value); form.markDirty();
          }} onRates={(value) => { setRevenueRates(value); form.markDirty(); }} />}
        {expense && <ItemFinancialFields kind="expense" plan={expensePlan} rates={expenseRates}
          references={data.references} disabled={readOnly} errors={errors} onPlan={(value) => {
            setExpensePlan(value); form.markDirty();
          }} onRates={(value) => { setExpenseRates(value); form.markDirty(); }} />}
        {stock && <BusinessFormSection title="Estoque" tourTarget="items-stock"
          note="Habilite o item nas unidades que poderão operar com ele.">
          <div className="business-form__control-start items-choices">
            {data.establishments.filter((establishment) => establishment.active || units.includes(establishment.id))
              .map((establishment) => <div key={establishment.id}>
                <ChoiceControl type="checkbox" tone="primary" id={'item-unit-' + establishment.id}
                  name="establishment_ids[]" value={String(establishment.id)}
                  label={establishment.name + (establishment.active ? '' : ' (inativo)')}
                  checked={units.includes(establishment.id)} disabled={readOnly}
                  onChange={(checked) => setUnits(checked
                    ? [...units, establishment.id] : units.filter((id) => id !== establishment.id))} />
              </div>)}
            {Object.entries(errors).filter(([key]) => key.startsWith('establishment_ids')).map(([key, error]) =>
              <p key={key} role="alert" className="formField__error">{error}</p>)}
          </div>
        </BusinessFormSection>}
        {readOnly
          ? <div className="business-form__actions"><Button tone="white" onClick={close}>Voltar</Button></div>
          : <BusinessFormActions processing={processing} submitDisabled={data.units.length === 0} onCancel={close} />}
      </>}
    </BusinessForm>
  </CardBox>;
}
