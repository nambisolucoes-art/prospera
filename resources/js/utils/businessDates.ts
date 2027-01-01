// Datas de negócio são texto AAAA-MM-DD. Nenhuma conversão passa pelo fuso do navegador.
export function formatDate(value: string | null | undefined): string {
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(value ?? '');
  return match ? `${match[3]}/${match[2]}/${match[1]}` : '';
}

export function formatMonth(value: string | null | undefined): string {
  const match = /^(\d{4})-(\d{2})/.exec(value ?? '');
  return match ? `${match[2]}/${match[1]}` : '';
}

export function formatTimestamp(value: string | null | undefined): string {
  if (!value) return '';
  const date = new Date(/[zZ]|[+-]\d{2}:?\d{2}$/.test(value) ? value : value.replace(' ', 'T') + 'Z');
  return Number.isNaN(date.getTime()) ? '' : date.toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' });
}

function iso(date: Date): string {
  return date.toISOString().slice(0, 10);
}

// Mês seguinte no mesmo dia, ou no último dia quando ele não existe.
export function addMonths(value: string, months: number): string {
  const [year, month, day] = value.split('-').map(Number);
  const last = new Date(Date.UTC(year, month - 1 + months + 1, 0)).getUTCDate();
  return iso(new Date(Date.UTC(year, month - 1 + months, Math.min(day, last))));
}

export function addDays(value: string, days: number): string {
  const [year, month, day] = value.split('-').map(Number);
  return iso(new Date(Date.UTC(year, month - 1, day + days)));
}
