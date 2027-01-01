import { useState } from 'react';
import ExportActions from '@/components/ExportActions/ExportActions';
import NotificationToastLayer from '@/components/NotificationToast/NotificationToastLayer';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { wording, type EntriesPage } from './Entry.types';

export default function EntryExport({ page }: { page: Exclude<EntriesPage, { pending: true }> }) {
  const text = wording[page.direction];
  const resolve = useContextUrl();
  const { url } = useApiPage();
  const [failure, setFailure] = useState('');
  // Exporta o filtro inteiro, e não só a página aberta.
  const params = new URL(url, window.location.origin).searchParams;
  for (const key of ['page', 'per_page', 'parcela', 'encargo']) params.delete(key);
  const address = (layout: string) => resolve(`${text.path}/exportar/${layout}`) + (params.size ? '?' + params : '');

  return <>
    <ExportActions tourTarget="entry-export" csv={address('csv')} fileName={`${text.path.split('/').pop()}.csv`} total={page.rows.total} limits={page.export_limits}
      pdf={[{ label: 'Retrato', href: address('retrato') }, { label: 'Paisagem', href: address('paisagem') }, { label: 'Sintético', href: address('sintetico') }]}
      onFailure={setFailure} />
    {failure && <NotificationToastLayer onClose={() => setFailure('')} notifications={[{
      id: 1, tone: 'error', position: 'top-right', title: 'Não foi possível exportar', text: failure, autoHideDelay: 8000,
    }]} />}
  </>;
}
