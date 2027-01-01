import { useRef, useState } from 'react';
import Button from '@/components/Button/Button';
import MainTable, { type TableColumn, type PageSummary } from '@/components/MainTable/MainTable';
import MainTableSearch from '@/components/MainTable/MainTableSearch';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import StatusLabel from '@/components/StatusLabel/StatusLabel';
import { useApiPage } from '@/hooks/useApiPage';
import AccountPreview from './AccountPreview';
import AccountInspection from './AccountInspection';
import { formatTaxDocument } from '@/utils/formatTaxDocument';
import AccountForm from './account-editor.screen';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import { useRecordDetails } from '@/app/shared/useRecordDetails';

type AccountRow = {
  id: number; name: string; document: string | null; person_type: string | null;
  email: string | null; active: boolean; plan: string | null; users_count: number;
};

export default function Accounts({ accounts, search }: { accounts: PageSummary & { data: AccountRow[] }; search: string }) {
  const record = useRecordDetails();
  const { props: { auth } } = useApiPage();
  const canCreate = auth.permissions.includes('platform.accounts.create');
  const [preview, setPreview] = useState<{ id: number; name: string }>();
  const [inspection, setInspection] = useState<{ id: number; name: string }>();
  const trigger = useRef<HTMLElement | null>(null);
  const { query, setQuery, submit } = useMainTableFilters('/dashboard', search, 'q');
  const columns: TableColumn<AccountRow>[] = [
    { id: 'actions', label: 'Ações', width: 132, compactWidth: 108, locked: true, render: (account) => (
      <div className="business-list__actions account-directory__actions">
        <Button iconOnly tone="primary" leftIconClass="fa fa-info" title="Visualizar cadastro"
          aria-label={`Visualizar conta ${account.name}`} aria-haspopup="dialog"
          onClick={(event) => { trigger.current = event.currentTarget; setPreview({ id: account.id, name: account.name }); }} />
        <Button onClick={(event) => record.remote(event.currentTarget, AccountForm, `/saas/contas/${account.id}/editar`)} iconOnly tone="primary" rowEdit leftIconClass="fa fa-pencil"
          title="Editar cadastro" aria-label={`Editar conta ${account.name}`} />
        <Button iconOnly tone="inverse" leftIconClass="fa fa-sign-in" title="Inspecionar conta"
          aria-label={`Inspecionar conta ${account.name}`} aria-haspopup="dialog"
          disabled={!account.active || account.users_count === 0}
          onClick={(event) => { trigger.current = event.currentTarget; setInspection({ id: account.id, name: account.name }); }} />
      </div>
    ) },
    { id: 'name', label: 'Conta', width: 210, compact: true, render: (account) => <strong title={account.name}>{account.name}</strong> },
    { id: 'email', label: 'E-mail', width: 220,
      render: (account) => account.email ? <span title={account.email}>{account.email}</span> : 'Não informado' },
    { id: 'document', label: 'CPF/CNPJ', width: 160,
      render: (account) => formatTaxDocument(account.document, account.person_type ?? '') },
    { id: 'plan', label: 'Plano', width: 130, render: (account) => account.plan || 'Não informado' },
    { id: 'status', label: 'Status', width: 110, compact: true,
      render: (account) => <StatusLabel active={account.active} /> },
    { id: 'users', label: 'Usuários', width: 105, render: (account) => account.users_count },
  ];

  return (
    <ModuleLayout title="Contas" records recordDetails={record.details} onCloseRecord={record.close}
      registration={canCreate ? { render: () => <AccountForm /> } : undefined}>
      <MainTable label="Listagem de contas" preferenceKey="accounts" page={accounts} rows={accounts.data}
        columns={columns} rowKey={(account) => account.id} empty={search ? 'Nenhuma conta encontrada.' : 'Nenhuma conta cadastrada.'}
        filters={<MainTableSearch label="Buscar conta" placeholder="Buscar por nome, CPF ou CNPJ" maxLength={100}
          value={query} onChange={setQuery} onSubmit={submit} />}
      />
      {preview && <AccountPreview key={preview.id} {...preview} onClose={() => {
        setPreview(undefined);
        trigger.current?.focus();
      }} />}
      {inspection && <AccountInspection key={inspection.id} {...inspection} onClose={() => {
        setInspection(undefined);
        trigger.current?.focus();
      }} />}
    </ModuleLayout>
  );
}
