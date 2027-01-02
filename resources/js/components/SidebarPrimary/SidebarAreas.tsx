import { useApiPage } from '@/hooks/useApiPage';
import { joinClassNames } from '@/utils/joinClassNames';
import { useEffect, useLayoutEffect, useRef, useState, type MouseEvent } from 'react';
import './SidebarPrimary.css';
import './SidebarAreas.css';
import SidebarMenu from './SidebarMenu';
import { hasActiveDescendant, isSectionTitle, isSidebarItem } from './SidebarPrimary.helpers';
import type { SidebarEntry, SidebarItem } from './SidebarPrimary.types';
import { useSidebarBranches } from './useSidebarBranches';

// Uma lista só: uma nova a cada renderização reabriria os grupos sem parar.
const noEntries: SidebarEntry[] = [];

// A tela nova monta o menu de novo: a rolagem do painel continua onde estava.
let panelScroll = 0;

/**
 * Barra lateral em dois níveis: os ícones das áreas e, ao lado, o painel com as telas da área.
 * Aberta, o painel acompanha a tela e troca com um clique. Recolhida, ele se projeta com o mouse, e o clique o mantém aberto.
 */
export default function SidebarAreas({ collapsed, currentItemKey, entries, onNavigate }: {
  collapsed: boolean;
  currentItemKey?: string;
  entries: SidebarEntry[];
  onNavigate?: () => void;
}): JSX.Element {
  const { navigate } = useApiPage();
  const sidebar = useRef<HTMLElement>(null);
  const panel = useRef<HTMLElement>(null);
  const leaving = useRef<number>(undefined);
  const areas = entries.filter(isSidebarItem);
  const [chosenKey, setChosenKey] = useState<string>();
  const [hoveredKey, setHoveredKey] = useState<string>();
  // O item clicado já fica ativo enquanto a tela dele carrega.
  const [openingKey, setOpeningKey] = useState<string>();
  const activeKey = openingKey ?? currentItemKey;
  const currentArea = areas.find((item) => item.key === openingKey || hasActiveDescendant(item, activeKey)) ?? areas[0];
  const find = (key?: string) => areas.find((item) => item.key === key);
  const area = (collapsed ? find(hoveredKey) : undefined) ?? find(chosenKey) ?? (collapsed ? undefined : currentArea);
  // Ao fechar, o conteúdo fica até o painel terminar de entrar na barra.
  const last = useRef(area);
  if (area) last.current = area;
  const content = area ?? last.current;
  const { openKeyList, toggleItem } = useSidebarBranches(content?.children ?? noEntries, currentItemKey);

  useEffect(() => {
    setChosenKey(undefined);
    setHoveredKey(undefined);
  }, [currentItemKey, collapsed]);

  useLayoutEffect(() => { panel.current?.scrollTo(0, panelScroll); }, []);

  useEffect(() => () => window.clearTimeout(leaving.current), []);

  useEffect(() => {
    if (!collapsed || !chosenKey) return;
    function closeOutside(event: PointerEvent): void {
      if (!sidebar.current?.contains(event.target as Node)) setChosenKey(undefined);
    }
    document.addEventListener('pointerdown', closeOutside);
    return () => document.removeEventListener('pointerdown', closeOutside);
  }, [collapsed, chosenKey]);

  function point(key: string): void {
    window.clearTimeout(leaving.current);
    setHoveredKey(key);
  }

  function leave(): void {
    window.clearTimeout(leaving.current);
    leaving.current = window.setTimeout(() => setHoveredKey(undefined), 120);
  }

  function follow(event: MouseEvent<HTMLAnchorElement>, item: SidebarItem): void {
    if (!item.href) {
      event.preventDefault();
      toggleItem(item);
      return;
    }
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    setChosenKey(undefined);
    setHoveredKey(undefined);
    onNavigate?.();
    const target = new URL(event.currentTarget.href);
    const path = `${target.pathname}${target.search}`;
    if (path === `${window.location.pathname}${window.location.search}`) return;
    setOpeningKey(item.key);
    void navigate(path).finally(() => setOpeningKey(undefined));
  }

  return (
    <aside id="primary-sidebar" ref={sidebar} className="sidebarAreas" aria-label="Menu lateral principal"
      onPointerEnter={() => window.clearTimeout(leaving.current)} onPointerLeave={leave}
      onKeyDown={(event) => {
        if (event.key !== 'Escape' || !collapsed || !area) return;
        setChosenKey(undefined);
        setHoveredKey(undefined);
        document.getElementById(`sidebar-area-${area.key}`)?.focus();
      }}>
      <ul className="sidebarAreas__rail">
        {areas.map((item) => {
          const active = item.key === openingKey || hasActiveDescendant(item, activeKey);
          const open = item.key === area?.key;
          const props = {
            id: `sidebar-area-${item.key}`,
            className: joinClassNames('sidebarAreas__area waves-effect waves-light', active && 'sidebarAreas__area--active',
              open && 'sidebarAreas__area--open', collapsed && hoveredKey === item.key && 'sidebarAreas__area--pointed'),
            'aria-label': item.label,
          };
          const icon = <i className={item.iconClass} aria-hidden="true" />;
          return (
            <li key={item.key} onPointerEnter={(event) => { if (event.pointerType === 'mouse') point(item.key); }}>
              {item.href ? <a {...props} href={item.href} onClick={(event) => follow(event, item)}>{icon}</a> : (
                <button {...props} type="button" aria-expanded={open} aria-controls="sidebar-area-panel"
                  onClick={() => setChosenKey(chosenKey === item.key ? undefined : item.key)}>{icon}</button>
              )}
            </li>
          );
        })}
      </ul>
      <nav id="sidebar-area-panel" ref={panel} onScroll={(event) => { panelScroll = event.currentTarget.scrollTop; }} className="sidebarAreas__panel" aria-label={content?.label}
        data-open={Boolean(area)} inert={!area}>
        {content && (
          <div className="sidebarPrimary__menu">
            <h2 className="menu-title">{content.label}</h2>
            <SidebarMenu entries={content.children ?? []} collapsed={false} openKeyList={openKeyList} onItemClick={follow}
              isSectionTitle={isSectionTitle} hasActiveDescendant={(item) => hasActiveDescendant(item, activeKey)} />
          </div>
        )}
      </nav>
    </aside>
  );
}
