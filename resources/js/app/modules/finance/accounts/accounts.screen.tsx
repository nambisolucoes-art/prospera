import { useState } from 'react';
import Button from '@/components/Button/Button';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import MainForm, { MainFormActions } from '@/components/MainForm/MainForm';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import MaskedAmount from '@/components/MaskedAmount/MaskedAmount';
import Modal from '@/components/Modal/Modal';
import PeriodFilter from '@/components/PeriodFilter/PeriodFilter';
import { useApiPage } from '@/hooks/useApiPage';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import MovementDialog, { type MovementKind } from '@/app/modules/finance/movements/MovementDialog';
import type { AccountOption } from '@/app/modules/finance/shared/Finance.types';
import FinancePending from '@/app/modules/finance/shared/FinancePending';
import { useRecordDetails } from '@/app/shared/useRecordDetails';
import type { FinancialAccount } from './FinancialAccount.types';
import FinancialAccountCard from './FinancialAccountCard';
import FinancialAccountForm from './FinancialAccountForm';
import '@/components/MainTable/MainTable.css';
import './FinancialAccounts.css';

type Ability = 'create' | 'update' | 'activate' | 'deactivate' | 'delete' | 'statement' | 'transfer' | 'opening' | 'adjust' | 'balance';
type Props = { pending: true } | {
  pending: false;
  accounts: FinancialAccount[];
  options: AccountOption[];
  totals: Record<string, string> | null;
  groups: { key: string; label: string }[];
  filters: { from: string; to: string; inactive: string };
  today: string;
  abilities: Record<Ability, boolean>;
};
type Confirmation = { account: FinancialAccount; action: 'activate' | 'deactivate' | 'delete' };
const confirmations = {
  activate: { verb: 'Ativar', path: '/ativar', method: 'patch', tone: 'success' },
  deactivate: { verb: 'Inativar', path: '/inativar', method: 'patch', tone: 'danger' },
  delete: { verb: 'Excluir', path: '', method: 'delete', tone: 'danger' },
} as const;

function Accounts({ accounts, options, totals, groups, filters, today, abilities }: Exclude<Props, { pending: true }>) {
  const { navigate, props: { auth } } = useApiPage();
  const writable = auth.inspection_mode !== 'read-only';
  const record = useRecordDetails();
  const { apply } = useMainTableFilters('@/financeiro/contas', '');
  const [movement, setMovement] = useState<{ kind: MovementKind; account: string }>();
  const [confirmation, setConfirmation] = useState<Confirmation>();
  const edit = (account: FinancialAccount, control: HTMLElement) =>
    record.open(control, (close) => <FinancialAccountForm account={account} onClose={close} />);
  const settings = confirmation && confirmations[confirmation.action];

  return <ModuleLayout tenant title="Contas financeiras" records recordDetails={record.details} onCloseRecord={record.close}
    registration={writable && abilities.create ? { render: (close) => <FinancialAccountForm onClose={close} /> } : undefined}>
    <div className="business-list" data-tour="financial-accounts">
      <div className="business-list__filters financial-accounts__filters" data-tour="business-filters">
        <PeriodFilter id="accounts" from={filters.from} to={filters.to} onChange={apply} />
        <ChoiceControl type="checkbox" tone="primary" id="accounts-inactive" label="Mostrar inativas"
          checked={filters.inactive === '1'} onChange={(checked) => apply({ inactive: checked ? '1' : '' })} />
      </div>
      <dl className="financial-accounts__totals" data-tour="financial-accounts-totals">
        {groups.map(({ key, label }) => <div key={key} data-empty={!accounts.some(({ nature }) => key === 'available'
          ? nature === 'cash' || nature === 'institution' : nature === key)}>
          <dt>{label}</dt><dd><MaskedAmount value={totals ? (key === 'card_payable' ? totals[key].replace('-', '') : totals[key]) : null} /></dd>
        </div>)}
      </dl>
      <div className="financial-accounts__grid">
        {accounts.map((account) => <FinancialAccountCard key={account.id} account={account} to={filters.to}
          onOpen={writable && abilities.update && !account.system_managed ? () => edit(account, document.body) : undefined}
          actions={<>
            {abilities.statement && abilities.balance && <Button tone="white" size="sm" onClick={() =>
              void navigate(`@/financeiro/extrato?account=${account.id}&from=${filters.from}&to=${filters.to}`)}>Extrato</Button>}
            {writable && !account.system_managed && account.active && <>
              {abilities.transfer && options.length > 1 && <Button tone="white" size="sm" aria-haspopup="dialog"
                onClick={() => setMovement({ kind: 'transfer', account: String(account.id) })}>Transferir</Button>}
              {abilities.opening && !account.opening_on && <Button tone="white" size="sm" aria-haspopup="dialog"
                onClick={() => setMovement({ kind: 'opening_balance', account: String(account.id) })}>Saldo inicial</Button>}
              {abilities.adjust && abilities.balance && account.opening_on && <Button tone="white" size="sm" aria-haspopup="dialog"
                onClick={() => setMovement({ kind: 'adjustment', account: String(account.id) })}>Ajustar saldo</Button>}
            </>}
            {writable && !account.system_managed && <span className="financial-account__icons">
              {abilities.update && <Button tone="primary" iconOnly leftIconClass="fa fa-pencil" title="Editar"
                aria-label={`Editar ${account.name}`} onClick={(event) => edit(account, event.currentTarget)} />}
              {(account.active ? abilities.deactivate : abilities.activate) && <Button iconOnly aria-haspopup="dialog"
                tone={account.active ? 'danger' : 'success'} leftIconClass={account.active ? 'fa fa-ban' : 'fa fa-check'}
                title={account.active ? 'Inativar' : 'Ativar'} aria-label={`${account.active ? 'Inativar' : 'Ativar'} ${account.name}`}
                onClick={() => setConfirmation({ account, action: account.active ? 'deactivate' : 'activate' })} />}
              {abilities.delete && !account.default && !account.moved && <Button tone="danger" iconOnly aria-haspopup="dialog"
                leftIconClass="fa fa-eraser" title="Excluir" aria-label={`Excluir ${account.name}`}
                onClick={() => setConfirmation({ account, action: 'delete' })} />}
            </span>}
          </>} />)}
      </div>
    </div>
    {movement && <MovementDialog kind={movement.kind} account={movement.account} accounts={options} today={today}
      onClose={() => setMovement(undefined)} />}
    {confirmation && settings && <Modal open bootstrap manageFocus title={`${settings.verb} conta`}
      onClose={() => setConfirmation(undefined)}>
      <MainForm action={`@/financeiro/contas/${confirmation.account.id}${settings.path}`} method={settings.method}
        onSuccess={() => setConfirmation(undefined)} options={{ preserveScroll: true }}>
        {({ processing }) => <>
          <p>{settings.verb} <strong>{confirmation.account.name}</strong>?</p>
          <MainFormActions inline processing={processing} tone={settings.tone} submit={settings.verb}
            onCancel={() => setConfirmation(undefined)} />
        </>}
      </MainForm>
    </Modal>}
  </ModuleLayout>;
}

export default function AccountsScreen(props: Props) {
  return props.pending ? <FinancePending title="Contas financeiras" /> : <Accounts {...props} />;
}
