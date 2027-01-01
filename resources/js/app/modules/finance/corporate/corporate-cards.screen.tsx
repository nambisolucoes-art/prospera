import FactList from '@/components/FactList/FactList';
import FinancialCatalog, { type CatalogPage } from '@/app/modules/finance/catalogs/FinancialCatalog';
import FinancePending from '@/app/modules/finance/shared/FinancePending';
import CorporateCardFields, { type CorporateCard, type CorporateCardOptions } from './CorporateCardFields';

type Props = { pending: true } | (CatalogPage<CorporateCard> & { pending: false; options: CorporateCardOptions | null });

export default function CorporateCards(props: Props) {
  if (props.pending) return <FinancePending title="Cartões da empresa" />;
  const { options, ...page } = props;
  return <FinancialCatalog page={page} title="Cartões da empresa" singular="cartão" tour="corporate-cards" path="@/financeiro/cartoes-da-empresa"
    searchPlaceholder="Buscar por nome, final, bandeira ou emissor" columns={[
      { id: 'name', label: 'Nome', width: 190, compact: true, render: (row) => <>{row.name}<small className="compact-note">Final {row.last_digits}</small></> },
      { id: 'digits', label: 'Final', width: 80, hideBelow: 800, render: (row) => row.last_digits },
      { id: 'brand', label: 'Bandeira', width: 120, hideBelow: 1000, render: (row) => row.brand ?? '' },
      { id: 'supplier', label: 'Emissor', width: 200, hideBelow: 800, render: (row) => row.supplier.label },
      { id: 'closing', label: 'Fecha no dia', width: 110, hideBelow: 620, render: (row) => row.closing_day },
      { id: 'due', label: 'Vence no dia', width: 110, hideBelow: 620, render: (row) => row.due_day },
      { id: 'account', label: 'Conta de pagamento', width: 180, hideBelow: 1200, render: (row) => row.payment_account ?? '' },
    ]} fields={(errors, entry) => options && <CorporateCardFields errors={errors} entry={entry} options={options} />}
    details={(row) => <FactList facts={[
      ['Final', row.last_digits], ['Bandeira', row.brand], ['Emissor', row.supplier.label], ['Fecha no dia', row.closing_day], ['Vence no dia', row.due_day],
      ['Conta de pagamento', row.payment_account], ['Plano de contas', row.plan], ['Descrição da fatura', row.bill_description],
    ]} />} />;
}
