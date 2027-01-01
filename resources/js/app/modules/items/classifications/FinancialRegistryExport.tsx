import { useState } from 'react';
import Button from '@/components/Button/Button';
import { downloadFile } from '@/utils/downloadFile';

export default function FinancialRegistryExport({ base, search, onFailure }: {
  base: string; search: string; onFailure: (message: string) => void;
}) {
  const [downloading, setDownloading] = useState(false);
  const query = search ? '?' + new URLSearchParams({ search }) : '';

  async function downloadCsv() {
    setDownloading(true);
    onFailure('');
    try {
      await downloadFile(`${base}/exportar/csv${query}`, `${base.split('/').pop()}.csv`);
    } catch (error) {
      onFailure(error instanceof Error ? error.message : 'Não foi possível exportar.');
    } finally {
      setDownloading(false);
    }
  }

  return <div className="financial-tree__toolbar-actions" data-tour="financial-registry-export">
    <Button tone="white" size="sm" iconOnly leftIconClass="fa fa-file-pdf-o"
      title="Abrir PDF em outra guia" aria-label="Abrir PDF em outra guia"
      onClick={() => window.open(`${base}/exportar/pdf${query}`, '_blank', 'noopener')} />
    <Button tone="white" size="sm" iconOnly leftIconClass="fa fa-file-excel-o"
      title="Exportar em CSV" aria-label="Exportar em CSV"
      disabled={downloading} onClick={() => void downloadCsv()} />
  </div>;
}
