import type { PageSummary } from '@/components/MainTable/MainTable';
import type { AccountOption } from '@/app/modules/finance/shared/Finance.types';

export type StatementLine = {
  id: number; operation_id: number; original_id: number | null; date: string; kind: string; type: string; number: number; reversed_by: number | null;
  document: string | null; description: string | null; counterparty: string | null; tax_document: string | null; method: string | null; reason: string | null; plan: string | null; user: string;
  registered_on: string | null; amount: string; balance: string;
  origin: { direction: 'receivable' | 'payable'; installment_id: number } | null;
};
export type StatementDay = { credits: string; debits: string; closing: string; count: number; hidden: number; first: number | null; last: number | null };
export type StatementPage = { pending: true } | {
  pending: false;
  rows: PageSummary & { data: StatementLine[] };
  days: Record<string, StatementDay>;
  // Pelo número da linha.
  parts: Record<number, StatementPart[]>;
  summary: Record<'opening' | 'credits' | 'debits' | 'closing' | 'visible_total', string> & { hidden: number; visible: number };
  accounts: AccountOption[];
  filters: Record<'account' | 'from' | 'to' | 'reversals' | 'transfers', string>;
  can_export: boolean;
  export_limit: number;
  today: string;
};

// O que compõe uma linha: as vendas do depósito, as compras da fatura ou as parcelas da baixa. Não é outra movimentação.
export type StatementPart = { name: string; note: string; amount: string; entry?: { direction: 'receivable' | 'payable'; installment_id: number } };
