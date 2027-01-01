import { useRef, useState, type ReactNode } from 'react';
import Link from '@/components/AppLink/AppLink';
import CompactButton from '@/components/CompactButton/CompactButton';
import FactList from '@/components/FactList/FactList';
import FormTable from '@/components/FormTable/FormTable';
import MainForm, { MainFormActions } from '@/components/MainForm/MainForm';
import { Field } from '@/components/MainForm/FormFields';
import TableLabel from '@/components/TableLabel/TableLabel';
import Modal from '@/components/Modal/Modal';
import CollapsePanel from '@/components/CollapsePanel/CollapsePanel';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { useSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import { formatDate, formatTimestamp } from '@/utils/businessDates';
import { formatMoney, toCents } from '@/utils/money';
import { useEntryScope, type EntryDetails, type Renegotiation } from './Entry.types';

// Renegociações em que o título entrou como original ou como gerado, da mais nova para a mais antiga.
// Com a parcela, só as que a encerraram.
export function dealsOf(entry: EntryDetails, role?: 'renegotiated' | 'generated', installment?: number) {
  return entry.renegotiations.filter(({ original, generated, installments }) => (role !== 'generated' && original.id === entry.id
    && (installment === undefined || installments.some(({ installment_id: id }) => id === installment)))
    || (role !== 'renegotiated' && generated.id === entry.id)).reverse();
}

function UndoForm({ deal, onSaved, onCancel }: { deal: Renegotiation; onSaved: () => Promise<void>; onCancel: () => void }) {
  const { text } = useEntryScope();
  const submission = useSubmissionKey();
  return <MainForm action={`${text.path}/${deal.original.id}/renegociacao/${deal.id}/estornar`} options={{ afterSave: onSaved }}>
    {({ errors, processing }) => <>
      <p>O lançamento {deal.generated.number} será cancelado, e {formatMoney(deal.carried)} voltam a ficar em aberto no lançamento {deal.original.number}.</p>
      <input type="hidden" name="version" value={deal.original.version} />
      <input type="hidden" name="submission_key" value={submission} />
      <Field label="Motivo do estorno" name="reason" required autoFocus maxLength={500} error={errors.reason} />
      <MainFormActions inline processing={processing} onCancel={onCancel} tone="danger" submit="Estornar renegociação" />
    </>}
  </MainForm>;
}

// O acordo, a composição do novo título e o caminho até os dois lançamentos.
export default function RenegotiationDetails({ entry, role, installment, undoing: starting = false, onSaved, onClose }: {
  entry: EntryDetails; role?: 'renegotiated' | 'generated'; installment?: number; undoing?: boolean; onSaved: () => Promise<unknown>; onClose: () => void;
}) {
  const { text, abilities, writable } = useEntryScope();
  const resolve = useContextUrl();
  const { url } = useApiPage();
  const deals = dealsOf(entry, role, installment);
  const standing = deals.find(({ undone }) => !undone);
  const [undoing, setUndoing] = useState(starting && standing && !standing.impediment ? standing.id : undefined);
  // Desistir do estorno devolve o foco ao botão que o abriu.
  const area = useRef<HTMLDivElement>(null);
  const giveUp = () => {
    setUndoing(undefined);
    requestAnimationFrame(() => area.current?.querySelector<HTMLElement>('.entry-links button')?.focus());
  };
  // Abrir o outro lançamento mantém os filtros da listagem por trás.
  const listed = (installment: number) => {
    const query = new URLSearchParams(url.split('?')[1]);
    query.set('parcela', String(installment));
    return resolve(`${text.path}?${query}`);
  };
  const title = (row: Renegotiation['original'], installment = row.installment_id) => <Link href={listed(installment)} title="Abrir o lançamento"
    onClick={onClose}>{row.number}</Link>;
  const plus = (value: string) => toCents(value) > 0 && `+ ${formatMoney(value)}`;
  const rate = (percent: string | null) => percent ? ` (${percent.replace('.', ',')}%)` : '';

  if (!deals.length) return <p>Não há mais registro valendo. Atualize a listagem.</p>;
  const block = (deal: Renegotiation) => <div key={deal.id} className="entry-event__block">
      {deal.undone && deals.length > 1 && <p><TableLabel tone="danger">Estornada</TableLabel></p>}
      <FactList facts={[
        ['Título original', title(deal.original, deal.installments[0]?.installment_id)], ['Novo título', title(deal.generated)], ['Data', formatDate(deal.on)], ['Motivo', deal.reason],
        ['Registrado por', `${deal.user}, ${formatTimestamp(deal.at)}`],
        [`Já ${text.paid.toLowerCase()} no original`, formatMoney(deal.settled)], ['Abatido ou descontado', plus(deal.reduced) && formatMoney(deal.reduced)], ['Saldo transferido', formatMoney(deal.carried)],
        ['Correção', plus(deal.correction) && plus(deal.correction) + rate(deal.correction_percent)], ['Juros', plus(deal.interest)], ['Multa', plus(deal.fine)],
        ['Desconto', toCents(deal.discount) > 0 && `- ${formatMoney(deal.discount)}${rate(deal.discount_percent)}`], ['Novos itens', plus(deal.items)],
        ['Total do novo título', <strong key="total">{formatMoney(deal.total)}</strong>],
        ['Estornada por', deal.undone && `${deal.undone.by ?? ''}, ${formatTimestamp(deal.undone.at)}`], ['Motivo do estorno', deal.undone?.reason],
      ]} />
      <FormTable label={`Parcelas encerradas no lançamento ${deal.original.number}`} title="Parcelas renegociadas" striped columnCount={4} header={<>
        <th scope="col">Vencimento</th><th scope="col" className="form-table__wide form-table__amount">Valor</th><th scope="col" className="form-table__amount">{text.paid}</th>
        <th scope="col" className="form-table__amount">Transferido</th></>}>
        {deal.installments.map((row) => <tr key={row.id}><td>{formatDate(row.due_on)}<small className="entry-marks">Parcela {row.sequence}</small></td>
          <td className="form-table__wide form-table__amount">{formatMoney(row.amount)}</td><td className="form-table__amount">{formatMoney(row.settled)}{toCents(row.reduced) > 0 && <small className="entry-marks">Abatido {formatMoney(row.reduced)}</small>}</td><td className="form-table__amount">{formatMoney(row.carried)}</td></tr>)}
      </FormTable>
      {writable && abilities.reschedule && !deal.undone && (deal.impediment ? <p className="formField__hint">Para estornar: {deal.impediment}</p>
        : undoing === deal.id ? <UndoForm deal={deal} onCancel={giveUp} onSaved={async () => { await onSaved(); onClose(); }} />
          : <p className="entry-links"><CompactButton icon="fa-undo" onClick={() => setUndoing(deal.id)}>Estornar renegociação</CompactButton></p>)}
    </div>;
  // A mais nova fica aberta. As demais recolhem, e muitas rolam por dentro da janela.
  const scrolled = (many: boolean, content: ReactNode) => many ? <div className="entry-deals__scroll">{content}</div> : content;
  const older = deals.filter((deal) => deal !== (standing ?? deals[0]));

  return <div ref={area} className="entry-deals">
    {block(standing ?? deals[0])}
    {older.length > 0 && scrolled(older.length > 5, older.map((deal) => <CollapsePanel key={deal.id} title={`Renegociação de ${formatDate(deal.on)}`}
      summary={<small>{formatMoney(deal.total)}{deal.undone && ', estornada'}</small>}><div className="entry-panel">{block(deal)}</div></CollapsePanel>))}
    {entry.renegotiations.length > deals.length && scrolled(entry.renegotiations.length > 5, <FormTable label="Todas as renegociações desta dívida" title="Todas as renegociações desta dívida" striped columnCount={4} header={<>
      <th scope="col">Data</th><th scope="col" className="entry-cell--number">Original</th><th scope="col" className="entry-cell--number">Novo</th><th scope="col" className="form-table__amount">Total</th></>}>
      {entry.renegotiations.map((deal) => <tr key={deal.id}><td>{formatDate(deal.on)}{deal.undone && <small className="entry-marks">Estornada</small>}</td>
        <td>{title(deal.original, deal.installments[0]?.installment_id)}</td><td>{title(deal.generated)}</td><td className="form-table__amount">{formatMoney(deal.total)}</td></tr>)}
    </FormTable>)}
  </div>;
}

export function RenegotiationDialog({ entry, onSaved, onClose }: { entry: EntryDetails; onSaved: () => Promise<unknown>; onClose: () => void }) {
  return <Modal open bootstrap manageFocus title="Informações da renegociação" onClose={onClose}>
    <RenegotiationDetails entry={entry} onSaved={onSaved} onClose={onClose} />
  </Modal>;
}
