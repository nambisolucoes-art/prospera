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
import { formatCents, formatMoney, toCents } from '@/utils/money';
import { Select } from '@/components/MainForm/FormFields';
import ReverseDialog from '@/app/modules/finance/movements/ReverseDialog';
import ConflictReload, { useCurrentEntry } from './ConflictReload';
import SettlementDialog from './SettlementDialog';
import DepositDialog from '@/app/modules/finance/cards/DepositDialog';
import CardReceivables from '@/app/modules/finance/cards/CardReceivables';
import BillDialog from '@/app/modules/finance/corporate/BillDialog';
import PurchaseCharges from '@/app/modules/finance/corporate/PurchaseCharges';
import { refundOutcomes, useEntryScope, type EntryDetails, type SettlementDetails } from './Entry.types';

// Baixas do lançamento. Cada linha abre a composição gravada na época.
export default function SettlementHistory({ entry, touched, onRefund, onSaved }: {
  // Toda operação recarrega a ficha, e o que foi digitado se perderia.
  touched: boolean;
  // Ausente quando não há o que devolver, falta permissão ou a ficha tem alterações não salvas.
  onRefund?: () => void; entry: EntryDetails; onSaved: () => Promise<unknown>;
}) {
  const { direction, text, abilities, writable, options } = useEntryScope();
  const { props: { auth } } = useApiPage();
  const resolve = useContextUrl();
  // Parcelas e Situação somem nesta largura, e a linha de detalhes acompanha.
  const narrow = useMediaQuery('(max-width: 560px)');
  const canStatement = auth.permissions.includes('account.financial-statements.view') && auth.permissions.includes('account.financial-balances.view');
  const [opened, setOpened] = useState<number[]>([]);
  const [dialog, setDialog] = useState<{ mode: 'reverse' | 'correct'; row: SettlementDetails }>();
  const [depositOpened, setDepositOpened] = useState<number>();
  const [billOpened, setBillOpened] = useState<number>();
  const [entered, setEntered] = useState('');
  const current = useCurrentEntry(entry);
  // Só quem vê o depósito recebe o atalho. Aos demais, a recusa do servidor diz o número.
  const deposits = auth.permissions.includes('account.card-receivables.view') ? dialog?.row.payments.flatMap(({ card }) => card?.deposits ?? []) ?? [] : [];
  // Parcela em fatura fechada segura o estorno: o caminho é desfazer o fechamento.
  const bills = [...new Map((dialog?.row.purpose === 'settlement' && auth.permissions.includes('account.card-bills.view') ? dialog.row.payments : [])
    .flatMap(({ purchase }) => purchase ? [...purchase.charges, ...purchase.credits].filter(({ bill_id }) => bill_id)
      .map(({ bill_id, bill }) => [bill_id!, { id: bill_id!, bill, card: purchase.card }] as const) : [])).values()];
  const canReverse = writable && abilities.reverse;
  // Antes de mexer na baixa de uma parcela renegociada, a renegociação precisa ser estornada. A devolução vale para o título inteiro.
  const free = (row: SettlementDetails) => row.purpose === 'refund' ? !entry.renegotiated
    : !row.installments.some(({ installment_id: id }) => entry.installments.some((part) => part.id === id && part.status === 'renegotiated'));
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
        const refund = row.purpose === 'refund';
        // Na ficha do título, a devolução é o dinheiro que voltou. O abatimento fica nos detalhes.
        const inverse = refund && entry.origin !== 'refund';
        const total = row.payments.filter(({ behavior }) => !inverse || behavior !== 'offset').reduce((sum, { amount }) => sum + toCents(amount), 0) + toCents(row.withheld);
        // A taxa e o desconto feitos pela operadora pertencem ao depósito.
        const deposit = row.kind === 'card_clearing';
        return <Fragment key={row.id}>
          <tr className={`${active ? '' : 'entry-row--reversed'} ${open ? 'entry-row--open' : ''}`.trim() || undefined}>
            <td><div className="row-toggle__cell"><RowToggle expanded={open} label={`detalhes da operação ${row.number}`} onToggle={() => toggle(row.id)} />
              <div>{formatDate(row.effective_on)}{narrow && refund && <small className="entry-marks">Devolução</small>}</div></div></td>
            <td className="entry-cell--wide">{row.refund_entry ? '' : row.installments.map(({ sequence }) => sequence).join(', ')}</td>
            <td className="entry-cell--end">{inverse ? '- ' : ''}{formatCents(total)}</td>
            <td className="entry-cell--wide">{active ? <TableLabel tone={refund ? 'info' : 'success'}>
              {refund ? 'Devolução' : 'Registrado'}</TableLabel> : <TableLabel tone="danger">Estornado</TableLabel>}</td>
            <td className="entry-cell--actions"><div className="business-list__actions">
              {canReverse && free(row) && active && row.purpose === 'settlement' && !deposit && abilities.settle && <Button tone="primary" iconOnly
                leftIconClass="fa fa-pencil" disabled={touched} title={touched ? 'Salve as alterações antes.' : 'Corrigir'} aria-haspopup="dialog" aria-label={`Corrigir operação ${row.number}`}
                onClick={() => setDialog({ mode: 'correct', row })} />}
              {canReverse && free(row) && active && !deposit && (!refund || inverse) && <Button tone="danger" iconOnly leftIconClass="fa fa-undo" disabled={touched} title={touched ? 'Salve as alterações antes.' : 'Estornar'}
                aria-haspopup="dialog" aria-label={`Estornar operação ${row.number}`} onClick={() => { setEntered(''); setDialog({ mode: 'reverse', row }); }} />}
            </div></td>
          </tr>
          <MainTableBranch columnCount={narrow ? 3 : 5} rowKey={() => row.id} renderCells={() => null} branch={open ? { rows: [], footer: <div className="entry-details">
            <FactList blocks facts={[
              ['Devolução', refund && `${refundOutcomes[direction][row.refund_scope ?? 'owed']}${row.refund_entry ? `, lançamento ${row.refund_entry}` : ''}`],
              ['Operação', `${row.number}${row.replaces ? `, substitui a ${row.replaces}` : ''}${row.replaced_by ? `, substituída pela ${row.replaced_by}` : ''}`],
              ['Registrado por', `${row.user}, ${formatTimestamp(row.registered_at)}`],
              [refund ? 'Motivo' : 'Observações', row.notes],
              ['Estornado por', row.reversal && `${row.reversal.by}, ${formatTimestamp(row.reversal.at)}, operação ${row.reversal.number}`],
              ['Motivo do estorno', row.reversal?.reason],
            ]} />
            <div className="entry-details__tables">
              {!row.refund_entry && row.installments.length > 0 && <InstallmentParts parts={row.installments} />}
              <FormTable label="Formas" title="Formas" columnCount={3} header={<>
                <th scope="col">Forma</th><th scope="col">Caixa, banco ou cartão</th><th scope="col" className="entry-cell--end">Valor</th></>}>
                {row.payments.map((payment) => <tr key={payment.id}>
                  <td>{payment.method}{payment.reference && <small className="entry-marks">{payment.card || payment.purchase ? 'Recibo' : 'Referência'} {payment.reference}</small>}</td>
                  <td>{payment.card ? `${payment.card.terminal}, ${payment.card.installments > 1 ? `${payment.card.installments}x` : payment.card.modality === 'credit' ? 'à vista' : 'débito'}`
                    : payment.purchase ? `${payment.purchase.card}, ${payment.purchase.installments}x` : payment.account}</td>
                  <td className="entry-cell--end">{formatMoney(payment.amount)}</td></tr>)}
                {toCents(row.withheld) > 0 && <tr><td>A descontar pela operadora</td><td /><td className="entry-cell--end">{formatMoney(row.withheld)}</td></tr>}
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
    {touched && canReverse && entry.settlements.length > 0 && <p className="formField__hint">Salve as alterações para corrigir ou estornar.</p>}
    {depositOpened && <DepositDialog operation={depositOpened} onClose={() => setDepositOpened(undefined)} onSaved={onSaved} />}
    {billOpened && <BillDialog id={billOpened} accounts={options.accounts} today={options.today} onClose={() => setBillOpened(undefined)} onSaved={onSaved} />}
    {dialog?.mode === 'correct' && <SettlementDialog entryId={entry.id} details={entry} replaces={dialog.row}
      onClose={() => setDialog(undefined)} onSaved={onSaved} />}
    {onRefund && <div className="entry-links"><CompactButton icon="fa-reply" aria-haspopup="dialog" onClick={onRefund}>Registrar devolução</CompactButton></div>}
    {dialog?.mode === 'reverse' && <ReverseDialog title={`Estornar ${dialog.row.purpose === 'refund' ? 'devolução' : text.settlement} ${dialog.row.number}`} version={current.entry.version}
      conflict={(form) => <ConflictReload form={form} onReload={current.reload} />}
      instead={dialog.row.purpose === 'settlement' && onRefund && entered !== 'no' ? entered === 'yes' && <div className="entry-links business-form__control-start">
        <span className="formField__hint">O {text.settlement} existiu. O estorno apagaria um dinheiro que passou pela conta.</span>
        <CompactButton icon="fa-reply" aria-haspopup="dialog" onClick={() => { setDialog(undefined); onRefund(); }}>Registrar devolução</CompactButton>
      </div> : undefined}
      action={`${text.path}/${entry.id}/${dialog.row.purpose === 'refund' ? 'devolucoes' : 'baixas'}/${dialog.row.operation_id}/estornar`} onClose={() => setDialog(undefined)}
      onSaved={async () => { await onSaved(); setDialog(undefined); }}>
      {dialog.row.purpose === 'refund' ? <p>Devolução de {formatDate(dialog.row.effective_on)}. Use só para erro de registro: o dinheiro volta
        para a conta, o saldo abatido ou reaberto volta ao que era, e a operação continua no histórico.</p>
        : <p>{formatMoney(dialog.row.total)} de {formatDate(dialog.row.effective_on)}. Use só para erro de registro: o valor volta a ficar em
          aberto, e a operação continua no histórico.</p>}
      {deposits.length > 0 && <div className="entry-links"><span className="formField__error">A operadora já depositou esta venda. Estorne antes:</span>
        {deposits.map(({ operation_id, number }) => <CompactButton key={operation_id} icon="fa-info" aria-haspopup="dialog"
          onClick={() => { setDialog(undefined); setDepositOpened(operation_id); }}>Depósito {number}</CompactButton>)}</div>}
      {bills.length > 0 && <div className="entry-links"><span className="formField__error">{bills.length === 1 ? 'Esta compra já está em fatura fechada. Desfaça o fechamento antes:' : 'Esta compra já está em faturas fechadas. Desfaça os fechamentos antes:'}</span>
        {bills.map(({ id, bill, card }) => <CompactButton key={id} icon="fa-info" aria-haspopup="dialog" aria-label={`Fatura ${bill} de ${card}`}
          onClick={() => { setDialog(undefined); setBillOpened(id); }}>Fatura {bill}</CompactButton>)}</div>}
      {dialog.row.purpose === 'settlement' && onRefund && <Select label={direction === 'receivable' ? 'O dinheiro chegou a entrar?' : 'O dinheiro chegou a sair?'} required
        value={entered} onChange={setEntered} options={[{ value: '', label: 'Selecione' }, { value: 'no', label: direction === 'receivable' ? 'Não entrou, ou foi lançado no título errado' : 'Não saiu, ou foi lançado no título errado' },
          { value: 'yes', label: direction === 'receivable' ? 'Entrou e foi devolvido' : 'Saiu e foi devolvido' }]} />}
    </ReverseDialog>}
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
