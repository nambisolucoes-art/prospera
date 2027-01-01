import { createContext, useContext } from 'react';
import type { PageSummary } from '@/components/MainTable/MainTable';
import type { Rate, Reference } from '@/app/modules/items/catalog/ItemCatalog.types';
import type { BillRow, CorporatePurchase } from '@/app/modules/finance/corporate/CorporateCard.types';
import type { AccountOption, Option } from '@/app/modules/finance/shared/Finance.types';

export type Direction = 'receivable' | 'payable';
export type Status = 'open' | 'partial' | 'settled' | 'renegotiated' | 'canceled';
export type EntryAbilities = Record<'list' | 'view' | 'export' | 'create' | 'update' | 'cancel' | 'classify' | 'settle' | 'adjust_charges'
  | 'reverse' | 'refund' | 'reschedule', boolean>;
export type CounterpartyOption = Option & { document: string | null; overdue?: boolean; active?: boolean };
export type ItemOption = Option & {
  code: string | null; unit: string; price: string; plan_id: number | null; allocation: Rate[];
};
// Cartão aceito pela forma. Vazio pergunta na venda.
export type CardKind = 'debit' | 'credit' | null;
export type MethodOption = Option & { behavior: string; card_kind?: CardKind };
// Limite de parcelas com taxa cadastrada.
export type TerminalOption = Option & { limit: number };
export type CardModality = 'debit' | 'credit' | 'installments';
export const cardModalities: { value: CardModality; label: string }[] = [
  { value: 'debit', label: 'Débito' }, { value: 'credit', label: 'Crédito à vista' }, { value: 'installments', label: 'Crédito parcelado' },
];
export type CardReceivable = {
  id: number; sequence: number; due_on: string; gross: string; fee: string; net: string; open: string; cancelled: string;
  status: 'open' | 'partial' | 'cleared' | 'canceled' | 'reversed';
};
type ScheduleSnapshot = { sequence: number; due_on: string; gross: string }[];
export type CardSale = {
  id: number; version: number; terminal_id: string; terminal: string; modality: CardModality; modality_label: string; sold_on: string;
  installments: number; receivables: CardReceivable[];
  // Depósitos ainda valendo que compensaram esta venda. Impedem o estorno.
  deposits: { operation_id: number; number: number }[];
  revisions: { id: number; at: string; user: string; reason: string; before: ScheduleSnapshot; after: ScheduleSnapshot }[];
};
export type EntryOptions = {
  requirements: { plan_required: boolean; cost_center_required: boolean };
  methods: MethodOption[];
  refund_methods: Option[];
  terminals: TerminalOption[];
  // Cartões ativos da empresa, só em contas a pagar.
  corporate_cards: (Option & { closing_day: number; due_day: number })[];
  accounts: AccountOption[];
  references: Reference[];
  sellers: Option[];
  // Etiquetas de clientes ou de fornecedores, conforme o lado.
  tags: Option[];
  configured: Record<'commercial_discount' | 'discount' | 'interest' | 'fine' | 'refund', boolean>;
  today: string;
};
export type EntryRow = {
  // Descrição do lançamento ou, sem ela, o nome do primeiro item.
  title: string; changed_at: string;
  id: number; entry_id: number; number: number; version: number; sequence: number; count: number;
  due_on: string; issued_on: string; competence: string; counterparty: string; document: string | null;
  description: string | null; method: string | null; origin: string; amount: string; balance: string; paid: string;
  charges: string; discount: string; status: Status; overdue: boolean; renegotiated: string;
  // Saldo que pode ser renegociado, e título já encerrado por uma renegociação.
  renegotiable: boolean; deal_id: number | null; reversed: boolean; refunded: boolean; undone: boolean; withheld: boolean;
  last_on: string | null; settlements: number; accounts: string;
};
export type EntryFilters = Record<'search' | 'status' | 'mark' | 'date_type' | 'from' | 'to' | 'competence_from' | 'competence_to'
  | 'method' | 'plan' | 'center' | 'bills' | 'description' | 'counterparty' | 'counterparty_status' | 'tag' | 'item' | 'seller'
  | 'paid_method' | 'account' | 'value_type' | 'value_from' | 'value_to', string>;
