import { useEffect, useState } from 'react';
import Link from '@/components/AppLink/AppLink';
import Button from '@/components/Button/Button';
import FactList from '@/components/FactList/FactList';
import FormTable from '@/components/FormTable/FormTable';
import Modal from '@/components/Modal/Modal';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatMoney, toCents } from '@/utils/money';
import ReverseDialog from '@/app/modules/finance/movements/ReverseDialog';
import { receivableName, receivableStatuses, receivablesPath, type ReceivableAbilities, type ReceivableDetailsData } from './CardClearing.types';

// Um repasse: de qual venda veio, quanto falta e quais depósitos já o compensaram.
export default function ReceivableDialog({ id, abilities, writable, onDeposit, onClear, onClose, onSaved }: {
  id: number; abilities: ReceivableAbilities; writable: boolean; onDeposit: (operation: number) => void; onClear: () => void;
  onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const resolve = useContextUrl();
  const { props: { auth } } = useApiPage();
  const [row, setRow] = useState<ReceivableDetailsData>();
  const [failure, setFailure] = useState('');
  const [undoing, setUndoing] = useState(false);
  useEffect(() => {
    const request = new AbortController();
    apiRequest<ReceivableDetailsData>(resolve(`${receivablesPath}/${id}`), { signal: request.signal })
      .then(setRow, (error: Error) => { if (!request.signal.aborted) setFailure(error.message); });
    return () => request.abort();
  }, [id, resolve]);

  if (undoing && row) return <ReverseDialog title="Estornar carga inicial" action={`${receivablesPath}/cargas/${row.opening_operation_id}/estornar`}
    onClose={() => setUndoing(false)} onSaved={async () => { await onSaved(); onClose(); }}>
    <p>Todos os repasses carregados junto com este saem da agenda e do saldo da maquineta.</p>
  </ReverseDialog>;

  const open = row && toCents(row.open) > 0;
  const [label, tone] = row ? receivableStatuses[row.status] : ['', ''];
  return <Modal open bootstrap manageFocus size="large" title={row ? `Repasse de ${receivableName(row)}` : 'Repasse'} onClose={onClose}
    footer={<><Button tone="white" onClick={onClose}>Fechar</Button>
      {row?.opening_operation_id && row.status !== 'reversed' && writable && abilities.import && <Button tone="danger" onClick={() => setUndoing(true)}>Estornar carga</Button>}
      {open && writable && abilities.clear && <Button tone="success" onClick={onClear}>Compensar</Button>}</>}>
    {failure && <p role="alert" className="formField__error">{failure}</p>}
    {!row && !failure && <p role="status">Carregando...</p>}
    {row && <>
      <FactList facts={[
        ['Situação', <TableLabel tone={row.overdue ? 'danger' : tone}>{row.overdue ? 'Atrasado' : label}</TableLabel>],
        ['Previsto para', formatDate(row.due_on)],
        ['Origem', row.entry ? auth.permissions.includes('account.receivables.view')
          ? <Link href={resolve(`@/financeiro/contas-a-receber?status=all&parcela=${row.entry.installment_id}`)}>Conta a receber, lançamento {row.entry.number}</Link>
          : `Lançamento ${row.entry.number}` : 'Carga inicial, anterior ao sistema'],
        ['Venda', `${formatDate(row.sold_on)}, ${row.sale.modality_label}, maquineta ${row.terminal}${row.receipt ? `, recibo ${row.receipt}` : ''}`],
        ['Operadora', row.operator], ['Conta de depósito', row.settlement_account],
        ['Valor', formatMoney(row.gross)], ['Taxa prevista', formatMoney(row.fee)], ['Taxa já cobrada', toCents(row.charged) > 0 && formatMoney(row.charged)],
        ['Cancelado na operadora', toCents(row.cancelled) > 0 && formatMoney(row.cancelled)],
        ['Falta receber', open && formatMoney(row.open)],
      ]} />
      <FormTable label="Depósitos deste repasse" title="Depósitos" columnCount={5} header={<>
        <th scope="col">Data</th><th scope="col" className="entry-cell--wide">Conta</th><th scope="col" className="entry-cell--end">Líquido</th>
        <th scope="col" className="entry-cell--wide">Situação</th><th scope="col" className="entry-cell--actions">Ações</th>
      </>}>
        {row.clearings.length === 0 && <tr><td colSpan={5}>Nenhum depósito registrado.</td></tr>}
        {row.clearings.map((clearing) => <tr key={clearing.operation_id} className={clearing.reversed_by ? 'entry-row--reversed' : undefined}>
          <td className="text-nowrap">{formatDate(clearing.date)}</td><td className="entry-cell--wide">{clearing.account}</td>
          <td className="entry-cell--end">{formatMoney(clearing.net)}</td>
          <td className="entry-cell--wide">{clearing.reversed_by ? <TableLabel tone="danger">Estornado</TableLabel>
            : clearing.nature ? <>{clearing.nature}, ficaram {formatMoney(clearing.pending)}</> : <TableLabel tone="success">Registrado</TableLabel>}</td>
          <td className="entry-cell--actions"><div className="business-list__actions"><Button tone="primary" iconOnly leftIconClass="fa fa-info" title="Ver depósito"
            aria-label={`Ver depósito ${clearing.number}`} onClick={() => onDeposit(clearing.operation_id)} /></div></td>
        </tr>)}
      </FormTable>
    </>}
  </Modal>;
}
