import type { MouseEvent } from 'react';

const interactive = 'button, a, input, select, textarea, label, summary, [role="button"], [role="separator"]';

/** O duplo clique foi na própria linha, e não em um controle nem em uma janela aberta por ela. */
export function isRowDoubleClick({ target, currentTarget }: MouseEvent<HTMLElement>): boolean {
  // Um modal aberto pela linha propaga eventos pelo React, mas fica fora dela no documento.
  return target instanceof Element && currentTarget.contains(target) && !target.closest(interactive);
}

/**
 * Duplo clique na linha aciona o botão de edição dela, marcado com `rowEdit` em Button. A edição abre no mesmo lugar
 * e com as mesmas permissões do botão; linhas sem ele não reagem.
 */
export function editRowOnDoubleClick(event: MouseEvent<HTMLElement>, rowSelector: string) {
  if (!isRowDoubleClick(event)) return;

  const edit = (event.target as Element).closest(rowSelector)?.querySelector<HTMLElement>('[data-row-edit]');
  if (!edit) return;
  window.getSelection()?.removeAllRanges();
  edit.click();
}
