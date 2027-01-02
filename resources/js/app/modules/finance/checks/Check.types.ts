import type { PageSummary } from '@/components/MainTable/MainTable';
import type { Option } from '@/app/modules/finance/shared/Finance.types';

export type CheckKind = 'own' | 'third_party';
export type CheckStatus = 'registered' | 'in_hand' | 'deposited' | 'endorsed' | 'issued' | 'cleared' | 'returned' | 'lost';
export type CheckAction = 'deposit' | 'clear' | 'transfer' | 'return' | 'lose' | 'reverse' | 'update' | 'delete';
export type CheckOperation = Exclude<CheckAction, 'update' | 'delete'>;

// Campos do cheque em texto, com os nomes que o servidor recebe e devolve nos erros.
export type CheckDraft = {
  kind: CheckKind; registered_on: string; good_on: string; financial_account_id: string; number: string;
  bank_id: string; branch: string; account_number: string; holder: string; amount: string;
};
export type CheckOptions = { banks: Option[]; cash_accounts: Option[]; bank_accounts: Option[]; today: string };

export type CheckRow = {
  id: number; version: number; kind: CheckKind; kind_label: string; status: CheckStatus; status_label: string; status_on: string;
  registered_on: string; good_on: string; number: string; bank: string | null; bank_id: number | null; branch: string | null;
  account_number: string | null; holder: string; amount: string; financial_account_id: number; account_name: string;
  counterparty: string | null; entry: { direction: 'receivable' | 'payable'; installment_id: number; number: number } | null;
  actions: CheckAction[];
};
export type CheckOccurrence = {
  id: number; kind: string; label: string; from_status: string | null; to_status: string; effective_on: string;
  from_account: string | null; to_account: string | null; operation: number | null; reason: string | null; reference: string | null;
  user: string; created_at: string;
};
export type CheckDetails = CheckRow & {
  links: { label: string; direction: 'receivable' | 'payable'; counterparty: string; entry_number: number; installment_id: number }[];
  deposit_account: string | null; occurrences: CheckOccurrence[];
};
export type ChecksPage = { pending: true } | {
  pending: false;
  rows: PageSummary & { data: CheckRow[] };
  // Só vem para quem pode ver saldos.
  totals: Record<'in_hand' | 'deposited' | 'issued' | 'cleared', { amount: string; count: number }> | null;
  filters: Record<'search' | 'kind' | 'status' | 'bank_id' | 'account' | 'date_by' | 'from' | 'to' | 'sort' | 'direction', string>;
  banks: Option[]; accounts: Option[]; today: string; limit: number; export_limit: number;
  abilities: Record<'create' | 'export', boolean>;
};

export const checksPath = '@/financeiro/cheques';
export const checkName = (row: Pick<CheckRow, 'number' | 'holder'>) => `cheque ${row.number} de ${row.holder}`;
export const checkTones: Record<CheckStatus, 'inverse' | 'primary' | 'success' | 'info' | 'warning' | 'danger'> = {
  registered: 'inverse', in_hand: 'info', deposited: 'warning', endorsed: 'primary', issued: 'warning', cleared: 'success', returned: 'danger', lost: 'danger',
};
// Passou do "bom para" e ainda falta alguém agir: levar ao banco o que está em carteira ou conferir o que foi emitido.
export const isLate = (row: CheckRow, today: string) => ['in_hand', 'issued'].includes(row.status) && row.good_on < today;

export const emptyCheck = (kind: CheckKind, today: string): CheckDraft => ({
  kind, registered_on: today, good_on: today, financial_account_id: '', number: '', bank_id: '', branch: '', account_number: '', holder: '', amount: '',
});
export const draftOf = (row: CheckRow): CheckDraft => ({
  kind: row.kind, registered_on: row.registered_on, good_on: row.good_on, financial_account_id: String(row.financial_account_id),
  number: row.number, bank_id: String(row.bank_id ?? ''), branch: row.branch ?? '', account_number: row.account_number ?? '',
  holder: row.holder, amount: row.amount,
});
