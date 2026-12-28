import { useEffect, useRef } from 'react';
import { useApiPage } from '@/hooks/useApiPage';

export function usePendingFormNavigation() {
  const { setNavigationGuard } = useApiPage();
  const dirty = useRef(false);
  const confirmDiscard = () => !dirty.current || window.confirm('Descartar as alterações não salvas?');

  useEffect(() => {
    setNavigationGuard(() => !dirty.current || window.confirm('Descartar as alterações não salvas?'));
    const beforeUnload = (event: BeforeUnloadEvent) => {
      if (dirty.current) event.preventDefault();
    };
    window.addEventListener('beforeunload', beforeUnload);
    return () => {
      setNavigationGuard(null);
      window.removeEventListener('beforeunload', beforeUnload);
    };
  }, [setNavigationGuard]);

  return {
    markDirty: () => { dirty.current = true; },
    markSaved: () => { dirty.current = false; return Promise.resolve(); },
    confirmDiscard,
  };
}
