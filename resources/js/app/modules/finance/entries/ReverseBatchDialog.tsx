import { useEffect, useId, useState } from 'react';
import BusyRegion from '@/components/BusyRegion/BusyRegion';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import FormTable from '@/components/FormTable/FormTable';
import Modal from '@/components/Modal/Modal';
import { useContextUrl } from '@/hooks/useContextUrl';
import { useMediaQuery } from '@/hooks/useMediaQuery';
import { apiRequest } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatCents, formatMoney, toCents } from '@/utils/money';
import ReverseDialog from '@/app/modules/finance/movements/ReverseDialog';
import { useEntryScope, type BatchSettlement } from './Entry.types';
import './Entries.css';

const list = (sequences: number[], count: number) => `${sequences.length === 1 ? 'parcela' : 'parcelas'} ${sequences.map((sequence) => `${sequence}/${count}`).join(', ')}`;

// Estorno das baixas das parcelas marcadas. A que cobre outra parcela não vem marcada: incluir é escolha de quem estorna.
export default function ReverseBatchDialog({ installments, onClose, onSaved }: {
  installments: number[]; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const id = useId();
  const { text } = useEntryScope();
  // As duas colunas do meio saem na tela estreita, e o rodapé não pode contar com elas.
  const columnCount = useMediaQuery('(max-width: 1099px)') ? 3 : 5;
  const url = useContextUrl()(`${text.path}/lote/estorno?parcelas=${installments.join(',')}`);
  const [rows, setRows] = useState<BatchSettlement[]>();
  const [marked, setMarked] = useState<number[]>([]);
  const [failure, setFailure] = useState('');
  useEffect(() => {
    const request = new AbortController();
    apiRequest<{ rows: BatchSettlement[] }>(url, { signal: request.signal }).then((loaded) => {
      setRows(loaded.rows);
      setMarked(loaded.rows.filter(({ block, others }) => block === null && !others.length).map(({ operation_id }) => operation_id));
    }).catch(() => { if (!request.signal.aborted) setFailure('Não foi possível carregar. Feche e tente de novo.'); });
    return () => request.abort();
  }, [url]);

  if (!rows) return <Modal open bootstrap manageFocus size="large" title="Estornar baixas" onClose={onClose}>
    {failure ? <p role="alert" className="formField__error">{failure}</p> : <BusyRegion busy label="Carregando baixas" />}</Modal>;

  // A ordem enviada é a das linhas marcadas: o erro do servidor volta pela posição.
  const chosen = rows.filter(({ operation_id: operation }) => marked.includes(operation));
  const total = chosen.reduce((sum, row) => sum + toCents(row.total), 0);
  return <ReverseDialog size="large" title="Estornar baixas" action={`${text.path}/lote/estorno`}
    submit={chosen.length === 1 ? 'Estornar 1 baixa' : `Estornar ${chosen.length} baixas`} submitDisabled={!chosen.length} onClose={onClose}
    onSaved={async () => { await onSaved(); onClose(); }}>
    {(errors) => <>
      <p className="entry-dialog__subject">Cada baixa é estornada na data original dela. Os títulos voltam a ficar em aberto.</p>
      <FormTable label="Baixas que serão estornadas" title="Baixas que serão estornadas" striped columnCount={columnCount}
        footer={<div className="form-table__totals"><span>{chosen.length} de {rows.length}</span><span>Total: {formatCents(total)}</span></div>} header={<>
          <th scope="col" className="form-table__selection"><ChoiceControl type="checkbox" tone="primary" single id={id} aria-label="Selecionar todas as baixas"
            disabled={rows.every(({ block }) => block !== null)} checked={chosen.length > 0 && chosen.length === rows.filter(({ block }) => block === null).length}
            onChange={(on) => setMarked(on ? rows.filter(({ block }) => block === null).map(({ operation_id }) => operation_id) : [])} /></th>
          <th scope="col">Lançamento</th><th scope="col" className="form-table__wide form-table__short">Data da baixa</th>
          <th scope="col" className="form-table__wide">Formas</th><th scope="col" className="form-table__amount">Valor</th></>}>
        {rows.map((row) => {
          const error = row.block ?? errors[`operations.${chosen.indexOf(row)}`];
          return <tr key={row.operation_id} data-invalid={Boolean(error) || undefined}>
            <td className="form-table__selection"><ChoiceControl type="checkbox" tone="primary" single id={id + row.operation_id} disabled={row.block !== null}
              aria-label={`Estornar a baixa ${row.number} de ${row.counterparty}`} checked={marked.includes(row.operation_id)}
              onChange={(on) => setMarked(on ? [...marked, row.operation_id] : marked.filter((operation) => operation !== row.operation_id))} /></td>
            <td>{row.entry_number}, {row.title}<small className="entry-marks">{row.counterparty}, {list(row.sequences, row.count)}</small>
              <small className="form-table__narrow entry-marks">{formatDate(row.effective_on)}, {row.methods}</small>
              {row.others.length > 0 && <span className="settlement-others">Também estorna a {list(row.others, row.count)}, que você não selecionou.</span>}
              {error && <span role="alert" className="formField__error">{error}</span>}</td>
            <td className="form-table__wide form-table__short">{formatDate(row.effective_on)}</td><td className="form-table__wide">{row.methods}</td>
            <td className="form-table__amount">{formatMoney(row.total)}</td></tr>;
        })}
        {!rows.length && <tr><td colSpan={columnCount}>Nenhuma baixa em vigor nas parcelas selecionadas.</td></tr>}
      </FormTable>
      {chosen.map(({ operation_id: operation }) => <input key={operation} type="hidden" name="operations[]" value={operation} />)}
      {errors.operations && <p role="alert" className="formField__error">{errors.operations}</p>}
    </>}
  </ReverseDialog>;
}
