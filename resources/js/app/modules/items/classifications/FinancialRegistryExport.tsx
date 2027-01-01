import ExportActions from '@/components/ExportActions/ExportActions';

export default function FinancialRegistryExport({ base, search, onFailure }: {
  base: string; search: string; onFailure: (message: string) => void;
}) {
  const query = search ? '?' + new URLSearchParams({ search }) : '';

  return <ExportActions tourTarget="financial-registry-export" pdf={[{ label: 'PDF', href: `${base}/exportar/pdf${query}` }]}
    csv={`${base}/exportar/csv${query}`} fileName={`${base.split('/').pop()}.csv`} onFailure={onFailure} />;
}
