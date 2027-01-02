import type { Rate } from '@/app/modules/items/catalog/ItemCatalog.types';
import { addDays, addMonths } from '@/utils/businessDates';
import type { ApiErrors } from '@/utils/apiRequest';
import { allocateCents, fromCents, toCents } from '@/utils/money';
import type { ItemOption } from './Entry.types';

export type ItemState = {
  key: string; id?: number; item: ItemOption | null; description: string; quantity: string; unit_price: string; discount: string;
  freight: string; other_costs: string; other_expenses: string; plan_id: string; allocation: Rate[];
  document_number: string; complement: string; seller_id: string; removable: boolean;
  // Item do faturamento de um cartão: só se consulta, e não entra no rateio de desconto e acréscimos.
  billed?: boolean;
};
export type InstallmentState = {
  key: string; id?: number; due_on: string; amount: string; description: string; document_number: string; payment_method_id: string;
  // Parcela única lançada pelo total: acompanha o valor do lançamento.
  follows?: boolean;
  // Parcela do faturamento de um cartão: vencimento e valor não mudam.
  billed?: boolean;
};
export type ChargeKey = 'freight' | 'other_costs' | 'other_expenses';
export type Totals = Record<'discount' | ChargeKey, string>;

// Erros do servidor de uma linha, sem o endereço dela. `items.2.quantity` vira `quantity`.
export function rowErrors(errors: ApiErrors, prefix: string): ApiErrors {
  return Object.fromEntries(Object.entries(errors).filter(([key]) => key.startsWith(prefix)).map(([key, text]) => [key.slice(prefix.length), text]));
}

let sequence = 0;
export function newKey() {
  sequence += 1;
  return `n${sequence}`;
}

export function emptyItem(): ItemState {
  return {
    key: newKey(), item: null, description: '', quantity: '1', unit_price: '0.00', discount: '0.00', freight: '0.00',
    other_costs: '0.00', other_expenses: '0.00', plan_id: '', allocation: [], document_number: '', complement: '',
    seller_id: '', removable: true,
  };
}

export function emptyInstallment(due_on: string, amount = '0.00'): InstallmentState {
  return { key: newKey(), due_on, amount, description: '', document_number: '', payment_method_id: '' };
}

export function decimalQuantity(value: string) {
  return value.trim().replace(/\.(?=\d{3}(\D|$))/g, '').replace(',', '.');
}

// Quantidade x unitário, arredondado uma vez, meio para cima. Mesmo critério do servidor.
export function grossCents(quantity: string, unitPrice: string): number {
  const match = /^(\d{1,6})(?:\.(\d{1,4}))?$/.exec(decimalQuantity(quantity));
  if (!match) return 0;
  const units = BigInt(match[1] + (match[2] ?? '').padEnd(4, '0'));
  return Number((units * BigInt(toCents(unitPrice)) + 5000n) / 10000n);
}

// Item como o servidor recebe, no cadastro e na renegociação.
export function itemPayload(row: ItemState, options: { discount?: boolean; charges?: boolean } = {}) {
  return {
    id: row.id, item_id: row.item ? Number(row.item.value) : null, description: row.description || null,
    document_number: row.document_number || null, complement: row.complement || null, seller_id: row.seller_id || null,
    quantity: decimalQuantity(row.quantity), unit_price: row.unit_price, discount: options.discount === false ? '0.00' : row.discount,
    ...(options.charges ? { freight: row.freight, other_costs: row.other_costs, other_expenses: row.other_expenses } : {}),
    plan_id: row.plan_id || null, allocation: row.allocation,
  };
}

export function composeEntry(list: ItemState[], totals: Totals, options: {
  generalDiscount: boolean; generalCharges: boolean; charges: ChargeKey[];
}) {
  const items = list.filter(({ billed }) => !billed);
  const gross = items.map(({ quantity, unit_price: price }) => grossCents(quantity, price));
  const discounts = options.generalDiscount ? allocateCents(toCents(totals.discount), gross)
    : items.map(({ discount }) => toCents(discount));
  const bases = gross.map((value, index) => Math.max(0, value - discounts[index]));
  const weights = bases.some(Boolean) ? bases : gross;
  const shares = options.charges.map((key) => options.generalCharges ? allocateCents(toCents(totals[key]), weights)
    : items.map((item) => toCents(item[key])));
  const own = items.map((_, index) => {
    const charges = shares.reduce((sum, share) => sum + share[index], 0);
    return { gross: gross[index], discount: discounts[index], charges, net: gross[index] - discounts[index] + charges };
  });
  const rows = list.map((item) => {
    if (!item.billed) return own[items.indexOf(item)];
    const value = grossCents(item.quantity, item.unit_price);
    return { gross: value, discount: 0, charges: 0, net: value };
  });
  const total = (key: 'gross' | 'discount' | 'charges' | 'net') => rows.reduce((sum, row) => sum + row[key], 0);
  return { rows, gross: total('gross'), discount: total('discount'), charges: total('charges'), net: total('net') };
}

export function generateInstallments({ first, count, interval, days, total, description, method }: {
  first: string; count: number; interval: 'month' | 'days'; days: number; total: number; description: string; method: string;
}): InstallmentState[] {
  return allocateCents(total, Array.from({ length: count }, () => 1)).map((cents, index) => ({
    ...emptyInstallment(interval === 'month' ? addMonths(first, index) : addDays(first, index * days), fromCents(cents)),
    description, payment_method_id: method,
  }));
}
