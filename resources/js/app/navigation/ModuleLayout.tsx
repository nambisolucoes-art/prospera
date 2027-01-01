import Head from '@/components/PageTitle/PageTitle';
import { useApiPage as usePage } from '@/hooks/useApiPage';
import { useContext, type ReactNode } from 'react';
import RecordTabs, { RecordTabTitle, type RecordProcess } from '@/components/PageTabs/RecordTabs';
import { RecordFormContext, type RecordRegistration } from '@/components/PageTabs/RecordTabsContext';
import AppShell from '@/app/AppShell';
import type { PageBreadcrumbItem } from '@/components/PageBreadcrumb/PageBreadcrumb';
import PageHeader from '@/components/PageHeader/PageHeader';
import type { SessionProps } from '@/types/Session.types';
import type { SidebarEntry } from '@/components/SidebarPrimary/SidebarPrimary.types';
import {
  accountBase,
  contextualUrl,
  readTabWorkspace,
  screenPath,
  workspaceModuleUrl,
  workspaceStorageKey,
} from '@/utils/organizationContext';
import { activeSection } from './activeSection';
import { accountNavigation } from './accountNavigation';
import './ModuleLayout.css';

export default function ModuleLayout({
  title,
  children,
  tenant = false,
  actions,
  userPage = false,
  breadcrumb,
  headerClassName,
  records,
  registration,
  recordDetails,
  recordProcesses,
  onCloseRecord,
}: {
  title: string;
  children: ReactNode;
  tenant?: boolean;
  actions?: ReactNode;
  userPage?: boolean;
  breadcrumb?: PageBreadcrumbItem[];
  headerClassName?: string;
  // 'list' mostra só a aba Listagem, para telas sem cadastro próprio.
  records?: boolean | 'list';
  registration?: RecordRegistration;
  recordDetails?: ReactNode;
  recordProcesses?: RecordProcess[];
  onCloseRecord?: (restorePosition?: boolean) => void;
}) {
  const embedded = useContext(RecordFormContext);
  const { props, url } = usePage<SessionProps>();
  const permissions = props.auth.permissions;
  const context = props.organization_context;
  // A conta vem da URL desta aba (E09); sem conta, o menu só oferece a escolha da conta e a ajuda.
  const inAccount = accountBase(url) !== null;
  const tabCodes = context
    ? readTabWorkspace(workspaceStorageKey(context.account_id, props.auth.user?.id, props.auth.inspection_mode))
    : [];
  const navigation = resolveEntries(
    accountNavigation(
      tenant,
      permissions,
      (module) => workspaceModuleUrl(context, url, tabCodes, module),
      inAccount,
    ),
    url,
  );
  const root = {
    label: 'Início',
    href: !tenant ? '/' : inAccount ? contextualUrl('@', url) : '/contas',
  };
  const currentKey = activeSection(screenPath(new URL(url, window.location.origin).pathname), tenant, userPage);
  const path = (breadcrumb ?? (tenant && !userPage ? [] : [{ label: title }]))
    .map((item) => (item.href ? { ...item, href: contextualUrl(item.href, url) } : item));
  if (embedded) {
    return (
      <section className="record-tabs__editor" aria-label={title}>
        <RecordTabTitle>{title}</RecordTabTitle>
        {actions && <div data-tour="page-actions">{actions}</div>}
        {children}
      </section>
    );
  }

  return (
    <AppShell navigation={{ entries: navigation, currentKey }}>
      <Head title={title} />
      {!records && (
        <div className={headerClassName}>
          <PageHeader title={title} breadcrumbItems={[root, ...path]} breadcrumbPosition="right" actions={actions} />
        </div>
      )}
      <div className="saas-content">
        {records ? (
          <RecordTabs
            label={title}
            listOnly={records === 'list'}
            registration={registration}
            details={recordDetails}
            processes={recordProcesses}
            onCloseDetails={onCloseRecord}
          >
            {children}
          </RecordTabs>
        ) : children}
      </div>
    </AppShell>
  );
}

/** Os itens do menu usam @/ e ~/; o endereço final segue a conta e a unidade desta aba. */
export function resolveEntries(entries: SidebarEntry[], url: string): SidebarEntry[] {
  return entries.map((entry) => {
    if ('title' in entry) return entry;
    return {
      ...entry,
      href: entry.href ? contextualUrl(entry.href, url) : undefined,
      children: entry.children === undefined ? undefined : entry.children.map((child) => ({
        ...child, href: child.href ? contextualUrl(child.href, url) : undefined,
      })),
    };
  });
}
