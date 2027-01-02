import type { PageSummary } from '@/components/MainTable/MainTable';
import type { Option } from '@/app/modules/finance/shared/Finance.types';
import type { ItemOption } from '@/app/modules/finance/entries/Entry.types';

export const billsPath = '@/financeiro/cartoes-a-pagar';

export type ChargeStatus = 'planned' | 'unbilled' | 'billed' | 'paid' | 'cancelled' | 'refunded';
export const chargeStatuses: Record<ChargeStatus, [string, string]> = {
  planned: ['Em aberto', 'primary'], unbilled: ['Em aberto', 'primary'], billed: ['Faturado', 'success'],
  paid: ['Faturado', 'success'], cancelled: ['Estornado', 'inverse'], refunded: ['Reembolsado', 'inverse'],
};
// O crédito em aberto está disponível para abater a próxima fatura.
export const chargeLabel = (status: ChargeStatus, credit: boolean): [string, string] => credit && (status === 'planned' || status === 'unbilled')
  ? ['Disponível', 'primary'] : chargeStatuses[status];
export type BillStatus = 'closed' | 'partial' | 'paid' | 'reopened';
export const billStatuses: Record<BillStatus, [string, string]> = {
  closed: ['Em aberto', 'primary'],
  partial: ['Parcial', 'warning'], paid: ['Quitado', 'success'], reopened: ['Desfeito', 'inverse'],
};

// Parcelas de uma compra no cartão de crédito, na ficha do lançamento e em Cartões a pagar.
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
  // O restante de uma fatura antiga, paga a menor, vem com o número dela negativo, e sem compra.
  id: number; remainder: boolean; purchase_id: number | null; card_id: string; card: string; supplier: string | null; receipt: string | null; credit: boolean;
  purchased_on: string; sequence: number; installments: number; closing_on: string; due_on: string; closed_on: string | null; overdue: boolean;
  bill_title: string | null; billed_on: string | null; amount: string; status: ChargeStatus; open: boolean; bill_id: number | null; bill: string | null;
  entry_id: number | null; entry_number: number | null; installment_id: number | null; opening_operation_id: number | null;
};
// O crédito vem negativo na lista, porque abate a fatura.
export const creditValue = (row: ChargeRow) => row.amount.replace('-', '');
export type BillRow = {
  id: number; card_id: string; card: string; reference: string; description: string | null; closed_on: string;
  due_on: string; items: number; total: string; paid: string; open: string; status: BillStatus; overdue: boolean;
};
export type BillPayment = {
  operation_id: number; number: number; effective_on: string; account: string; amount: string; reference: string | null; notes: string | null;
  user: string; registered_at: string; bills: number; outflow: string;
  movements: { id: number; financial_account_id: number; account: string; amount: string }[];
  reversal: { number: number; reason: string; at: string; by: string } | null;
};
export type BillDetails = BillRow & {
  // Título gerado em Contas a pagar, e quanto foi incluído nele depois do faturamento. Nulo nas faturas antigas.
  entry: { id: number; number: number; installment_id: number; extras: string } | null;
  printed_total: string | null; payment_account_id: string | null; user: string; registered_at: string;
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
// Dados do faturamento que preenchem a ficha de Contas a pagar. Nada foi gravado ainda.
export type PreparedBill = {
  card_id: string; card: string; charges: number[]; total: string; credits: string; reference: string; due_on: string; issued_on: string;
  description: string; payment_account_id: string | null; supplier: Option; item: ItemOption;
};
// Nulo para quem não vê saldos.
export type BillMonth = { reference: string; open: string | null; billed: string | null };
export type CardOption = Option & { supplier_id: string; payment_account_id: string | null; closing_day: number; due_day: number; active: boolean };
export type BillAbilities = Record<'view' | 'close' | 'reopen' | 'export', boolean>;
export type BillsPage = { pending: true } | {
  pending: false; rows: PageSummary & { data: ChargeRow[] }; remainders: ChargeRow[]; open_count: number; limit: number; export_limit: number;
  filters: Record<'search' | 'status' | 'due' | 'date_type' | 'from' | 'to' | 'card' | 'reference', string>;
  bills: BillMonth[]; cards: CardOption[]; today: string; abilities: BillAbilities;
};
