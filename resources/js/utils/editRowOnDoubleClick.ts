import type { MouseEvent } from 'react';

const interactive = 'button, a, input, select, textarea, label, summary, [role="button"], [role="separator"]';

/**
 * Duplo clique na linha aciona o botão de edição dela, marcado com `rowEdit` em Button. A edição abre no mesmo lugar
 * e com as mesmas permissões do botão; linhas sem ele não reagem.
 */
export function editRowOnDoubleClick(event: MouseEvent<HTMLElement>, rowSelector: string) {
  const { target, currentTarget } = event;
  // Um modal aberto pela linha propaga eventos pelo React, mas fica fora dela no documento.
  if (!(target instanceof Element) || !currentTarget.contains(target) || target.closest(interactive)) return;

  const edit = target.closest(rowSelector)?.querySelector<HTMLElement>('[data-row-edit]');
  if (!edit) return;
  window.getSelection()?.removeAllRanges();
  edit.click();
}
