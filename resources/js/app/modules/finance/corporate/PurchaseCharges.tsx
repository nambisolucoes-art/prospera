import { useState } from 'react';
import Link from '@/components/AppLink/AppLink';
import CompactButton from '@/components/CompactButton/CompactButton';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { formatDate, formatTimestamp } from '@/utils/businessDates';
import { formatMoney, toCents } from '@/utils/money';
import ChargesTable from './ChargesTable';
import PurchaseScheduleDialog from './PurchaseScheduleDialog';
import { billsPath, type CorporatePurchase } from './CorporateCard.types';
import '@/app/modules/finance/cards/Cards.css';

const describe = (rows: CorporatePurchase['revisions'][number]['before']) => rows.map((row) => `${formatDate(row.due_on)} ${formatMoney(row.amount)}`).join(', ');

// Faturas em que uma compra entra, com créditos e histórico da agenda. Usado na ficha e em Cartões a pagar.
export default function PurchaseCharges({ purchase, writable, listed = false, onSaved }: {
  purchase: CorporatePurchase; writable: boolean; onSaved: () => Promise<unknown>;
  // Já aberta em Cartões a pagar, dispensa o atalho para lá.
  listed?: boolean;
}) {
  const { props: { auth } } = useApiPage();
  const resolve = useContextUrl();
  const [adjusting, setAdjusting] = useState(false);
  const adjustable = writable && auth.permissions.includes('account.card-bills.reschedule') && purchase.charges.some(({ open }) => toCents(open) > 0);
  return <div className="card-receivables">
    <ChargesTable title={listed ? 'Parcelas no cartão' : `Parcelas no cartão ${purchase.card}`} charges={purchase.charges} />
    {purchase.credits.length > 0 && <ChargesTable title="Créditos no cartão" credit charges={purchase.credits} />}
    {adjustable && <CompactButton icon="fa-calendar" aria-haspopup="dialog" onClick={() => setAdjusting(true)}>Ajustar agenda</CompactButton>}
    {!listed && auth.permissions.includes('account.card-bills.list') && <Link href={resolve(`${billsPath}?card=${purchase.card_id}`)}>Ver em Cartões a pagar</Link>}
    {purchase.revisions.length > 0 && <ul className="list-unstyled entry-changes" aria-label="Mudanças da agenda">{purchase.revisions.map((revision) => <li key={revision.id}>
      <span>Agenda ajustada por {revision.user}, {formatTimestamp(revision.at)}. De {describe(revision.before)} para {describe(revision.after)}. Motivo: {revision.reason}</span>
    </li>)}</ul>}
    {adjusting && <PurchaseScheduleDialog purchase={purchase} onClose={() => setAdjusting(false)} onSaved={onSaved} />}
  </div>;
}
