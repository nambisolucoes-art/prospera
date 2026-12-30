import type { PageSummary } from '@/components/MainTable/MainTable';
import CompanyCatalog from './CompanyCatalog';
import { departmentsConfig, type CatalogRow, type CompanyOption } from './CompanyCatalog.types';

export default function Departments({ departments, filters, companies }: {
  departments: PageSummary & { data: CatalogRow[] };
  filters: { search: string; status: string; company: string };
  companies: CompanyOption[];
}) {
  return <CompanyCatalog config={departmentsConfig} page={departments} filters={filters} companies={companies} />;
}
