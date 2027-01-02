import { useEffect, useState } from 'react';
import Link from '@/components/AppLink/AppLink';
import FactList from '@/components/FactList/FactList';
import FormTable from '@/components/FormTable/FormTable';
import Modal from '@/components/Modal/Modal';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatMoney } from '@/utils/money';
import DueDate from '@/app/modules/finance/shared/DueDate';
import { checksPath, checkTones, isLate, type CheckDetails, type CheckOccurrence } from './Check.types';
import '@/app/modules/finance/entries/Entries.css';

function summary({ from_account: from, to_account: to, operation, reference, reason }: CheckOccurrence) {
  return [from && to ? `De ${from} para ${to}` : to ?? from, operation && `operação ${operation}`, reference && `referência ${reference}`, reason]
    .filter(Boolean).join(', ');
}

// Só informa: as operações ficam no menu Ações da listagem.
export default function CheckDetailsDialog({ id, number, today, onClose }: { id: number; number: string; today: string; onClose: () => void }) {
  const resolve = useContextUrl();
  const { props: { auth } } = useApiPage();
  const [check, setCheck] = useState<CheckDetails>();
  const [failure, setFailure] = useState('');
  useEffect(() => {
    const request = new AbortController();
    apiRequest<CheckDetails>(resolve(`${checksPath}/${id}`), { signal: request.signal })
      .then(setCheck, (error: Error) => { if (!request.signal.aborted) setFailure(error.message); });
    return () => request.abort();
  }, [id, resolve]);

  const side = (link: CheckDetails['links'][number]) => link.direction === 'receivable' ? ['receivables', 'contas-a-receber'] : ['payables', 'contas-a-pagar'];
  return <Modal open bootstrap manageFocus size="large" title={`Cheque ${number}`} onClose={onClose}>
    {failure && <p role="alert" className="formField__error">{failure}</p>}
    {!check && !failure && <p role="status">Carregando...</p>}
    {check && <>
      <FactList facts={[
        ['Situação', <><TableLabel tone={checkTones[check.status]}>{check.status_label}</TableLabel> desde {formatDate(check.status_on)}</>],
        ['Tipo', check.kind_label], ['Titular', check.holder], ['Valor', formatMoney(check.amount)],
        ['Bom para', <DueDate on={check.good_on} late={isLate(check, today)} />], ['Data de cadastro', formatDate(check.registered_on)],
        ['Banco', check.bank], ['Agência', check.branch], ['Conta', check.account_number], ['Conta atual', check.account_name],
        ...check.links.map((link) => {
          const [module, page] = side(link);
          const text = `${link.counterparty}, lançamento ${link.entry_number}`;
          return [link.label, auth.permissions.includes(`account.${module}.view`)
            ? <Link href={resolve(`@/financeiro/${page}?status=all&parcela=${link.installment_id}`)}>{text}</Link> : text] as const;
        }),
      ]} />
      <FormTable label="Histórico do cheque" title="Histórico" columnCount={4} header={<>
        <th scope="col">Data</th><th scope="col">Ocorrência</th><th scope="col">Detalhe</th><th scope="col" className="entry-cell--wide">Registrado por</th>
      </>}>
        {check.occurrences.map((occurrence) => <tr key={occurrence.id}>
          <td className="text-nowrap">{formatDate(occurrence.effective_on)}</td><td>{occurrence.label}</td>
          <td>{summary(occurrence)}</td><td className="entry-cell--wide">{occurrence.user}</td>
        </tr>)}
      </FormTable>
    </>}
  </Modal>;
}