export type EntryTotals = Record<'forecast' | 'open' | 'overdue' | 'paid' | 'charges' | 'discount' | 'total', string>;
// Encargo do cartão: a ficha comum, com emissor e cartão já escolhidos.
export type CardCharge = {
  card_id: string; counterparty: CounterpartyOption;
  // Vindo da conferência: a fatura que falta completar, a data que a mantém nela e a diferença.
  bill?: { cycle: string; on: string; amount: string; back: string };
};
export type EntriesPage = { pending: true; direction: Direction } | {
  pending: false; direction: Direction; rows: PageSummary & { data: EntryRow[] }; totals: EntryTotals;
  filters: EntryFilters; options: EntryOptions; abilities: EntryAbilities;
  // Nomes dos cadastros filtrados por busca.
  selected: { counterparty: CounterpartyOption | null; item: Option | null };
  export_limits: { pdf: number; csv: number };
  focus: { entry_id: number; installment_id: number } | null;
  // Faturas de cartão ao lado das despesas. Nulo para quem não vê Cartões a pagar.
  card_bills: { rows: BillRow[]; count: number; pending: number; total: string | null } | null;
  charge: CardCharge | null;
};

export type EntryItemDetails = {
  id: number; item_id: string; description: string; unit: string; document_number: string | null; complement: string | null;
  seller_id: string | null; seller: string | null; quantity: string; unit_price: string; gross: string; discount: string;
  // Saldo trazido de outro título, e o que o novo acordo somou a ele.
  nature: 'regular' | 'carried'; correction: string; interest: string; fine: string;
  net: string; freight: string; other_costs: string; other_expenses: string; plan_id: number | null; plan: string | null;
  removable: boolean; allocation: (Rate & { center: string; amount: string })[];
};
export type InstallmentDetails = {
  id: number; sequence: number; due_on: string; original_due_on: string; amount: string; settled: string; renegotiated: string; balance: string;
  // Parte do quitado que foi desconto ou abatimento, e não dinheiro.
  reduced: string;
  description: string | null; document_number: string | null; payment_method_id: string | null; method: string | null;
  status: Status; has_history: boolean; overdue: boolean; refundable: string;
  changes: {
    id: number; kind: 'reschedule' | 'correction' | 'undo'; from: string; to: string; balance: string; reason: string; user: string; at: string;
    undone: boolean;
  }[];
};
export type SettlementDetails = {
  id: number; operation_id: number; number: number; kind: string; purpose: string; sign: number; effective_on: string;
  refund_scope: RefundOutcome | null; refund_entry: number | null;
  // Parte da devolução por conta da operadora, descontada em um depósito.
  withheld: string | null;
  notes: string | null; user: string; registered_at: string; replaces: number | null; replaced_by: number | null; total: string;
  reversal: { number: number; reason: string; at: string; by: string } | null;
  movements: { id: number; financial_account_id: number; account: string; amount: string }[];
  installments: { installment_id: number; sequence: number; principal: string; discount: string; interest: string; fine: string }[];
  payments: {
    id: number; payment_method_id: string | null; method: string; behavior: string; financial_account_id: string | null;
    account: string | null; amount: string; reference: string | null; card: CardSale | null; purchase: CorporatePurchase | null;
  }[];
};
export type Attachment = { id: number; name: string; bytes: number; user: string; at: string };

type RenegotiatedTitle = { id: number; number: number; version: number; net: string; installment_id: number };
export type Renegotiation = {
  id: number; original: RenegotiatedTitle; generated: RenegotiatedTitle; on: string; reason: string; user: string; at: string;
  // Dinheiro já recebido ou pago no dia do acordo, sem o que foi abatido ou descontado.
  settled: string; reduced: string; carried: string; correction: string; correction_percent: string | null; interest: string; fine: string;
  discount: string; discount_percent: string | null; items: string; total: string;
  installments: { id: number; installment_id: number; sequence: number; due_on: string; amount: string; settled: string; reduced: string; carried: string }[];
  undone: { at: string; by: string | null; reason: string } | null;
  // O que precisa ser desfeito no título gerado antes do estorno.
  impediment: string | null;
};
export type RenegotiationPage = {
  // Parcelas escolhidas na listagem.
  installment_ids: number[];
  entry: EntryDetails; not_before: string;
  carried: { description: string; amount: string; plan: string | null; centers: { name: string | null; amount: string }[] }[];
};

// Parcela marcada na listagem, lida de novo no servidor.
export type BatchInstallment = {
  id: number; entry_id: number; number: number; sequence: number; count: number; title: string; counterparty: string; document: string | null;
  due_on: string; overdue: boolean; amount: string; settled: string; balance: string;
};
export type BatchSettlement = {
  operation_id: number; number: number; entry_id: number; entry_number: number; title: string; counterparty: string; effective_on: string; methods: string; total: string;
  sequences: number[]; others: number[]; count: number; block: string | null;
};

