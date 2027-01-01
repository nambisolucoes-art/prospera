import { useCallback, useEffect, useId, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import Button from '@/components/Button/Button';
import Modal from '@/components/Modal/Modal';
import { useApiPage } from '@/hooks/useApiPage';
import { RecordFormContext, RecordListContext, type RecordRegistration } from './RecordTabsContext';
import '@/components/Tabs/Tabs.css';
import './RecordTabs.css';

type Tab = 'list' | 'record';

export function RecordTabTitle({ children, id, hideFromTour = false }: {
  children: ReactNode;
  id?: string;
  hideFromTour?: boolean;
}) {
  return <h1 id={id} className="record-tabs__title" data-tour={hideFromTour ? undefined : 'page-title'}>{children}</h1>;
}

export default function RecordTabs({ label, registration, details, onCloseDetails, children }: {
  label: string;
  registration?: RecordRegistration;
  details?: ReactNode;
  onCloseDetails?: (restorePosition?: boolean) => void;
  children: ReactNode;
}) {
  const { navigate, url } = useApiPage();
  const id = useId();
  const [creating, setCreating] = useState(false);
  const active: Tab = details || creating ? 'record' : 'list';
  const listTab = useRef<HTMLButtonElement>(null);
  const recordTab = useRef<HTMLButtonElement>(null);
  const panel = useRef<HTMLDivElement>(null);
  const origin = useRef<HTMLElement | null>(null);
  const scroll = useRef(0);
  const dirty = useRef(false);
  const [leaving, setLeaving] = useState<{ href?: string }>();
  const setDirty = useCallback((value: boolean) => { dirty.current = value; }, []);

  useEffect(() => {
    if (active !== 'record') dirty.current = false;
    const unload = (event: BeforeUnloadEvent) => { if (dirty.current) event.preventDefault(); };
    const follow = (event: MouseEvent) => {
      const link = (event.target as Element | null)?.closest?.('a[href]');
      if (!dirty.current || !(link instanceof HTMLAnchorElement) || link.target === '_blank'
        || link.origin !== window.location.origin || event.ctrlKey || event.metaKey || event.shiftKey) return;
      event.preventDefault();
      event.stopPropagation();
      setLeaving({ href: link.href });
    };
    window.addEventListener('beforeunload', unload);
    document.addEventListener('click', follow, true);
    return () => {
      window.removeEventListener('beforeunload', unload);
      document.removeEventListener('click', follow, true);
    };
  }, [active]);

  useEffect(() => {
    if (active !== 'record') return;
    const discard = () => {
      setCreating(false);
      if (details) onCloseDetails?.(false);
    };
    const restore = (event: PageTransitionEvent) => {
      if (event.persisted) discard();
    };
    window.addEventListener('popstate', discard);
    window.addEventListener('pageshow', restore);
    return () => {
      window.removeEventListener('popstate', discard);
      window.removeEventListener('pageshow', restore);
    };
  }, [active, details, onCloseDetails]);

  useLayoutEffect(() => {
    if (active === 'record') {
      window.scrollTo({ top: 0, behavior: 'instant' });
      panel.current?.focus({ preventScroll: true });
    }
  }, [active]);

  function open(control: HTMLElement) {
    if (!registration || registration.disabled || active === 'record') return;
    origin.current = control === recordTab.current ? null : control;
    scroll.current = window.scrollY;
    setCreating(true);
  }

  function close() {
    if (details) {
      onCloseDetails?.();
      return;
    }
    setCreating(false);
    requestAnimationFrame(() => {
      window.scrollTo(0, scroll.current);
      const trigger = origin.current?.isConnected ? origin.current : listTab.current;
      trigger?.focus({ preventScroll: true });
    });
  }

  function cancel() {
    if (active !== 'record') return;
    if (dirty.current) setLeaving({});
    else close();
  }

  function leave() {
    const href = leaving?.href;
    dirty.current = false;
    setLeaving(undefined);
    close();
    if (href) void navigate(href);
  }

  const tabs = [
    { key: 'list', text: 'Listagem', ref: listTab },
    { key: 'record', text: 'Cadastro', ref: recordTab },
  ] as const;

  return <div className="tabs--framed record-tabs">
    <ul className="tabs__nav tabs__nav--bootstrap" role="tablist" aria-label={label} data-tour="record-tabs">
      {tabs.map(({ key, text, ref }) => (
        <li key={key} role="presentation" className={active === key ? 'tabs__item--active' : undefined}>
          <button ref={ref} type="button" className="tabs__button" role="tab" id={id + key}
            aria-controls={id + key + '-panel'} aria-selected={active === key} tabIndex={active === key ? 0 : -1}
            disabled={key === 'record' && active === 'list' && (!registration || registration.disabled)}
            onClick={key === 'list' ? cancel : (event) => open(event.currentTarget)}
            onKeyDown={(event) => {
              if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
              event.preventDefault();
              const goToList = event.key === 'Home' ||
                ((event.key === 'ArrowLeft' || event.key === 'ArrowRight') && key === 'record');
              (goToList ? listTab : recordTab).current?.focus();
            }}>
            {text}
          </button>
        </li>
      ))}
    </ul>
    <div className="tabs__framed-panel record-tabs__panel record-tabs__list-panel"
      role="tabpanel" id={id + 'list-panel'} aria-labelledby={id + 'list'}
      hidden={active !== 'list'} inert={active !== 'list'}>
      <RecordTabTitle hideFromTour={active !== 'list'}>{label}</RecordTabTitle>
      <RecordListContext.Provider value={registration ? { open, disabled: registration.disabled } : null}>{children}</RecordListContext.Provider>
    </div>
    <div className="tabs__framed-panel record-tabs__panel" ref={panel} tabIndex={-1}
      role="tabpanel" id={id + 'record-panel'} aria-labelledby={id + 'record'} hidden={active !== 'record'}>
      {active === 'record' && <RecordFormContext.Provider value={{
        cancel,
        setDirty,
        saved: async () => {
          dirty.current = false;
          close();
          await navigate(url, { replace: true, preserveScroll: true, onlyIfCurrent: true });
        },
      }}>
        {details ?? registration?.render(close)}
      </RecordFormContext.Provider>}
    </div>
    {leaving && <Modal open bootstrap manageFocus size="small" title="Alterações não salvas" onClose={() => setLeaving(undefined)}
      footer={(stay) => <>
        <Button tone="white" onClick={() => void stay()}>Continuar editando</Button>
        <Button tone="danger" onClick={leave}>Descartar</Button>
      </>}>
      <p>O que você digitou ainda não foi salvo.</p>
    </Modal>}
  </div>;
}
