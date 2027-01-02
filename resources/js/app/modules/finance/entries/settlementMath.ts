import { formatDate } from '@/utils/businessDates';
import { allocateCents, formatMoney, fromCents, toCents } from '@/utils/money';
import type { Option } from '@/app/modules/finance/shared/Finance.types';
import type { CheckDraft, CheckRow } from '@/app/modules/finance/checks/Check.types';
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
  // Compra no cartão de crédito.
  purchase?: PurchaseState;
  check?: CheckState;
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
// Cheque já cadastrado, com o que a linha mostra dele, ou os campos de um novo, que nasce junto com a baixa.
export type ChosenCheck = Pick<CheckRow, 'id' | 'number' | 'bank' | 'holder' | 'good_on' | 'amount'>;
export type CheckState = { chosen?: ChosenCheck; draft?: CheckDraft };
// Formas que já executam a baixa deste lado, com as maquinetas e os cartões de crédito.
export type PaymentChoices = { methods: MethodOption[]; terminals: TerminalOption[]; cards: Option[] };

// O faturamento de um cartão só se paga com dinheiro em caixa ou banco.
export function paymentChoices(options: EntryOptions, direction: Direction, direct = false): PaymentChoices {
  const behaviors = direct ? ['direct'] : direction === 'receivable' ? ['direct', 'acquirer', 'instrument'] : ['direct', 'corporate_card', 'instrument'];
  return { methods: options.methods.filter(({ behavior }) => behaviors.includes(behavior)), terminals: options.terminals, cards: options.corporate_cards };
}

export const usesCard = (methods: { value: string; behavior?: string }[], method: string) =>
  methods.some(({ value, behavior }) => value === method && behavior === 'acquirer');

export const usesCorporateCard = (methods: { value: string; behavior?: string }[], method: string) =>
  methods.some(({ value, behavior }) => value === method && behavior === 'corporate_card');

export const usesCheck = (methods: { value: string; behavior?: string }[], method: string) =>
  methods.some(({ value, behavior }) => value === method && behavior === 'instrument');

export const checkText = ({ number, bank, holder }: { number: string; bank?: string | null; holder: string }) =>
  [`nº ${number}`, bank, holder].filter(Boolean).join(', ');

// O valor de um cheque novo vai na própria linha da baixa.
function checkPayload({ chosen, draft }: CheckState = {}) {
  if (!draft) return { id: chosen?.id ?? null };
  const { amount: _, ...fields } = draft;
  return { new: Object.fromEntries(Object.entries(fields).map(([name, value]) => [name, value || null])) };
}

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

// O faturamento abre com a conta de pagamento do cartão. A forma é o operador quem escolhe, salvo quando só há uma.
export function startBillingSettlement(today: string, installment: string, account: string | null, options: EntryOptions): SettlementState {
  const { methods } = paymentChoices(options, 'payable', true);
  const known = options.accounts.find(({ value }) => value === account) ?? (options.accounts.length === 1 ? options.accounts[0] : undefined);
  return { effective_on: today, notes: '', selected: [installment], parts: {}, payments: known ? [newPayment(methods.length === 1 ? methods[0].value : '', known.value)] : [] };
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
          : usesCorporateCard(methods, method ?? '') ? { card: purchasePayload(payment.purchase, cards, numbers.payments[index]) }
            : usesCheck(methods, method ?? '') ? { check: checkPayload(payment.check) } : { financial_account_id: payment.financial_account_id || null }),
      };
    }),
  };
}

export function missingText(missing: number) {
  return missing > 0 ? `Faltam ${formatMoney(fromCents(missing))} nas formas informadas.`
    : `As formas passam ${formatMoney(fromCents(-missing))} do valor a baixar.`;
}