export type EntryDetails = {
  id: number; number: number; version: number; origin: string; counterparty: CounterpartyOption;
  description: string | null; document_number: string | null; issued_on: string; competence: string; notes: string | null; gross: string; discount: string;
  charges: string; net: string; modes: Record<string, string> | null; freight_mode: string; freight_treatment: string | null;
  freight_included: string | null; status: Status; canceled: { at: string; reason: string; by: string | null } | null;
  refunded: boolean; refundable: string;
  locked: boolean; counterparty_locked: boolean; last_sequence: number; numbering_locked: boolean; items: EntryItemDetails[]; installments: InstallmentDetails[];
  settlements: SettlementDetails[];
  withheld_by: string | null;
  // Vendas que ainda aceitam devolução pela operadora.
  card_sales: (CardSale & { limit: string })[];
  // Compras no cartão da empresa que ainda aceitam cancelamento ou crédito.
  corporate_purchases: (CorporatePurchase & { limit: string })[];
  // A cadeia inteira da dívida, da primeira renegociação à última, com as estornadas.
  // Alguma parcela está em uma renegociação vigente.
  renegotiated: boolean;
  // Último dia do período fechado, quando a emissão cai nele.
  closed_through: string | null;
  renegotiations: Renegotiation[];
  attachments: Attachment[];
  related: {
    id: number; installment_id: number; number: number; direction: Direction; net: string; canceled: boolean; counterparty: string | null;
    relation: 'freight' | 'purchase' | 'refund' | 'refunded';
  }[];
};

export type RefundOutcome = 'full' | 'partial' | 'owed';
export const refundOutcomes: Record<Direction, Record<RefundOutcome, string>> = {
  receivable: {
    full: 'A venda foi cancelada por inteiro', partial: 'A venda foi reduzida em parte', owed: 'O cliente continua devendo',
  },
  payable: {
    full: 'A compra foi cancelada por inteiro', partial: 'A compra foi reduzida em parte', owed: 'Continuamos devendo',
  },
};

export const refundEffects: Record<Direction, Record<RefundOutcome, string>> = {
  receivable: {
    full: 'Devolve tudo o que foi recebido e zera o saldo.', partial: 'A venda diminui. O saldo só cai no que você abater.',
    owed: 'A venda não muda, e o valor devolvido volta a ser cobrado.',
  },
  payable: {
    full: 'Recebemos de volta tudo o que foi pago, e o saldo zera.', partial: 'A compra diminui. O saldo só cai no que você abater.',
    owed: 'A compra não muda, e o valor devolvido volta a ficar em aberto.',
  },
};
// Devolução integral valendo: a venda ou a compra deixou de existir.
export const undoneBy = (entry: EntryDetails) => entry.settlements.find((row) => row.refund_scope === 'full' && !row.reversal && row.refund_entry !== null);

// Textos dos dois lados. A tela é uma só.
export const wording = {
  receivable: {
    title: 'Contas a receber', path: '@/financeiro/contas-a-receber', entry: 'conta a receber', settle: 'Receber', clear: 'Quitar receita', copy: 'Duplicar receita', proof: 'Imprimir recibo',
    settlement: 'recebimento', settledOn: 'Data do recebimento', history: 'Recebimentos registrados', now: 'Registrar recebimento agora',
    add: 'Adicionar recebimento', total: 'Total a receber', informed: 'Total recebido', paid: 'Recebido',
    counterparty: 'cliente', createPermission: 'account.customers.create',
  },
  payable: {
    title: 'Contas a pagar', path: '@/financeiro/contas-a-pagar', entry: 'conta a pagar', settle: 'Pagar', clear: 'Pagar despesa', copy: 'Duplicar despesa', proof: 'Imprimir comprovante',
    settlement: 'pagamento', settledOn: 'Data do pagamento', history: 'Pagamentos registrados', now: 'Registrar pagamento agora',
    add: 'Adicionar pagamento', total: 'Total a pagar', informed: 'Total pago', paid: 'Pago',
    counterparty: 'fornecedor', createPermission: 'account.suppliers.create',
  },
} as const;

export const statusLabels: Record<Status, { label: string; tone: string }> = {
  open: { label: 'Em aberto', tone: 'primary' }, partial: { label: 'Parcial', tone: 'warning' },
  settled: { label: 'Quitado', tone: 'success' }, canceled: { label: 'Cancelado', tone: 'inverse' },
  renegotiated: { label: 'Renegociado', tone: 'purple' },
};

type EntryScope = {
  direction: Direction; options: EntryOptions; abilities: EntryAbilities; writable: boolean;
  // Parcela que o operador abriu na listagem.
  focus?: number;
  // Atualiza a listagem por trás da ficha.
  reload: () => Promise<unknown>;
  // Abre a aba Quitação com um lançamento.
  settle: (control: HTMLElement, entry: { id: number; number: number }, installment?: number) => void;
};
export const EntryContext = createContext<EntryScope | null>(null);

export function useEntryScope() {
  const scope = useContext(EntryContext);
  if (!scope) throw new Error('A ficha financeira precisa do contexto da listagem.');
  return { ...scope, text: wording[scope.direction] };
}
