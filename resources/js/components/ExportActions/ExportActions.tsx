import { useId, useState } from 'react';
import Button from '@/components/Button/Button';
import { useDropdownMenu } from '@/hooks/useDropdownMenu';
import { downloadFile } from '@/utils/downloadFile';
import './ExportActions.css';

export type ExportLayout = { label: string; href: string };

// Com mais de um desenho, o botão de PDF abre o menu que sai dele.
function PdfMenu({ layouts, refuse }: { layouts: ExportLayout[]; refuse: () => boolean }) {
  const { host, open, toggle, close, onKeyDown } = useDropdownMenu();
  const id = useId();

  return <div ref={host} className="export-actions__host" data-open={open} onKeyDown={onKeyDown}
    onBlur={(event) => { if (event.relatedTarget && !event.currentTarget.contains(event.relatedTarget)) close(); }}>
    <Button tone="white" size="sm" iconOnly leftIconClass="fa fa-file-pdf-o" title="Exportar em PDF" aria-label="Exportar em PDF"
      aria-haspopup="menu" aria-expanded={open} aria-controls={id} onClick={() => { if (open || !refuse()) toggle(); }} />
    <ul id={id} className="export-actions__menu" role="menu" aria-label="Formato do PDF">
      {layouts.map(({ label, href }) => <li key={label} role="none">
        <a role="menuitem" tabIndex={open ? 0 : -1} href={href} target="_blank" rel="noopener" onClick={close}>{label}</a>
      </li>)}
    </ul>
  </div>;
}

// Botões de exportar de uma listagem: o PDF abre em outra guia, e o CSV baixa direto.
export default function ExportActions({ pdf, csv, fileName, total = 0, limits, tourTarget, onFailure }: {
  // Endereços já resolvidos. Um só abre direto; vários abrem o menu.
  pdf: ExportLayout[];
  csv: string;
  fileName: string;
  // Registros que sairiam no arquivo e o máximo de cada formato.
  total?: number;
  limits?: { pdf: number; csv: number };
  tourTarget?: string;
  onFailure: (message: string) => void;
}) {
  const [downloading, setDownloading] = useState(false);

  function refuse(format: 'pdf' | 'csv') {
    const limit = limits?.[format] ?? Infinity;
    const exceeded = total > limit;
    onFailure(exceeded ? `São ${total.toLocaleString('pt-BR')} registros, e o ${format.toUpperCase()} aceita até ${limit.toLocaleString('pt-BR')}. Filtre um período menor.` : '');
    return exceeded;
  }

  async function downloadCsv() {
    if (refuse('csv')) return;
    setDownloading(true);
    try {
      await downloadFile(csv, fileName);
    } catch (error) {
      onFailure(error instanceof Error ? error.message : 'Não foi possível exportar.');
    } finally {
      setDownloading(false);
    }
  }

  return <div className="export-actions" data-tour={tourTarget}>
    {pdf.length > 1 ? <PdfMenu layouts={pdf} refuse={() => refuse('pdf')} />
      : <Button tone="white" size="sm" iconOnly leftIconClass="fa fa-file-pdf-o" title="Abrir PDF em outra guia" aria-label="Abrir PDF em outra guia"
        onClick={() => { if (!refuse('pdf')) window.open(pdf[0].href, '_blank', 'noopener'); }} />}
    <Button tone="white" size="sm" iconOnly leftIconClass="fa fa-file-excel-o" title="Exportar em CSV" aria-label="Exportar em CSV"
      disabled={downloading} onClick={() => void downloadCsv()} />
  </div>;
}
