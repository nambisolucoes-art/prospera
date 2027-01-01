type Warning = { type: 'warning'; message: string };

// Aviso dado antes de a tela existir, como na abertura do endereço: espera por quem o mostra.
let waiting: Warning | undefined;

// Aviso no canto da tela, sem passar pelo servidor.
export function warn(message: string): void {
  const detail: Warning = { type: 'warning', message };
  if (window.dispatchEvent(new CustomEvent('prospera:toast', { detail, cancelable: true }))) waiting = detail;
}

export function takeWaitingWarning(): Warning | undefined {
  const warning = waiting;
  waiting = undefined;
  return warning;
}
