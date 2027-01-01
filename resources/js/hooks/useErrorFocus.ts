import { useEffect, useRef, type RefObject } from 'react';
import type { ApiErrors } from '@/utils/apiRequest';

// Depois de uma recusa, leva a tela e o foco ao primeiro erro. Sem campo marcado, a própria mensagem recebe o foco.
export function useErrorFocus(form: RefObject<HTMLElement | null>, errors: ApiErrors, processing: boolean) {
  // Só a recusa move o foco: corrigir um campo também muda os erros, e a pessoa continua onde está.
  const waiting = useRef(false);
  useEffect(() => {
    if (processing) waiting.current = true;
    if (processing || !waiting.current) return;
    waiting.current = false;
    if (!Object.keys(errors).length) return;
    const field = form.current?.querySelector<HTMLElement>('[aria-invalid="true"]');
    const target = field ?? form.current?.querySelector<HTMLElement>('.formField__error');
    if (!target) return;
    target.scrollIntoView({ block: 'center' });
    if (!field) target.tabIndex = -1;
    target.dataset.quietFocus = '1';
    target.focus({ preventScroll: true });
    delete target.dataset.quietFocus;
  }, [form, errors, processing]);
}
