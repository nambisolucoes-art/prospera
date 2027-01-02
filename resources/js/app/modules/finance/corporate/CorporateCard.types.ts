import type { PageSummary } from '@/components/MainTable/MainTable';
import type { AccountOption, Option } from '@/app/modules/finance/shared/Finance.types';

export const billsPath = '@/financeiro/cartoes-a-pagar';

export type ChargeStatus = 'planned' | 'unbilled' | 'billed' | 'paid' | 'cancelled' | 'refunded';
export const chargeStatuses: Record<ChargeStatus, [string, string]> = {
  planned: ['Ciclo aberto', 'primary'], unbilled: ['A fechar', 'warning'], billed: ['Faturada', 'info'],
  paid: ['Paga', 'success'], cancelled: ['Estornada', 'inverse'], refunded: ['Reembolsado', 'inverse'],
};
// O crédito em aberto está disponível para abater a próxima fatura.
export const chargeLabel = (status: ChargeStatus, credit: boolean): [string, string] => credit && (status === 'planned' || status === 'unbilled')
  ? ['Disponível', 'primary'] : chargeStatuses[status];
export type BillStatus = 'cycle' | 'to-close' | 'closed' | 'partial' | 'paid' | 'reopened';
export const billStatuses: Record<BillStatus, [string, string]> = {
  cycle: ['Ciclo aberto', 'primary'], 'to-close': ['A fechar', 'warning'], closed: ['Fechada', 'info'],
  partial: ['Paga em parte', 'warning'], paid: ['Paga', 'success'], reopened: ['Desfeita', 'inverse'],
};

// Parcelas de uma compra no cartão da empresa, na ficha do lançamento e em Cartões a pagar.
export type PurchaseCharge = {
  id: number; sequence: number; closing_on: string; due_on: string; amount: string; open: string;
  status: ChargeStatus; bill_id: number | null; bill: string | null;
};
type Snapshot = { id: number; sequence?: number; closing_on: string; due_on: string; amount: string }[];
export type CorporatePurchase = {
  id: number; version: number; card_id: string; card: string; purchased_on: string; installments: number; total: string; closing_day: number; due_day: number;
  charges: PurchaseCharge[]; credits: PurchaseCharge[];
  revisions: { id: number; at: string; user: string; reason: string; before: Snapshot; after: Snapshot }[];
};

export type ChargeRow = {
  id: number; purchase_id: number; card_id: string; card: string; supplier: string | null; receipt: string | null; credit: boolean;
  purchased_on: string; sequence: number; installments: number; closing_on: string; due_on: string; closed_on: string | null;
  amount: string; status: ChargeStatus; open: boolean; bill_id: number | null; bill: string | null;
  entry_id: number | null; entry_number: number | null; installment_id: number | null; opening_operation_id: number | null;
  refund_operation_id: number | null;
};
// O crédito vem negativo na lista, porque abate a fatura.
export const creditValue = (row: ChargeRow) => row.amount.replace('-', '');
export type BillRow = {
  key: string; id: number | null; card_id: string; card: string; reference: string | null; description: string | null; closed_on: string;
  due_on: string; items: number; total: string; paid: string; open: string; status: BillStatus; overdue: boolean; changed_at: string;
};
export type BillPayment = {
  operation_id: number; number: number; effective_on: string; account: string; amount: string; reference: string | null; notes: string | null;
  user: string; registered_at: string; bills: number; outflow: string;
  movements: { id: number; financial_account_id: number; account: string; amount: string }[];
  reversal: { number: number; reason: string; at: string; by: string } | null;
};
export type BillDetails = BillRow & {
  id: number; printed_total: string | null; payment_account_id: string | null; user: string; registered_at: string;
  reopened: { at: string; by: string; reason: string } | null; charges: ChargeRow[]; payments: BillPayment[];
};
// Vencimento da fatura que fecha nesta data, pela mesma regra do servidor.
export function dueFor(closing: string, closingDay: number, dueDay: number) {
  const [year, month] = closing.split('-').map(Number);
  const day = (ahead: number) => {
    const last = new Date(Date.UTC(year, month + ahead, 0)).getUTCDate();
    return new Date(Date.UTC(year, month - 1 + ahead, Math.min(dueDay, last))).toISOString().slice(0, 10);
  };
  const due = day(dueDay > closingDay ? 0 : 1);
  return due < closing ? day(1) : due;
}
export type PreparedBill = {
  card_id: string; card: string; cycle_on: string; cycles: string[]; closed_on: string; due_on: string; reference_month: string;
  description: string | null; charges: (ChargeRow & { selected: boolean })[];
};
export type CardOption = Option & { supplier_id: string; payment_account_id: string | null; closing_day: number; due_day: number; active: boolean };
export type BillAbilities = Record<'view' | 'reschedule' | 'close' | 'reopen' | 'pay' | 'reverse' | 'refund_credit' | 'import', boolean>;
export type BillsPage = { pending: true } | ({
  pending: false; cards: CardOption[]; accounts: AccountOption[]; today: string; abilities: BillAbilities;
  totals: { id: string; card: string; active: boolean; billed: string; unbilled: string; planned: string; total: string }[] | null;
} & ({
  view: 'bills'; rows: PageSummary & { data: BillRow[] }; filters: Record<'view' | 'search' | 'status' | 'due' | 'from' | 'to' | 'card', string>;
} | {
  view: 'charges'; rows: PageSummary & { data: ChargeRow[] };
  filters: Record<'view' | 'search' | 'status' | 'date_type' | 'from' | 'to' | 'card' | 'bill' | 'reference', string>;
}));
