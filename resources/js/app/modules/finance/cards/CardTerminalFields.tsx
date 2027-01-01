import { useId, useState } from 'react';
import Button from '@/components/Button/Button';
import CompactButton from '@/components/CompactButton/CompactButton';
import { Field, MoneyField, Select, type Errors } from '@/components/MainForm/FormFields';
import RemoteSelect from '@/components/SelectControl/RemoteSelect';
import SelectControl from '@/components/SelectControl/SelectControl';
import SelectCreateDialog from '@/components/SelectControl/SelectCreateDialog';
import ToggleSection from '@/components/ToggleSection/ToggleSection';
import { useApiPage } from '@/hooks/useApiPage';
import { toCents } from '@/utils/money';
import type { CatalogRow } from '@/app/modules/finance/catalogs/FinancialCatalog';
import type { Option } from '@/app/modules/finance/shared/Finance.types';
import { personColumns } from '@/app/modules/finance/shared/selectColumns';
import './Cards.css';

type Unit = 'days' | 'months';
export type CardTerminal = CatalogRow & {
  number: string | null; settlement_account: string; settlement_account_id: number; plan_id: number | null; plan: string | null;
  debit_days: number; first_unit: Unit; first_count: number; next_unit: Unit; next_count: number;
  fees_enabled: boolean; fixed_fee: string; debit_rate: string; credit_rate: string; rates: { from: number; to: number; percent: string }[];
  revision: string; supplier: Option | null; fee_item: Option | null; fee_method_id: number | null; fee_method: string | null;
};
export type TerminalFormOptions = { accounts: Option[]; plans: Option[]; methods: Option[] };

const MAX_INSTALLMENTS = 24;
const comma = (value?: string) => value?.replace('.', ',') ?? '';
const units = [{ value: 'days', label: 'dias' }, { value: 'months', label: 'meses' }];

