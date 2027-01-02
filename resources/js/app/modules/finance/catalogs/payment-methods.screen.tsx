import { useState } from 'react';
import { Field, Select, type Errors } from '@/components/MainForm/FormFields';
import FinancialCatalog, { type CatalogPage, type CatalogRow } from './FinancialCatalog';

type Behavior = { value: string; label: string; settles: boolean };
type PaymentMethod = CatalogRow & { receipt_behavior: string | null; payment_behavior: string | null; card_kind: string | null };

function PaymentMethodFields({ errors, entry, behaviors }: {
  errors: Errors;
  entry?: PaymentMethod;
  behaviors: Record<'receipt' | 'payment', Behavior[]>;
}) {
  const [receipt, setReceipt] = useState(entry ? entry.receipt_behavior ?? '' : 'direct');
  const options = (side: Behavior[], empty: string) => [{ value: '', label: empty }, ...side.map(({ value, label, settles }) => ({
    value, label: settles ? label : `${label} (baixa ainda não disponível)`,
  }))];
  return <>
    <Field label="Nome" name="name" required maxLength={80} defaultValue={entry?.name} error={errors.name} />
    <Select label="Ao receber" name="receipt_behavior" error={errors.receipt_behavior}
      value={receipt} onChange={setReceipt} options={options(behaviors.receipt, 'Não se usa para receber')}
      info="O que acontece com o dinheiro quando você recebe por esta forma." />
    {receipt === 'acquirer' && <Select label="Cartão aceito" name="card_kind" error={errors.card_kind} defaultValue={entry?.card_kind ?? ''}
      options={[{ value: '', label: 'Débito e crédito, perguntar na venda' }, { value: 'debit', label: 'Só débito' }, { value: 'credit', label: 'Só crédito' }]} />}
    <Select label="Ao pagar" name="payment_behavior" error={errors.payment_behavior}
      defaultValue={entry ? entry.payment_behavior ?? '' : 'direct'} options={options(behaviors.payment, 'Não se usa para pagar')}
      info="O que acontece com o dinheiro quando você paga por esta forma." />
  </>;
}

export default function PaymentMethods({ behaviors, suggestions, ...page }: CatalogPage<PaymentMethod> & {
  behaviors: Record<'receipt' | 'payment', Behavior[]>;
  suggestions: string[];
}) {
  const label = (side: Behavior[], value: string | null) => side.find((option) => option.value === value)?.label ?? 'Não se usa';
  return <FinancialCatalog page={page} title="Formas de pagamento e recebimento" singular="forma de pagamento" tour="payment-methods"
    path="@/financeiro/formas-de-pagamento" suggestions={suggestions} columns={[
      { id: 'name', label: 'Nome', width: 220, compact: true, render: (row) => row.name },
      { id: 'receipt', label: 'Ao receber', width: 260, render: (row) => label(behaviors.receipt, row.receipt_behavior)
        + (row.card_kind ? `, ${row.card_kind === 'debit' ? 'só débito' : 'só crédito'}` : '') },
      { id: 'payment', label: 'Ao pagar', width: 260, render: (row) => label(behaviors.payment, row.payment_behavior) },
    ]} fields={(errors, entry) => <PaymentMethodFields errors={errors} entry={entry} behaviors={behaviors} />} />;
}
