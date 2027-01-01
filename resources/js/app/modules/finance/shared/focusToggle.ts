// O botão que desfaz o ajuste some ao ser usado: o foco vai antes para o que abre o ajuste.
export function focusToggle(button: HTMLElement) {
  button.closest('.card-sale')?.querySelector<HTMLElement>('.card-sale__summary button')?.focus({ preventScroll: true });
}
