import type { PageSummary } from '@/components/MainTable/MainTable';
import { formatDate } from '@/utils/businessDates';
import type { Option } from '@/app/modules/finance/shared/Finance.types';
import type { CardSale } from '@/app/modules/finance/entries/Entry.types';

export const receivablesPath = '@/financeiro/cartoes-a-receber';
export const receivableStatuses = {
  open: ['A receber', 'primary'], partial: ['Parcial', 'warning'], cleared: ['Compensado', 'success'],
  canceled: ['Cancelado', 'inverse'], reversed: ['Estornado', 'danger'],
} as const;

export type ReceivableRow = {
  id: number; installment_id: number | null; sale_id: number; due_on: string; counterparty: string | null; terminal: string; receipt: string | null; sequence: number;
  installments: number; sold_on: string; gross: string; fee: string; net: string; charged: string; open: string; expected: string; cancelled: string;
  status: keyof typeof receivableStatuses; overdue: boolean; nature: string | null; cleared_on: string | null; account: string; deposit_id: number | null;
};
export type ReceivableAbilities = Record<'view' | 'clear' | 'reverse', boolean>;
export type ReceivablesPage = { pending: true } | {
  pending: false; rows: PageSummary & { data: ReceivableRow[] }; totals: { open_count: number; open?: string; expected?: string; cleared?: string };
  filters: Record<'search' | 'status' | 'date_type' | 'from' | 'to' | 'terminal' | 'account' | 'sale' | 'order', string>;
  terminals: Option[]; accounts: Option[]; limit: number; abilities: ReceivableAbilities;
};

type Composition = { gross: string; fee: string; refund: string; net: string; pending: string; nature: string | null; note: string | null };
export type ReceivableDetailsData = ReceivableRow & {
  settlement_account: string; operator: string | null; entry: { number: number; installment_id: number } | null;
  sale: CardSale;
  clearings: (Composition & { operation_id: number; number: number; account: string; date: string; reference: string | null; reversed_by: number | null })[];
};
export type Deposit = {
  operation_id: number; number: number; date: string; operator: string; financial_account_id: string; account: string; reference: string | null;
  gross: string; fee: string; refunds: string; deposited: string; expected_fee: string; fee_reason: string | null; user: string; registered_at: string;
  replaces: number | null; replaced_by: number | null; reversal: { number: number; reason: string; at: string; by: string } | null;
  fee_entry: { number: number; installment_id: number } | null;
  refund_entries: { entry_id: number; number: number; amount: string; installment_id: number }[];
  items: (Composition & {
    receivable_id: number; due_on: string; counterparty: string | null; terminal: string; receipt: string | null; sequence: number;
    sold_on: string; entry_number: number | null; document_number: string | null; installments: number; nature_key: string | null;
  })[];
};
export type ClearingReceivable = {
  id: number; due_on: string; sold_on: string; counterparty: string | null; terminal: string; receipt: string | null; sequence: number;
  entry_number: number | null; document_number: string | null; installments: number; opened_on: string | null; open: string; expected_fee: string; group: string; operator_key: string; terminal_key: string; operator: string;
  account: string; account_id: number; impediment: string | null;
};
export type ClearingRefund = {
  entry_id: number; number: number; issued_on: string; counterparty: string | null; receipt: string | null; terminal: string; operator_key: string; open: string;
};
export type ClearingData = { receivables: ClearingReceivable[]; refunds: ClearingRefund[]; natures: Option[]; today: string; deposit?: Deposit };

export type ClearingSelection = { ids: number[] } | { filters: Record<string, string>; count: number };

// Sugere a última previsão já vencida, nunca antes do início dos recebíveis no sistema.
export function suggestedDate(rows: ClearingReceivable[], today: string) {
  const due = rows.flatMap(({ due_on, opened_on }) => [due_on, opened_on ?? '']).sort().pop();
  return due && due < today ? due : today;
}

export const receivableName = (row: { counterparty: string | null; receipt: string | null; sequence: number; installments: number }) =>
  `${row.counterparty ?? (row.receipt ? `Recibo ${row.receipt}` : 'Sem identificação')}, ${row.sequence}/${row.installments}`;

// Distingue repasses do mesmo cliente: recibo, documento ou lançamento, com a data da venda.
export function receivableOrigin(row: { sold_on: string; receipt: string | null; document_number: string | null; entry_number: number | null }) {
  const mark = row.receipt ? `recibo ${row.receipt}` : row.document_number ? `documento ${row.document_number}` : row.entry_number ? `lançamento ${row.entry_number}` : '';
  return `venda de ${formatDate(row.sold_on)}${mark && `, ${mark}`}`;
}
