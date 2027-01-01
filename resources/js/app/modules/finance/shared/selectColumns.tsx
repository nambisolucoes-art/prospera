import type { SelectColumn } from '@/components/SelectControl/SelectControl';
import TableLabel from '@/components/TableLabel/TableLabel';
import { formatMoney } from '@/utils/money';
import type { Option } from './Finance.types';

// Cliente ou fornecedor na lista de escolha. O servidor mascara o documento para quem não pode consultar o cadastro.
export const personColumns: readonly SelectColumn<Option & { document?: string | null; overdue?: boolean }>[] = [
  { label: 'CPF/CNPJ', width: '136px', render: ({ document }) => document },
  { label: 'Nome', width: 'minmax(0, 1fr)', render: ({ label, overdue }) => <>{overdue && <><TableLabel tone="danger">Inadimplente</TableLabel> </>}{label}</> },
];

export const itemColumns: readonly SelectColumn<Option & { code: string | null; unit: string; price: string }>[] = [
  { label: 'Código', width: '76px', wide: true, render: ({ code }) => code },
  { label: 'Descrição', width: 'minmax(0, 1fr)', render: ({ label }) => label },
  { label: 'Un.', width: '40px', wide: true, render: ({ unit }) => unit },
  { label: 'Valor', width: '96px', end: true, render: ({ price }) => formatMoney(price) },
];
