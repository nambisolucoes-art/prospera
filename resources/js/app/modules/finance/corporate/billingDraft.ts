import type { ChargeRow, PreparedBill } from './CorporateCard.types';

export type ChargeSelection = { scope: string; rows: ChargeRow[]; all: boolean };
// Faturamento a caminho de Contas a pagar: o que preenche a ficha e o que Cartões a pagar retoma se a pessoa desistir.
type Draft = { bill: PreparedBill; origin: string; selection: ChargeSelection };

// Vive só nesta aba, entre as duas telas. Recarregar a página descarta, e nada foi gravado.
let draft: Draft | undefined;
let opened = false;

export function startBilling(next: Draft) {
  draft = next;
  opened = false;
}

/** A ficha abre uma vez só. Voltar depois a Contas a pagar mostra a listagem. */
export const pendingBilling = () => opened ? undefined : draft;
export function openBilling() {
  opened = true;
}

/** Seleção de quem desistiu, no mesmo filtro. */
export const restoredSelection = (scope: string) => draft?.selection.scope === scope ? draft.selection : undefined;

export function finishBilling() {
  draft = undefined;
}
