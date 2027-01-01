// Dinheiro trafega como texto decimal e é somado em centavos inteiros, nunca em ponto flutuante.
const formatter = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

export function toCents(value: string | number | null | undefined): number {
  const match = /^(-?)(\d+)(?:\.(\d{1,2}))?$/.exec(String(value ?? '').trim());
  if (!match) return 0;
  const cents = Number(match[2]) * 100 + Number((match[3] ?? '').padEnd(2, '0'));
  return match[1] && cents ? -cents : cents;
}

export function fromCents(cents: number): string {
  const absolute = Math.abs(cents);
  return (cents < 0 ? '-' : '') + Math.trunc(absolute / 100) + '.' + String(absolute % 100).padStart(2, '0');
}

export function formatCents(cents: number): string {
  return formatter.format(cents / 100);
}

export function formatMoney(value: string | number | null | undefined): string {
  return formatCents(toCents(value));
}

// Maior resto, com empate pela ordem: a soma sempre fecha. É o mesmo critério do servidor.
export function allocateCents(total: number, weights: number[]): number[] {
  if (!weights.length) return [];
  const sum = weights.reduce((current, weight) => current + weight, 0);
  const shares = sum ? weights : weights.map(() => 1);
  const divisor = BigInt(sum || weights.length);
  const amount = BigInt(Math.abs(total));
  const parts = shares.map((weight, index) => {
    const product = amount * BigInt(weight);
    return { index, cents: Number(product / divisor), rest: product % divisor };
  });
  let missing = Math.abs(total) - parts.reduce((current, { cents }) => current + cents, 0);
  for (const part of [...parts].sort((a, b) => (a.rest === b.rest ? a.index - b.index : a.rest > b.rest ? -1 : 1))) {
    if (missing <= 0) break;
    part.cents += 1;
    missing -= 1;
  }
  return parts.map(({ cents }) => (total < 0 ? -cents : cents));
}

// Percentual digitado, com duas casas, como o servidor recebe. Acima disso, o servidor recusa.
export function percentValue(typed: string): string {
  const match = /^(\d{1,5})(?:[.,](\d{0,2}))?$/.exec(typed.trim());
  return match ? `${Number(match[1])}.${(match[2] ?? '').padEnd(2, '0')}` : typed.trim() ? typed.trim() : '0.00';
}

// Percentual sobre um valor, arredondado uma vez, meio para cima. Mesmo critério do servidor.
export function percentCents(base: number, typed: string): number {
  return Number((BigInt(base) * BigInt(toCents(percentValue(typed))) + 5000n) / 10000n);
}
