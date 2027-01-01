import { useEffect, useId, useState, type FormEvent } from 'react';
import Button from '@/components/Button/Button';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import CompactButton from '@/components/CompactButton/CompactButton';
import { DateField, Field, MoneyField, Select } from '@/components/MainForm/FormFields';
import { MainFormActions } from '@/components/MainForm/MainForm';
import Modal from '@/components/Modal/Modal';
import { useApiForm } from '@/hooks/useApiForm';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatCents, formatMoney, fromCents, toCents } from '@/utils/money';
import { useSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import { discardBillDraft, keepBillDraft, takeBillDraft } from './billDraft';
import { billsPath, type CardOption, type PreparedBill } from './CorporateCard.types';
import '@/app/modules/finance/cards/Cards.css';

function Editor({ bill, today, onCycle, onCharge, onClose, onSaved }: {
  bill: PreparedBill; today: string; onCycle: (cycle: string) => void; onCharge?: (bill: string) => void; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const id = useId();
  const form = useApiForm({});
  const { errors } = form;
  const submission = useSubmissionKey();
  const [draft] = useState(() => takeBillDraft(bill.card_id, bill.cycle_on));
  const [closedOn, setClosedOn] = useState(draft?.closedOn ?? bill.closed_on);
  const [dueOn, setDueOn] = useState(draft?.dueOn ?? bill.due_on);
  const [chosenMonth, setMonth] = useState(draft?.month);
  const [description, setDescription] = useState(draft?.description ?? bill.description ?? '');
  const [printed, setPrinted] = useState(draft?.printed ?? '0.00');
  const [selected, setSelected] = useState(() => bill.charges
    .filter((row) => draft?.known.includes(row.id) ? draft.selected.includes(row.id) : row.selected).map((row) => row.id));
  const [early, setEarly] = useState(false);
  const [unconfirmed, setUnconfirmed] = useState(false);
  useEffect(() => discardBillDraft(), []);
  const [others, setOthers] = useState(false);
  // O mês acompanha o vencimento até ser escolhido.
  const month = chosenMonth ?? dueOn.slice(0, 7);
  const chosen = bill.charges.filter((row) => selected.includes(row.id));
  const purchases = chosen.filter(({ credit }) => !credit).reduce((sum, row) => sum + toCents(row.amount), 0);
  const credits = -chosen.filter(({ credit }) => credit).reduce((sum, row) => sum + toCents(row.amount), 0);
  const total = Math.max(0, purchases - credits);
  const difference = toCents(printed) - total;
  const expected = bill.charges.filter((row) => row.selected || selected.includes(row.id));
  const shown = others ? bill.charges : expected;
  const hidden = bill.charges.length - expected.length;
  // Fechar antes da hora, ou por cima de ciclos sem fatura, junta vencimentos diferentes.
  const upcoming = bill.cycle_on > today;
  const skipped = new Set(chosen.filter(({ closing_on }) => closing_on < bill.cycle_on).map(({ closing_on }) => closing_on)).size;

  // O encargo usa a data do fechamento, para caber nesta fatura e não na próxima.
  function addCharge() {
    keepBillDraft({ card: bill.card_id, cycle: bill.cycle_on, closedOn, dueOn, month: chosenMonth, description, printed, known: bill.charges.map(({ id: key }) => key), selected });
    const on = [closedOn || today, bill.cycle_on, today].sort()[0];
    onCharge?.(`&ciclo=${bill.cycle_on}&em=${on}&valor=${fromCents(difference)}`);
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    event.stopPropagation();
    if (upcoming && !early) return setUnconfirmed(true);
    void form.submit('post', `${billsPath}/faturas`, { afterSave: async () => { await onSaved(); onClose(); } }, {
      card_id: Number(bill.card_id), cycle_on: bill.cycle_on, closed_on: closedOn, due_on: dueOn, reference_month: month, description: description || null,
      printed_total: toCents(printed) > 0 ? printed : null, charges: selected, submission_key: submission,
    });
  }

  if (!bill.charges.length) return <p>Este cartão não tem parcelas a faturar.</p>;
  return <form className="business-form" noValidate onSubmit={submit}>
    {bill.cycles.length > 1 ? <Select label="Ciclo" required value={bill.cycle_on} error={errors.cycle_on} onChange={onCycle}
      options={bill.cycles.map((value) => ({ value, label: `Fecha em ${formatDate(value)}` }))} /> : errors.cycle_on && <p role="alert" className="formField__error">{errors.cycle_on}</p>}
    {(upcoming || skipped > 0) && <div className="business-form__control-start">
      <p role="status" className="formField__error">{upcoming && `Este ciclo só fecha em ${formatDate(bill.cycle_on)}. `}
        {skipped > 0 && (skipped === 1 ? 'As parcelas de um ciclo anterior sem fatura entram nesta.' : `As parcelas de ${skipped} ciclos anteriores sem fatura entram nesta.`)}</p>
      {upcoming && <ChoiceControl type="checkbox" tone="primary" id={id + 'early'} checked={early} onChange={(on) => { setEarly(on); setUnconfirmed(false); }}
        label="O banco já fechou esta fatura" />}
      {unconfirmed && <p role="alert" className="formField__error">Confirme que a fatura já fechou ou escolha outro ciclo.</p>}
    </div>}
    <DateField label="Fechamento" required max={today} value={closedOn} onChange={setClosedOn} error={errors.closed_on} />
    <DateField label="Vencimento" required min={closedOn} value={dueOn} onChange={setDueOn} error={errors.due_on} />
    <DateField label="Mês de referência" month required value={month} onChange={setMonth} error={errors.reference_month} />
    <Field label="Descrição" maxLength={120} value={description} error={errors.description} onChange={(event) => setDescription(event.target.value)} />
    <div className="entry-lines business-form__control-start" role="group" aria-label="Parcelas da fatura">
      {shown.map((row) => <div key={row.id} className="bill-charge">
        <ChoiceControl type="checkbox" tone="primary" id={id + row.id} checked={selected.includes(row.id)}
          onChange={(on) => setSelected(on ? [...selected, row.id] : selected.filter((value) => value !== row.id))}
          label={<>{row.supplier}<small>{row.credit ? 'Crédito' : `Parcela ${row.sequence}/${row.installments}`} de {formatDate(row.purchased_on)}{row.receipt && `, recibo ${row.receipt}`}{row.closing_on !== bill.cycle_on && `, previsto para ${formatDate(row.closing_on)}`}</small></>} />
        <span>{formatMoney(row.amount)}</span>
      </div>)}
      {(hidden > 0 || others) && <CompactButton icon={others ? 'fa-chevron-up' : 'fa-chevron-down'} onClick={() => setOthers(!others)}>
        {others ? 'Ocultar as de outros ciclos' : `Mostrar ${hidden} de outros ciclos`}</CompactButton>}
      {errors.charges && <p role="alert" className="formField__error">{errors.charges}</p>}
    </div>
    <MoneyField label="Total da fatura do banco" value={printed} onValueChange={setPrinted} error={errors.printed_total} />
    <p className="formField__hint business-form__control-start entry-hint">Opcional, para conferir. Não muda o que será pago.</p>
    <dl className="entry-summary" aria-live="polite">
      {credits > 0 && <><div><dt>Compras</dt><dd>{formatCents(purchases)}</dd></div><div><dt>Créditos</dt><dd>- {formatCents(credits)}</dd></div></>}
      <div><dt>Total da fatura</dt><dd>{formatCents(total)}</dd></div>
      {toCents(printed) > 0 && <div><dt>Diferença</dt><dd>{formatCents(difference)}</dd></div>}
    </dl>
    {credits > purchases && <p role="status" className="formField__hint">Sobram {formatCents(credits - purchases)} de crédito para a próxima fatura.</p>}
    {toCents(printed) > 0 && difference !== 0 && <p role="status" className="formField__error entry-links">
      <span>{difference > 0 ? `O banco cobra ${formatCents(difference)} a mais. Falta alguma compra ou encargo.` : `O banco cobra ${formatCents(-difference)} a menos. Desmarque o que não veio na fatura ou confira se há crédito a registrar.`}</span>
      {difference > 0 && onCharge && <CompactButton icon="fa-plus" onClick={addCharge}>Lançar encargo</CompactButton>}</p>}
    {errors._form && <p role="alert" className="formField__error">{errors._form}</p>}
    <MainFormActions inline processing={form.processing} onCancel={onClose} submit="Fechar fatura" />
  </form>;
}

// Junta as parcelas do ciclo em uma fatura. Nenhum dinheiro se move, e nenhuma despesa nasce aqui.
export default function CloseBillDialog({ card: initial, cycle: first, cards, today, onCharge, onClose, onSaved }: {
  card: string; cycle?: string; cards: CardOption[]; today: string; onCharge?: (card: string, bill: string) => void; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const resolve = useContextUrl();
  const [card, setCard] = useState(initial || (cards.length === 1 ? cards[0].value : ''));
  const [cycle, setCycle] = useState(first);
  const [loaded, setLoaded] = useState<{ url: string; bill?: PreparedBill; failure?: string }>();
  const url = card ? resolve(`${billsPath}/preparar?card=${card}${cycle ? `&cycle=${cycle}` : ''}`) : '';
  useEffect(() => {
    if (!url) return;
    const request = new AbortController();
    apiRequest<PreparedBill>(url, { signal: request.signal }).then((bill) => setLoaded({ url, bill }),
      (error: Error) => { if (!request.signal.aborted) setLoaded({ url, failure: error.message }); });
    return () => request.abort();
  }, [url]);
  const current = loaded?.url === url ? loaded : undefined;
  return <Modal open bootstrap manageFocus form size="large" title="Fechar fatura" onClose={onClose}>
    {initial ? <p className="entry-dialog__subject">{cards.find(({ value }) => value === card)?.label ?? current?.bill?.card}</p>
      : <div className="business-form"><Select label="Cartão" required searchable value={card} onChange={(value) => { setCard(value); setCycle(undefined); }}
        options={[{ value: '', label: 'Selecione' }, ...cards]} /></div>}
    {!current?.bill?.charges.length && <p><Button tone="white" onClick={onClose}>Cancelar</Button></p>}
    {current?.failure && <p role="alert" className="formField__error">{current.failure}</p>}
    {url && !current && <p role="status">Carregando...</p>}
    {current?.bill && <Editor key={url} bill={current.bill} today={today} onCycle={setCycle} onCharge={onCharge && ((next) => onCharge(card, next))} onClose={onClose} onSaved={onSaved} />}
  </Modal>;
}
