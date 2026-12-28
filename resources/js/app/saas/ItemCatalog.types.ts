import type { PageSummary } from '@/components/BusinessList/BusinessList';

export type CompanyOption = { code: string; name: string };
export type ItemRow = {
  id: number;
  description: string;
  company_code: string;
  company_name: string;
  code: string | null;
  unit: string;
  active: boolean;
  sale_price: string | number;
  reference_cost: string | number;
};
export type ContextKind = 'revenue' | 'expense';
export type ReferenceKind = 'plan' | 'center';
export type Reference = { id: number; name: string; kind: ReferenceKind };
export type Rate = { center_id: string; percent: string };
export type Item = ItemRow & {
  revenue: boolean;
  expense: boolean;
  controls_stock: boolean;
  revenue_plan_id: number | null;
  expense_plan_id: number | null;
  revenue_allocation: { center_id: number; percent: string }[];
  expense_allocation: { center_id: number; percent: string }[];
  establishment_ids: number[];
};
export type EditorData = {
  item?: Item;
  units: { value: string; label: string }[];
  references: Reference[];
  establishments: { id: number; name: string; active: boolean }[];
  can_edit_shared: boolean;
  can_activate: boolean;
  can_deactivate: boolean;
};
export type SharedItem = Pick<ItemRow, 'id' | 'description' | 'unit'>;
export type ItemPage = {
  companies: CompanyOption[];
  creatable: CompanyOption[];
  items: PageSummary & { data: ItemRow[] };
  filters: { search: string; status: string; usage: string; sort: string };
  abilities: Record<string, Record<'create' | 'view' | 'update' | 'activate' | 'deactivate', boolean>>;
};
