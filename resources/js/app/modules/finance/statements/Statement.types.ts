import type { PageSummary } from '@/components/MainTable/MainTable';
import type { AccountOption } from '@/app/modules/finance/shared/Finance.types';

export type StatementLine = {
  id: number; operation_id: number; original_id: number | null; date: string; kind: string; type: string; number: number; reversed_by: number | null;
  document: string | null; description: string | null; counterparty: string | null; reason: string | null; plan: string | null; user: string;
  registered_on: string | null; amount: string; balance: string;
  origin: { direction: 'receivable' | 'payable'; installment_id: number } | null;
};
export type StatementDay = { credits: string; debits: string; closing: string; count: number; hidden: number };
export type StatementPage = { pending: true } | {
  pending: false;
  rows: PageSummary & { data: StatementLine[] };
  days: Record<string, StatementDay>;
  summary: Record<'opening' | 'credits' | 'debits' | 'closing' | 'visible_total', string> & { hidden: number; visible: number };
  accounts: AccountOption[];
  filters: Record<'account' | 'from' | 'to' | 'reversals' | 'transfers', string>;
  can_export: boolean;
  export_limit: number;
  today: string;
};

// O que compõe um depósito da operadora ou um pagamento de faturas. Não é outra movimentação.
export type StatementPart = { id: number; name: string; note: string; amount: string; bill?: number };
export type StatementNode =
  | { level: 'day'; key: string; date: string; day: StatementDay; continued: boolean }
  | { level: 'line'; key: string; line: StatementLine }
  | { level: 'part'; key: string; part: StatementPart }
  | { level: 'note'; key: string; text: string };
