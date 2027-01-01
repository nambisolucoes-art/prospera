import { formatDate } from '@/utils/businessDates';
import { allocateCents, formatMoney, fromCents, toCents } from '@/utils/money';
import type { Option } from '@/app/modules/finance/shared/Finance.types';
import { newKey } from './entryMath';
import type { CardKind, Direction, EntryDetails, EntryOptions, MethodOption, TerminalOption } from './Entry.types';

export type Payable = { ref: string; sequence: number; due_on: string; balance: number; method: string };
export type PaymentState = {
  key: string; payment_method_id: string; financial_account_id: string; reference: string;
  // Sem valor próprio, a linha recebe o que falta.
  amount?: string;
  // Dia em que o dinheiro entrou ou saiu. Sem ele, vale a data da baixa.
  effective_on?: string;
  card?: CardState;
  // Compra no cartão da empresa.
  purchase?: PurchaseState;
  // Cancelamento no cartão: valor por repasse ou parcela, quando o operador muda a divisão.
  shares?: Record<number, string>;
};
export type ScheduleRow = { due_on: string; amount: string };
// Sem `first_on` e `schedule`, vale o prazo da maquineta.
// `terminal_name` identifica a maquineta inativa ao corrigir uma baixa.
// Mesmo limite de CardModality, no servidor.
export const PURCHASE_LIMIT = 24;

export type CardState = { terminal_id?: string; terminal_name?: string; modality?: string; installments?: number; first_on?: string; schedule?: ScheduleRow[]; restored?: boolean };
export type CycleRow = { closing_on: string; due_on: string; amount: string };
// Sem `first_on` e `schedule`, valem os dias do cartão. `card_name` identifica o cartão inativo ao corrigir uma baixa.
export type PurchaseState = {
  corporate_card_id?: string; card_name?: string; installments?: number; first_on?: string; schedule?: CycleRow[]; same_day?: boolean; restored?: boolean;
};
// Formas que já executam a baixa deste lado, com as maquinetas e os cartões da empresa.
export type PaymentChoices = { methods: MethodOption[]; terminals: TerminalOption[]; cards: Option[] };

export function paymentChoices(options: EntryOptions, direction: Direction): PaymentChoices {
  const behaviors = direction === 'receivable' ? ['direct', 'acquirer'] : ['direct', 'corporate_card'];
  return { methods: options.methods.filter(({ behavior }) => behaviors.includes(behavior)), terminals: options.terminals, cards: options.corporate_cards };
}

export const usesCard = (methods: { value: string; behavior?: string }[], method: string) =>
  methods.some(({ value, behavior }) => value === method && behavior === 'acquirer');

export const usesCorporateCard = (methods: { value: string; behavior?: string }[], method: string) =>
  methods.some(({ value, behavior }) => value === method && behavior === 'corporate_card');

// Compra como o servidor espera. Com um cartão só, ele já vem escolhido.
// Ao corrigir uma baixa, a agenda gravada mantém as datas e acompanha o novo valor. Depois de ajustada à mão, vale o que foi digitado.
function scheduleFor<Row extends { amount: string }>({ schedule, restored }: { schedule?: Row[]; restored?: boolean }, amount = 0): Row[] | null {
  if (!schedule) return null;
  if (!restored || amount <= 0) return schedule;
  const shares = allocateCents(amount, schedule.map((row) => toCents(row.amount)));
  return schedule.map((row, index) => ({ ...row, amount: fromCents(shares[index]) }));
}

export function purchasePayload(purchase: PurchaseState = {}, cards: Option[], amount?: number) {
  return {
    corporate_card_id: purchase.corporate_card_id || (cards.length === 1 ? cards[0].value : null), installments: purchase.installments ?? 1,
    first_on: purchase.first_on || null, schedule: scheduleFor(purchase, amount), same_day: Boolean(purchase.same_day),
  };
}

type CardMethod = { value: string; behavior?: string; card_kind?: CardKind };

// A forma só débito já responde a modalidade, e a forma só crédito não aceita débito.
export function cardFor(methods: CardMethod[], method: string, card: CardState = {}): CardState {
  const kind = methods.find(({ value }) => value === method)?.card_kind;
  const modality = kind === 'debit' ? 'debit' : kind === 'credit' && card.modality === 'debit' ? undefined : card.modality;
  return modality === card.modality ? card : { ...card, modality, first_on: undefined, schedule: undefined };
}

