import { Fragment, useState, type ReactNode } from 'react';
import Button from '@/components/Button/Button';
import CompactButton from '@/components/CompactButton/CompactButton';
import { Field, MoneyField, Select } from '@/components/MainForm/FormFields';
import type { ApiErrors } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatMoney, fromCents } from '@/utils/money';
import type { Option } from '@/app/modules/finance/shared/Finance.types';
import CardSaleFields, { useCardSimulation } from '@/app/modules/finance/cards/CardSaleFields';
import { useAccountBalance } from '@/app/modules/finance/shared/useAccountBalance';
import { useEntryScope, type CardKind } from './Entry.types';
import CorporatePurchaseFields from '@/app/modules/finance/corporate/CorporatePurchaseFields';
import {
  cancellationShares, cancelsCard, cardFor, cardPayload, cardRefund, newPayment, purchasePayload, usesCard, usesCorporateCard, type CardRefund, type PaymentState, type RefundSource,
} from './settlementMath';

type PaymentMethod = Option & { behavior?: string; card_kind?: CardKind };

// O que acontece com cada devolução pelo cartão.
function refundNote(refund: CardRefund, shares: { open: string }[]) {
  const now = shares.length === 1 ? `, hoje de ${formatMoney(shares[0].open)}` : '';
  return {
    cancel: `Diminui o repasse${now}. Nada sai do banco.`, withhold: 'Fica em aberto até o depósito em que a operadora descontar.',
    uncharge: `Diminui a parcela ainda não faturada${now}. Nada entra no banco.`, credit: 'O valor volta como crédito na próxima fatura do cartão.',
  }[refund.kind];
}

function PaymentLine({ payment, index, amount, on, forecast, methods, outgoing, prefix, errors, removable, source, onChange, onRemove }: {
  payment: PaymentState; index: number; amount: number; on: string; forecast: string; methods: PaymentMethod[]; outgoing: boolean; prefix: string;
  errors: ApiErrors; removable: boolean; source: RefundSource; onChange: (change: Partial<PaymentState>) => void; onRemove: () => void;
}) {
  const { options } = useEntryScope();
  const field = `${prefix}.${index}.`;
  // Na saída, o saldo evita escolher uma conta sem dinheiro.
  const balance = useAccountBalance(outgoing ? payment.financial_account_id : '', on);
  const method = payment.payment_method_id || forecast;
  const refund = cardRefund(method, source);
  const cancels = cancelsCard(refund);
  const shares = refund && cancels ? cancellationShares(payment, amount, refund.rows) : [];
  const shareField = `${field}${refund?.kind === 'uncharge' ? 'charges' : 'receivables'}`;
  // Um repasse só não precisa de divisão: o limite dele aparece no valor da linha.
  const amountError = errors[field + 'amount'] ?? (shares.length === 1 ? errors[`${shareField}.0.amount`] : undefined);
  const card = usesCard(methods, method) ? cardFor(methods, method, payment.card) : undefined;
  const sale = cardPayload(card, options.terminals);
  const simulation = useCardSimulation(sale, card ? amount : 0, on);
  // Trocar a maquineta tira o erro do último Salvar.
  const [answered, setAnswered] = useState<ApiErrors>();
  const inactive = Boolean(card?.terminal_id) && !options.terminals.some(({ value }) => value === card?.terminal_id);
  const terminalError = !options.terminals.length ? 'Nenhuma maquineta ativa. Cadastre em Cadastros financeiros, Maquinetas.'
    : inactive ? `${card?.terminal_name ?? 'A maquineta'} está inativa. Reative-a ou escolha outra.`
      : simulation ? simulation.errors['card.terminal_id'] : answered === errors ? undefined : errors[field + 'card.terminal_id'];
  const purchase = usesCorporateCard(methods, method) ? payment.purchase ?? {} : undefined;
  const corporateId = purchasePayload(purchase, options.corporate_cards).corporate_card_id;
  const stopped = Boolean(purchase?.corporate_card_id) && !options.corporate_cards.some(({ value }) => value === purchase?.corporate_card_id);
  const corporateError = !options.corporate_cards.length ? 'Nenhum cartão ativo. Cadastre em Cadastros financeiros, Cartões da empresa.'
    : stopped ? `${purchase?.card_name ?? 'O cartão'} está inativo. Reative-o ou escolha outro.`
      : answered === errors ? undefined : errors[field + 'card.corporate_card_id'];
  const reference = <Field label={card || purchase ? 'Recibo' : 'Referência'} layout="stacked" maxLength={120} value={payment.reference} error={errors[field + 'reference']}
    onChange={(event) => onChange({ reference: event.target.value })} />;
  return <Fragment><div className="entry-line entry-line--payment">
    <Select label="Forma" layout="stacked" required searchable value={payment.payment_method_id || forecast} error={errors[field + 'payment_method_id'] ?? errors[field + 'kind']}
      options={[{ value: '', label: 'Selecione' }, ...methods]} onChange={(value) => onChange({ payment_method_id: value, shares: undefined })} />
    {card ? <Select label="Maquineta" layout="stacked" required searchable value={inactive ? '' : sale.terminal_id ?? ''} error={terminalError}
      options={[{ value: '', label: 'Selecione' }, ...options.terminals]}
      onChange={(terminal_id) => { setAnswered(errors); onChange({ card: { ...card, terminal_id, first_on: undefined, schedule: undefined } }); }} /> : purchase ? <Select label="Cartão da empresa" layout="stacked" required searchable value={stopped ? '' : corporateId ?? ''}
      error={corporateError} options={[{ value: '', label: 'Selecione' }, ...options.corporate_cards]} onChange={(corporate_card_id) => {
        setAnswered(errors);
        onChange({ purchase: { installments: purchase.installments, corporate_card_id } });
      }} /> : refund ? <p className="formField__hint entry-line__note">{refundNote(refund, shares)}</p> : <div>
      <Select label="Caixa ou banco" layout="stacked" required searchable value={payment.financial_account_id}
        error={errors[field + 'financial_account_id']} options={[{ value: '', label: 'Selecione' }, ...options.accounts]}
        onChange={(value) => onChange({ financial_account_id: value })} />
      {balance !== null && <p className="formField__hint entry-line__hint">Saldo: {formatMoney(balance)}</p>}
    </div>}
    {/* Com uma forma só, o valor é sempre o total. */}
    {removable && <MoneyField label="Valor" layout="stacked" required value={fromCents(amount)} error={amountError}
      onValueChange={(value) => onChange({ amount: value })} />}
    {!card && !purchase && refund?.kind !== 'withhold' && reference}
    {removable && <Button tone="danger" iconOnly leftIconClass="fa fa-trash" title="Remover" aria-label={`Remover linha ${index + 1}`}
      onClick={onRemove} />}
    {!removable && amountError && <p role="alert" className="formField__error">{amountError}</p>}
  </div>
  {cancels && shares.length > 1 && <div className="card-sale"><div className="card-sale__fields">
    {shares.map((row, position) => <div key={row.id}>
      <MoneyField label={`${refund?.kind === 'cancel' ? 'Repasse' : 'Parcela'} ${row.sequence}, ${formatDate(row.due_on)}`} layout="stacked" value={fromCents(row.cents)}
        error={errors[`${shareField}.${position}.amount`]} onValueChange={(value) => onChange({ shares: { ...payment.shares, [row.id]: value } })} />
      <p className="formField__hint entry-line__hint">{refund?.kind === 'cancel' ? 'A repassar' : 'A faturar'}: {formatMoney(row.open)}</p>
    </div>)}</div></div>}
  {card && <CardSaleFields card={card} kind={methods.find(({ value }) => value === method)?.card_kind} simulation={simulation} amount={amount} soldOn={on}
    prefix={field + 'card'} errors={errors} onChange={(next) => onChange({ card: next })}>{reference}</CardSaleFields>}
  {purchase && <CorporatePurchaseFields purchase={purchase} cardId={stopped ? null : corporateId} amount={amount} on={on} prefix={field + 'card'} errors={errors}
    onChange={(next) => onChange({ purchase: next })}>{reference}</CorporatePurchaseFields>}
  </Fragment>;
}

