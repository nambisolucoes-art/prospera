const sections: Array<[string, string]> = [
  ['/conta/cargos', 'roles'],
  ['/conta/etiquetas', 'tags'],
  ['/conta/configuracoes/organizacao', 'organization'],
  ['/conta/configuracoes/contabil', 'accounting'],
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
