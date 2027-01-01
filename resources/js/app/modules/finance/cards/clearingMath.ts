import { allocateCents, fromCents, toCents } from '@/utils/money';
import { newKey } from '@/app/modules/finance/entries/entryMath';
import type { ClearingData, ClearingReceivable, Deposit } from './CardClearing.types';

// Só o que o operador digitou. O resto é calculado a partir do saldo de cada repasse.
type Typed = { fee?: string; refund?: string; pending?: string; nature?: string; note?: string };
export type DepositState = {
  key: string; ids: number[]; account?: string; on?: string; reference: string; amount?: string; typed: Record<number, Typed>;
  // Repasse que absorve a diferença: o que continua a receber nele acompanha o depósito e a taxa.
  rest?: number;
  // Perdeu um repasse depois de o valor do banco ter sido digitado.
  trimmed?: boolean; refunds: Record<number, string>; confirmed: boolean; reason: string;
};

export const newDeposit = (ids: number[]): DepositState => ({
  key: newKey(), ids, reference: '', typed: {}, refunds: {}, confirmed: false, reason: '',
});

// Um depósito para cada operadora e conta: é o máximo que cabe em uma linha do banco.
export function groupDeposits(rows: ClearingReceivable[]) {
  const groups = new Map<string, number[]>();
  rows.forEach(({ id, group }) => groups.set(group, [...groups.get(group) ?? [], id]));
  return [...groups.values()].map(newDeposit);
}

export function depositFrom(deposit: Deposit, receivables: ClearingReceivable[]): DepositState {
  // O que continua a receber é o que o repasse tem hoje, e não o que tinha quando o depósito foi registrado.
  const pending = (item: Deposit['items'][number]) =>
    Math.max(0, toCents(receivables.find(({ id }) => id === item.receivable_id)?.open) - toCents(item.gross));
  const short = deposit.items.filter((item) => pending(item) > 0);
  return {
    ...newDeposit(deposit.items.map(({ receivable_id }) => receivable_id)), account: deposit.financial_account_id, on: deposit.date,
    reference: deposit.reference ?? '', amount: deposit.deposited, confirmed: Boolean(deposit.fee_reason), reason: deposit.fee_reason ?? '',
    typed: Object.fromEntries(deposit.items.map((item) => [item.receivable_id, {
      fee: item.fee, refund: item.refund, pending: fromCents(pending(item)), nature: item.nature_key ?? '', note: item.note ?? '',
    }])),
    rest: short.length === 1 ? short[0].receivable_id : undefined,
    refunds: Object.fromEntries(deposit.refund_entries.map(({ entry_id, amount }) => [entry_id, amount])),
  };
}

export function depositNumbers(state: DepositState, data: ClearingData) {
  const receivables = data.receivables.filter(({ id }) => state.ids.includes(id));
  const refunds = Object.entries(state.refunds).map(([id, amount]) => ({ entry_id: Number(id), amount: toCents(amount) }));
  const refunded = refunds.reduce((sum, { amount }) => sum + amount, 0);
  const single = receivables.length === 1;
  // Com um repasse só, a diferença é dele: falta apenas dizer o motivo.
  const rest = state.amount === undefined ? undefined : single ? receivables[0].id : state.rest;
  let left = refunded;
  const rows = receivables.map((row) => {
    const typed = state.typed[row.id] ?? {};
    const pending = row.id === rest ? 0 : toCents(typed.pending);
    const open = toCents(row.open);
    const expected = toCents(row.expected_fee);
    const fee = typed.fee === undefined ? expected : toCents(typed.fee);
    // Devolução ocupa os repasses em sequência, até o líquido de cada um.
    const refund = typed.refund === undefined || single ? Math.min(left, Math.max(0, open - fee - pending)) : toCents(typed.refund);
    left -= refund;
    return { id: row.id, row, open, expected, fee, refund, pending, nature: typed.nature ?? '', note: typed.note ?? '' };
  });
  const available = rows.reduce((sum, row) => sum + row.open - row.fee - row.refund, 0);
  const absorbing = rows.find(({ id }) => id === rest);
  if (absorbing) absorbing.pending = Math.max(0, Math.min(absorbing.open, available - toCents(state.amount) - rows.reduce((sum, row) => sum + row.pending, 0)));
  const pending = rows.reduce((sum, row) => sum + row.pending, 0);
  const amount = state.amount === undefined ? available - pending : toCents(state.amount);
  const fee = rows.reduce((sum, row) => sum + row.fee, 0);
  // Sugere a última previsão já vencida, nunca antes do início dos repasses no sistema.
  const latest = (dates: string[]) => dates.reduce((last, date) => date > last ? date : last, '');
  const due = latest(receivables.flatMap(({ due_on, opened_on }) => [due_on, opened_on ?? '']));
  return {
    rows, refunds, refunded, single, pending, amount, fee, expected: rows.reduce((sum, row) => sum + row.expected, 0),
    open: rows.reduce((sum, row) => sum + row.open, 0), difference: available - pending - amount,
    account: state.account ?? receivables[0]?.financial_account_id ?? '', on: state.on ?? (due && due < data.today ? due : data.today),
    mixed: new Set(receivables.map(({ group }) => group)).size > 1,
  };
}
export type DepositNumbers = ReturnType<typeof depositNumbers>;

// A taxa total do demonstrativo é dividida pelas taxas previstas, e cada repasse continua editável.
export function shareFee(state: DepositState, numbers: DepositNumbers, total: string): DepositState {
  const weights = numbers.rows.map((row) => numbers.expected > 0 ? row.expected : row.open);
  const shares = allocateCents(toCents(total), weights);
  return { ...state, typed: Object.fromEntries(numbers.rows.map((row, index) => [row.id, { ...state.typed[row.id], fee: fromCents(shares[index]) }])) };
}

export function withoutRefunds(typed: DepositState['typed']): DepositState['typed'] {
  return Object.fromEntries(Object.entries(typed).map(([key, { refund: _, ...row }]) => [key, row]));
}

// O valor depositado é o do banco e fica. As devoluções se distribuem de novo.
export function dropReceivables(state: DepositState, ids: number[]): DepositState {
  const left = state.ids.filter((id) => !ids.includes(id));
  return left.length === state.ids.length ? state : { ...state, ids: left, typed: withoutRefunds(state.typed), trimmed: true };
}

export function depositPayload(state: DepositState, data: ClearingData) {
  const numbers = depositNumbers(state, data);
  return {
    financial_account_id: numbers.account || null, effective_on: numbers.on, reference: state.reference || null, amount: fromCents(numbers.amount),
    fee_confirmed: state.confirmed, fee_reason: numbers.fee === numbers.expected ? null : state.reason || null,
    refunds: numbers.refunds.filter(({ amount }) => amount > 0).map(({ entry_id, amount }) => ({
      entry_id, amount: fromCents(amount), open: data.refunds.find((refund) => refund.entry_id === entry_id)?.open ?? '0.00',
    })),
    items: numbers.rows.map((row) => ({
      receivable_id: row.id, open: fromCents(row.open), expected_fee: fromCents(row.expected), fee: fromCents(row.fee), refund: fromCents(row.refund),
      pending: fromCents(row.pending), nature: row.pending > 0 ? row.nature || null : null, note: row.pending > 0 ? row.note || null : null,
    })),
  };
}
