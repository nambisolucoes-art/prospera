import { useId, useState } from 'react';
import Button from '@/components/Button/Button';
import CompactButton from '@/components/CompactButton/CompactButton';
import FormField from '@/components/FormField/FormField';
import { Field, MoneyField, Select, type Errors } from '@/components/MainForm/FormFields';
import RemoteSelect from '@/components/SelectControl/RemoteSelect';
import SelectControl from '@/components/SelectControl/SelectControl';
import SelectCreateDialog from '@/components/SelectControl/SelectCreateDialog';
import ToggleSection from '@/components/ToggleSection/ToggleSection';
import { useApiPage } from '@/hooks/useApiPage';
import type { CatalogRow } from '@/app/modules/finance/catalogs/FinancialCatalog';
import type { Option } from '@/app/modules/finance/shared/Finance.types';
import { personColumns } from '@/app/modules/finance/shared/selectColumns';
import './Cards.css';

type Unit = 'days' | 'months';
export type CardTerminal = CatalogRow & {
  number: string | null; settlement_account: string; settlement_account_id: number; plan_id: number | null; plan: string | null;
  debit_days: number; first_unit: Unit; first_count: number; next_unit: Unit; next_count: number;
  fees_enabled: boolean; fixed_fee: string; debit_rate: string; credit_rate: string; rates: { from: number; to: number; percent: string }[];
  revision: string; supplier: Option | null; fee_plan_id: number | null; fee_plan: string | null; fee_center_id: number | null; fee_center: string | null;
  pending: number; missing: string[];
};
export type TerminalFormOptions = { accounts: Option[]; plans: Option[]; fee_plans: Option[]; centers: Option[]; plan_required: boolean; center_required: boolean };

const MAX_INSTALLMENTS = 24;
const comma = (value?: string) => value?.replace('.', ',') ?? '';
const units = [{ value: 'days', label: 'dias' }, { value: 'months', label: 'meses' }];

