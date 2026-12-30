import {
  useCallback,
  useEffect,
  useRef,
  useState,
  type ComponentType,
  type JSX,
} from 'react';
import ErrorScreen, { errorCodeFromStatus } from '@/components/ErrorScreen/ErrorScreen';
import type { ErrorAction, ErrorCode, ErrorDescription } from '@/components/ErrorState/ErrorState.types';
import FlashLayout from '@/app/FlashLayout';
import SettingsLayout from '@/app/settings/SettingsLayout';
import { ApiPageContext, type NavigationOptions } from '@/hooks/useApiPage';
import type { SessionProps } from '@/types/Session.types';
import { ApiError, apiRequest } from '@/utils/apiRequest';
import {
  appLoaderPreviewEnabled,
  markAppPageTransitionReady,
  startAppPageTransition,
} from '@/utils/appPageTransition';
import { accountBase, contextBase, contextualUrl, screenPath } from '@/utils/organizationContext';
import {
  clearPageAssetRetry,
  isPageAssetError,
  reloadPageAssets,
} from '@/utils/pageAssetRecovery';

const screens = import.meta.glob<{ default: ComponentType }>([
  './auth/*.screen.tsx',
  './access/*.screen.tsx',
  './settings/*.screen.tsx',
  './platform/**/*.screen.tsx',
  './modules/**/*.screen.tsx',
]);

// As telas da conta são identificadas sem o código da conta (E09): /contas/x/usuarios casa com /conta/usuarios.
const routes: Array<[RegExp, string]> = [
  [/^\/contas$/, 'access/account-select'],
  [/^\/convites\/[A-Za-z0-9]{64}$/, 'access/invitation'],
  [/^\/(?:saas|conta)\/auditoria$/, 'modules/audit/audit'],
  [/^\/(?:conta\/)?ajuda(?:\/[a-z0-9-]+)?$/, 'modules/help/help'],
  [/^\/dashboard$/, 'platform/accounts/accounts'],
  [/^\/conta$/, 'modules/home/home'],
  [/^\/conta\/configuracoes\/organizacao$/, 'modules/organization/organization'],
  [/^\/conta\/empresas$/, 'modules/organization/companies/companies'],
  [/^\/conta\/empresas\/(?:cadastrar|[0-9]+\/editar)$/, 'modules/organization/companies/company-form'],
  [/^\/conta\/estabelecimentos$/, 'modules/organization/establishments/establishments'],
  [/^\/conta\/itens$/, 'modules/items/catalog/items'],
  [/^\/conta\/(?:plano-de-contas|centros-de-custo)$/, 'modules/items/classifications/financial-registry'],
  [/^\/conta\/unidades-de-medida$/, 'modules/items/units/item-units'],
  [/^\/conta\/departamentos$/, 'modules/employees/catalogs/departments'],
  [/^\/conta\/funcoes$/, 'modules/employees/catalogs/job-titles'],
  [/^\/conta\/institucional$/, 'modules/institutional/institutional-profiles'],
  [/^\/conta\/midia$/, 'modules/media/media-owners'],
  [/^\/conta\/(?:empresa|estabelecimento)\/[a-z0-9][a-z0-9-]{1,39}\/midia$/, 'modules/media/media-library'],
  [/^\/conta\/(?:empresa|estabelecimento)\/[a-z0-9][a-z0-9-]{1,39}\/institucional$/, 'modules/institutional/institutional-profile'],
  [/^\/conta\/colaboradores$/, 'modules/employees/employees'],
  [/^\/conta\/colaboradores\/(?:cadastrar|\d+\/editar)$/, 'modules/employees/employee-form'],
  [/^\/conta\/estabelecimento\/[a-z0-9][a-z0-9-]{1,39}$/, 'modules/organization/establishments/establishment-home'],
  [/^\/conta\/estabelecimento\/[a-z0-9][a-z0-9-]{1,39}\/(?:clientes|fornecedores)$/, 'modules/customers-suppliers/commercial-relations'],
  [/^\/conta\/estabelecimento\/[a-z0-9][a-z0-9-]{1,39}\/(?:clientes|fornecedores)\/(?:cadastrar|[a-z0-9][a-z0-9-]{1,39}\/\d+\/editar)$/, 'modules/customers-suppliers/commercial-registration'],
  [/^\/conta\/estabelecimentos\/(?:cadastrar|[0-9]+\/editar)$/, 'modules/organization/establishments/establishment-form'],
  [
    /^\/(?:saas\/contas\/\d+\/editar|conta\/editar)$/,
    'platform/accounts/account-editor',
  ],
  [/^\/conta\/cargos$/, 'modules/access/roles'],
  [/^\/conta\/cargos\/(?:cadastrar|[0-9]+\/editar)$/, 'modules/access/role-form'],
  [/^\/conta\/etiquetas$/, 'modules/tags/tags'],
  [/^\/conta\/etiquetas\/(?:cadastrar|[0-9]+\/editar)$/, 'modules/tags/tags'],
  [/^\/(?:saas|conta)\/usuarios$/, 'modules/users/users'],
  [/^\/conta\/usuarios\/cadastrar$/, 'modules/users/user-form'],
  [/^\/settings\/(profile|security|appearance)$/, 'settings/$1'],
  [/^\/(login|forgot-password|two-factor-challenge)$/, 'auth/$1'],
  [/^\/reset-password\/[^/]+$/, 'auth/reset-password'],
  [/^\/email\/verify$/, 'auth/verify-email'],
  [/^\/user\/confirm-password$/, 'auth/confirm-password'],
  [/^\/[a-z0-9][a-z0-9_-]*\.html$/, 'theme'],
];

