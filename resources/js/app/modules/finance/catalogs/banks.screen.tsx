import { Field } from '@/components/MainForm/FormFields';
import FinancialCatalog, { type CatalogPage, type CatalogRow } from './FinancialCatalog';

type Bank = CatalogRow & { account_id: number | null; code: string | null; short_name: string | null };

export default function Banks(page: CatalogPage<Bank>) {
  return <FinancialCatalog page={page} title="Bancos" singular="banco" tour="banks" path="@/financeiro/bancos"
    searchPlaceholder="Buscar por nome ou código" locked={(row) => row.account_id === null} columns={[
      { id: 'code', label: 'Código', width: 90, render: (row) => row.code ?? '' },
      { id: 'name', label: 'Nome', width: 420, compact: true, render: (row) => <>
        <span title={row.name}>{row.name}</span>
        {row.code && <small className="compact-note">{row.code}</small>}
      </> },
      { id: 'origin', label: 'Origem', width: 150, render: (row) => row.account_id === null ? 'Banco Central' : 'Cadastrado por você' },
    ]} fields={(errors, entry) => <>
      <Field label="Nome" name="name" required maxLength={160} defaultValue={entry?.name} error={errors.name} />
      <Field label="Código" name="code" compact inputMode="numeric" maxLength={3} defaultValue={entry?.code ?? ''}
        error={errors.code} info="Três números, com os zeros à esquerda. Deixe vazio se a instituição não tiver código." />
    </>} />;
}
