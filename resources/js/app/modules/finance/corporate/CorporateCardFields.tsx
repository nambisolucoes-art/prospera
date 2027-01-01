import { useState } from 'react';
import { Field, Select, type Errors } from '@/components/MainForm/FormFields';
import RemoteSelect from '@/components/SelectControl/RemoteSelect';
import SelectCreateDialog from '@/components/SelectControl/SelectCreateDialog';
import { useApiPage } from '@/hooks/useApiPage';
import type { CatalogRow } from '@/app/modules/finance/catalogs/FinancialCatalog';
import type { Option } from '@/app/modules/finance/shared/Finance.types';
import { personColumns } from '@/app/modules/finance/shared/selectColumns';
import '@/app/modules/finance/cards/Cards.css';

export type CorporateCard = CatalogRow & {
  last_digits: string; revision: string; brand_id: number | null; brand: string | null; supplier: Option; closing_day: number; due_day: number;
  payment_account_id: number | null; payment_account: string | null; plan_id: number | null; plan: string | null; bill_description: string | null;
};
export type CorporateCardOptions = { accounts: Option[]; plans: Option[]; plan_required: boolean; brands: Option[] };

// Cadastro inativo continua à mostra no cartão que já o usa.
const keep = (list: Option[], value?: number | null, label?: string | null) => value && !list.some((option) => option.value === String(value))
  ? [{ value: String(value), label: label ?? '' }, ...list] : list;

export default function CorporateCardFields({ errors, entry, options }: { errors: Errors; entry?: CorporateCard; options: CorporateCardOptions }) {
  const { props: { auth } } = useApiPage();
  const [supplier, setSupplier] = useState<Option | null>(entry?.supplier ?? null);
  const [digits, setDigits] = useState(entry?.last_digits ?? '');
  const [trimmed, setTrimmed] = useState(false);
  const [creating, setCreating] = useState(false);
  return <>
    {entry && <input type="hidden" name="revision" value={entry.revision} />}
    <input type="hidden" name="supplier_id" value={supplier?.value ?? ''} />
    <Field label="Nome" name="name" required maxLength={50} defaultValue={entry?.name} error={errors.name} placeholder="Ex.: Santander empresa" />
    <Field label="Final do cartão" name="last_digits" required compact inputMode="numeric" autoComplete="off" value={digits} error={errors.last_digits}
      info="Só os quatro últimos números. O número completo não é guardado." onChange={(event) => {
        // Número inteiro digitado ou colado: valem os últimos, e o resto nunca sai da tela.
        const typed = event.target.value.replace(/\D/g, '');
        setTrimmed(typed.length > 4 || (trimmed && typed.length === 4));
        setDigits(typed.slice(-4));
      }} controlAside={<span role="status" className="formField__hint card-digits">{trimmed && 'Ficaram só os quatro últimos.'}</span>} />
    <Select label="Bandeira" name="brand_id" searchable error={errors.brand_id} defaultValue={String(entry?.brand_id ?? '')}
      options={[{ value: '', label: 'Não informada' }, ...keep(options.brands, entry?.brand_id, entry?.brand)]} />
    <RemoteSelect label="Emissor" info="Fornecedor que cobra a fatura, por exemplo o banco." required columns={personColumns} source="@/financeiro/cartoes-da-empresa/emissores"
      value={supplier} error={errors.supplier_id} onChange={setSupplier} menuAction={auth.permissions.includes('account.suppliers.create')
        ? { label: 'Cadastrar fornecedor', onSelect: () => setCreating(true) } : undefined} />
    <Field label="Fecha no dia" name="closing_day" required compact inputMode="numeric" maxLength={2} defaultValue={entry?.closing_day} error={errors.closing_day}
      info="Compra feita no dia do fechamento vai para a próxima fatura." />
    <Field label="Vence no dia" name="due_day" required compact inputMode="numeric" maxLength={2} defaultValue={entry?.due_day} error={errors.due_day} />
    <Select label="Conta de pagamento" name="payment_account_id" searchable error={errors.payment_account_id} defaultValue={String(entry?.payment_account_id ?? '')}
      info="Sugerida ao pagar a fatura." options={[{ value: '', label: 'Escolher ao pagar' }, ...keep(options.accounts, entry?.payment_account_id, entry?.payment_account)]} />
    <Select label="Plano de contas" name="plan_id" required={options.plan_required} searchable error={errors.plan_id} defaultValue={String(entry?.plan_id ?? '')}
      info="Classificação do que a empresa deve ao cartão." options={[{ value: '', label: options.plan_required ? 'Selecione' : 'Não definido' }, ...keep(options.plans, entry?.plan_id, entry?.plan)]} />
    <Field label="Descrição da fatura" name="bill_description" maxLength={120} defaultValue={entry?.bill_description ?? ''} error={errors.bill_description}
      placeholder="Ex.: Fatura Santander" />
    {entry && <p className="formField__hint business-form__control-start">Mudar os dias vale para as próximas compras. As já lançadas ficam como estão.</p>}
    {creating && <SelectCreateDialog<{ option: Option }> title="Cadastrar fornecedor" action="@/financeiro/contas-a-pagar/contrapartes"
      onClose={() => setCreating(false)} onSave={({ option }) => { setSupplier(option); setCreating(false); }}>{(failures) => <>
        <Field label="CPF ou CNPJ" name="document" required maxLength={18} error={failures.document ?? failures.person_type} />
        <Field label="Nome" name="name" required maxLength={255} error={failures.name} />
      </>}</SelectCreateDialog>}
  </>;
}
