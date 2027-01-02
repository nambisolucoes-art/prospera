import { useEffect, useId, useState } from 'react';
import FormField from '@/components/FormField/FormField';
import MainForm, { MainFormActions, MainFormSection } from '@/components/MainForm/MainForm';
import { Field, Select } from '@/components/MainForm/FormFields';
import YesNoControl from '@/components/YesNoControl/YesNoControl';
import type { SelectColumn } from '@/components/SelectControl/SelectControl';
import RecordDialog from '@/app/shared/RecordDialog';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import AcknowledgeField from '@/app/modules/finance/shared/AcknowledgeField';
import type { FinancialAccount } from './FinancialAccount.types';

type Options = {
  plan_required: boolean;
  types: { id: number; name: string; nature: string; requires_branch: boolean; requires_number: boolean }[];
  banks: { id: number; code: string | null; name: string; short_name: string | null }[];
  plans: { id: number; code: string; name: string; nature: string; pass_through: boolean }[];
};

type BankOption = { value: string; label: string; code?: string; name?: string };
const bankColumns: SelectColumn<BankOption>[] = [
  { label: 'Código', width: '60px', render: ({ code }) => code },
  { label: 'Descrição', width: 'minmax(0, 1fr)', render: ({ name, label }) => name ?? label },
];

export default function FinancialAccountForm({ account, onClose }: { account?: FinancialAccount; onClose: () => void }) {
  const id = useId();
  const resolve = useContextUrl();
  const [options, setOptions] = useState<Options>();
  const [failed, setFailed] = useState(false);
  const [type, setType] = useState(String(account?.type_id ?? ''));
  const [negative, setNegative] = useState(account?.allows_negative);
  const [plan, setPlan] = useState(String(account?.plan_id ?? ''));
  const [correcting, setCorrecting] = useState(false);
  const passThrough = options?.plans.find((option) => String(option.id) === plan)?.pass_through;
  const url = resolve('@/financeiro/contas/opcoes');
  useEffect(() => {
    const request = new AbortController();
    apiRequest<Options>(url, { signal: request.signal }).then(setOptions)
      .catch(() => { if (!request.signal.aborted) setFailed(true); });
    return () => request.abort();
  }, [url]);
  const selected = options?.types.find((option) => String(option.id) === type);
  const nature = selected?.nature ?? account?.nature;
  const banked = nature === 'institution' || nature === 'investment';
  // Caixa não fica negativo; conta em banco pode ter limite.
  const allowsNegative = negative ?? nature === 'institution';
  const keep = <Item extends { value: string; label: string }>(list: Item[], value: number | null | undefined, label: string | null | undefined) =>
    value && !list.some((option) => option.value === String(value)) ? [{ value: String(value), label: label ?? '' }, ...list] : list;

  return <RecordDialog open manageFocus title={account ? `Editar ${account.name}` : 'Cadastrar conta financeira'} onClose={onClose}>
    <MainForm action={account ? `@/financeiro/contas/${account.id}` : '@/financeiro/contas'} method={account ? 'patch' : 'post'}>
      {({ errors, processing }) => <>
        <MainFormSection title="Dados da conta" tourTarget="financial-account-form">
          {failed && <p role="alert" className="formField__error">Não foi possível carregar as opções. Feche e abra a ficha de novo.</p>}
          <Field label="Nome" name="name" required maxLength={80} defaultValue={account?.name} error={errors.name}
            placeholder="Ex.: Banco do Brasil ou Caixa Guanambi" />
          <Select label="Tipo" name="type_id" required value={type} onChange={setType} loadingMenu={!options} error={errors.type_id}
            options={keep([{ value: '', label: 'Selecione' }, ...(options?.types ?? []).map((option) =>
              ({ value: String(option.id), label: option.name }))], account?.type_id, account?.type)} />
          {banked && <>
            <Select<BankOption> label="Banco" name="bank_id" required searchable maxVisible={50} columns={bankColumns} loadingMenu={!options} error={errors.bank_id}
              defaultValue={String(account?.bank_id ?? '')}
              options={keep([{ value: '', label: 'Selecione' }, ...(options?.banks ?? []).map((bank) => ({
                value: String(bank.id), label: [bank.code, bank.short_name ?? bank.name].filter(Boolean).join(' '), searchText: bank.name,
                code: bank.code ?? '', name: bank.name,
              }))], account?.bank_id, account?.bank)} />
            <Field label="Agência" name="branch" compact inputMode="numeric" maxLength={10} required={selected?.requires_branch}
              defaultValue={account?.branch ?? ''} error={errors.branch ?? errors.branch_digit}
              controlAside={<DigitInput name="branch_digit" label="Dígito da agência" defaultValue={account?.branch_digit} />} />
            <Field label="Número da conta" name="number" compact maxLength={20} required={selected?.requires_number}
              defaultValue={account?.number ?? ''} error={errors.number ?? errors.number_digit}
              controlAside={<DigitInput name="number_digit" label="Dígito da conta" defaultValue={account?.number_digit} />} />
          </>}
          {banked && (errors.bank_reason || correcting) && <Field label="Motivo da correção" name="bank_reason" required maxLength={500}
            error={errors.bank_reason} onFocus={() => setCorrecting(true)} />}
          {nature === 'transit' && <Field label="Finalidade" name="purpose" required maxLength={160} defaultValue={account?.purpose ?? ''}
            placeholder="Ex.: depósitos a identificar" error={errors.purpose} />}
          <Select label="Plano de contas" name="plan_id" required={options?.plan_required} searchable loadingMenu={!options} error={errors.plan_id}
            value={plan} onChange={setPlan} info="Onde o saldo desta conta aparece no plano de contas, por exemplo Bancos Conta Movimento. Mudar vale para os próximos movimentos."
            options={keep([{ value: '', label: options?.plan_required ? 'Selecione' : 'Não definido' }, ...(options?.plans ?? [])
              .filter((plan) => plan.nature === 'asset' || nature === 'transit')
              .map((plan) => ({ value: String(plan.id), label: `${plan.code} ${plan.name}` }))], account?.plan_id, account?.plan)} />
          {passThrough && <p className="formField__hint business-form__control-start">
            Esta classificação está marcada como repasse de terceiros. Confira com a contabilidade.</p>}
          <FormField id={id + 'negative'} label="Permite saldo negativo" layout="horizontal" error={errors.allows_negative} passiveLabel>
            <YesNoControl name="allows_negative" value={allowsNegative} onChange={setNegative} labelledBy={id + 'negative-label'} />
          </FormField>
          <AcknowledgeField errors={errors} />
        </MainFormSection>
        <MainFormActions processing={processing} onCancel={onClose} />
      </>}
    </MainForm>
  </RecordDialog>;
}

function DigitInput({ name, label, defaultValue }: { name: string; label: string; defaultValue?: string | null }) {
  return <input className="textInput financial-account__digit" name={name} aria-label={label} title={label} maxLength={2}
    placeholder="Díg." defaultValue={defaultValue ?? ''} />;
}
