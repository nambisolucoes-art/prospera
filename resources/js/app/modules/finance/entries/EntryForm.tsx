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
import { useUnsavedChanges } from '@/components/UnsavedChanges/useUnsavedChanges';
import { useApiForm } from '@/hooks/useApiForm';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import { formatDate, formatTimestamp } from '@/utils/businessDates';
import { formatCents, formatMoney, fromCents, toCents } from '@/utils/money';
import { warn } from '@/utils/toast';
import DepositDialog from '@/app/modules/finance/cards/DepositDialog';
import { billsPath, type PreparedBill } from '@/app/modules/finance/corporate/CorporateCard.types';
import AcknowledgeField from '@/app/modules/finance/shared/AcknowledgeField';
import { useSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import CounterpartyField from './CounterpartyField';
import InstallmentChanges from './InstallmentChanges';
import EntryItemNotes from './EntryItemNotes';
import EntryAttachments, { PendingAttachments, sendAttachments } from './EntryAttachments';
import EntryCharges, { type FreightState } from './EntryCharges';
import EntryInstallments from './EntryInstallments';
import EntryItems from './EntryItems';
import { RenegotiationDialog, dealsOf } from './RenegotiationDetails';
import SettlementEditor from './SettlementEditor';
import SettlementHistory from './SettlementHistory';
import { statusLabels, useEntryScope, wording, type CounterpartyOption, type EntryDetails } from './Entry.types';
import {
  composeEntry, emptyInstallment, emptyItem, itemPayload, newKey, type ChargeKey, type InstallmentState, type ItemState, type Totals,
} from './entryMath';
import { paymentChoices, settlementPayload, startBillingSettlement, startSettlement, type Payable, type SettlementState } from './settlementMath';
import './Entries.css';

const relationLabels = { freight: 'Despesa de frete', purchase: 'Compra de origem' };

function itemsOf(entry: EntryDetails): ItemState[] {
  return entry.items.map((row) => ({
    key: `i${row.id}`, id: row.id, description: row.description, quantity: row.quantity.replace('.', ','), unit_price: row.unit_price,
    // A taxa de cartão é lançada sem item do catálogo.
    item: row.item_id ? { value: row.item_id, label: row.description, unit: row.unit } as ItemState['item'] : null,
    discount: row.discount, freight: row.freight, other_costs: row.other_costs, other_expenses: row.other_expenses,
    plan_id: String(row.plan_id ?? ''), allocation: row.allocation.map(({ center_id, percent }) => ({ center_id, percent })),
    document_number: row.document_number ?? '', complement: row.complement ?? '', seller_id: row.seller_id ?? '', removable: row.removable && row.nature !== 'card_bill', billed: row.nature === 'card_bill',
  }));
}

// O faturamento tem um item só, com o cadastro do cartão e a soma dos registros marcados.
const billedItem = ({ item, total }: PreparedBill): ItemState => ({
  ...emptyItem(), item, description: item.label, unit_price: total, plan_id: String(item.plan_id ?? ''), allocation: item.allocation, removable: false, billed: true,
});

function totalsOf(entry?: EntryDetails): Totals {
  const sum = (key: 'discount' | ChargeKey) => entry?.modes?.[key] === 'general'
    ? fromCents(entry.items.reduce((total, row) => total + toCents(row[key]), 0)) : '0.00';
  return { discount: sum('discount'), freight: sum('freight'), other_costs: sum('other_costs'), other_expenses: sum('other_expenses') };
}

// Ficha única de contas a receber e a pagar: cadastro, edição, consulta e baixas.
// Cópia de outro lançamento: o que foi vendido ou comprado, sem nada do que aconteceu depois.
const copiedItems = (source: EntryDetails) => itemsOf(source).map((row) => ({ ...row, key: newKey(), id: undefined, removable: true, document_number: '' }));

export default function EntryForm({ entry, copy, billing, onBilled }: {
  entry?: EntryDetails;
  // Lançamento de onde vêm os dados de um cadastro novo.
  copy?: EntryDetails;
  // Registros marcados em Cartões a pagar. Salvar gera o título já quitado e fatura as compras.
  billing?: PreparedBill; onBilled?: () => void;
}) {
  const id = useId();
  const { direction, options, abilities, writable, text, focus, reload, settle } = useEntryScope();
  const source = entry ?? copy;
  const record = useContext(RecordFormContext);
  const setDirty = useUnsavedChanges();
  const resolve = useContextUrl();
  const submission = useSubmissionKey();
  const form = useApiForm({});
  const { errors, processing } = form;
  const element = useRef<HTMLFormElement>(null);
  const [counterparty, setCounterparty] = useState<CounterpartyOption | null>(source?.counterparty ?? (billing ? { ...billing.supplier, document: null } : null));
  const [issued, setIssued] = useState(source?.issued_on ?? billing?.issued_on ?? options.today);
  const [chosenCompetence, setCompetence] = useState(source?.competence);
  const [description, setDescription] = useState(source?.description ?? billing?.description ?? '');
  const [document, setDocument] = useState(entry?.document_number ?? '');
  const [notes, setNotes] = useState(source?.notes ?? '');
  const [items, setItems] = useState<ItemState[]>(() => entry ? itemsOf(entry) : copy ? copiedItems(copy) : billing ? [billedItem(billing)] : []);
  const [totals, setTotals] = useState(() => totalsOf(source));
  const [perItem, setPerItem] = useState(source !== undefined && source.modes?.freight === 'item'
    && toCents(source.charges) > 0);
  const [freight, setFreight] = useState<FreightState>({
    mode: source?.freight_mode ?? 'none', treatment: source?.freight_treatment ?? '', included: source?.freight_included ?? '0.00',
    supplier: null, item: null, due_on: '', amount: '0.00', action: '',
    detached: entry?.freight_treatment === 'separate' && !entry.related.some((row) => row.relation === 'freight' && !row.canceled),
  });
  const [rows, setRows] = useState<InstallmentState[]>(() => entry ? entry.installments.map((row) => ({
    key: `p${row.id}`, id: row.id, due_on: row.due_on, amount: row.amount, description: row.description ?? '',
    document_number: row.document_number ?? '', payment_method_id: row.payment_method_id ?? '', billed: row.billed,
    follows: !row.billed && entry.installments.length === 1 && row.amount === entry.net,
  })) : copy ? copy.installments.map((row) => ({
    ...emptyInstallment(row.due_on, row.amount), description: row.description ?? '',
    payment_method_id: row.payment_method_id ?? '', follows: copy.installments.length === 1 && row.amount === copy.net,
  })) : billing ? [{ ...emptyInstallment(billing.due_on, billing.total), billed: true }] : []);
  const [settling, setSettling] = useState(billing !== undefined);
  const [settlement, setSettlement] = useState<SettlementState | undefined>(() => billing && startBillingSettlement(options.today, rows[0].key, billing.payment_account_id, options));
  const [files, setFiles] = useState<File[]>([]);
  const [dialog, setDialog] = useState<'renegotiation'>();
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
  // Itens comuns. No título de um faturamento, só eles recebem desconto, frete e acréscimos.
  const free = items.filter(({ billed }) => !billed);
  const canceled = entry?.status === 'canceled';
  const readOnly = canceled || !writable || (entry ? !abilities.update : !abilities.create);
  const superseded = entry?.status === 'renegotiated';
  const closed = Boolean(entry?.closed_through);
  // Período fechado, título renegociado ou lançamento nascido de outra operação: só vencimento e observações mudam.
  const held = readOnly || superseded || closed || entry?.origin === 'card_fee';
  const frozen = readOnly || closed || Boolean(entry?.locked);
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
  const { props: { auth } } = useApiPage();
  const [depositOpened, setDepositOpened] = useState(false);
  const feeDeposit = entry?.origin === 'card_fee' && auth.permissions.includes('account.card-receivables.view')
    ? entry.settlements.find(({ kind }) => kind === 'card_clearing') : undefined;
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
    setDirty(true);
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
    const freightMode = free.length ? freight.mode : 'none';
    return {
      counterparty_id: counterparty ? Number(counterparty.value) : null, description: description.trim() || null, document_number: document || null, issued_on: issued, competence,
      notes: notes || null,
      modes: { discount: generalDiscount ? 'general' : 'item', freight: mode, other_costs: mode, other_expenses: mode },
      totals: free.length ? totals : totalsOf(),
      freight_mode: freightMode, freight_treatment: freightMode === 'none' ? null : freight.treatment || null,
      freight_included: freight.included,
      freight_entry: freightMode !== 'none' && freight.treatment === 'separate' && !linked && !freight.detached ? {
        supplier_id: freight.supplier ? Number(freight.supplier.value) : null, item_id: freight.item ? Number(freight.item.value) : null,
        due_on: freight.due_on, amount: freight.amount,
      } : null,
      freight_entry_action: freight.action || null,
      items: items.map((row) => itemPayload(row, { discount: !generalDiscount, charges: itemCharges })),
      installments: installments.map((row) => ({
        id: row.id, key: row.key, due_on: row.due_on, amount: row.amount, description: row.description || null,
        document_number: row.document_number || null, payment_method_id: row.payment_method_id || null,
      })),
      ...(entry ? { version: entry.version, restricted: held } : {
        submission_key: submission, acknowledged: confirmation.acknowledged === '1',
        settlement: settling && settleNow ? settlementPayload(settleNow, receivable, 'key', paymentChoices(options, direction, billing !== undefined)) : null,
      }),
      ...(billing && { card_id: Number(billing.card_id), charges: billing.charges }),
    };
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (event.target !== event.currentTarget) return;
    void form.submit(entry ? 'patch' : 'post', entry ? `${text.path}/${entry.id}` : billing ? `${billsPath}/faturas` : text.path, { afterSave: async (result) => {
      if (billing) {
        const refused = files.length ? await sendAttachments(resolve(`${text.path}/${result.entry_id}/anexos`), files) : [];
        if (refused.length) warn(`O faturamento foi salvo no lançamento ${result.number}, mas faltou anexar: ${refused.join(' ')}`);
        onBilled?.();
      }
      await record?.saved();
    } }, payload(Object.fromEntries(new FormData(event.currentTarget))));
  }

  return <section className="record-tabs__editor entry-form">
    <RecordTabTitle>{title}</RecordTabTitle>
    <CardBox>
      <form ref={element} className="business-form" data-tour="entry-form" noValidate onSubmit={submit}
        onInput={(event) => { if (event.currentTarget.contains(event.target as Node) && !(event.target as Element).closest('.form-table__selection')) change(); }}
        onClick={(event) => { if (!touched && event.currentTarget.contains(event.target as Node) && (event.target as HTMLElement).closest('[role="option"]')) change(); }}>
        {entry && <div className="entry-status">
          <TableLabel tone={statusLabels[entry.status].tone}>{statusLabels[entry.status].label}</TableLabel>
          {entry.canceled && <span>{entry.canceled.by}, {formatTimestamp(entry.canceled.at)}. Motivo: {entry.canceled.reason}</span>}
          {entry.related.map((row) => <span key={row.id}>{relationLabels[row.relation]}: <Link
            href={resolve(`${wording[row.direction].path}?status=all&parcela=${row.installment_id}`)}>{row.number}</Link>, {row.counterparty}, {formatMoney(row.net)}
            {row.canceled && ' (cancelado)'}</span>)}
          {entry.closed_through && !readOnly && <span>Emissão em período fechado até {formatDate(entry.closed_through)}: só o vencimento e as observações mudam.</span>}
          {entry.origin === 'renegotiated' && <strong>Gerado por renegociação</strong>}
          {dealsOf(entry).length > 0 && <CompactButton icon="fa-exchange" aria-haspopup="dialog" disabled={touched} title={touched ? 'Salve as alterações antes.' : undefined}
            onClick={() => setDialog('renegotiation')}>Informações da renegociação</CompactButton>}
          {feeDeposit && <CompactButton icon="fa-info" aria-haspopup="dialog" disabled={touched} title={touched ? 'Salve as alterações antes.' : undefined} onClick={() => setDepositOpened(true)}>Taxa do depósito {feeDeposit.number}</CompactButton>}
        </div>}
        {copy && <p className="entry-dialog__subject" role="status">Cópia do lançamento {copy.number}. Revise a emissão, a competência e os vencimentos: as datas são as do original.</p>}
        {billing && <p className="entry-dialog__subject" role="status">{billing.card}, fatura {billing.reference}, {billing.charges.length === 1 ? '1 registro marcado' : `${billing.charges.length} registros marcados`}
          {toCents(billing.credits) > 0 && `, com ${formatMoney(billing.credits)} de crédito abatido`}. Nada é gravado até salvar.</p>}
        {failures > 1 && <p role="alert" className="formField__error entry-failures">Confira os {failures} campos indicados.</p>}
        <MainFormSection title="Dados gerais" tourTarget="entry-data">
          {(billing || entry?.billing) && <Field label="Origem" readOnly value="Faturamento de cartão"
            info="Liquida compras que já foram lançadas como despesa. O valor do faturamento fica fora dos totalizadores." />}
          <Field label="Descrição" maxLength={billing ? 120 : 180} value={description} readOnly={held} error={errors.description}
            placeholder={items[0]?.description || items[0]?.item?.label || 'Em branco, vale o nome do item'} onChange={(event) => { setDescription(event.target.value); corrected('description'); }} />
          <CounterpartyField value={counterparty} disabled={frozen || entry?.counterparty_locked || billing !== undefined} error={errors.counterparty_id}
            onChange={(option) => { setCounterparty(option); corrected('counterparty_id'); }} />
          <DateField label="Emissão" required value={issued} disabled={frozen || entry?.origin === 'card_bill'} onChange={(value) => { setIssued(value); corrected('issued_on'); }} error={errors.issued_on} />
          <DateField label="Competência" month required value={competence} disabled={frozen || entry?.origin === 'card_bill'} error={errors.competence}
            onChange={(value) => { setCompetence(value); corrected('competence'); }} />
          <Field label="Documento" maxLength={60} value={document} readOnly={held} error={errors.document_number}
            onChange={(event) => { setDocument(event.target.value); corrected('document_number'); }} />
          {duplicates.length > 0 && <p role="status" className="formField__error business-form__control-start entry-hint">
            Este documento já está {duplicates.length === 1 ? 'no lançamento' : 'nos lançamentos'} {duplicates.join(', ')} desta contraparte.</p>}
        </MainFormSection>

        <section className="business-form__section entry-table" aria-label="Itens" data-tour="entry-items">
          {frozen && entry ? <EntryItemNotes entry={entry} items={items} readOnly={held}
            errors={errors} onChange={(next) => { setItems(next); corrected('items'); }} /> : <EntryItems items={items} compose={compose} errors={errors} perItemCharges={itemCharges}
            generalDiscount={generalDiscount} fixed={billing !== undefined} onChange={(next) => { setItems(next); corrected('items'); }} />}
          {payable && !frozen && !billing && (!entry?.billing || free.length > 0) && <EntryCharges totals={totals} freight={freight} perItem={itemCharges} several={free.length > 1}
            excessive={free.length > 0 && toCents(totals.discount) > composition.rows.reduce((sum, row, index) => items[index].billed ? sum : sum + row.gross, 0)} linked={linked}
            errors={errors} onTotals={(next) => { setTotals({ ...totals, ...next }); corrected('totals'); }}
            onFreight={(next) => { setFreight({ ...freight, ...next }); corrected('freight'); }} onPerItem={setPerItem} />}
        </section>

        <section className="business-form__section entry-table" aria-label="Parcelas" data-tour="entry-installments">
          <EntryInstallments installments={installments} net={net} issued={issued} details={entry?.installments ?? []}
            lastSequence={entry?.numbering_locked ? entry.last_sequence : undefined} focus={focus} errors={errors}
            canceled={readOnly || superseded || entry?.origin === 'card_fee'} datesOnly={held} fixed={billing !== undefined} onChange={(next) => { setRows(next); corrected('installments'); }} />
          {entry && <InstallmentChanges entry={entry} />}
          <TotalCards totals={[
            ...((entry?.locked ? toCents(entry.discount) + toCents(entry.charges) : composition.discount + composition.charges) > 0 ? [
              { label: 'Total bruto', value: formatCents(entry?.locked ? toCents(entry.gross) : composition.gross) },
              { label: 'Desconto', value: formatCents(entry?.locked ? toCents(entry.discount) : composition.discount) },
              ...(payable || entry?.origin === 'renegotiated' ? [{ label: entry?.origin === 'renegotiated' ? 'Acréscimos' : 'Outros valores', value: formatCents(entry?.locked ? toCents(entry.charges) : composition.charges) }] : []),
            ] : []),
            { label: 'Total do lançamento', value: formatCents(Math.max(0, net)) },
          ]} />
        </section>

        {billing && settleNow && <MainFormSection title="Pagamento" tourTarget="entry-settle">
          <SettlementEditor billing installments={receivable} state={settleNow} errors={errors} onChange={(next) => { setSettlement(next); corrected('settlement'); }} />
        </MainFormSection>}

        {!entry && !billing && abilities.settle && <ToggleSection label={text.now} checked={settling} tourTarget="entry-settle" onChange={toggleSettling}>
          {settling && settleNow && (receivable.length ? <SettlementEditor installments={receivable} state={settleNow} errors={errors} onChange={(next) => { setSettlement(next); corrected('settlement'); }} />
            : <p className="formField__hint" role="status">Adicione uma parcela para registrar a baixa.</p>)}
        </ToggleSection>}

        {entry && <section className="business-form__section entry-history" data-tour="entry-history">
          <SettlementHistory entry={entry} touched={touched} onSaved={refresh} />
        </section>}

        {billing && abilities.update && <PendingAttachments files={files} onChange={(next) => { setFiles(next); change(); }} />}

        {entry && <EntryAttachments entry={entry} readOnly={canceled || !writable || !abilities.update} />}

        <div>
          <FormField id={id + 'notes'} label="Observações" layout="horizontal" error={errors.notes}>
            <TextArea id={id + 'notes'} rows={3} maxLength={2000} value={notes} readOnly={readOnly} onChange={(event) => { setNotes(event.target.value); corrected('notes'); }} />
          </FormField>
        </div>
        {!entry && <AcknowledgeField errors={errors} />}
        {[errors.charges, errors.settlement, errors._form].filter(Boolean).map((message) => <p key={message} className="formField__error" role="alert">{message}</p>)}
        {form.conflict && <p className="entry-links business-form__control-start"><CompactButton icon="fa-refresh" onClick={() => void refresh()}>Carregar versão atual</CompactButton>
          <span className="formField__hint">O que você digitou será descartado.</span></p>}
        {readOnly ? <MainFormFooter>
          <Button tone="white" onClick={record?.cancel}>Voltar</Button>
          {entry && writable && !canceled && open && abilities.settle && <Button tone="primary" onClick={(event) => settle(event.currentTarget, entry, focus)}>{text.settle}</Button>}
        </MainFormFooter> : <MainFormActions processing={processing}>
          {entry && open && abilities.settle && <Button tone="primary" disabled={touched}
            title={touched ? 'Salve as alterações antes.' : undefined} onClick={(event) => settle(event.currentTarget, entry, focus)}>{text.settle}</Button>}
        </MainFormActions>}
      </form>
      {depositOpened && feeDeposit && <DepositDialog operation={feeDeposit.operation_id} onClose={() => setDepositOpened(false)} />}
      {entry && dialog === 'renegotiation' && <RenegotiationDialog entry={entry} onSaved={refresh} onClose={() => setDialog(undefined)} />}
    </CardBox>
  </section>;
}

// A ficha recomeça com os dados gravados a cada baixa, estorno ou cancelamento.
export function EntryRecord(entry: EntryDetails) {
  return <EntryForm key={entry.version} entry={entry} />;
}

// Cadastro novo já preenchido com os dados de outro lançamento. Só existe depois de salvar.
export function DuplicateRecord(source: EntryDetails) {
  return <EntryForm copy={source} />;
}
