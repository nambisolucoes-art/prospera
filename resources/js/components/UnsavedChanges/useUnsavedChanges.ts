import { useCallback, useEffect, useRef } from 'react';
import { addUnsavedSource } from '@/utils/leaveGuard';

// Para fichas que guardam o conteúdo em estado próprio: a tela avisa quando muda e quando grava.
export function useUnsavedChanges() {
  const dirty = useRef(false);
  useEffect(() => addUnsavedSource({ changed: () => dirty.current, discard: () => { dirty.current = false; } }), []);

  return useCallback((value: boolean) => { dirty.current = value; }, []);
}
