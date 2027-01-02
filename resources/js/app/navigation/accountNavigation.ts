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

function navigationEntryForPermissions(
  permissions: string[],
  module: string,
  item: SidebarItem,
  createHref?: string,
): SidebarItem[] {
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
    ...(!tenant && permissions.includes('platform.audit.list')
      ? [{ key: 'audit', label: 'Auditoria', href: '/saas/auditoria', iconClass: 'ti-time' }]
      : []),
    ...(permissions.includes('self.help.list')
      ? [{ key: 'help', label: 'Central de Ajuda', href: '/ajuda', iconClass: 'ti-help-alt' }]
      : []),
  ];
  if (!tenant) return [...platformEntries, ...shared];
  if (!inAccount) return [...identityEntries, ...shared];
  const entry = (module: string, item: SidebarItem, createHref?: string) => (
    navigationEntryForPermissions(permissions, module, item, createHref)
  );
  const financial: SidebarItem[] = [
    ...entry('receivables', { key: 'receivables', label: 'Contas a receber', href: '@/financeiro/contas-a-receber' }),
    ...entry('payables', { key: 'payables', label: 'Contas a pagar', href: '@/financeiro/contas-a-pagar' }),
    ...entry('card-receivables', { key: 'card-receivables', label: 'Cartões a receber', href: '@/financeiro/cartoes-a-receber' }),
    ...entry('card-bills', { key: 'card-bills', label: 'Cartões a pagar', href: '@/financeiro/cartoes-a-pagar' }),
    ...(permissions.includes('account.checks.view')
      ? [{ key: 'checks', label: 'Controle de cheques', href: '@/financeiro/cheques' }]
      : []),
    ...entry('financial-accounts', { key: 'financial-accounts', label: 'Contas financeiras', href: '@/financeiro/contas' }),
    ...entry('financial-transfers', { key: 'financial-movements', label: 'Movimentações', href: '@/financeiro/movimentacoes' }),
    ...(['financial-statements', 'financial-balances'].every((module) => permissions.includes(`account.${module}.view`))
      ? [{ key: 'financial-statement', label: 'Extrato', href: '@/financeiro/extrato' }]
      : []),
  ];
  const records: SidebarItem[] = [
    ...entry('items', { key: 'items', label: 'Itens', href: '@/itens' }),
    // Relações comerciais (E07): abrem na área de trabalho, com as empresas das unidades selecionadas.
    ...entry('customers', { key: 'customers', label: 'Clientes', href: workspaceHref('clientes') }),
    ...entry('suppliers', { key: 'suppliers', label: 'Fornecedores', href: workspaceHref('fornecedores') }),
    ...entry('tags', { key: 'tags', label: 'Etiquetas', href: '@/etiquetas' }, '@/etiquetas/cadastrar'),
  ];
  const moreRecords: SidebarItem[] = [
    ...group('records-financial', 'Financeiro', [
      ...entry('financial-registry', { key: 'chart-of-accounts', label: 'Plano de contas', href: '@/plano-de-contas' }),
      ...entry('financial-registry', { key: 'cost-centers', label: 'Centros de custos', href: '@/centros-de-custo' }),
      ...entry('payment-methods', { key: 'payment-methods', label: 'Pagamento e recebimento', href: '@/financeiro/formas-de-pagamento' }),
      ...entry('card-terminals', { key: 'card-terminals', label: 'Maquinetas', href: '@/financeiro/maquinetas' }),
      ...entry('corporate-cards', { key: 'corporate-cards', label: 'Cartões de crédito', href: '@/financeiro/cartoes-de-credito' }),
      ...entry('card-brands', { key: 'card-brands', label: 'Bandeiras', href: '@/financeiro/bandeiras' }),
      ...entry('banks', { key: 'banks', label: 'Bancos', href: '@/financeiro/bancos' }),
      ...entry('financial-account-types', { key: 'financial-account-types', label: 'Tipos de conta', href: '@/financeiro/tipos-de-conta' }),
    ]),
    ...group('records-items', 'Item', [
      ...entry('item-units', { key: 'item-units', label: 'Unidades de medida', href: '@/unidades-de-medida' }),
    ]),
    ...group('records-people', 'Pessoas', [
      ...entry('users', { key: 'users', label: 'Usuários', href: '@/usuarios' }, '@/usuarios/cadastrar'),
      ...entry('employees', { key: 'employees', label: 'Colaboradores', href: '@/colaboradores' }, '@/colaboradores/cadastrar'),
      ...entry('roles', { key: 'roles', label: 'Cargos', href: '@/cargos' }, '@/cargos/cadastrar'),
      ...entry('departments', { key: 'departments', label: 'Departamentos', href: '@/departamentos' }),
      ...entry('job-titles', { key: 'job-titles', label: 'Funções', href: '@/funcoes' }),
    ]),
  ];
  const organizationHref = organizationEntryHref(permissions);
  const accounting = permissions.includes('account.accounting.view');
  const financialSettings = permissions.includes('account.financial-settings.view');
  const documentSettings = permissions.includes('account.document-settings.view');
  const settings: SidebarItem[] = [
    ...(organizationHref ? [{
      key: 'organization',
      label: organizationHref === '@/institucional'
        ? 'Perfis institucionais'
        : organizationHref === '@/midia' ? 'Biblioteca de mídia' : 'Organização',
      href: organizationHref,
    }] : []),
    ...(accounting ? [{ key: 'accounting', label: 'Contábil', href: '@/configuracoes/contabil' }] : []),
    ...(financialSettings ? [{ key: 'financial-settings', label: 'Financeiro', href: '@/configuracoes/financeiro' }] : []),
    ...(documentSettings ? [{ key: 'document-settings', label: 'Recibos e documentos', href: '@/configuracoes/documentos' }] : []),
  ];
  return [
    ...area('home-area', 'Início', 'ti-home', permissions.includes('account.dashboard.view')
      ? [{ key: 'home', label: 'Início', href: '@' }] : [], '@'),
    ...area('records', 'Cadastros', 'ti-pencil', [
      ...records,
      ...(moreRecords.length ? [{ key: 'more-records', title: 'Mais cadastros' }, ...moreRecords] : []),
    ]),
    ...area('financial', 'Financeiro', 'fa fa-usd', financial),
    ...area('settings', 'Configurações', 'ti-settings', settings),
    ...area('system', 'Sistema', 'ti-server', [
      ...entry('audit', { key: 'audit', label: 'Auditoria', href: '@/auditoria' }),
      ...(permissions.includes('account.storage.view') ? [{ key: 'storage', label: 'Consumo', href: '@/sistema/consumo' }] : []),
    ]),
    ...area('help-area', 'Ajuda', 'ti-help-alt', permissions.includes('self.help.list')
      ? [{ key: 'help', label: 'Central de Ajuda', href: '@/ajuda' }] : [], '@/ajuda'),
  ];
}

function group(key: string, label: string, children: SidebarItem[]): SidebarItem[] {
  return children.length ? [{ key, label, children }] : [];
}

/** Cada área é um ícone da barra lateral; as telas dela aparecem no painel ao lado. Com endereço, o ícone abre a tela. */
function area(key: string, label: string, iconClass: string, children: SidebarEntry[], href?: string): SidebarItem[] {
  return children.length ? [{ key, label, iconClass, children, href }] : [];
}
