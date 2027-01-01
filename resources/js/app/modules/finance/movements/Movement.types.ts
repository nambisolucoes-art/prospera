export type MovementRow = {
  id: number; number: number; kind: 'transfer' | 'balance_entry' | 'opening_balance' | 'adjustment'; type: string; date: string;
  source: string | null; source_id: number | null; target: string | null; target_id: number | null;
  document: string | null; description: string | null; reason: string | null; direction: 'credit' | 'debit' | null;
  amount: string; counted: string | null; computed: string | null; user: string; registered_at: string;
  outdated: boolean; replaces: number | null; replaced_by: number | null;
  reversed: boolean; reversal_reason: string | null; reversed_at: string | null; reversed_by: string | null;
};
export type MovementAbilities = Record<'balance' | 'transfer' | 'reverse_transfer' | 'entry' | 'reverse_entry', boolean>;