export default function CardTerminalFields({ errors, entry, options }: { errors: Errors; entry?: CardTerminal; options: TerminalFormOptions }) {
  const id = useId();
  const { props: { auth } } = useApiPage();
  const [nextUnit, setNextUnit] = useState<string>(entry?.next_unit ?? 'months');
  const [charging, setCharging] = useState(entry?.fees_enabled ?? true);
  const [debit, setDebit] = useState(comma(entry?.debit_rate));
  const [credit, setCredit] = useState(comma(entry?.credit_rate));
  const [fixed, setFixed] = useState(entry?.fixed_fee ?? '0.00');
  const [rates, setRates] = useState(() => entry?.rates.length
    ? entry.rates.map(({ to, percent }) => ({ to: String(to), percent: comma(percent) })) : [{ to: '12', percent: '' }]);
  const [supplier, setSupplier] = useState<Option | null>(entry?.supplier ?? null);
  const [item, setItem] = useState<Option | null>(entry?.fee_item ?? null);
  const [creating, setCreating] = useState(false);
  const positive = (value: string) => /[1-9]/.test(value);
  // Com todas as taxas zeradas não há despesa, e a operadora não é pedida.
  const costs = charging && (positive(debit) || positive(credit) || rates.some(({ percent }) => positive(percent)) || toCents(fixed) > 0);
  const keep = (list: Option[], value: number | null | undefined, label: string | null | undefined) => value && !list.some((option) => option.value === String(value))
    ? [{ value: String(value), label: label ?? '' }, ...list] : list;
  const change = (index: number, next: Partial<(typeof rates)[number]>) => setRates(rates.map((rate, row) => row === index ? { ...rate, ...next } : rate));
  const methods = keep(options.methods, entry?.fee_method_id, entry?.fee_method);

  return <>
    {entry && <input type="hidden" name="revision" value={entry.revision} />}
    <Field label="Nome" name="name" required maxLength={50} defaultValue={entry?.name} error={errors.name} placeholder="Ex.: Stone do balcão" />
    <Field label="Número" name="number" compact maxLength={40} defaultValue={entry?.number ?? ''} error={errors.number} />
    <Select label="Deposita em" name="settlement_account_id" required searchable error={errors.settlement_account_id}
      info="Conta de banco em que a operadora deposita as vendas." defaultValue={String(entry?.settlement_account_id ?? (options.accounts.length === 1 ? options.accounts[0].value : ''))}
      options={[{ value: '', label: 'Selecione' }, ...keep(options.accounts, entry?.settlement_account_id, entry?.settlement_account)]} />
    <Select label="Plano de contas" name="plan_id" searchable error={errors.plan_id} defaultValue={String(entry?.plan_id ?? '')}
      info="Classificação do que ainda falta a operadora repassar." options={[{ value: '', label: 'Não definido' }, ...keep(options.plans, entry?.plan_id, entry?.plan)]} />
    <Field label="Débito cai em (dias)" name="debit_days" required compact inputMode="numeric" maxLength={2} defaultValue={entry?.debit_days ?? 1}
      error={errors.debit_days} />
    <Field label="Crédito, primeiro repasse em" name="first_count" required compact inputMode="numeric" maxLength={3} defaultValue={entry?.first_count ?? 30}
      error={errors.first_count ?? errors.first_unit} controlAside={<div className="card-unit"><SelectControl id={id} label="Unidade do prazo" name="first_unit"
        defaultValue={entry?.first_unit ?? 'days'} options={units} /></div>} />
    <Select label="Crédito, demais repasses" name="next_unit" required value={nextUnit} onChange={setNextUnit} error={errors.next_unit}
      options={[{ value: 'months', label: 'Todo mês, no dia do primeiro' }, { value: 'days', label: 'A cada quantidade de dias' }]} />
    {nextUnit === 'days' && <Field label="Intervalo (dias)" name="next_count" required compact inputMode="numeric" maxLength={3}
      defaultValue={entry?.next_unit === 'days' ? entry.next_count : 30} error={errors.next_count} />}
    <ToggleSection label="Controlar taxas da operadora" checked={charging} onChange={setCharging}>
      <input type="hidden" name="fees_enabled" value={charging ? '1' : '0'} />
      {charging && <>
        <Field label="Débito (%)" name="debit_rate" compact inputMode="decimal" maxLength={5} value={debit} error={errors.debit_rate}
          onChange={(event) => setDebit(event.target.value)} />
        <Field label="Crédito à vista (%)" name="credit_rate" compact inputMode="decimal" maxLength={5} value={credit} error={errors.credit_rate}
          onChange={(event) => setCredit(event.target.value)} />
        {rates.map((rate, index) => {
          const from = index === 0 ? 2 : Number(rates[index - 1].to) + 1;
          return <div key={index} className="card-rate business-form__control-start">
            <Field label={`Parcelado de ${from || 2}x até`} name={`rates[${index}][to]`} layout="stacked" required inputMode="numeric" maxLength={2}
              value={rate.to} error={errors[`rates.${index}.to`]} onChange={(event) => change(index, { to: event.target.value })} />
            <Field label="Taxa (%)" name={`rates[${index}][percent]`} layout="stacked" inputMode="decimal" maxLength={5} value={rate.percent}
              error={errors[`rates.${index}.percent`]} onChange={(event) => change(index, { percent: event.target.value })} />
            {index > 0 && <Button tone="danger" iconOnly leftIconClass="fa fa-eraser" title="Remover" aria-label={`Remover faixa ${index + 1}`}
              onClick={() => setRates(rates.filter((_, row) => row !== index))} />}
          </div>;
        })}
        {errors.rates && <p role="alert" className="formField__error">{errors.rates}</p>}
        {Number(rates[rates.length - 1].to) < MAX_INSTALLMENTS && <p className="business-form__control-start"><CompactButton icon="fa-plus"
          onClick={() => setRates([...rates, { to: String(MAX_INSTALLMENTS), percent: '' }])}>Adicionar faixa de parcelas</CompactButton></p>}
        <MoneyField label="Taxa fixa por operação" name="fixed_fee" value={fixed} onValueChange={setFixed} error={errors.fixed_fee}
          info="Cobrada uma vez por venda, qualquer que seja o número de parcelas." />
        {costs && <>
          <input type="hidden" name="supplier_id" value={supplier?.value ?? ''} />
          <input type="hidden" name="fee_item_id" value={item?.value ?? ''} />
          <RemoteSelect label="Operadora" info="Fornecedor que cobra a taxa, por exemplo a Stone." required columns={personColumns} source="@/financeiro/maquinetas/operadoras" value={supplier} error={errors.supplier_id}
            onChange={setSupplier} menuAction={auth.permissions.includes('account.suppliers.create')
              ? { label: 'Cadastrar fornecedor', onSelect: () => setCreating(true) } : undefined} />
          <RemoteSelect label="Item de despesa da taxa" info="Item usado para lançar a taxa, por exemplo Taxa de cartão." required source="@/financeiro/maquinetas/itens" value={item} error={errors.fee_item_id} onChange={setItem} />
          {!item && <p className="formField__hint business-form__control-start">Se o item ainda não existe, cadastre em Itens com uso em despesas.</p>}
          <Select label="Forma que quita a taxa" name="fee_method_id" required error={errors.fee_method_id}
            info="A taxa nasce paga, porque a operadora já desconta do depósito." options={[{ value: '', label: 'Selecione' }, ...methods]}
            defaultValue={String(entry?.fee_method_id ?? (methods.length === 1 ? methods[0].value : ''))} />
          {methods.length === 0 && <p className="formField__hint business-form__control-start">Cadastre em Formas de pagamento uma forma
            com Ao pagar igual a Retida no repasse do cartão.</p>}
        </>}
      </>}
    </ToggleSection>
    {creating && <SelectCreateDialog<{ option: Option }> title="Cadastrar fornecedor" action="@/financeiro/contas-a-pagar/contrapartes"
      onClose={() => setCreating(false)} onSave={({ option }) => { setSupplier(option); setCreating(false); }}>{(failures) => <>
        <Field label="CPF ou CNPJ" name="document" required maxLength={18} error={failures.document ?? failures.person_type} />
        <Field label="Nome" name="name" required maxLength={255} error={failures.name} />
      </>}</SelectCreateDialog>}
  </>;
}