// Dados da venda como o servidor espera. Com uma maquineta só, ela já vem escolhida.
export function cardPayload(card: CardState = {}, terminals: TerminalOption[], amount?: number) {
  return {
    terminal_id: card.terminal_id || (terminals.length === 1 ? terminals[0].value : null), modality: card.modality || null,
    installments: card.modality === 'installments' ? card.installments ?? 2 : 1, first_on: card.first_on || null, schedule: scheduleFor(card, amount),
  };
}
type Part = { principal?: string; discount?: string; interest?: string; fine?: string };
export type SettlementState = {
  effective_on: string; notes: string; selected: string[]; parts: Record<string, Part>; payments: PaymentState[];
};

export function newPayment(method = '', account = ''): PaymentState {
  return { key: newKey(), payment_method_id: method, financial_account_id: account, reference: '' };
}

// Com a forma prevista e um só caixa ou banco, a linha já vem pronta. Sem isso, o operador adiciona.
export function startSettlement(today: string, selected: string[], installments: Payable[], options: EntryOptions, direction: Direction): SettlementState {
  const { methods } = paymentChoices(options, direction);
  const method = forecastMethod(selected, installments, methods);
  const ready = options.accounts.length === 1 && methods.some(({ value, behavior }) => value === method && behavior === 'direct');
  return { effective_on: today, notes: '', selected, parts: {}, payments: ready ? [newPayment(method, options.accounts[0].value)] : [] };
}

// Linha sem valor próprio recebe o que falta para o total.
export function paymentAmounts(payments: PaymentState[], due: number) {
  const typed = payments.reduce((sum, { amount }) => sum + toCents(amount), 0);
  return payments.map(({ amount }) => amount === undefined ? Math.max(0, due - typed) : toCents(amount));
}

export function settlementNumbers(state: SettlementState, installments: Payable[]) {
  const rows = installments.filter(({ ref }) => state.selected.includes(ref)).map((installment) => {
    const part = state.parts[installment.ref] ?? {};
    return {
      ref: installment.ref, principal: part.principal === undefined ? installment.balance : toCents(part.principal),
      discount: toCents(part.discount), interest: toCents(part.interest), fine: toCents(part.fine),
    };
  });
  const due = rows.reduce((sum, row) => sum + row.principal - row.discount + row.interest + row.fine, 0);
  const payments = paymentAmounts(state.payments, due);
  const paid = payments.reduce((sum, amount) => sum + amount, 0);
  const balance = installments.reduce((sum, installment) => sum + installment.balance, 0);
  return { rows, due, payments, paid, missing: due - paid, remaining: balance - rows.reduce((sum, row) => sum + row.principal, 0) };
}

// Forma prevista na parcela, quando ela já executa a baixa.
export function forecastMethod(selected: string[], installments: Payable[], usable: Option[]) {
  const method = installments.find(({ ref }) => selected.includes(ref))?.method ?? '';
  return usable.some(({ value }) => value === method) ? method : '';
}

export function settlementPayload(state: SettlementState, installments: Payable[], reference: 'id' | 'key', { methods, terminals, cards }: PaymentChoices) {
  const numbers = settlementNumbers(state, installments);
  const dates = state.payments.map((payment) => payment.effective_on || state.effective_on).sort();
  return {
    effective_on: dates[0] ?? state.effective_on, notes: state.notes || null,
    installments: numbers.rows.map(({ ref, ...values }) => ({
      [reference]: reference === 'id' ? Number(ref) : ref,
      ...Object.fromEntries(Object.entries(values).map(([name, cents]) => [name, fromCents(cents)])),
    })),
    payments: state.payments.map((payment, index) => {
      const method = payment.payment_method_id || null;
      return {
        payment_method_id: method, amount: fromCents(numbers.payments[index]), reference: payment.reference || null,
        effective_on: payment.effective_on || state.effective_on,
        ...(usesCard(methods, method ?? '') ? { card: cardPayload(cardFor(methods, method ?? '', payment.card), terminals, numbers.payments[index]) }
          : usesCorporateCard(methods, method ?? '') ? { card: purchasePayload(payment.purchase, cards, numbers.payments[index]) } : { financial_account_id: payment.financial_account_id || null }),
      };
    }),
  };
}

export function missingText(missing: number) {
  return missing > 0 ? `Faltam ${formatMoney(fromCents(missing))} nas formas informadas.`
    : `As formas passam ${formatMoney(fromCents(-missing))} do valor a baixar.`;
}

