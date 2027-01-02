import Link from '@/components/AppLink/AppLink';
import MainTable, { type PageSummary } from '@/components/MainTable/MainTable';
import MainTableSearch from '@/components/MainTable/MainTableSearch';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import Overview, { percentOf } from '@/components/Overview/Overview';
import SelectControl from '@/components/SelectControl/SelectControl';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import { formatDate } from '@/utils/businessDates';
import { formatBytes } from '@/utils/formatBytes';
import './Storage.css';

type Usage = { nature: string; label: string; files: number; bytes: number };
type StoredFile = {
  key: string; nature: string; nature_label: string; name: string; bytes: number; company: string | null; author: string | null;
  created_at: string; entry: { number: number; direction: 'receivable' | 'payable'; installment_id: number } | null;
};

const entries = { receivable: ['receivables', 'contas-a-receber'], payable: ['payables', 'contas-a-pagar'] } as const;

function EntryLink({ entry }: { entry: NonNullable<StoredFile['entry']> }) {
  const { props: { auth } } = useApiPage();
  const resolve = useContextUrl();
  const [module, page] = entries[entry.direction];
  const text = `Lançamento ${entry.number}`;
  return auth.permissions.includes(`account.${module}.view`)
    ? <Link href={resolve(`@/financeiro/${page}?status=all&parcela=${entry.installment_id}`)}>{text}</Link> : <>{text}</>;
}

export default function StorageUsage({ rows, usage, filters }: {
  rows: PageSummary & { data: StoredFile[] };
  usage: Usage[];
  filters: Record<'search' | 'nature' | 'sort', string>;
}) {
  const { query, setQuery, submit, apply } = useMainTableFilters('@/sistema/consumo', filters.search);
  const bytes = usage.reduce((total, row) => total + row.bytes, 0);
  const files = usage.reduce((total, row) => total + row.files, 0);
  const lost = usage.find(({ nature }) => nature === 'unregistered');

  return <ModuleLayout tenant title="Consumo" records="list">
    <MainTable label="Arquivos" preferenceKey="storage-files" page={rows} rows={rows.data} rowKey={(row) => row.key}
      empty="Nenhum arquivo encontrado."
      overview={<Overview preferenceKey="storage" cards={[
        { title: 'Espaço ocupado', value: formatBytes(bytes), iconClass: 'md md-storage', tone: 'info' },
        { title: files === 1 ? 'Arquivo' : 'Arquivos', value: files.toLocaleString('pt-BR'), iconClass: 'md md-content-copy', tone: 'success' },
        { title: 'Sem registro', value: formatBytes(lost?.bytes ?? 0), iconClass: 'md md-help', tone: 'warning' },
      ]}>
        {bytes > 0 && <div className="storage-usage" data-tour="storage-usage">
          <div className="storage-usage__bar" aria-hidden="true">
            {usage.map((row) => <i key={row.nature} data-nature={row.nature} title={row.label} style={{ width: `${percentOf(row.bytes, bytes)}%` }} />)}
          </div>
          <ul aria-label="Espaço por natureza">
            {usage.map((row) => <li key={row.nature}><i data-nature={row.nature} aria-hidden="true" />{row.label} <b>{formatBytes(row.bytes)}</b></li>)}
          </ul>
        </div>}
      </Overview>}
      filters={<>
        <MainTableSearch label="Buscar arquivos" placeholder="Nome do arquivo" value={query} onChange={setQuery} onSubmit={submit} maxLength={120} />
        <SelectControl id="storage-nature" label="Natureza" value={filters.nature} onChange={(nature) => apply({ nature })} options={[
          { value: '', label: 'Todas as naturezas' },
          ...usage.filter(({ nature }) => nature !== 'unregistered').map(({ nature, label }) => ({ value: nature, label })),
        ]} />
        <SelectControl id="storage-sort" label="Ordem" value={filters.sort} onChange={(sort) => apply({ sort })} options={[
          { value: '', label: 'Maiores primeiro' }, { value: 'recent', label: 'Mais recentes' }, { value: 'name', label: 'Nome' },
        ]} />
      </>}
      columns={[
        { id: 'name', label: 'Arquivo', width: 300, compact: true, compactWidth: 150, render: (row) => <>
          <span title={row.name}>{row.name}</span><small className="compact-note">{row.nature_label}</small></> },
        { id: 'nature', label: 'Natureza', width: 180, hideBelow: 560, render: (row) => row.nature_label },
        { id: 'entry', label: 'Registro', width: 140, hideBelow: 760, render: (row) => row.entry && <EntryLink entry={row.entry} /> },
        { id: 'company', label: 'Empresa', width: 180, hideBelow: 1000, render: (row) => <span title={row.company ?? undefined}>{row.company}</span> },
        { id: 'author', label: 'Enviado por', width: 150, optional: true, render: (row) => row.author },
        { id: 'created_at', label: 'Enviado em', width: 110, hideBelow: 700, fixed: true, render: (row) => formatDate(row.created_at) },
        { id: 'bytes', label: 'Tamanho', width: 100, compact: true, compactWidth: 84, fixed: true, render: (row) => formatBytes(row.bytes) },
      ]} />
  </ModuleLayout>;
}
