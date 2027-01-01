import FactList from '@/components/FactList/FactList';
import FinancialCatalog, { type CatalogPage } from '@/app/modules/finance/catalogs/FinancialCatalog';
import FinancePending from '@/app/modules/finance/shared/FinancePending';
import { formatMoney, toCents } from '@/utils/money';
import CardTerminalFields, { type CardTerminal, type TerminalFormOptions } from './CardTerminalFields';

type Props = { pending: true } | (CatalogPage<CardTerminal> & { pending: false; detailed: boolean; options: TerminalFormOptions | null });

const percent = (value: string) => value.replace('.', ',') + '%';
const unit = (name: string, count: number) => name === 'months' ? `${count} ${count === 1 ? 'mês' : 'meses'}` : `${count} ${count === 1 ? 'dia' : 'dias'}`;
function term(row: CardTerminal) {
  return `${unit(row.first_unit, row.first_count)}, ${row.next_unit === 'months' ? 'depois todo mês' : `depois a cada ${unit('days', row.next_count)}`}`;
}
function fees(row: CardTerminal) {
  if (!row.fees_enabled) return 'Sem controle de taxas';
  return [
    `Débito ${percent(row.debit_rate)}`, `à vista ${percent(row.credit_rate)}`,
    ...row.rates.map((rate) => `${row.rates.length > 1 ? `${rate.from} a ${rate.to}x` : 'parcelado'} ${percent(rate.percent)}`),
    toCents(row.fixed_fee) > 0 && `mais ${formatMoney(row.fixed_fee)} por operação`,
  ].filter(Boolean).join(', ');
}

export default function CardTerminals(props: Props) {
  if (props.pending) return <FinancePending title="Maquinetas" />;
  const { detailed, options, ...page } = props;
  return <FinancialCatalog page={page} title="Maquinetas" singular="maquineta" tour="card-terminals" path="@/financeiro/maquinetas"
    searchPlaceholder="Buscar por nome, código ou operadora" columns={[
      { id: 'name', label: 'Nome', width: 190, compact: true, render: (row) => <>{row.name}
        {row.missing?.length > 0 && <small className="card-missing" title={`Falta: ${row.missing.join(', ')}`}>Cadastro incompleto</small>}</> },
      { id: 'number', label: 'Código', width: 120, hideBelow: 800, render: (row) => row.number },
      { id: 'settlement_account', label: 'Deposita em', width: 180, render: (row) => row.settlement_account },
      ...(detailed ? [
        { id: 'term', label: 'Prazo do crédito', width: 250, hideBelow: 800, render: term },
        { id: 'fees', label: 'Taxas', width: 300, hideBelow: 800, render: fees },
      ] : []),
    ]} fields={(errors, entry) => options && <CardTerminalFields errors={errors} entry={entry} options={options} />}
    details={detailed ? (row) => <FactList facts={[
      ['Falta no cadastro', row.missing.length > 0 && row.missing.join(', ')], ['Código de identificação', row.number], ['Deposita em', row.settlement_account], ['Plano de contas', row.plan],
      ['Prazo do débito', row.debit_days === 0 ? 'No mesmo dia' : unit('days', row.debit_days)], ['Prazo do crédito', term(row)], ['Taxas', fees(row)],
      ['Operadora', row.supplier?.label ?? null], ['Plano de contas das taxas', row.fee_plan], ['Centro de custos das taxas', row.fee_center],
    ]} /> : undefined} />;
}
