export function organizationFormNavigation(url: string, companyId?: number) {
  const params = new URLSearchParams(url.split('?')[1]);
  const fromTree = params.get('origem') === 'organizacao';

  return {
    suffix: fromTree ? '?origem=organizacao' : '',
    back: fromTree ? `@/configuracoes/organizacao?${companyId ? `empresa=${companyId}` : 'nivel=conta'}` : undefined,
  };
}

export function organizationEntryHref(permissions: string[]) {
  const canOpenTree = [
    'account.account-data.update',
    'account.companies.list',
    'account.companies.create',
    'account.establishments.list',
  ].some(permission => permissions.includes(permission));

  if (canOpenTree) return '@/configuracoes/organizacao';
  if (permissions.includes('account.institutional.view')) return '@/institucional';
  if (permissions.includes('account.media.list')) return '@/midia';
  return undefined;
}
