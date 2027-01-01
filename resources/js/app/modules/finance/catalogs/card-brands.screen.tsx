import { Field } from '@/components/MainForm/FormFields';
import FinancialCatalog, { type CatalogPage, type CatalogRow } from './FinancialCatalog';

export default function CardBrands({ suggestions, ...page }: CatalogPage<CatalogRow> & { suggestions: string[] }) {
  return <FinancialCatalog page={page} title="Bandeiras de cartão" singular="bandeira" tour="card-brands" path="@/financeiro/bandeiras"
    suggestions={suggestions} columns={[{ id: 'name', label: 'Nome', width: 240, compact: true, render: (row) => row.name }]}
    fields={(errors, entry) => <Field label="Nome" name="name" required maxLength={40} defaultValue={entry?.name} error={errors.name} />} />;
}
