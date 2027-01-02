import { organizationEntryHref } from './organizationNavigation';
import type { SidebarEntry, SidebarItem } from '@/components/SidebarPrimary/SidebarPrimary.types';

const platformEntries: SidebarEntry[] = [
  { key: 'saas', title: 'Plataforma SaaS' },
  {
    key: 'saas-clients',
    label: 'Contas',
    href: '/dashboard',
    iconClass: 'ti-briefcase',
  },
  {
    key: 'users',
    label: 'Usuários',
    href: '/saas/usuarios',
    iconClass: 'ti-user',
  },
  { key: 'platform-banks', label: 'Bancos', href: '/saas/bancos', iconClass: 'ti-archive' },
];

const accountEntries: SidebarEntry[] = [
  {
    key: 'home',
    label: 'Início',
    href: '@',
    iconClass: 'ti-home',
  },
];

function navigationEntryForPermissions(
  permissions: string[],
  module: string,
  item: SidebarItem,
  createHref?: string,
): SidebarEntry[] {
  if (permissions.includes(`account.${module}.list`)) return [item];
  if (createHref && permissions.includes(`account.${module}.create`)) {
    return [{ ...item, href: createHref }];
  }
  return [];
}

// Fora de uma conta (perfil, segurança e ajuda da identidade), o menu leva só à escolha da conta e à ajuda.
const identityEntries: SidebarEntry[] = [
  { key: 'accounts', label: 'Contas', href: '/contas', iconClass: 'ti-briefcase' },
];

