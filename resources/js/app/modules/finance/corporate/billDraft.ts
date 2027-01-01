// Conferência de fatura interrompida para lançar um encargo. Vive só enquanto a aplicação está aberta.
export type BillDraft = {
  card: string; cycle: string; closedOn: string; dueOn: string; month?: string; description: string; printed: string;
  // Parcelas que já estavam na tela e as que ficaram marcadas. As novas seguem a sugestão do servidor.
  known: number[]; selected: number[];
};

let draft: BillDraft | undefined;

export const keepBillDraft = (next: BillDraft) => { draft = next; };
export function takeBillDraft(card: string, cycle: string) {
  return draft?.card === card && draft.cycle === cycle ? draft : undefined;
}
export const discardBillDraft = () => { draft = undefined; };
