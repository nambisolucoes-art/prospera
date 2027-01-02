import type { ReactNode } from 'react';
import MaskedAmount from '@/components/MaskedAmount/MaskedAmount';
import StatusLabel from '@/components/StatusLabel/StatusLabel';
import TableLabel from '@/components/TableLabel/TableLabel';
import { formatDate } from '@/utils/businessDates';
import type { FinancialAccount } from './FinancialAccount.types';
import { natureStyle } from './natureStyle';

const wording: Record<string, { balance: string; credits: string; debits: string }> = {
  card_receivable: { balance: 'A receber', credits: 'Vendido', debits: 'Compensado' },
  card_payable: { balance: 'A pagar', credits: 'Pagamentos', debits: 'Compras' },
  check_receivable: { balance: 'A compensar', credits: 'Entradas', debits: 'Saídas' },
  check_payable: { balance: 'A compensar', credits: 'Compensados', debits: 'Emitidos' },
};
const standard = { balance: 'Saldo atual', credits: 'Entradas', debits: 'Saídas' };

// Cartão no formato dos produtos do tema: o saldo no lugar da foto e os dados no rodapé claro.
export default function FinancialAccountCard({ account, to, actions, hidden, onOpen }: {
  account: FinancialAccount; to: string; actions: ReactNode; hidden: boolean; onOpen?: () => void;
}) {
  const words = wording[account.nature] ?? standard;
  const payable = ['card_payable', 'check_payable'].includes(account.nature);
  const shown = (value: string | null) => payable && value !== null && !/^-?0+\.00$/.test(value)
    ? (value.startsWith('-') ? value.slice(1) : '-' + value) : value;
  const details = [
    account.bank,
    account.branch && `Ag. ${account.branch}${account.branch_digit ? '-' + account.branch_digit : ''}`,
    account.number && `Conta ${account.number}${account.number_digit ? '-' + account.number_digit : ''}`,
  ].filter(Boolean).join(' · ') || account.purpose || (account.default ? 'Caixa padrão da conta' : '');
  const { iconClass, tone } = natureStyle(account.nature);

  return <article className="financial-account" data-inactive={!account.active} hidden={hidden}>
    <div className="financial-account__main" onDoubleClick={onOpen}>
      <div className="financial-account__balance">
        {account.system_managed ? <TableLabel tone="inverse"><i className="fa fa-lock m-r-5" aria-hidden="true" />Do sistema</TableLabel>
          : !account.active && <StatusLabel active={false} />}
        <i className={iconClass} data-tone={tone} aria-hidden="true" />
        <span>{words.balance}</span>
        <strong><MaskedAmount counted value={shown(account.balance)} /></strong>
      </div>
      <div className="financial-account__detail">
        <h2>{account.name}</h2>
        <p>{account.type}{details && ` · ${details}`}</p>
        <p>{account.plan ?? 'Sem plano de contas'}</p>
        <dl>
          <div><dt>{words.credits}</dt><dd data-tone="in"><MaskedAmount counted value={account.credits} /></dd></div>
          <div><dt>{words.debits}</dt><dd data-tone="out"><MaskedAmount counted value={account.debits?.replace('-', '') ?? null} /></dd></div>
          <div><dt>Em {formatDate(to)}</dt><dd><MaskedAmount counted value={shown(account.closing)} /></dd></div>
        </dl>
      </div>
    </div>
    <div className="financial-account__actions business-list__actions" role="group" aria-label={`Ações de ${account.name}`}>{actions}</div>
  </article>;
}
