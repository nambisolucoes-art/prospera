import type { PageSummary } from '@/components/MainTable/MainTable';

export type ItemRow = {
  id: number;
  description: string;
  code: string | null;
  unit: string;
  active: boolean;
  sale_price: string | number;
  reference_cost: string | number;
};

export type ContextKind = 'revenue' | 'expense';
export type Reference = {
  id: number; name: string; kind: 'plan' | 'center'; code: string;
  result_classification: ContextKind | 'cost' | null; active: boolean;
};
export type LinkedReference = Reference & { nature: string | null; analytical: boolean };
export type Rate = { center_id: string; percent: string };

type Item = ItemRow & {
  linked_references: LinkedReference[];
  revenue: boolean;
  expense: boolean;
  revenue_plan_id: number | null;
  expense_plan_id: number | null;
  revenue_allocation: { center_id: number; percent: string }[];
  expense_allocation: { center_id: number; percent: string }[];
};

export type UnitOption = { value: string; label: string };

export type EditorData = {
  item?: Item;
  units: UnitOption[];
  can_create_unit?: boolean;
  can_create_financial_reference?: boolean;
  references: Reference[];
  accounting_requirements?: { plan_required: boolean; cost_center_required: boolean };
  read_only?: boolean;
  can_activate: boolean;
  can_deactivate: boolean;
};

export type ItemPage = {
  items: PageSummary & { data: ItemRow[] };
  filters: { search: string; status: string; usage: string; sort: string };
  abilities: Record<'create' | 'view' | 'update' | 'activate' | 'deactivate', boolean>;
};
