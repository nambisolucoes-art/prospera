// Registro único de quem tem alterações não salvas. Toda saída da página passa por aqui.
type Source = { changed: () => boolean; discard: () => void };
const sources = new Set<Source>();
let ask: ((proceed: () => void) => void) | undefined;

/** Registra um formulário. Devolve como cancelar. */
export function addUnsavedSource(source: Source) {
  sources.add(source);
  return () => { sources.delete(source); };
}

export const hasUnsavedChanges = () => [...sources].some((source) => source.changed());

export function discardUnsavedChanges() {
  sources.forEach((source) => source.discard());
}

/** Com alterações, abre a pergunta e só segue se a pessoa descartar. Devolve se a saída ficou esperando. */
export function askToLeave(proceed: () => void) {
  if (!ask || !hasUnsavedChanges()) return false;
  ask(proceed);
  return true;
}

/** Quem mostra a pergunta. Só há um, na raiz da aplicação. */
export function onLeaveRequest(listener: (proceed: () => void) => void) {
  ask = listener;
  return () => { if (ask === listener) ask = undefined; };
}

/** Avisa a ficha de uma escolha que o navegador não anuncia, como o dia clicado no calendário ou a opção recém-cadastrada. */
export function announceEdit(element: EventTarget | null | undefined) {
  element?.dispatchEvent(new Event('input', { bubbles: true }));
}