export default function CardTerminalFields({ errors, entry, options }: { errors: Errors; entry?: CardTerminal; options: TerminalFormOptions }) {
  const id = useId();
  const { props: { auth } } = useApiPage();
  const [nextUnit, setNextUnit] = useState<string>(entry?.next_unit ?? 'months');
  const [charging, setCharging] = useState(entry?.fees_enabled ?? true);
  // Sem controle de taxas, os zeros guardados não foram ditos por ninguém. Quem liga o controle informa todas.
  const charged = entry?.fees_enabled ? entry : undefined;
  const [debit, setDebit] = useState(comma(charged?.debit_rate));
  const [credit, setCredit] = useState(comma(charged?.credit_rate));
  const [fixed, setFixed] = useState(charged?.fixed_fee ?? '');
  const [revision, setRevision] = useState(entry?.revision);
  const [account, setAccount] = useState<Option | null>(entry ? { value: String(entry.settlement_account_id), label: entry.settlement_account } : null);
  const [moving, setMoving] = useState(false);
  const [destination, setDestination] = useState('');
  const [rates, setRates] = useState(() => entry?.rates.length
    ? entry.rates.map(({ to, percent }) => ({ to: String(to), percent: comma(percent) })) : [{ to: '12', percent: '' }]);
  const [supplier, setSupplier] = useState<Option | null>(entry?.supplier ?? null);
  const [creating, setCreating] = useState(false);
  const keep = (list: Option[], value: number | null | undefined, label: string | null | undefined) => value && !list.some((option) => option.value === String(value))
    ? [{ value: String(value), label: label ?? '' }, ...list] : list;
  const change = (index: number, next: Partial<(typeof rates)[number]>) => setRates(rates.map((rate, row) => row === index ? { ...rate, ...next } : rate));

  return <>
    {entry && <input type="hidden" name="revision" value={revision} />}
    {entry && entry.missing.length > 0 && <p className="card-guidance" role="note"><strong>Cadastro incompleto.</strong> Informe {entry.missing.join(', ')}. Até lá, a maquineta continua funcionando.</p>}
    <Field label="Nome" name="name" required maxLength={50} defaultValue={entry?.name} error={errors.name} placeholder="Ex.: Stone do balcão" />
    <Field label="Código de identificação" name="number" required compact maxLength={40} defaultValue={entry?.number ?? ''} error={errors.number}
      info="Número de série da maquineta. Em link de pagamento ou maquineta virtual, o código que a operadora informa." />
    {entry ? <FormField id={id + 'account'} label="Deposita em" layout="horizontal" passiveLabel error={errors.settlement_account_id}>
      <p className="card-account">{account?.label} <CompactButton icon="fa-exchange" onClick={() => setMoving(true)}>Alterar conta</CompactButton></p>
    </FormField> : <Select label="Deposita em" name="settlement_account_id" required searchable error={errors.settlement_account_id}
      info="Conta de banco em que a operadora deposita as vendas." defaultValue={options.accounts.length === 1 ? options.accounts[0].value : ''}
      options={[{ value: '', label: 'Selecione' }, ...options.accounts]} />}
    <Select label="Plano de contas dos recebíveis" name="plan_id" required={options.plan_required} searchable error={errors.plan_id} defaultValue={String(entry?.plan_id ?? '')}
      info="Classificação do que ainda falta a operadora repassar." options={[{ value: '', label: options.plan_required ? 'Selecione' : 'Não definido' }, ...keep(options.plans, entry?.plan_id, entry?.plan)]} />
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
        <p className="formField__hint business-form__control-start">Preencha todas. Use 0 na que não é cobrada.</p>
        <Field label="Débito (%)" name="debit_rate" required compact inputMode="decimal" maxLength={5} value={debit} error={errors.debit_rate}
          onChange={(event) => setDebit(event.target.value)} />
        <Field label="Crédito à vista (%)" name="credit_rate" required compact inputMode="decimal" maxLength={5} value={credit} error={errors.credit_rate}
          onChange={(event) => setCredit(event.target.value)} />
        {rates.map((rate, index) => {
          const from = index === 0 ? 2 : Number(rates[index - 1].to) + 1;
          return <div key={index} className="card-rate business-form__control-start">
            <Field label={`Parcelado de ${from || 2}x até`} name={`rates[${index}][to]`} layout="stacked" required inputMode="numeric" maxLength={2}
              value={rate.to} error={errors[`rates.${index}.to`]} onChange={(event) => change(index, { to: event.target.value })} />
            <Field label="Taxa (%)" name={`rates[${index}][percent]`} layout="stacked" required inputMode="decimal" maxLength={5} value={rate.percent}
              error={errors[`rates.${index}.percent`]} onChange={(event) => change(index, { percent: event.target.value })} />
            {index > 0 && <Button tone="danger" iconOnly leftIconClass="fa fa-eraser" title="Remover" aria-label={`Remover faixa ${index + 1}`}
              onClick={() => setRates(rates.filter((_, row) => row !== index))} />}
          </div>;
        })}
        {errors.rates && <p role="alert" className="formField__error">{errors.rates}</p>}
        {Number(rates[rates.length - 1].to) < MAX_INSTALLMENTS && <p className="business-form__control-start"><CompactButton icon="fa-plus"
          onClick={() => setRates([...rates, { to: String(MAX_INSTALLMENTS), percent: '' }])}>Adicionar faixa de parcelas</CompactButton></p>}
        <MoneyField label="Taxa fixa por operação" name="fixed_fee" required allowZero value={fixed} onValueChange={setFixed} error={errors.fixed_fee}
          info="Cobrada uma vez por venda, qualquer que seja o número de parcelas." />
        <input type="hidden" name="supplier_id" value={supplier?.value ?? ''} />
        <RemoteSelect label="Operadora" info="Fornecedor que cobra a taxa, por exemplo a Stone." required columns={personColumns} source="@/financeiro/maquinetas/operadoras" value={supplier} error={errors.supplier_id}
          onChange={setSupplier} menuAction={auth.permissions.includes('account.suppliers.create')
            ? { label: 'Cadastrar fornecedor', onSelect: () => setCreating(true) } : undefined} />
        <Select label="Plano de contas das taxas" name="fee_plan_id" required searchable error={errors.fee_plan_id} defaultValue={String(entry?.fee_plan_id ?? '')}
          info="Classificação da despesa. A taxa é lançada já paga, porque a operadora a desconta do depósito."
          options={[{ value: '', label: 'Selecione' }, ...keep(options.fee_plans, entry?.fee_plan_id, entry?.fee_plan)]} />
        <Select label="Centro de custos das taxas" name="fee_center_id" required={options.center_required} searchable error={errors.fee_center_id}
          defaultValue={String(entry?.fee_center_id ?? '')} options={[{ value: '', label: options.center_required ? 'Selecione' : 'Não definido' },
            ...keep(options.centers, entry?.fee_center_id, entry?.fee_center)]} />
      </>}
    </ToggleSection>
    {entry && <p className="formField__hint business-form__control-start">Taxas, prazos e classificação valem para as próximas vendas. As já lançadas ficam como estão.</p>}
    {entry && moving && <SelectCreateDialog<{ revision: string; option: Option }> title="Alterar conta de depósito" action={`@/financeiro/maquinetas/${entry.id}/conta-de-deposito`}
      onClose={() => setMoving(false)} onSave={(saved) => { setRevision(saved.revision); setAccount(saved.option); setMoving(false); }}>{(failures, corrected) => <>
        <input type="hidden" name="revision" value={revision} />
        <p>{entry.pending === 0 ? 'Não há recebíveis pendentes.' : entry.pending === 1 ? '1 recebível pendente passa a cair na nova conta.' : `${entry.pending} recebíveis pendentes passam a cair na nova conta.`}
          {' '}O que já foi compensado continua em {account?.label}.</p>
        <Select label="Nova conta" name="settlement_account_id" required searchable value={destination} onChange={(value) => { setDestination(value); corrected('settlement_account_id'); corrected('revision'); }} error={failures.settlement_account_id ?? failures.revision}
          options={[{ value: '', label: 'Selecione' }, ...options.accounts.filter(({ value }) => value !== account?.value)]} />
        <Field label="Motivo" name="reason" required maxLength={500} error={failures.reason} />
      </>}</SelectCreateDialog>}
    {creating && <SelectCreateDialog<{ option: Option }> title="Cadastrar fornecedor" action="@/financeiro/contas-a-pagar/contrapartes"
      onClose={() => setCreating(false)} onSave={({ option }) => { setSupplier(option); setCreating(false); }}>{(failures) => <>
        <Field label="CPF ou CNPJ" name="document" required maxLength={18} error={failures.document ?? failures.person_type} />
        <Field label="Nome" name="name" required maxLength={255} error={failures.name} />
      </>}</SelectCreateDialog>}
  </>;
}
