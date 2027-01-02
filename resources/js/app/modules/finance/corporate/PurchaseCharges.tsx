import { useState } from 'react';
import Button from '@/components/Button/Button';
import CompactButton from '@/components/CompactButton/CompactButton';
import { useApiPage } from '@/hooks/useApiPage';
import { formatDate, formatTimestamp } from '@/utils/businessDates';
import { formatMoney, toCents } from '@/utils/money';
import ChargesTable from './ChargesTable';
import PurchaseScheduleDialog from './PurchaseScheduleDialog';
import { billsPath, type CorporatePurchase } from './CorporateCard.types';
import '@/app/modules/finance/cards/Cards.css';

const describe = (rows: CorporatePurchase['revisions'][number]['before']) => rows.map((row) => `${formatDate(row.due_on)} ${formatMoney(row.amount)}`).join(', ');

// Faturas em que uma compra entra, com créditos e histórico da agenda. Usado na ficha e em Cartões a pagar.
export default function PurchaseCharges({ purchase, writable = false, listed = false, onSaved }: {
  purchase: CorporatePurchase; writable?: boolean; onSaved?: () => Promise<unknown>;
  // Já aberta em Cartões a pagar, dispensa o atalho para lá, e a agenda se ajusta na listagem.
  listed?: boolean;
}) {
  const { props: { auth } } = useApiPage();
  const [adjusting, setAdjusting] = useState(false);
  const adjustable = writable && auth.permissions.includes('account.card-bills.reschedule') && purchase.charges.some(({ open }) => toCents(open) > 0);
  return <div className="card-receivables">
    <ChargesTable title={listed ? 'Parcelas no cartão' : `Parcelas no cartão ${purchase.card}`} charges={purchase.charges}
      aside={!listed && auth.permissions.includes('account.card-bills.list') && <Button tone="warning" size="xs" labelIconClass="ti-arrow-top-right"
        href={`${billsPath}?card=${purchase.card_id}`}>Ver cartões a pagar</Button>} />
    {purchase.credits.length > 0 && <ChargesTable title="Créditos no cartão" credit charges={purchase.credits} />}
    {adjustable && <CompactButton icon="fa-calendar" aria-haspopup="dialog" onClick={() => setAdjusting(true)}>Ajustar agenda</CompactButton>}
    {purchase.revisions.length > 0 && <ul className="list-unstyled entry-changes" aria-label="Mudanças da agenda">{purchase.revisions.map((revision) => <li key={revision.id}>
      <span>Agenda ajustada por {revision.user}, {formatTimestamp(revision.at)}. De {describe(revision.before)} para {describe(revision.after)}. Motivo: {revision.reason}</span>
    </li>)}</ul>}
    {adjusting && onSaved && <PurchaseScheduleDialog purchase={purchase} onClose={() => setAdjusting(false)} onSaved={onSaved} />}
  </div>;
}