export function accountNavigation(
  tenant: boolean,
  permissions: string[] = [],
  workspaceHref: (module: string) => string = (module) => `@/estabelecimento?para=${module}`,
  inAccount = true,
) {
  const shared: SidebarEntry[] = [
    ...(permissions.includes((tenant ? 'account' : 'platform') + '.audit.list')
      ? [
          {
            key: 'audit',
            label: 'Auditoria',
            href: tenant ? '@/auditoria' : '/saas/auditoria',
            iconClass: 'ti-time',
          },
        ]
      : []),
    ...(permissions.includes('self.help.list')
      ? [
          {
            key: 'help',
            label: 'Central de Ajuda',
            href: tenant && inAccount ? '@/ajuda' : '/ajuda',
            iconClass: 'ti-help-alt',
          },
        ]
      : []),
  ];
  if (!tenant) return [...platformEntries, ...shared];
  if (!inAccount) return [...identityEntries, ...shared];
  const records: SidebarEntry[] = [
    ...navigationEntryForPermissions(permissions, 'items', {
      key: 'items',
      label: 'Itens',
      href: '@/itens',
      iconClass: 'ti-package',
    }),
    ...navigationEntryForPermissions(permissions, 'financial-registry', {
      key: 'chart-of-accounts',
      label: 'Plano de contas',
      href: '@/plano-de-contas',
      iconClass: 'ti-agenda',
    }),
    ...navigationEntryForPermissions(permissions, 'financial-registry', {
      key: 'cost-centers',
      label: 'Centros de custos',
      href: '@/centros-de-custo',
      iconClass: 'ti-pie-chart',
    }),
    ...navigationEntryForPermissions(permissions, 'item-units', {
      key: 'item-units',
      label: 'Unidades de medida',
      href: '@/unidades-de-medida',
      iconClass: 'ti-ruler',
    }),
    ...navigationEntryForPermissions(permissions, 'tags', {
      key: 'tags',
      label: 'Etiquetas',
      href: '@/etiquetas',
      iconClass: 'ti-tag',
    }, '@/etiquetas/cadastrar'),
    // Relações comerciais (E07): abrem na área de trabalho, com as empresas das unidades selecionadas.
    ...navigationEntryForPermissions(permissions, 'customers', {
      key: 'customers',
      label: 'Clientes',
      href: workspaceHref('clientes'),
      iconClass: 'ti-face-smile',
    }),
    ...navigationEntryForPermissions(permissions, 'suppliers', {
      key: 'suppliers',
      label: 'Fornecedores',
      href: workspaceHref('fornecedores'),
      iconClass: 'ti-truck',
    }),
    ...navigationEntryForPermissions(permissions, 'roles', {
      key: 'roles',
      label: 'Cargos',
      href: '@/cargos',
      iconClass: 'ti-id-badge',
    }, '@/cargos/cadastrar'),
  ];
  const institutional: SidebarEntry[] = [
    ...navigationEntryForPermissions(permissions, 'employees', {
      key: 'employees',
      label: 'Colaboradores',
      href: '@/colaboradores',
      iconClass: 'ti-notepad',
    }, '@/colaboradores/cadastrar'),
    ...navigationEntryForPermissions(permissions, 'departments', {
      key: 'departments',
      label: 'Departamentos',
      href: '@/departamentos',
      iconClass: 'ti-layout-accordion-list',
    }),
    ...navigationEntryForPermissions(permissions, 'job-titles', {
      key: 'job-titles',
      label: 'Funções',
      href: '@/funcoes',
      iconClass: 'ti-bookmark-alt',
    }),
  ];
  const financial: SidebarEntry[] = [
    ...navigationEntryForPermissions(permissions, 'receivables', {
      key: 'receivables', label: 'Contas a receber', href: '@/financeiro/contas-a-receber', iconClass: 'ti-import',
    }),
    ...navigationEntryForPermissions(permissions, 'payables', {
      key: 'payables', label: 'Contas a pagar', href: '@/financeiro/contas-a-pagar', iconClass: 'ti-export',
    }),
    ...navigationEntryForPermissions(permissions, 'card-receivables', {
      key: 'card-receivables', label: 'Cartões a receber', href: '@/financeiro/cartoes-a-receber', iconClass: 'ti-credit-card',
    }),
    ...navigationEntryForPermissions(permissions, 'card-bills', {
      key: 'card-bills', label: 'Cartões a pagar', href: '@/financeiro/cartoes-a-pagar', iconClass: 'ti-credit-card',
    }),
    ...navigationEntryForPermissions(permissions, 'financial-accounts', {
      key: 'financial-accounts', label: 'Contas financeiras', href: '@/financeiro/contas', iconClass: 'ti-briefcase',
    }),
    ...navigationEntryForPermissions(permissions, 'financial-transfers', {
      key: 'financial-movements', label: 'Movimentações', href: '@/financeiro/movimentacoes', iconClass: 'ti-exchange-vertical',
    }),
    ...(['financial-statements', 'financial-balances'].every((module) => permissions.includes(`account.${module}.view`)) ? [{
      key: 'financial-statement', label: 'Extrato', href: '@/financeiro/extrato', iconClass: 'ti-receipt',
    }] : []),
  ];
  const financialRecords: SidebarEntry[] = [
    ...navigationEntryForPermissions(permissions, 'payment-methods', {
      key: 'payment-methods', label: 'Pagamento e recebimento', href: '@/financeiro/formas-de-pagamento', iconClass: 'ti-wallet',
    }),
    ...navigationEntryForPermissions(permissions, 'card-terminals', {
      key: 'card-terminals', label: 'Maquinetas', href: '@/financeiro/maquinetas', iconClass: 'ti-credit-card',
    }),
    ...navigationEntryForPermissions(permissions, 'corporate-cards', {
      key: 'corporate-cards', label: 'Cartões de crédito', href: '@/financeiro/cartoes-de-credito', iconClass: 'ti-credit-card',
    }),
    ...navigationEntryForPermissions(permissions, 'card-brands', {
      key: 'card-brands', label: 'Bandeiras', href: '@/financeiro/bandeiras', iconClass: 'ti-flag-alt',
    }),
    ...navigationEntryForPermissions(permissions, 'banks', {
      key: 'banks', label: 'Bancos', href: '@/financeiro/bancos', iconClass: 'ti-archive',
    }),
    ...navigationEntryForPermissions(permissions, 'financial-account-types', {
      key: 'financial-account-types', label: 'Tipos de conta', href: '@/financeiro/tipos-de-conta', iconClass: 'ti-layers',
    }),
  ];
  const organizationHref = organizationEntryHref(permissions);
  const accounting = permissions.includes('account.accounting.view');
  const financialSettings = permissions.includes('account.financial-settings.view');
  const documentSettings = permissions.includes('account.document-settings.view');
  const settings: SidebarEntry[] = organizationHref || accounting || financialSettings || documentSettings
    ? [
        {
          key: 'settings',
          label: 'Configurações',
          iconClass: 'ti-settings',
          children: [
            ...(organizationHref ? [{
              key: 'organization',
              label: organizationHref === '@/institucional'
                ? 'Perfis institucionais'
                : organizationHref === '@/midia' ? 'Biblioteca de mídia' : 'Organização',
              href: organizationHref,
              iconClass: 'ti-layout-grid2',
            }] : []),
            ...(accounting ? [{
              key: 'accounting',
              label: 'Contábil',
              href: '@/configuracoes/contabil',
              iconClass: 'ti-book',
            }] : []),
            ...(financialSettings ? [{
              key: 'financial-settings',
              label: 'Financeiro',
              href: '@/configuracoes/financeiro',
              iconClass: 'ti-money',
            }] : []),
            ...(documentSettings ? [{
              key: 'document-settings',
              label: 'Recibos e documentos',
              href: '@/configuracoes/documentos',
              iconClass: 'ti-receipt',
            }] : []),
          ],
        },
      ]
    : [];
  return [
    ...(permissions.includes('account.dashboard.view') ? accountEntries : []),
    ...(financial.length ? [{ key: 'financial', title: 'Financeiro' }, ...financial] : []),
    ...(records.length ? [{ key: 'records', title: 'Cadastros' }, ...records] : []),
    ...(financialRecords.length ? [{ key: 'financial-records', title: 'Cadastros financeiros' }, ...financialRecords] : []),
    ...(institutional.length ? [{ key: 'institutional', title: 'Institucional' }, ...institutional] : []),
    ...navigationEntryForPermissions(permissions, 'users', {
      key: 'users',
      label: 'Usuários',
      href: '@/usuarios',
      iconClass: 'ti-user',
    }, '@/usuarios/cadastrar'),
    ...settings,
    ...shared,
  ];
}