// Devolução pelo cartão não é uma forma do cadastro: aparece só quando a venda ou a compra foi no cartão.
export function cardRefunds(entry: EntryDetails, owed: boolean) {
  const { card_sales: sales, corporate_purchases: purchases } = entry;
  const names = [...sales.map(({ terminal }) => terminal), ...purchases.map(({ card }) => card)];
  // A data só entra quando a mesma maquineta ou o mesmo cartão aparece mais de uma vez.
  const suffix = (several: boolean, name: string, on: string) => several
    ? `, ${name}${names.filter((other) => other === name).length > 1 ? ` de ${formatDate(on)}` : ''}` : '';
  return [
    ...sales.flatMap((sale) => [
      ...(sale.receivables.some(({ open }) => toCents(open) > 0)
        ? [{ value: `cancel:${sale.id}`, label: `Cancelamento na operadora${suffix(sales.length > 1, sale.terminal, sale.sold_on)}` }] : []),
      ...(owed ? [] : [{ value: `withhold:${sale.id}`, label: `A descontar pela operadora${suffix(sales.length > 1, sale.terminal, sale.sold_on)}` }]),
    ]),
    ...purchases.flatMap((purchase) => [
      ...(purchase.charges.some(({ open }) => toCents(open) > 0)
        ? [{ value: `uncharge:${purchase.id}`, label: `Cancelar parcelas do cartão${suffix(purchases.length > 1, purchase.card, purchase.purchased_on)}` }] : []),
      { value: `credit:${purchase.id}`, label: `Crédito no cartão${suffix(purchases.length > 1, purchase.card, purchase.purchased_on)}` },
    ]),
  ];
}

export type CardShare = { id: number; sequence: number; due_on: string; open: string };
export type CardRefund = { kind: 'cancel' | 'withhold' | 'uncharge' | 'credit'; id: number; name: string; rows: CardShare[] };
export type RefundSource = Pick<EntryDetails, 'card_sales' | 'corporate_purchases'>;

export function cardRefund(method: string, source: RefundSource): CardRefund | undefined {
  const [kind, id] = method.split(':');
  const sale = kind === 'cancel' || kind === 'withhold' ? source.card_sales.find((row) => String(row.id) === id) : undefined;
  if (sale) return { kind: kind as 'cancel' | 'withhold', id: sale.id, name: sale.terminal, rows: sale.receivables.filter(({ open }) => toCents(open) > 0) };
  const purchase = kind === 'uncharge' || kind === 'credit' ? source.corporate_purchases.find((row) => String(row.id) === id) : undefined;
  return purchase && { kind: kind as 'uncharge' | 'credit', id: purchase.id, name: purchase.card, rows: purchase.charges.filter(({ open }) => toCents(open) > 0) };
}

export const cancelsCard = (refund?: CardRefund) => refund?.kind === 'cancel' || refund?.kind === 'uncharge';

// Ocupa os repasses ou as parcelas em ordem. O valor digitado em um deles fica, e o resto se ajusta.
export function cancellationShares(payment: PaymentState, amount: number, rows: CardShare[]) {
  let left = amount - rows.reduce((sum, { id }) => sum + toCents(payment.shares?.[id]), 0);
  return rows.map((row) => {
    const typed = payment.shares?.[row.id];
    const cents = typed === undefined ? Math.max(0, Math.min(left, toCents(row.open))) : toCents(typed);
    if (typed === undefined) left -= cents;
    return { ...row, cents };
  });
}

export function refundPayment(payment: PaymentState, amount: number, source: RefundSource) {
  const card = cardRefund(payment.payment_method_id, source);
  const common = { amount: fromCents(amount), reference: payment.reference || null };
  if (!card) return { ...common, kind: 'direct', payment_method_id: payment.payment_method_id || null, financial_account_id: payment.financial_account_id || null };
  const shares = cancelsCard(card) ? cancellationShares(payment, amount, card.rows).map(({ id, cents }) => ({ id, amount: fromCents(cents) })) : [];
  return {
    ...common, kind: card.kind, [card.kind === 'cancel' || card.kind === 'withhold' ? 'sale_id' : 'purchase_id']: card.id,
    ...(card.kind === 'cancel' ? { receivables: shares } : card.kind === 'uncharge' ? { charges: shares } : {}),
  };
}
