import { tourFor } from './guidance';
import { useApiPage } from '@/hooks/useApiPage';
import type { SessionProps } from '@/types/Session.types';
import { Suspense, useEffect, useLayoutEffect, useRef, type ReactNode } from 'react';
import { usePathname } from '@/hooks/usePathname';
import { useSidebarState, type SidebarState } from './useSidebarState';
import AppFooter from '@/components/AppFooter/AppFooter';
import PageScrollbar from '@/components/PageScrollbar/PageScrollbar';
import type { SidebarEntry } from '@/components/SidebarPrimary/SidebarPrimary.types';
import SidebarPrimary from '@/components/SidebarPrimary/SidebarPrimary';
import SidebarAreas from '@/components/SidebarPrimary/SidebarAreas';
import TopBarPrimary from '@/components/TopBarPrimary/TopBarPrimary';
import '@/styles/reset.css';
import '@/styles/tokens.css';
import '@/styles/globals.css';
import './App.css';
import { markAppPageTransitionReady } from '@/utils/appPageTransition';
import AccountInspectionBanner from '@/app/platform/accounts/AccountInspectionBanner';
import OrganizationSwitcher from '@/app/navigation/OrganizationSwitcher';

type LayoutOverride = {
  key: string;
  collapsed: boolean;
  toggle: () => void;
  smallMenu: boolean;
  sidebarHeader?: ReactNode;
};

export default function AppShell({ children, navigation, layout, standalone = false }: {
  children: ReactNode | ((sidebar: SidebarState) => ReactNode);
  navigation: { entries: SidebarEntry[]; currentKey?: string; areas?: boolean };
  layout?: LayoutOverride;
  standalone?: boolean;
}): JSX.Element {
  const { props } = useApiPage<SessionProps>();
  const sidebar = useSidebarState();
  const pathname = usePathname();
  const content = useRef<HTMLElement>(null);
  const activeSidebarCollapsed = !sidebar.mobile && (layout?.collapsed ?? sidebar.collapsed);
  const mobileSidebarOpen = sidebar.mobile && sidebar.mobileOpen;
  const closeMobile = sidebar.closeMobile;

  useEffect(() => {
    closeMobile();
  }, [pathname, closeMobile]);

  useEffect(() => {
    if (!mobileSidebarOpen) return;

    function closeOnEscape(event: KeyboardEvent) {
      if (event.key === 'Escape' && !event.defaultPrevented) {
        closeMobile();
        document.getElementById('primary-sidebar-toggle')?.focus();
      }
    }
    document.addEventListener('keydown', closeOnEscape);
    return () => document.removeEventListener('keydown', closeOnEscape);
  }, [mobileSidebarOpen, closeMobile]);

  return <>
    <Suspense fallback={null}>
      <RouteReady pathname={pathname} />
      {standalone ? (typeof children === 'function' ? children(sidebar) : children) : (
        <div key={layout?.key ?? 'primary'} className={`app-page ${activeSidebarCollapsed ? 'app-page--sidebarCollapsed' : ''} ${mobileSidebarOpen ? 'app-page--mobile-sidebar-open' : ''} ${layout ? 'app-page--layout' : ''} ${navigation.areas ? 'app-page--areas' : ''} ${layout?.smallMenu ? 'app-page--menuSmall' : ''}`}>
          <button type="button" className="app-page__skip" onClick={() => content.current?.focus()}>Ir para o conteúdo</button>
          <AppHeader>
            <AccountInspectionBanner />
            <TopBarPrimary
              tour={tourFor(pathname, props.auth.permissions)}
              context={props.organization_context && <OrganizationSwitcher context={props.organization_context} />}
              sidebarCollapsed={activeSidebarCollapsed}
              sidebarExpanded={sidebar.mobile ? mobileSidebarOpen : !activeSidebarCollapsed}
              onToggleSidebar={sidebar.mobile ? sidebar.toggle : layout?.toggle ?? sidebar.toggle}
              smallMenu={!sidebar.mobile && layout?.smallMenu}
            />
          </AppHeader>
          {mobileSidebarOpen && <button type="button" className="app-page__sidebar-backdrop" aria-label="Fechar menu lateral"
            onClick={() => { closeMobile(); document.getElementById('primary-sidebar-toggle')?.focus(); }} />}
          {navigation.areas ? (
            <SidebarAreas collapsed={activeSidebarCollapsed} currentItemKey={navigation.currentKey} entries={navigation.entries}
              onNavigate={sidebar.mobile ? closeMobile : undefined} />
          ) : (
            <SidebarPrimary collapsed={activeSidebarCollapsed} currentItemKey={navigation.currentKey} entries={navigation.entries}
              smallMenu={!sidebar.mobile && layout?.smallMenu} header={layout?.sidebarHeader}
              onNavigate={sidebar.mobile ? closeMobile : undefined} />
          )}

          <main ref={content} tabIndex={-1} className="app-content-placeholder" aria-label="Conteúdo principal">
            <div className="app-content-placeholder__inner">
              {typeof children === 'function' ? children(sidebar) : children}
            </div>
            <AppFooter />
          </main>
        </div>
      )}
    </Suspense>
    <PageScrollbar belowTopBar={!standalone} />
  </>;
}

function AppHeader({ children }: { children: ReactNode }) {
  const header = useRef<HTMLDivElement>(null);

  useLayoutEffect(() => {
    const element = header.current;
    if (!element) return;

    const root = document.documentElement;
    const update = () => {
      root.style.setProperty('--bold-header-height', `${element.getBoundingClientRect().height}px`);
    };
    update();
    const observer = new ResizeObserver(update);
    observer.observe(element);

    return () => {
      observer.disconnect();
      root.style.removeProperty('--bold-header-height');
    };
  }, []);

  return <div ref={header} className="app-page__header">{children}</div>;
}

function RouteReady({ pathname }: { pathname: string }): null {
  const { transitionId } = useApiPage();
  useEffect(() => {
    const animationFrame = window.requestAnimationFrame(() => {
      markAppPageTransitionReady(transitionId);
    });

    return () => {
      window.cancelAnimationFrame(animationFrame);
    };
  }, [pathname, transitionId]);

  return null;
}
