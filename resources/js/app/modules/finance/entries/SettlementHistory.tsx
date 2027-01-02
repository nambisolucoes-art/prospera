import { Fragment, useState } from 'react';
import Link from '@/components/AppLink/AppLink';
import Button from '@/components/Button/Button';
import CompactButton from '@/components/CompactButton/CompactButton';
import FactList from '@/components/FactList/FactList';
import FormTable from '@/components/FormTable/FormTable';
import MainTableBranch from '@/components/MainTable/MainTableBranch';
import RowToggle from '@/components/RowToggle/RowToggle';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { useMediaQuery } from '@/hooks/useMediaQuery';
import { formatDate, formatTimestamp } from '@/utils/businessDates';
import { formatMoney, toCents } from '@/utils/money';
import ReverseDialog from '@/app/modules/finance/movements/ReverseDialog';
import ConflictReload, { useCurrentEntry } from './ConflictReload';
import SettlementDialog from './SettlementDialog';
import DepositDialog from '@/app/modules/finance/cards/DepositDialog';
import CardReceivables from '@/app/modules/finance/cards/CardReceivables';
import PurchaseCharges from '@/app/modules/finance/corporate/PurchaseCharges';
import { checkText } from './settlementMath';
import { useEntryScope, type EntryDetails, type SettlementDetails } from './Entry.types';

