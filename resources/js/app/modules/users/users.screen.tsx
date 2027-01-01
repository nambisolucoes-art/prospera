import { useRef, useState } from 'react';
import { useContextUrl } from '@/hooks/useContextUrl';
import { useApiPage as usePage } from '@/hooks/useApiPage';
import MainTable, { type TableColumn, type PageSummary } from '@/components/MainTable/MainTable';
import MainTableSearch from '@/components/MainTable/MainTableSearch';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import Modal from '@/components/Modal/Modal';
import MembershipAssignmentsEditor, { type AssignmentSummary } from '@/app/modules/access/MembershipAssignmentsEditor';
import { useApiForm } from '@/hooks/useApiForm';
import Button from '@/components/Button/Button';
import TagLabel from '@/components/TagLabel/TagLabel';
import ProfileAvatar from '@/components/ProfileAvatar/ProfileAvatar';
import type { SessionProps } from '@/types/Session.types';
import PreviewSection from '@/app/shared/PreviewSection';
import UserForm from './user-form.screen';
import RemoteRecordForm from '@/app/shared/RemoteRecordForm';
import { useRecordDetails } from '@/app/shared/useRecordDetails';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import '@/app/platform/accounts/AccountPreview.css';
import './UserDirectory.css';

type UserRow = {
  id: number;
  name: string;
  email: string;
  photo_url: string | null;
  status?: string;
  assignments?: AssignmentSummary[];
  can_view?: boolean;
  can_assign?: boolean;
};

type InvitationRow = { id: number; email: string; role: string | null; expired: boolean; can_revoke: boolean };

