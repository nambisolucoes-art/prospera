import CardSlider from '@/components/CardSlider/CardSlider';
import CollapsePanel from '@/components/CollapsePanel/CollapsePanel';
import MaskedAmount from '@/components/MaskedAmount/MaskedAmount';
import { toCents } from '@/utils/money';
import type { BillMonth } from './CorporateCard.types';
import './BillCards.css';

const month = (reference: string) => `${reference.slice(5)}/${reference.slice(0, 4)}`;

// Todas as faturas do cartão, mês a mês. Clicar mostra só as parcelas dela, e clicar de novo volta a mostrar todas.
export default function BillCards({ card, bills, selected, onSelect }: {
  card: string; bills: BillMonth[]; selected: string; onSelect: (reference: string) => void;
}) {
  // Abre na primeira com valor em aberto, ou na mais recente.
  const pending = bills.findIndex(({ open }) => toCents(open ?? '0') > 0);
  return <CollapsePanel title="Faturas" defaultOpen preferenceKey="prospera.overview.card-bills" tourTarget="card-bills-months"
    summary={<small>{bills.length === 1 ? '1 fatura' : `${bills.length} faturas`}</small>}>
    <CardSlider key={card} label="Faturas do cartão" start={pending < 0 ? bills.length - 1 : pending}>{bills.map((bill) => <button key={bill.reference}
      type="button" className="bill-month-card" aria-pressed={selected === bill.reference} onClick={() => onSelect(selected === bill.reference ? '' : bill.reference)}>
      <span className="bill-month-card__title"><i className="md md-credit-card" aria-hidden="true" />Fatura {month(bill.reference)}</span>
      <span className="bill-month-card__amounts">
        <span><strong><MaskedAmount counted value={bill.open} /></strong>Total em aberto</span>
        <span><strong><MaskedAmount counted value={bill.billed} /></strong>Total faturado</span>
      </span>
    </button>)}</CardSlider>
  </CollapsePanel>;
}