// Baixas do lançamento. Cada linha abre a composição gravada na época.
export default function SettlementHistory({ entry, touched, onSaved }: {
  // Toda operação recarrega a ficha, e o que foi digitado se perderia.
  touched: boolean;
  entry: EntryDetails; onSaved: () => Promise<unknown>;
}) {
  const { text, abilities, writable } = useEntryScope();
  const { props: { auth } } = useApiPage();
  const resolve = useContextUrl();
  // Parcelas e Situação somem nesta largura, e a linha de detalhes acompanha.
  const narrow = useMediaQuery('(max-width: 560px)');
  const canStatement = auth.permissions.includes('account.financial-statements.view') && auth.permissions.includes('account.financial-balances.view');
  const [opened, setOpened] = useState<number[]>([]);
  const [dialog, setDialog] = useState<{ mode: 'reverse' | 'correct'; row: SettlementDetails }>();
  const [depositOpened, setDepositOpened] = useState<number>();
  const current = useCurrentEntry(entry);
  const canReverse = writable && abilities.reverse;
  // Antes de mexer na baixa de uma parcela renegociada, a renegociação precisa ser estornada.
  const free = (row: SettlementDetails) => !row.installments.some(({ installment_id: id }) => entry.installments.some((part) => part.id === id && part.status === 'renegotiated'));
  const toggle = (id: number) => setOpened((current) => current.includes(id) ? current.filter((row) => row !== id) : [...current, id]);

  return <>
    <FormTable label={text.history} title={text.history} columnCount={5} header={<>
      <th scope="col">Data</th><th scope="col" className="entry-cell--wide">Parcelas</th><th scope="col" className="entry-cell--end">Valor</th>
      <th scope="col" className="entry-cell--wide">Situação</th><th scope="col" className="entry-cell--actions">Ações</th>
    </>}>
      {entry.settlements.length === 0 && <tr><td colSpan={narrow ? 3 : 5}>Nenhum {text.settlement} registrado.</td></tr>}
      {entry.settlements.map((row) => {
        const open = opened.includes(row.id);
        const active = !row.reversal;
        // A taxa cobrada pela operadora pertence ao depósito.
        const deposit = row.kind === 'card_clearing';
        // O pagamento do faturamento só é desfeito com o faturamento inteiro.
        const fixed = deposit || row.kind === 'card_bill_payment';
        return <Fragment key={row.id}>
          <tr className={`${active ? '' : 'entry-row--reversed'} ${open ? 'entry-row--open' : ''}`.trim() || undefined}>
            <td><div className="row-toggle__cell"><RowToggle expanded={open} label={`detalhes da operação ${row.number}`} onToggle={() => toggle(row.id)} />
              <div>{formatDate(row.effective_on)}{narrow && !active && <small className="entry-marks">Estornado</small>}</div></div></td>
            <td className="entry-cell--wide">{row.installments.map(({ sequence }) => sequence).join(', ')}</td>
            <td className="entry-cell--end">{formatMoney(row.total)}</td>
            <td className="entry-cell--wide">{active ? <TableLabel tone="success">Registrado</TableLabel> : <TableLabel tone="danger">Estornado</TableLabel>}</td>
            <td className="entry-cell--actions"><div className="business-list__actions">
              {canReverse && free(row) && active && !fixed && abilities.settle && <Button tone="primary" iconOnly
                leftIconClass="fa fa-pencil" disabled={touched} title={touched ? 'Salve as alterações antes.' : 'Corrigir'} aria-haspopup="dialog" aria-label={`Corrigir operação ${row.number}`}
                onClick={() => setDialog({ mode: 'correct', row })} />}
              {canReverse && free(row) && active && !fixed && <Button tone="danger" iconOnly leftIconClass="fa fa-undo" disabled={touched} title={touched ? 'Salve as alterações antes.' : 'Estornar'}
                aria-haspopup="dialog" aria-label={`Estornar operação ${row.number}`} onClick={() => setDialog({ mode: 'reverse', row })} />}
            </div></td>
          </tr>
          <MainTableBranch columnCount={narrow ? 3 : 5} rowKey={() => row.id} renderCells={() => null} branch={open ? { rows: [], footer: <div className="entry-details">
            <FactList blocks facts={[
              ['Operação', `${row.number}${row.replaces ? `, substitui a ${row.replaces}` : ''}${row.replaced_by ? `, substituída pela ${row.replaced_by}` : ''}`],
              ['Registrado por', `${row.user}, ${formatTimestamp(row.registered_at)}`],
              ['Observações', row.notes],
              ['Estornado por', row.reversal && `${row.reversal.by}, ${formatTimestamp(row.reversal.at)}, operação ${row.reversal.number}`],
              ['Motivo do estorno', row.reversal?.reason],
            ]} />
            <div className="entry-details__tables">
              {row.installments.length > 0 && <InstallmentParts parts={row.installments} />}
              <FormTable label="Formas" title="Formas" columnCount={3} header={<>
                <th scope="col">Forma</th><th scope="col">Conta, cartão ou cheque</th><th scope="col" className="entry-cell--end">Valor</th></>}>
                {row.payments.map((payment) => <tr key={payment.id}>
                  <td>{payment.method}{payment.reference && <small className="entry-marks">{payment.card || payment.purchase ? 'Recibo' : 'Referência'} {payment.reference}</small>}</td>
                  <td>{payment.card ? `${payment.card.terminal}, ${payment.card.installments > 1 ? `${payment.card.installments}x` : payment.card.modality === 'credit' ? 'à vista' : 'débito'}`
                    : payment.purchase ? `${payment.purchase.card}, ${payment.purchase.installments}x`
                      : payment.check ? <>{checkText(payment.check)}<small className="entry-marks">Bom para {formatDate(payment.check.good_on)}{active && `, ${payment.check.status_label.toLowerCase()}`}</small></>
                        : payment.account}</td>
                  <td className="entry-cell--end">{formatMoney(payment.amount)}</td></tr>)}
              </FormTable>
              {row.movements.length > 0 && <FormTable label="Movimentos" title="Movimentos" columnCount={2} header={<>
                <th scope="col">Conta financeira</th><th scope="col" className="entry-cell--end">Valor</th></>}>
                {row.movements.map((movement) => <tr key={movement.id}><td>{canStatement ? <Link
                  href={resolve(`@/financeiro/extrato?account=${movement.financial_account_id}&from=${row.effective_on}&to=${row.effective_on}`)} title="Ver no extrato">{movement.account}</Link> : movement.account}</td>
                  <td className="entry-cell--end">{formatMoney(movement.amount)}</td></tr>)}
              </FormTable>}
            </div>
            {deposit && auth.permissions.includes('account.card-receivables.view') && <div className="entry-links"><CompactButton icon="fa-info" aria-haspopup="dialog" disabled={touched} title={touched ? 'Salve as alterações antes.' : undefined}
              onClick={() => setDepositOpened(row.operation_id)}>Ver depósito da operadora</CompactButton></div>}
            {row.payments.map(({ id, card }) => card && <CardReceivables key={id} sale={card} writable={writable && active && !touched} onSaved={onSaved} />)}
            {row.payments.map(({ id, purchase }) => purchase && <PurchaseCharges key={id} purchase={purchase} writable={writable && active && !touched} onSaved={onSaved} />)}
          </div> } : undefined} />
        </Fragment>;
      })}
    </FormTable>
    {entry.billing && entry.status !== 'canceled' && <p className="formField__hint">O pagamento do faturamento é desfeito em Cartões a pagar, em Ações, Desfazer faturamento.</p>}
    {touched && canReverse && entry.settlements.some(({ kind }) => kind !== 'card_bill_payment') && <p className="formField__hint">Salve as alterações para corrigir ou estornar.</p>}
    {depositOpened && <DepositDialog operation={depositOpened} onClose={() => setDepositOpened(undefined)} />}
    {dialog?.mode === 'correct' && <SettlementDialog details={entry} replaces={dialog.row}
      onClose={() => setDialog(undefined)} onSaved={onSaved} />}
    {dialog?.mode === 'reverse' && <ReverseDialog title="Estornar baixa" version={current.entry.version}
      conflict={(form) => <ConflictReload form={form} onReload={current.reload} />}
      action={`${text.path}/${entry.id}/baixas/${dialog.row.operation_id}/estornar`} onClose={() => setDialog(undefined)}
      onSaved={async () => { await onSaved(); setDialog(undefined); }} />}
  </>;
}

// Quanto a baixa quitou de cada parcela. Encargos só viram coluna quando existem.
function InstallmentParts({ parts }: { parts: SettlementDetails['installments'] }) {
  const charges = ([['discount', 'Desconto'], ['interest', 'Juros'], ['fine', 'Multa']] as const).filter(([key]) => parts.some((part) => toCents(part[key]) > 0));
  return <FormTable label="Parcelas da operação" title="Parcelas" columnCount={2 + charges.length} header={<>
    <th scope="col">Parcela</th><th scope="col" className="entry-cell--end">Principal</th>
    {charges.map(([key, label]) => <th key={key} scope="col" className="entry-cell--end">{label}</th>)}</>}>
    {parts.map((part) => <tr key={part.installment_id}><td>{part.sequence}</td><td className="entry-cell--end">{formatMoney(part.principal)}</td>
      {charges.map(([key]) => <td key={key} className="entry-cell--end">{formatMoney(part[key])}</td>)}</tr>)}
  </FormTable>;
}
