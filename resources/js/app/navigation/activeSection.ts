const sections: Array<[string, string]> = [
  ['/saas/bancos', 'platform-banks'],
  ['/conta/cargos', 'roles'],
  ['/conta/etiquetas', 'tags'],
  ['/conta/sistema/consumo', 'storage'],
  ['/conta/configuracoes/organizacao', 'organization'],
  ['/conta/configuracoes/contabil', 'accounting'],
  ['/conta/configuracoes/documentos', 'document-settings'],
  ['/conta/configuracoes/financeiro', 'financial-settings'],
  ['/conta/financeiro/contas-a-receber', 'receivables'],
  ['/conta/financeiro/contas-a-pagar', 'payables'],
  ['/conta/financeiro/cartoes-a-receber', 'card-receivables'],
  ['/conta/financeiro/contas', 'financial-accounts'],
  ['/conta/financeiro/movimentacoes', 'financial-movements'],
  ['/conta/financeiro/extrato', 'financial-statement'],
  ['/conta/financeiro/formas-de-pagamento', 'payment-methods'],
  ['/conta/financeiro/maquinetas', 'card-terminals'],
  ['/conta/financeiro/cartoes-a-pagar', 'card-bills'],
  ['/conta/financeiro/cheques', 'checks'],
  ['/conta/financeiro/cartoes-de-credito', 'corporate-cards'],
  ['/conta/financeiro/bandeiras', 'card-brands'],
  ['/conta/financeiro/bancos', 'banks'],
  ['/conta/financeiro/tipos-de-conta', 'financial-account-types'],
  ['/conta/empresas', 'organization'],
  ['/conta/estabelecimentos', 'organization'],
  ['/conta/editar', 'organization'],
];

export function activeSection(path: string, tenant: boolean, userPage: boolean): string {
  if (path.startsWith('/ajuda') || path.startsWith('/conta/ajuda')) return 'help';
  if (path === '/contas') return 'accounts';
  if (/^\/conta\/estabelecimento\/[^/]+\/clientes(?:\/|$)/.test(path)) return 'customers';
  if (/^\/conta\/estabelecimento\/[^/]+\/fornecedores(?:\/|$)/.test(path)) return 'suppliers';
  if (/^\/conta\/(?:estabelecimento\/[^/]+\/)?itens(?:\/|$)/.test(path)) return 'items';
  if (path.endsWith('/plano-de-contas')) return 'chart-of-accounts';
  if (path.endsWith('/centros-de-custo')) return 'cost-centers';
  if (path === '/conta/unidades-de-medida') return 'item-units';
  if (path === '/conta/departamentos') return 'departments';
  if (path === '/conta/funcoes') return 'job-titles';
  if (/^\/conta\/colaboradores(?:\/|$)/.test(path)) return 'employees';
  if (/^\/conta\/(?:institucional|midia|(?:empresa|estabelecimento)\/[^/]+\/(?:institucional|midia))$/.test(path)) return 'organization';
  if (path.includes('/auditoria')) return 'audit';
  const section = sections.find(([prefix]) => path.startsWith(prefix));
  if (section) return section[1];
  if (userPage) return 'users';
  return tenant ? 'home' : 'saas-clients';
}
