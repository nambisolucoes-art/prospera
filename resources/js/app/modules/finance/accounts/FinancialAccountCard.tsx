import type { ReactNode } from 'react';
import CardBox from '@/components/CardBox/CardBox';
import MaskedAmount from '@/components/MaskedAmount/MaskedAmount';
import StatusLabel from '@/components/StatusLabel/StatusLabel';
import TableLabel from '@/components/TableLabel/TableLabel';
import { formatDate } from '@/utils/businessDates';
import type { FinancialAccount } from './FinancialAccount.types';

const wording: Record<string, { balance: string; credits: string; debits: string }> = {
  card_receivable: { balance: 'A receber', credits: 'Vendido', debits: 'Compensado' },
  card_payable: { balance: 'A pagar', credits: 'Pagamentos e créditos', debits: 'Compras e reembolsos' },
};
const standard = { balance: 'Saldo atual', credits: 'Entradas', debits: 'Saídas' };

export default function FinancialAccountCard({ account, to, actions, onOpen }: {
  account: FinancialAccount; to: string; actions: ReactNode; onOpen?: () => void;
}) {
  const words = wording[account.nature] ?? standard;
  const payable = account.nature === 'card_payable';
  const shown = (value: string | null) => payable && value !== null && !/^-?0+\.00$/.test(value)
    ? (value.startsWith('-') ? value.slice(1) : '-' + value) : value;
  const details = [
    account.bank,
    account.branch && `Ag. ${account.branch}${account.branch_digit ? '-' + account.branch_digit : ''}`,
    account.number && `Conta ${account.number}${account.number_digit ? '-' + account.number_digit : ''}`,
  ].filter(Boolean).join(' · ');

  return <CardBox as="article" className={`financial-account${account.active ? '' : ' financial-account--inactive'}`}>
    <div onDoubleClick={onOpen}>
      <header className="financial-account__header">
        <div>
          <h2 title={account.name}>{account.name}</h2>
          <p>{account.type}</p>
        </div>
        {account.system_managed ? <TableLabel tone="inverse"><i className="fa fa-lock" aria-hidden="true" /> Do sistema</TableLabel>
          : !account.active && <StatusLabel active={false} />}
      </header>
      <p className="financial-account__details" title={details}>{details || account.purpose || (account.default ? 'Caixa padrão da conta' : ' ')}</p>
      <p className="financial-account__details" title={account.plan ?? undefined}>{account.plan ?? 'Sem plano de contas'}</p>
      <dl className="financial-account__balance">
        <dt>{words.balance}</dt>
        <dd><MaskedAmount value={shown(account.balance)} /></dd>
      </dl>
      <dl className="financial-account__period">
        <div><dt>{words.credits}</dt><dd><MaskedAmount value={account.credits} /></dd></div>
        <div><dt>{words.debits}</dt><dd><MaskedAmount value={account.debits?.replace('-', '') ?? null} /></dd></div>
        <div><dt>Em {formatDate(to)}</dt><dd><MaskedAmount value={shown(account.closing)} /></dd></div>
      </dl>
    </div>
    <footer className="financial-account__actions business-list__actions">{actions}</footer>
  </CardBox>;
}
