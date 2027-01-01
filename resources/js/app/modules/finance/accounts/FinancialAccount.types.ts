export type FinancialAccount = {
  id: number; name: string; type: string; type_id: number; nature: string; bank_id: number | null; bank: string | null;
  branch: string | null; branch_digit: string | null; number: string | null; number_digit: string | null;
  purpose: string | null; moved: boolean; plan_id: number | null; plan: string | null; allows_negative: boolean; system_managed: boolean; default: boolean;
  active: boolean; opening_on: string | null; balance_visible: boolean; balance: string | null; closing: string | null;
  credits: string | null; debits: string | null;
};
