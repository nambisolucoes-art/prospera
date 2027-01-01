import { useCallback, useSyncExternalStore } from 'react';

// Largura de tela para o que o CSS não alcança, como o colSpan de uma linha de detalhes.
export function useMediaQuery(query: string): boolean {
  const subscribe = useCallback((notify: () => void) => {
    const media = window.matchMedia(query);
    media.addEventListener('change', notify);
    return () => media.removeEventListener('change', notify);
  }, [query]);
  return useSyncExternalStore(subscribe, () => window.matchMedia(query).matches);
}
