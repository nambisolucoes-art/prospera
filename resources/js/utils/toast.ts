// Aviso no canto da tela, sem passar pelo servidor.
export function warn(message: string): void {
  window.dispatchEvent(new CustomEvent('prospera:toast', { detail: { type: 'warning', message } }));
}
