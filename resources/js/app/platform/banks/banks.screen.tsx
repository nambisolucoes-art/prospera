import { useState } from 'react';
import Button from '@/components/Button/Button';
import { Field } from '@/components/MainForm/FormFields';
import MainForm, { MainFormActions } from '@/components/MainForm/MainForm';
import MainTable, { type PageSummary } from '@/components/MainTable/MainTable';
import MainTableSearch from '@/components/MainTable/MainTableSearch';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import Modal from '@/components/Modal/Modal';
import SelectControl from '@/components/SelectControl/SelectControl';
import StatusLabel from '@/components/StatusLabel/StatusLabel';
import { useApiPage } from '@/hooks/useApiPage';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import { formatTimestamp } from '@/utils/businessDates';

type Bank = { id: number; code: string | null; ispb: string; name: string; short_name: string | null; active: boolean };

// Catálogo oficial que todas as contas usam. A plataforma só atualiza a lista; bancos próprios são de cada conta.
export default function PlatformBanks({ rows, filters, synchronized_at: synchronizedAt, can_sync: canSync }: {
  rows: PageSummary & { data: Bank[] }; filters: { search: string; status: string }; synchronized_at: string | null; can_sync: boolean;
}) {
  const { navigate, url } = useApiPage();
  const { query, setQuery, submit, apply } = useMainTableFilters('/saas/bancos', filters.search);
  const [updating, setUpdating] = useState(false);

  return <ModuleLayout title="Bancos" records="list">
    <MainTable label="Catálogo de bancos" preferenceKey="platform-banks" page={rows} rows={rows.data} rowKey={(row) => row.id}
      totalNote={synchronizedAt ? `| Atualização: ${formatTimestamp(synchronizedAt)}` : undefined}
      empty={filters.search || filters.status ? 'Nenhum banco encontrado.' : 'Atualize a lista para incluir os bancos.'}
      toolbarActions={canSync && <Button size="sm" tone="inverse" leftIconClass="fa fa-refresh" aria-haspopup="dialog" onClick={() => setUpdating(true)}>Atualizar lista</Button>}
      filters={<>
        <MainTableSearch label="Buscar em Bancos" placeholder="Buscar por nome, código ou ISPB" value={query} onChange={setQuery} onSubmit={submit} maxLength={120} />
        <SelectControl id="platform-banks-status" label="Situação" value={filters.status} onChange={(status) => apply({ status })} options={[
          { value: '', label: 'Todas as situações' }, { value: 'active', label: 'Na lista' }, { value: 'inactive', label: 'Fora da lista' },
        ]} />
      </>}
      columns={[
        { id: 'code', label: 'Código', width: 90, compact: true, render: (row) => row.code ?? '' },
        { id: 'name', label: 'Nome', width: 420, compact: true, render: (row) => <span title={row.name}>{row.name}</span> },
        { id: 'ispb', label: 'ISPB', width: 110, render: (row) => row.ispb },
        { id: 'status', label: 'Situação', width: 120, compact: true, render: (row) => <StatusLabel active={row.active} masculine /> },
      ]} />
    {updating && <Modal open bootstrap manageFocus form title="Atualizar lista de bancos" onClose={() => setUpdating(false)}>
      <MainForm action="/saas/bancos" options={{ afterSave: async () => { setUpdating(false); await navigate(url, { preserveScroll: true }); } }}>
        {({ errors, processing }) => <>
          <p>Use o <a href="https://www.bcb.gov.br/content/estabilidadefinanceira/str1/ParticipantesSTR.csv" target="_blank" rel="noreferrer">CSV de
            participantes do STR</a>, publicado pelo Banco Central. Quem saiu da lista fica fora dos novos cadastros e continua
            nas contas que já o usam.</p>
          <Field label="Arquivo" type="file" name="file" accept=".csv,text/csv" required error={errors.file ?? errors._form} />
          <MainFormActions inline processing={processing} onCancel={() => setUpdating(false)} submit="Atualizar" />
        </>}
      </MainForm>
    </Modal>}
  </ModuleLayout>;
}