function componentFor(pathname: string, props: SessionProps) {
  if (pathname === '/user/confirm-password' && props.forSecurity)
    return 'settings/confirm-security';
  // /conta só existe como forma interna do caminho; o endereço real sempre tem a conta.
  if (/^\/conta(?:\/|$)/.test(pathname)) return null;
  const path = screenPath(pathname);
  for (const [pattern, component] of routes) {
    if (pattern.test(path)) return path.replace(pattern, component);
  }
  return null;
}

type Page = {
  component: string;
  Component: ComponentType;
  url: string;
  props: SessionProps;
  transitionId?: number;
};
type PageData = SessionProps & { redirect?: string };

export default function ApiApplication(): JSX.Element {
  const [page, setPage] = useState<Page>();
  const [error, setError] = useState('');
  const [errorStatus, setErrorStatus] = useState<number>();
  const [failedAssetUrl, setFailedAssetUrl] = useState('');
  const [contextFailure, setContextFailure] = useState<'account' | 'unit' | null>(null);
  const request = useRef<AbortController>(null);
  const currentPageUrl = useRef<string | undefined>(undefined);

  const navigate = useCallback(
    async (address: string, options: NavigationOptions = {}) => {
      // Ponto oficial de resolução de ~/: o contexto da página atual desta aba.
      let url: string;
      try {
        url = contextualUrl(address, currentPageUrl.current ?? location.href);
      } catch (failure) {
        setError(failure instanceof Error ? failure.message : 'Não foi possível abrir a página.');
        return false;
      }

      if (options.onlyIfCurrent && (request.current || new URL(url, location.origin).href !== location.href)) {
        return false;
      }

      request.current?.abort();
      const pending = new AbortController();
      request.current = pending;
      const changesPage = !currentPageUrl.current
        || new URL(url, location.origin).pathname !== new URL(currentPageUrl.current, location.origin).pathname;
      const transitionId = changesPage || appLoaderPreviewEnabled ? startAppPageTransition() : undefined;
      let committed = false;
      let failedStatus: number | undefined;
      setError('');
      setErrorStatus(undefined);
      setFailedAssetUrl('');
      setContextFailure(null);

      try {
        let target = new URL(url, location.origin);
        for (let redirects = 0; redirects < 8; redirects++) {
          let props: PageData;
          try {
            props = await apiRequest<PageData>(target.href, {
              signal: pending.signal,
            });
          } catch (failure) {
            if (
              failure instanceof ApiError &&
              failure.status === 401 &&
              target.pathname !== '/login'
            ) {
              target = new URL('/login', location.origin);
              continue;
            }
            if (
              failure instanceof ApiError &&
              failure.status === 403 &&
              failure.message === 'Your email address is not verified.'
            ) {
              target = new URL('/email/verify', location.origin);
              continue;
            }
            failedStatus = failure instanceof ApiError ? failure.status : undefined;
            // Conta sem vínculo ativo, suspensa ou inativa (E09): orienta sem revelar se a conta existe.
            if (
              failure instanceof ApiError &&
              [403, 404].includes(failure.status) &&
              accountBase(target.href) &&
              !contextBase(target.href)
            ) {
              setContextFailure('account');
              throw new Error(
                failure.status === 403 && failure.message
                  ? failure.message
                  : 'Esta conta não está disponível para o seu acesso.',
              );
            }
            // Unidade inexistente, sem acesso ou inativa: orienta sem revelar se o código existe.
            if (
              failure instanceof ApiError &&
              [403, 404].includes(failure.status) &&
              contextBase(target.href)
            ) {
              setContextFailure('unit');
              throw new Error(
                failure.status === 403 && failure.message.includes('inativ')
                  ? failure.message
                  : 'A seleção contém um estabelecimento indisponível. Abra uma área de trabalho autorizada.',
              );
            }
            throw failure;
          }
          failedStatus = undefined;
          if (props.redirect) {
            target = new URL(props.redirect, location.origin);
            continue;
          }
          const component = componentFor(target.pathname, props);
          const resolve =
            component && screens[`./${component}.screen.tsx`];
          let Component: ComponentType | null;
          try {
            Component =
              component === 'theme'
                ? (await import('@/reference/ThemePreview')).default
                : resolve
                  ? (await resolve()).default
                  : null;
          } catch (failure) {
            if (pending.signal.aborted) return false;
            if (isPageAssetError(failure)) {
              if (reloadPageAssets(target, options.replace)) return false;
              setFailedAssetUrl(target.pathname + target.search + target.hash);
              throw new Error(
                'Não foi possível carregar esta tela. Recarregue para tentar novamente.',
              );
            }
            throw failure;
          }
          if (!component || !Component) {
            failedStatus = 404;
            throw new Error('Página não encontrada.');
          }
          if (pending.signal.aborted) return false;

          clearPageAssetRetry(target);
          const nextUrl = target.pathname + target.search + target.hash;
          if (target.href !== location.href) {
            if (options.replace) history.replaceState(null, '', nextUrl);
            else history.pushState(null, '', nextUrl);
            if (!options.preserveScroll) scrollTo(0, 0);
          }
          currentPageUrl.current = nextUrl;
          setPage({ component, Component, url: nextUrl, props, transitionId });
          committed = true;
          return true;
        }
        throw new Error('Não foi possível abrir a página.');
      } catch (failure) {
        if (!pending.signal.aborted) {
          setErrorStatus(failedStatus);
          setError(
            failure instanceof Error
              ? failure.message
              : 'Não foi possível abrir a página.',
          );
        }
        return false;
      } finally {
        if (request.current === pending) request.current = null;
        if (!committed) markAppPageTransitionReady(transitionId);
      }
    },
    [],
  );

  useEffect(() => {
    if (!page?.component.startsWith('auth/')) return;
    const frame = requestAnimationFrame(() => markAppPageTransitionReady(page.transitionId));
    return () => cancelAnimationFrame(frame);
  }, [page]);

  useEffect(() => {
    const restore = () =>
      void navigate(location.href, { replace: true, preserveScroll: true });
    restore();
    window.addEventListener('popstate', restore);
    return () => {
      request.current?.abort();
      window.removeEventListener('popstate', restore);
    };
  }, [navigate]);

  if (error) {
    const backToPanel: ErrorAction = { label: 'Voltar ao painel', href: '/dashboard' };
    const code: ErrorCode = errorStatus ? errorCodeFromStatus(errorStatus) : '500';
    let description: ErrorDescription | undefined;
    let actions: ErrorAction[] = [backToPanel];

    if (failedAssetUrl) {
      description = { title: 'Não foi possível carregar a tela', paragraphs: [error] };
      actions = [{ label: 'Recarregar tela', onClick: () => location.assign(failedAssetUrl) }, backToPanel];
    } else if (contextFailure === 'account') {
      description = { title: 'Conta indisponível', paragraphs: [error] };
      actions = [{ label: 'Escolher outra conta', href: '/contas' }, backToPanel];
    } else if (contextFailure === 'unit') {
      description = { title: 'Estabelecimento indisponível', paragraphs: [error] };
      actions = [
        ...(accountBase(location.href)
          ? [{ label: 'Abrir área de trabalho', href: `${accountBase(location.href)}/estabelecimento` }]
          : []),
        backToPanel,
      ];
    }

    return <ErrorScreen code={code} description={description} actions={actions} />;
  }
  if (!page) return <p role="status">Carregando…</p>;

  const { Component, component, props, url } = page;
  const base = contextBase(url);
  const selection = base?.endsWith('/estabelecimento/todos')
    ? new URL(url, window.location.origin).searchParams.get('unidades')
    : null;
  // Formulários e modais são vinculados ao contexto da página em que abriram.
  const content = (
    <Component key={`${component}:${base ?? ''}:${selection ?? ''}`} {...props} />
  );

  return (
    <ApiPageContext.Provider value={{ ...page, navigate }}>
      <FlashLayout>
        {component.startsWith('settings/') ? (
          <SettingsLayout>{content}</SettingsLayout>
        ) : (
          content
        )}
      </FlashLayout>
    </ApiPageContext.Provider>
  );
}
