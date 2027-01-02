import { useState } from 'react';
import Button from '@/components/Button/Button';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import ExportActions from '@/components/ExportActions/ExportActions';
import GalleryFilter from '@/components/GalleryFilter/GalleryFilter';
import InlineMetrics from '@/components/InlineMetrics/InlineMetrics';
import MainForm, { MainFormActions } from '@/components/MainForm/MainForm';
import CreateButton from '@/components/MainTable/CreateButton';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import MaskedAmount from '@/components/MaskedAmount/MaskedAmount';
import Modal from '@/components/Modal/Modal';
import PeriodFilter from '@/components/PeriodFilter/PeriodFilter';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { useGalleryLayout } from '@/hooks/useGalleryLayout';
import { warn } from '@/utils/toast';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import MovementForm from '@/app/modules/finance/movements/MovementForm';
import type { AccountOption } from '@/app/modules/finance/shared/Finance.types';
import FinancePending from '@/app/modules/finance/shared/FinancePending';
import { useRecordDetails } from '@/app/shared/useRecordDetails';
import type { FinancialAccount } from './FinancialAccount.types';
import FinancialAccountCard from './FinancialAccountCard';
import FinancialAccountForm from './FinancialAccountForm';
import { natureStyle } from './natureStyle';
import '@/components/MainTable/MainTable.css';
import './FinancialAccounts.css';

type Ability = 'create' | 'export' | 'update' | 'activate' | 'deactivate' | 'delete' | 'statement' | 'transfer' | 'entry' | 'balance';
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
  const resolve = useContextUrl();
  const record = useRecordDetails();
  const { apply } = useMainTableFilters('@/financeiro/contas', '');
  const [confirmation, setConfirmation] = useState<Confirmation>();
  // O tipo que saiu da lista, por exemplo ao esconder as inativas, volta para Todas.
  const types = [...new Map(accounts.map((account) => [String(account.type_id), account.type]))];
  const [chosen, setType] = useState('');
  const type = types.some(([id]) => id === chosen) ? chosen : '';
  const { grid, capture } = useGalleryLayout(type);
  const edit = (account: FinancialAccount, control: HTMLElement) =>
    record.open(control, (close) => <FinancialAccountForm account={account} onClose={close} />);
  const transfer = (account: FinancialAccount, control: HTMLElement) => record.open(control, (close) =>
    <MovementForm abilities={abilities} accounts={options} today={today} account={String(account.id)} onClose={close} />);
  const address = (format: string) => `${resolve(`@/financeiro/contas/exportar/${format}`)}?${new URLSearchParams({ ...filters, type })}`;
  const settings = confirmation && confirmations[confirmation.action];

  return <ModuleLayout tenant title="Contas financeiras" records recordDetails={record.details} onCloseRecord={record.close}
    registration={writable && abilities.create ? { render: (close) => <FinancialAccountForm onClose={close} /> } : undefined}>
    <div className="business-list" data-tour="financial-accounts">
      <div className="business-list__filters financial-accounts__filters" data-tour="business-filters">
        <PeriodFilter id="accounts" from={filters.from} to={filters.to} onChange={apply} />
        <ChoiceControl type="checkbox" tone="primary" id="accounts-inactive" label="Mostrar inativas"
          checked={filters.inactive === '1'} onChange={(checked) => apply({ inactive: checked ? '1' : '' })} />
      </div>
      <InlineMetrics tourTarget="financial-accounts-totals" metrics={groups.map(({ key, label }) => ({
        key, label, ...natureStyle(key),
        value: <MaskedAmount counted value={totals ? (key === 'card_payable' || key === 'check_payable' ? totals[key].replace('-', '') : totals[key]) : null} />,
        empty: !accounts.some(({ nature }) => key === 'available' ? nature === 'cash' || nature === 'institution' : nature === key),
      }))} />
      <div className="financial-accounts__board">
        <div className="financial-accounts__bar">
          {types.length > 1 && <GalleryFilter label="Tipo de conta" value={type} onChange={(value) => { capture(); setType(value); }}
            options={[{ value: '', label: 'Todas' }, ...types.map(([value, label]) => ({ value, label }))]} />}
          <div className="business-list__toolbar">
            {abilities.export && accounts.length > 0 && <ExportActions tourTarget="financial-accounts-export" csv={address('csv')}
              fileName="contas-financeiras.csv" pdf={[{ label: 'PDF', href: address('pdf') }]}
              onFailure={(message) => { if (message) warn(message); }} />}
            <CreateButton />
          </div>
        </div>
        <div ref={grid} className="financial-accounts__grid">
          {accounts.map((account) => <FinancialAccountCard key={account.id} account={account} to={filters.to}
            hidden={type !== '' && String(account.type_id) !== type}
            onOpen={writable && abilities.update && !account.system_managed ? () => edit(account, document.body) : undefined}
            actions={<>
              {abilities.statement && abilities.balance && <Button tone="purple" iconOnly leftIconClass="ti-receipt" title="Extrato"
                aria-label={`Extrato de ${account.name}`} onClick={() =>
                  void navigate(`@/financeiro/extrato?account=${account.id}&from=${filters.from}&to=${filters.to}`)} />}
              {writable && !account.system_managed && <>
                {account.active && (abilities.transfer || abilities.entry) && <Button tone="success" iconOnly leftIconClass="fa fa-exchange"
                  title="Transferir" aria-label={`Transferir de ${account.name}`} onClick={(event) => transfer(account, event.currentTarget)} />}
                {abilities.update && <Button tone="primary" iconOnly leftIconClass="fa fa-pencil" title="Editar"
                  aria-label={`Editar ${account.name}`} onClick={(event) => edit(account, event.currentTarget)} />}
                {(account.active ? abilities.deactivate : abilities.activate) && <Button iconOnly aria-haspopup="dialog"
                  tone={account.active ? 'danger' : 'success'} leftIconClass={account.active ? 'fa fa-ban' : 'fa fa-check'}
                  title={account.active ? 'Inativar' : 'Ativar'} aria-label={`${account.active ? 'Inativar' : 'Ativar'} ${account.name}`}
                  onClick={() => setConfirmation({ account, action: account.active ? 'deactivate' : 'activate' })} />}
                {abilities.delete && !account.default && !account.moved && <Button tone="danger" iconOnly aria-haspopup="dialog"
                  leftIconClass="fa fa-eraser" title="Excluir" aria-label={`Excluir ${account.name}`}
                  onClick={() => setConfirmation({ account, action: 'delete' })} />}
              </>}
            </>} />)}
        </div>
      </div>
    </div>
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