export default function Users({ users, tenant, search = '', invitations = [] }: {
  invitations?: InvitationRow[];
  users: PageSummary & { data: UserRow[] };
  tenant: boolean;
  search?: string;
}) {
  const { auth } = usePage<SessionProps>().props;
  const readOnly = auth.inspection_mode === 'read-only';
  const can = (permission: string) => auth.permissions.includes(permission);
  const to = useContextUrl();
  const base = tenant ? to('@/usuarios') : '/saas/usuarios';
  const record = useRecordDetails();
  const status = useApiForm({});
  const [preview, setPreview] = useState<UserRow>();
  const trigger = useRef<HTMLElement | null>(null);
  const { query, setQuery, submit } = useMainTableFilters(base, search);

  function close() {
    setPreview(undefined);
    requestAnimationFrame(() => trigger.current?.focus());
  }

  const columns: TableColumn<UserRow>[] = [
    ...(tenant ? [{
      id: 'actions', label: 'Ações', width: 92, compactWidth: 78, locked: true, render: (user: UserRow) => (
        <div className="business-list__actions" data-tour="user-access-actions">
          {user.can_view && (
            <Button iconOnly tone="primary" leftIconClass="fa fa-info" title="Visualizar usuário"
              aria-label={`Visualizar usuário ${user.name}`} aria-haspopup="dialog"
              onClick={(event) => { trigger.current = event.currentTarget; setPreview(user); }} />
          )}
          {!readOnly && user.can_assign && (
            <Button iconOnly tone="primary" rowEdit leftIconClass="fa fa-sitemap" title="Editar atribuições"
              aria-label={`Editar atribuições de ${user.name}`}
              onClick={(event) => record.open(event.currentTarget, (cancel) =>
                <MembershipAssignmentsEditor membership={user.id} name={user.name} onClose={cancel} />,
              )} />
          )}
        </div>
      ),
    }] : []),
    { id: 'name', label: 'Nome', width: 220, compact: true, render: (user) => (
      <span className="user-directory__identity">
        <ProfileAvatar name={user.name} photoUrl={user.photo_url} small lazy />
        <span className="user-directory__name" title={user.name}>{user.name}</span>
      </span>
    ) },
    { id: 'email', label: 'E-mail de acesso', width: 255, compact: true, render: (user) => user.email },
    { id: 'role', label: tenant ? 'Atribuições' : 'Cargo', width: 260,
      render: (user) => tenant ? (user.assignments?.length ? user.assignments.map((item) => (
        <div key={item.id} title={item.coverage}>{item.role} ({item.location})</div>
      )) : 'Sem atribuição') : 'Administrador da plataforma' },
    ...(tenant ? [{ id: 'status', label: 'Acesso à conta', width: 140,
      render: (user: UserRow) => user.status === 'active' ? 'Ativo' : 'Suspenso' }] : []),
  ];

  return (
    <ModuleLayout title={tenant ? 'Usuários da conta' : 'Usuários da plataforma'} tenant={tenant} userPage
      records recordDetails={record.details} onCloseRecord={record.close}
      registration={!readOnly && can(tenant ? 'account.users.create' : 'platform.users.create') ? { render: (close) => tenant
        ? <RemoteRecordForm form={UserForm} href={`${base}/cadastrar`} onCancel={close} />
        : <UserForm tenant={false} /> } : undefined}>
      {tenant && invitations.length > 0 && (
        <section aria-label="Convites pendentes" data-tour="user-pending-invitations">
          <h2>Convites pendentes</h2>
          {invitations.map((invitation) => (
            <PreviewSection key={invitation.id} title={invitation.email}>
              <dt>Cargo</dt><dd>{invitation.role || 'Não informado'}</dd>
              <dt>Situação</dt><dd>{invitation.expired ? 'Expirado' : 'Aguardando aceite'}</dd>
              {!readOnly && invitation.can_revoke && (
                <Button tone="danger" disabled={status.processing}
                  onClick={() => status.submit('patch', `${base}/convites/${invitation.id}/revogar`)}>
                  Revogar convite
                </Button>
              )}
            </PreviewSection>
          ))}
          {Object.values(status.errors).map((message) => <p key={message} role="alert">{message}</p>)}
        </section>
      )}
      <MainTable key={base} preferenceKey={base} label="Listagem de usuários" page={users} rows={users.data}
        filters={tenant ? <MainTableSearch label="Pesquisar usuários" placeholder="Nome ou e-mail de acesso"
          value={query} onChange={setQuery} onSubmit={submit} /> : undefined}
        columns={columns} rowKey={(user) => user.id} empty="Nenhum usuário cadastrado." />
      {preview && (
        <Modal open title={preview.name} onClose={close} size="default" contentClassName="account-preview"
          bootstrap manageFocus>
          <PreviewSection title="Dados do usuário">
            <dt>Nome</dt>
            <dd>{preview.name}</dd>
            <dt>E-mail de acesso</dt>
            <dd>{preview.email}</dd>
            <dt>Acesso à conta</dt>
            <dd>{preview.status === 'active' ? 'Ativo' : 'Suspenso'}</dd>
            <dt>Atribuições</dt>
            <dd>
              {preview.assignments?.length
                ? preview.assignments.map((assignment) => (
                  <div key={assignment.id}>{assignment.role} ({assignment.location})</div>
                ))
                : 'Sem atribuição'}
            </dd>
          </PreviewSection>
          {preview.status === 'active' && <PreviewSection title="Etiquetas">
            <dt>Etiqueta automática</dt>
            <dd><TagLabel name="Usuário" color="#3563e9" /></dd>
          </PreviewSection>}
          {!readOnly && can(preview.status === 'active' ? 'account.users.revoke' : 'account.users.reactivate') && (
            <Button
              tone={preview.status === 'active' ? 'danger' : 'success'}
              leftIconClass={preview.status === 'active' ? 'fa fa-ban' : 'fa fa-check'}
              disabled={status.processing}
              onClick={() => status.submit('patch', `${base}/${preview.id}/${preview.status === 'active' ? 'suspender' : 'reativar'}`, {
                onSuccess: close,
              })}
            >
              {preview.status === 'active' ? 'Suspender acesso' : 'Reativar acesso'}
            </Button>
          )}
          {Object.values(status.errors).map((message) => <p key={message} role="alert">{message}</p>)}
        </Modal>
      )}
    </ModuleLayout>
  );
}