const nothing: RefundSource = { card_sales: [], corporate_purchases: [] };

// Formas de uma baixa ou devolução. A última linha sem valor próprio recebe o que falta.
export default function PaymentLines({ payments, amounts, on, forecast = '', source = nothing, methods, outgoing, prefix, label, errors, onChange, children }: {
  payments: PaymentState[]; amounts: number[]; on: string; forecast?: string; source?: RefundSource; methods: PaymentMethod[]; outgoing: boolean; prefix: string; label: string;
  errors: ApiErrors; onChange: (payments: PaymentState[]) => void; children: ReactNode;
}) {
  function add() {
    // As linhas anteriores ficam com o valor à mostra, e a nova recebe o que falta.
    onChange([...payments.map((payment, index) => ({
      ...payment, amount: fromCents(amounts[index]), payment_method_id: payment.payment_method_id || (index === 0 ? forecast : ''),
    })), newPayment()]);
  }

  function remove(key: string) {
    const left = payments.filter((payment) => payment.key !== key);
    onChange(left.length === 1 ? [{ ...left[0], amount: undefined }] : left);
  }

  // Cada venda ou compra no cartão entra em uma só linha de cada tipo.
  const free = (method: string, key: string) => !/^(cancel|withhold|uncharge|credit):/.test(method)
    || !payments.some((payment) => payment.key !== key && payment.payment_method_id === method);

  return <div className="entry-lines business-form__control-start" role="group" aria-label={label}>
    {payments.map((payment, index) => <PaymentLine key={payment.key} payment={payment} index={index} on={on} amount={amounts[index]}
      forecast={index === 0 ? forecast : ''} methods={methods.filter(({ value }) => free(value, payment.key))} outgoing={outgoing} prefix={prefix} errors={errors} source={source} removable={payments.length > 1}
      onChange={(next) => onChange(payments.map((row) => row.key === payment.key ? { ...row, ...next } : row))} onRemove={() => remove(payment.key)} />)}
    <CompactButton icon="fa-plus" onClick={add}>{children}</CompactButton>
  </div>;
}
