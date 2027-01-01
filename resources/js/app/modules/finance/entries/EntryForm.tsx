import { useContext, useEffect, useId, useMemo, useRef, useState, type FormEvent } from 'react';
import Link from '@/components/AppLink/AppLink';
import Button from '@/components/Button/Button';
import CardBox from '@/components/CardBox/CardBox';
import CompactButton from '@/components/CompactButton/CompactButton';
import FormField from '@/components/FormField/FormField';
import { DateField, Field } from '@/components/MainForm/FormFields';
import TotalCards from '@/components/TotalCards/TotalCards';
import { MainFormActions, MainFormFooter, MainFormSection } from '@/components/MainForm/MainForm';
import { RecordTabTitle } from '@/components/PageTabs/RecordTabs';
import { RecordFormContext } from '@/components/PageTabs/RecordTabsContext';
import TableLabel from '@/components/TableLabel/TableLabel';
import TextArea from '@/components/TextArea/TextArea';
import ToggleSection from '@/components/ToggleSection/ToggleSection';
import { useApiForm } from '@/hooks/useApiForm';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import { formatTimestamp } from '@/utils/businessDates';
import { formatCents, formatMoney, fromCents, toCents } from '@/utils/money';
import DepositDialog from '@/app/modules/finance/cards/DepositDialog';
import AcknowledgeField from '@/app/modules/finance/shared/AcknowledgeField';
import { useSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import CancelEntryDialog from './CancelEntryDialog';
import CounterpartyField from './CounterpartyField';
import InstallmentChanges from './InstallmentChanges';
import RefundDialog from './RefundDialog';
import RescheduleDialog from './RescheduleDialog';
import EntryItemNotes from './EntryItemNotes';
import EntryAttachments from './EntryAttachments';
import EntryCharges, { type FreightState } from './EntryCharges';
import EntryInstallments from './EntryInstallments';
import EntryItems from './EntryItems';
import SettlementDialog from './SettlementDialog';
import SettlementEditor from './SettlementEditor';
import SettlementHistory from './SettlementHistory';
import { undoneBy, statusLabels, useEntryScope, wording, type CardCharge, type CounterpartyOption, type EntryDetails, type InstallmentDetails } from './Entry.types';
import {
  composeEntry, decimalQuantity, emptyInstallment, type ChargeKey, type InstallmentState, type ItemState, type Totals,
} from './entryMath';
import { newPayment, paymentChoices, settlementPayload, startSettlement, type Payable, type SettlementState } from './settlementMath';
import './Entries.css';

const relationLabels = { freight: 'Despesa de frete', purchase: 'Compra de origem', refund: 'Devolução', refunded: 'Lançamento devolvido' };

function itemsOf(entry: EntryDetails): ItemState[] {
  return entry.items.map((row) => ({
    key: `i${row.id}`, id: row.id, description: row.description, quantity: row.quantity.replace('.', ','), unit_price: row.unit_price,
    item: { value: row.item_id, label: row.description, unit: row.unit } as ItemState['item'],
    discount: row.discount, freight: row.freight, other_costs: row.other_costs, other_expenses: row.other_expenses,
    plan_id: String(row.plan_id ?? ''), allocation: row.allocation.map(({ center_id, percent }) => ({ center_id, percent })),
    document_number: row.document_number ?? '', complement: row.complement ?? '', seller_id: row.seller_id ?? '', removable: row.removable,
  }));
}

function totalsOf(entry?: EntryDetails): Totals {
  const sum = (key: 'discount' | ChargeKey) => entry?.modes?.[key] === 'general'
    ? fromCents(entry.items.reduce((total, row) => total + toCents(row[key]), 0)) : '0.00';
  return { discount: sum('discount'), freight: sum('freight'), other_costs: sum('other_costs'), other_expenses: sum('other_expenses') };
}

// Ficha única de contas a receber e a pagar: cadastro, edição, consulta e baixas.
export default function EntryForm({ entry, charge }: { entry?: EntryDetails; charge?: CardCharge }) {
  const id = useId();
  const { direction, options, abilities, writable, text, focus, reload } = useEntryScope();
  const record = useContext(RecordFormContext);
  const resolve = useContextUrl();
  const submission = useSubmissionKey();
  const form = useApiForm({});
  const { errors, processing } = form;
  const element = useRef<HTMLFormElement>(null);
  const [counterparty, setCounterparty] = useState<CounterpartyOption | null>(entry?.counterparty ?? charge?.counterparty ?? null);
  const [issued, setIssued] = useState(entry?.issued_on ?? charge?.bill?.on ?? options.today);
  const [chosenCompetence, setCompetence] = useState(entry?.competence);
  const [description, setDescription] = useState(entry?.description ?? '');
  const [document, setDocument] = useState(entry?.document_number ?? '');
  const [notes, setNotes] = useState(entry?.notes ?? '');
  const [items, setItems] = useState<ItemState[]>(() => entry ? itemsOf(entry) : []);
  const [totals, setTotals] = useState(() => totalsOf(entry));
  const [perItem, setPerItem] = useState(entry !== undefined && entry.modes?.freight === 'item'
    && toCents(entry.charges) > 0);
  const [freight, setFreight] = useState<FreightState>({
    mode: entry?.freight_mode ?? 'none', treatment: entry?.freight_treatment ?? '', included: entry?.freight_included ?? '0.00',
    supplier: null, item: null, due_on: '', amount: '0.00', action: '',
    detached: entry?.freight_treatment === 'separate' && !entry.related.some((row) => row.relation === 'freight' && !row.canceled),
  });
  const [rows, setRows] = useState<InstallmentState[]>(() => entry ? entry.installments.map((row) => ({
    key: `p${row.id}`, id: row.id, due_on: row.due_on, amount: row.amount, description: row.description ?? '',
    document_number: row.document_number ?? '', payment_method_id: row.payment_method_id ?? '',
    follows: entry.installments.length === 1 && row.amount === entry.net,
  })) : charge ? [{ ...emptyInstallment(charge.bill?.on ?? options.today), follows: true }] : []);
  const [settling, setSettling] = useState(Boolean(charge));
  const [settlement, setSettlement] = useState<SettlementState | undefined>(() => charge && {
    ...startSettlement(charge.bill?.on ?? options.today, [], [], options, direction),
    payments: [{ ...newPayment(options.methods.find(({ behavior }) => behavior === 'corporate_card')?.value), purchase: { corporate_card_id: charge.card_id, first_on: charge.bill?.cycle } }],
  });
  const [dialog, setDialog] = useState<'settle' | 'cancel' | 'refund'>();
  const [rescheduling, setRescheduling] = useState<InstallmentDetails>();
  const [duplicates, setDuplicates] = useState<number[]>([]);
  const [touched, setTouched] = useState(false);
  // Parcela criada ao marcar a baixa no cadastro. Desmarcar tira.
  const suggested = useRef<string>(undefined);

  const competence = chosenCompetence ?? issued.slice(0, 7);
  const payable = direction === 'payable';
  const generalDiscount = toCents(totals.discount) > 0;
  const chargeKeys: ChargeKey[] = !payable ? [] : freight.mode !== 'none' && freight.treatment === 'added'
    ? ['freight', 'other_costs', 'other_expenses'] : ['other_costs', 'other_expenses'];
  const itemCharges = perItem;
  const compose = (list: ItemState[]) => composeEntry(list, totals, { generalDiscount, generalCharges: !itemCharges, charges: chargeKeys });
  const composition = compose(items);
  const canceled = entry?.status === 'canceled';
  const readOnly = canceled || !writable || (entry ? !abilities.update : !abilities.create);
  // Devolução valendo, ou lançamento nascido de outra operação: só as observações mudam.
  const held = readOnly || Boolean(entry?.refunded) || entry?.origin === 'refund' || entry?.origin === 'card_fee';
  const frozen = readOnly || Boolean(entry?.locked);
  const net = entry?.locked ? toCents(entry.net) : composition.net;
  // A parcela única lançada pelo total acompanha o líquido.
  const installments = rows.map((row) => ({
    ...row,
    amount: rows.length === 1 && row.follows && !entry?.locked ? fromCents(Math.max(0, composition.net)) : row.amount,
  }));
  const receivable: Payable[] = installments.map((row, index) => ({
    ref: row.key, sequence: index + 1, due_on: row.due_on, balance: toCents(row.amount), method: row.payment_method_id,
  }));
  const now = settlement && { ...settlement, selected: settlement.selected.filter((ref) => receivable.some((row) => row.ref === ref)) };
  const settleNow = now && !now.selected.length && receivable.length ? { ...now, selected: [receivable[0].ref] } : now;
  const open = entry?.installments.some(({ status }) => status === 'open' || status === 'partial') ?? false;
  const linked = entry?.related.find((row) => row.relation === 'freight' && !row.canceled);
  const settledAmount = entry?.installments.some((row) => toCents(row.settled) > 0) ?? false;
  const cancelable = entry && writable && !canceled && abilities.cancel && entry.origin !== 'refund' && entry.origin !== 'card_fee';
  const undone = entry && undoneBy(entry);
  const { navigate, props: { auth } } = useApiPage();
  const [depositOpened, setDepositOpened] = useState(false);
  const feeDeposit = entry?.origin === 'card_fee' && auth.permissions.includes('account.card-receivables.view')
    ? entry.settlements.find(({ kind }) => kind === 'card_clearing') : undefined;
  const refundable = entry && writable && abilities.refund && !canceled && entry.origin !== 'refund' && entry.origin !== 'card_fee' && toCents(entry.refundable) > 0;
  const title = entry ? `${readOnly ? 'Visualizar' : 'Editar'} ${text.entry} ${entry.number}` : `Cadastrar ${text.entry}`;

  // Corrigida a linha, o aviso do último Salvar sai.
  function corrected(prefix: string) {
    form.clearErrorsUnder(prefix);
    change();
  }

  function toggleSettling(checked: boolean) {
    setSettling(checked);
    let list = rows;
    if (checked && !rows.length) {
      const row = { ...emptyInstallment(options.today), follows: true };
      suggested.current = row.key;
      list = [row];
    } else if (!checked && suggested.current) {
      list = rows.length === 1 ? rows.filter(({ key }) => key !== suggested.current) : rows;
      suggested.current = undefined;
    }
    setRows(list);
    if (checked && !settlement) setSettlement(startSettlement(options.today, [list[0].key], list.map((row, index) => ({
      ref: row.key, sequence: index + 1, due_on: row.due_on, balance: 0, method: row.payment_method_id,
    })), options, direction));
  }

  function change() {
    setTouched(true);
    record?.setDirty?.(true);
  }

  // Documento já lançado para a mesma contraparte: só avisa.
  const counterpartyId = counterparty?.value;
  useEffect(() => {
    if (!counterpartyId || !document.trim() || frozen) {
      setDuplicates([]);
      return;
    }
    const request = new AbortController();
    const timer = window.setTimeout(() => {
      const query = new URLSearchParams({ counterparty: counterpartyId, document: document.trim(), except: String(entry?.id ?? 0) });
      apiRequest<{ numbers: number[] }>(resolve(`${text.path}/documentos?${query}`), { signal: request.signal })
        .then(({ numbers }) => setDuplicates(numbers)).catch(() => undefined);
    }, 400);
    return () => { window.clearTimeout(timer); request.abort(); };
  }, [counterpartyId, document, entry?.id, frozen, resolve, text.path]);

  const failures = useMemo(() => Object.keys(errors).length, [errors]);
  useEffect(() => {
    if (!failures) return;
    const field = element.current?.querySelector<HTMLElement>('[aria-invalid="true"]');
    const target = field ?? element.current?.querySelector<HTMLElement>('.formField__error');
    target?.scrollIntoView({ block: 'center' });
    if (!field) return;
    field.dataset.quietFocus = '1';
    field.focus({ preventScroll: true });
    delete field.dataset.quietFocus;
  }, [failures, errors]);

  async function refresh() {
    await record?.refresh?.();
    await reload();
  }

  function payload(confirmation: Record<string, FormDataEntryValue>) {
    const mode = itemCharges ? 'item' : 'general';
    return {
      counterparty_id: counterparty ? Number(counterparty.value) : null, description: description.trim() || null, document_number: document || null, issued_on: issued, competence,
      notes: notes || null,
      modes: { discount: generalDiscount ? 'general' : 'item', freight: mode, other_costs: mode, other_expenses: mode }, totals,
      freight_mode: freight.mode, freight_treatment: freight.mode === 'none' ? null : freight.treatment || null,
      freight_included: freight.included,
      freight_entry: freight.mode !== 'none' && freight.treatment === 'separate' && !linked && !freight.detached ? {
        supplier_id: freight.supplier ? Number(freight.supplier.value) : null, item_id: freight.item ? Number(freight.item.value) : null,
        due_on: freight.due_on, amount: freight.amount,
      } : null,
      freight_entry_action: freight.action || null,
      items: items.map((row) => ({
        id: row.id, item_id: row.item ? Number(row.item.value) : null, description: row.description || null,
        document_number: row.document_number || null, complement: row.complement || null, seller_id: row.seller_id || null,
        quantity: decimalQuantity(row.quantity), unit_price: row.unit_price, discount: generalDiscount ? '0.00' : row.discount,
        ...(itemCharges ? { freight: row.freight, other_costs: row.other_costs, other_expenses: row.other_expenses } : {}), plan_id: row.plan_id || null, allocation: row.allocation,
      })),
      installments: installments.map((row) => ({
        id: row.id, key: row.key, due_on: row.due_on, amount: row.amount, description: row.description || null,
        document_number: row.document_number || null, payment_method_id: row.payment_method_id || null,
      })),
      ...(entry ? { version: entry.version } : {
        submission_key: submission, acknowledged: confirmation.acknowledged === '1',
        settlement: settling && settleNow ? settlementPayload(settleNow, receivable, 'key', paymentChoices(options, direction)) : null,
      }),
    };
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (event.target !== event.currentTarget) return;
    void form.submit(entry ? 'patch' : 'post', entry ? `${text.path}/${entry.id}` : text.path, { afterSave: async () => {
      if (charge?.bill) {
        record?.setDirty?.(false);
        await navigate(charge.bill.back);
      } else await record?.saved();
    } }, payload(Object.fromEntries(new FormData(event.currentTarget))));
  }

  return <section className="record-tabs__editor entry-form">
    <RecordTabTitle>{title}</RecordTabTitle>
    <CardBox>
      <form ref={element} className="business-form" data-tour="entry-form" noValidate onSubmit={submit}
        onInput={(event) => { if (event.currentTarget.contains(event.target as Node)) change(); }}
        onClick={(event) => { if (!touched && event.currentTarget.contains(event.target as Node) && (event.target as HTMLElement).closest('[role="option"]')) change(); }}>
        {entry && <div className="entry-status">
          <TableLabel tone={statusLabels[entry.status].tone}>{statusLabels[entry.status].label}</TableLabel>
          {entry.canceled && <span>{entry.canceled.by}, {formatTimestamp(entry.canceled.at)}. Motivo: {entry.canceled.reason}</span>}
          {entry.related.map((row) => <span key={row.id}>{relationLabels[row.relation]}: <Link
            href={resolve(`${wording[row.direction].path}?status=all&parcela=${row.installment_id}`)}>{row.number}</Link>, {row.counterparty}, {formatMoney(row.net)}
            {row.canceled && ' (cancelado)'}</span>)}
          {undone && <strong>{payable ? 'Compra' : 'Venda'} cancelada, com devolução de {formatCents(undone.payments
            .filter(({ behavior }) => behavior !== 'offset').reduce((sum, { amount }) => sum + toCents(amount), toCents(undone.withheld)))}</strong>}
          {feeDeposit && <CompactButton icon="fa-info" aria-haspopup="dialog" disabled={touched} title={touched ? 'Salve as alterações antes.' : undefined} onClick={() => setDepositOpened(true)}>Taxa do depósito {feeDeposit.number}</CompactButton>}
          {cancelable && !undone && <span className="entry-status__action">
            {(settledAmount || entry.refunded) && <span className="formField__hint">{refundable
              ? `Já houve ${text.settlement}. Se o dinheiro voltou, registre a devolução. Se foi engano, estorne.`
              : entry.refunded ? 'Estorne a devolução para poder cancelar.' : 'Estorne as baixas para poder cancelar.'}</span>}
            {refundable && <CompactButton icon="fa-reply" aria-haspopup="dialog" disabled={touched} title={touched ? 'Salve as alterações antes.' : undefined}
              onClick={() => setDialog('refund')}>Registrar devolução</CompactButton>}
            <Button tone="danger" size="sm" aria-haspopup="dialog" disabled={touched || settledAmount || entry.refunded}
              title={touched ? 'Salve as alterações antes.' : undefined} onClick={() => setDialog('cancel')}>Cancelar lançamento</Button>
          </span>}
        </div>}
        {failures > 1 && <p role="alert" className="formField__error entry-failures">Confira os {failures} campos indicados.</p>}
        <MainFormSection title="Dados gerais" tourTarget="entry-data">
          <Field label="Descrição" maxLength={180} value={description} readOnly={held} error={errors.description}
            placeholder={items[0]?.description || items[0]?.item?.label || 'Em branco, vale o nome do item'} onChange={(event) => setDescription(event.target.value)} />
          <CounterpartyField value={counterparty} disabled={frozen || entry?.counterparty_locked} error={errors.counterparty_id}
            onChange={(option) => { setCounterparty(option); change(); }} />
          <DateField label="Emissão" required value={issued} disabled={frozen} onChange={(value) => { setIssued(value); change(); }} error={errors.issued_on} />
          <DateField label="Competência" month required value={competence} disabled={frozen} error={errors.competence}
            onChange={(value) => { setCompetence(value); change(); }} />
          <Field label="Documento" maxLength={60} value={document} readOnly={held} error={errors.document_number}
            onChange={(event) => setDocument(event.target.value)} />
          {duplicates.length > 0 && <p role="status" className="formField__error business-form__control-start entry-hint">
            Este documento já está {duplicates.length === 1 ? 'no lançamento' : 'nos lançamentos'} {duplicates.join(', ')} desta contraparte.</p>}
        </MainFormSection>

        <section className="business-form__section entry-table" aria-label="Itens" data-tour="entry-items">
          {frozen && entry ? <EntryItemNotes entry={entry} items={items} readOnly={held}
            errors={errors} onChange={(next) => { setItems(next); corrected('items'); }} /> : <EntryItems items={items} compose={compose} errors={errors} perItemCharges={itemCharges}
            generalDiscount={generalDiscount} suggestedPrice={charge?.bill?.amount} onChange={(next) => { setItems(next); corrected('items'); }} />}
          {payable && !frozen && <EntryCharges totals={totals} freight={freight} perItem={itemCharges} several={items.length > 1}
            excessive={composition.gross > 0 && toCents(totals.discount) > composition.gross} linked={linked}
            errors={errors} onTotals={(next) => { setTotals({ ...totals, ...next }); }}
            onFreight={(next) => { setFreight({ ...freight, ...next }); change(); }} onPerItem={setPerItem} />}
        </section>

        <section className="business-form__section entry-table" aria-label="Parcelas" data-tour="entry-installments">
          <EntryInstallments installments={installments} net={net} issued={issued} details={entry?.installments ?? []}
            lastSequence={entry?.numbering_locked ? entry.last_sequence : undefined} focus={focus} errors={errors}
            canceled={held} onReschedule={writable && abilities.reschedule && !canceled && !touched ? setRescheduling : undefined} onChange={(next) => { setRows(next); corrected('installments'); }} />
          {entry && <InstallmentChanges entry={entry} disabled={touched} onSaved={refresh} />}
          <TotalCards totals={[
            ...((entry?.locked ? toCents(entry.discount) + toCents(entry.charges) : composition.discount + composition.charges) > 0 ? [
              { label: 'Total bruto', value: formatCents(entry?.locked ? toCents(entry.gross) : composition.gross) },
              { label: 'Desconto', value: formatCents(entry?.locked ? toCents(entry.discount) : composition.discount) },
              ...(payable ? [{ label: 'Outros valores', value: formatCents(entry?.locked ? toCents(entry.charges) : composition.charges) }] : []),
            ] : []),
            { label: 'Total do lançamento', value: formatCents(Math.max(0, net)) },
          ]} />
        </section>

        {!entry && abilities.settle && <ToggleSection label={text.now} checked={settling} tourTarget="entry-settle" onChange={toggleSettling}>
          {settling && settleNow && (receivable.length ? <SettlementEditor installments={receivable} state={settleNow} errors={errors} onChange={(next) => { setSettlement(next); corrected('settlement'); }} />
            : <p className="formField__hint" role="status">Adicione uma parcela para registrar a baixa.</p>)}
        </ToggleSection>}

        {entry && <section className="business-form__section entry-history" data-tour="entry-history">
          <SettlementHistory entry={entry} touched={touched} onRefund={refundable && !touched ? () => setDialog('refund') : undefined} onSaved={refresh} />
        </section>}

        {entry && <EntryAttachments entry={entry} readOnly={canceled || !writable || !abilities.update} />}

        <div>
          <FormField id={id + 'notes'} label="Observações" layout="horizontal" error={errors.notes}>
            <TextArea id={id + 'notes'} rows={3} maxLength={2000} value={notes} readOnly={readOnly} onChange={(event) => setNotes(event.target.value)} />
          </FormField>
        </div>
        {!entry && <p className="formField__hint business-form__control-start">Depois de salvar, abra a ficha para anexar arquivos.</p>}
        {!entry && <AcknowledgeField errors={errors} />}
        {errors._form && <p className="formField__error" role="alert">{errors._form}</p>}
        {form.conflict && <p className="entry-links business-form__control-start"><CompactButton icon="fa-refresh" onClick={() => void refresh()}>Carregar versão atual</CompactButton>
          <span className="formField__hint">O que você digitou será descartado.</span></p>}
        {readOnly ? <MainFormFooter>
          <Button tone="white" onClick={record?.cancel}>Voltar</Button>
          {entry && writable && !canceled && open && abilities.settle && <Button tone="primary" aria-haspopup="dialog" onClick={() => setDialog('settle')}>{text.settle}</Button>}
        </MainFormFooter> : <MainFormActions processing={processing}>
          {entry && open && abilities.settle && <Button tone="primary" aria-haspopup="dialog" disabled={touched}
            title={touched ? 'Salve as alterações antes.' : undefined} onClick={() => setDialog('settle')}>{text.settle}</Button>}
        </MainFormActions>}
      </form>
      {entry && dialog === 'settle' && <SettlementDialog entryId={entry.id} details={entry} onSaved={refresh} onClose={() => setDialog(undefined)}
        installment={entry.installments.find((row) => row.id === focus && toCents(row.balance) > 0)?.id} />}
      {entry && rescheduling && <RescheduleDialog entry={entry} installment={rescheduling} onSaved={refresh} onClose={() => setRescheduling(undefined)} />}
      {depositOpened && feeDeposit && <DepositDialog operation={feeDeposit.operation_id} onSaved={refresh} onClose={() => setDepositOpened(false)} />}
      {entry && dialog === 'refund' && <RefundDialog entry={entry} onSaved={refresh} onClose={() => setDialog(undefined)} />}
      {entry && dialog === 'cancel' && <CancelEntryDialog entry={entry} linked={linked} onSaved={refresh} onClose={() => setDialog(undefined)} />}
    </CardBox>
  </section>;
}

// A ficha recomeça com os dados gravados a cada baixa, estorno ou cancelamento.
export function EntryRecord(entry: EntryDetails) {
  return <EntryForm key={entry.version} entry={entry} />;
}
