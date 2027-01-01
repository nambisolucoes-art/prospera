import { useEffect, useMemo, useRef, type SyntheticEvent } from 'react';
import { addUnsavedSource } from '@/utils/leaveGuard';

// Marcar linhas para agir sobre elas e paginar uma tabela não alteram o registro.
const outside = '.form-table__selection, .form-table__footer';

// O conteúdo atual dos campos, com ou sem `name`. Campo de busca não faz parte do registro.
function contents(area: HTMLElement) {
  const form = area instanceof HTMLFormElement;
  // Na janela, os formulários que já se protegem sozinhos ficam de fora.
  const fields: Element[] = form ? Array.from(area.elements)
    : Array.from(area.querySelectorAll('input, textarea, select, .selectControl__trigger')).filter((field) => !field.closest('[data-guarded]'));
  return JSON.stringify(fields.flatMap((field) => {
    if (field.closest(outside)) return [];
    if (field instanceof HTMLTextAreaElement || field instanceof HTMLSelectElement) return [[field.name, field.value]];
    // Seletor de janela pode não ter `name`: vale o texto escolhido.
    if (!form && field instanceof HTMLButtonElement) return [['', field.textContent]];
    if (!(field instanceof HTMLInputElement) || ['search', 'submit', 'button', 'reset'].includes(field.type)) return [];
    if (field.type === 'checkbox' || field.type === 'radio') return [[field.name, field.value, field.checked]];
    if (field.type === 'file') return [[field.name, ...Array.from(field.files ?? [], ({ name }) => name)]];
    return [[field.name, field.value]];
  }));
}

// Compara o formulário com o que havia antes da primeira alteração: desfeita, não há o que perguntar.
// O que chega do servidor antes dela, como um código sugerido, passa a fazer parte do início.
export function useFormChanges() {
  const start = useRef<{ area: HTMLElement; contents: string; edited: boolean }>(undefined);
  const checking = useRef<number>(undefined);

  useEffect(() => {
    const release = addUnsavedSource({
      changed: () => Boolean(start.current?.edited && start.current.area.isConnected) && contents(start.current!.area) !== start.current!.contents,
      discard: () => { start.current = undefined; },
    });
    return () => { release(); window.clearTimeout(checking.current); };
  }, []);

  return useMemo(() => {
    const check = () => {
      window.clearTimeout(checking.current);
      checking.current = undefined;
      const current = start.current;
      if (current && !current.edited) current.edited = contents(current.area) !== current.contents;
    };
    const begin = (event: SyntheticEvent<HTMLElement>) => {
      if (checking.current !== undefined) check();
      const area = event.currentTarget;
      if (start.current?.area !== area || !start.current.edited) start.current = { area, contents: contents(area), edited: false };
    };
    // A tela responde à interação antes desta conferência.
    const settle = () => {
      if (!start.current || start.current.edited) return;
      window.clearTimeout(checking.current);
      checking.current = window.setTimeout(check);
    };
    return {
      watch: {
        onFocusCapture: begin, onPointerDownCapture: begin, onKeyDownCapture: (event: SyntheticEvent<HTMLElement>) => { begin(event); settle(); },
        onInputCapture: settle, onClickCapture: settle,
      },
      saved: () => { start.current = undefined; },
    };
  }, []);
}
