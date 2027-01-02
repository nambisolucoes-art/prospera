import { useEffect, useState } from 'react';
import BusyRegion from '@/components/BusyRegion/BusyRegion';
import EditableTable from '@/components/FormTable/EditableTable';
import { DateField, Field, MoneyField, Select } from '@/components/MainForm/FormFields';
import RowDialog from '@/components/Modal/RowDialog';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest, type ApiErrors } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatCents, formatMoney, fromCents, toCents } from '@/utils/money';
import type { Option } from '@/app/modules/finance/shared/Finance.types';
import CheckFields, { emptyCheck, useCheckOptions } from '@/app/modules/finance/checks/CheckFields';
import { checksPath, type CheckDraft, type CheckRow } from '@/app/modules/finance/checks/Check.types';
import CardSaleFields, { useCardSimulation } from '@/app/modules/finance/cards/CardSaleFields';
import { useAccountBalance } from '@/app/modules/finance/shared/useAccountBalance';
import { cardModalities, useEntryScope, type CardKind } from './Entry.types';
import CorporatePurchaseFields, { usePurchaseSimulation } from '@/app/modules/finance/corporate/CorporatePurchaseFields';
import { validCount } from '@/app/modules/finance/shared/InstallmentCount';
import { rowErrors } from './entryMath';
import {
  PURCHASE_LIMIT, cardFor, cardPayload, checkText, newPayment, purchasePayload, usesCard, usesCheck, usesCorporateCard, type ChosenCheck, type PaymentState,
} from './settlementMath';

type PaymentMethod = Option & { behavior?: string; card_kind?: CardKind };

const required: Partial<Record<keyof CheckDraft, string>> = {
  registered_on: 'Informe a data.', good_on: 'Informe a data.', financial_account_id: 'Selecione a conta.', number: 'Informe o número.', holder: 'Informe o titular.',
};
const issuer: typeof required = { bank_id: 'Selecione o banco.', branch: 'Informe a agência.', account_number: 'Informe a conta.' };

function missingCheck(draft: CheckDraft): ApiErrors {
  const fields = { ...required, ...(draft.kind === 'own' ? {} : issuer) };
  return Object.fromEntries(Object.entries(fields).filter(([name]) => !draft[name as keyof CheckDraft].trim()).map(([name, message]) => [`check.new.${name}`, message]));
}

// Cheques que podem quitar deste lado, buscados ao abrir a lista e a cada busca.
function useAvailableChecks(use: 'receipt' | 'payment') {
  const resolve = useContextUrl();
  const [query, setQuery] = useState<{ text: string }>();
  const [found, setFound] = useState<{ query?: { text: string }; checks: CheckRow[]; failed?: boolean }>({ checks: [] });
  useEffect(() => {
    if (!query) return;
    const request = new AbortController();
    const timer = window.setTimeout(() => {
      apiRequest<{ checks: CheckRow[] }>(resolve(`${checksPath}/disponiveis?${new URLSearchParams({ use, search: query.text })}`), { signal: request.signal })
        .then(({ checks }) => setFound({ query, checks }))
        .catch(() => { if (!request.signal.aborted) setFound({ query, checks: [], failed: true }); });
    }, query.text ? 250 : 0);
    return () => { window.clearTimeout(timer); request.abort(); };
  }, [query, resolve, use]);
  const loading = found.query !== query;
  return { checks: loading ? [] : found.checks, loading, failed: !loading && found.failed, searching: Boolean(query?.text), search: (text: string) => setQuery({ text }) };
}

function PaymentDialog({ title, initial, cents, on, dateLabel, methods, outgoing, taken, errors, suggest, onSave, onClose }: {
  title: string; initial: PaymentState; cents: number; on: string; dateLabel?: string; methods: PaymentMethod[]; outgoing: boolean; errors: ApiErrors;
  // Cheques já usados nas outras linhas.
  taken: number[];
  // Presente ao adicionar: linha em branco e o que ainda falta depois de guardar a atual.
  suggest?: (after: PaymentState, cents: number) => { payment: PaymentState; cents: number };
  onSave: (payment: PaymentState, cents: number) => void; onClose: () => void;
}) {
  const { options } = useEntryScope();
  const { props: { auth } } = useApiPage();
  const [payment, setPayment] = useState(initial);
  const [value, setValue] = useState(fromCents(cents));
  const [attempted, setAttempted] = useState(false);
  const change = (next: Partial<PaymentState>) => setPayment({ ...payment, ...next });
  const amount = toCents(value);
  const date = payment.effective_on ?? on;
  const method = payment.payment_method_id;
  // Na saída, o saldo evita escolher uma conta sem dinheiro.
  const balance = useAccountBalance(outgoing ? payment.financial_account_id : '', date);
  const card = usesCard(methods, method) ? cardFor(methods, method, payment.card) : undefined;
  const sale = cardPayload(card, options.terminals, amount);
  const simulation = useCardSimulation(sale, card ? amount : 0, date);
  const inactive = Boolean(card?.terminal_id) && !options.terminals.some((terminal) => terminal.value === card?.terminal_id);
  const purchase = usesCorporateCard(methods, method) ? payment.purchase ?? {} : undefined;
  const corporateId = purchasePayload(purchase, options.corporate_cards).corporate_card_id;
  const stopped = Boolean(purchase?.corporate_card_id) && !options.corporate_cards.some((corporate) => corporate.value === purchase?.corporate_card_id);
  const buying = usePurchaseSimulation(purchase, stopped ? null : corporateId, amount, date);
  const check = usesCheck(methods, method) ? payment.check ?? {} : undefined;
  const canSee = auth.permissions.includes('account.checks.view');
  const canCreate = auth.permissions.includes('account.checks.create');
  const draft = check && !check.chosen ? check.draft ?? (canSee ? undefined : emptyCheck(outgoing ? 'own' : 'third_party', date)) : undefined;
  const available = useAvailableChecks(outgoing ? 'payment' : 'receipt');
  const checkOptions = useCheckOptions(draft !== undefined);
  // Ao corrigir, o cheque da baixa antiga ainda não voltou a ficar disponível.
  const former = initial.check?.chosen;
  const held = former && !available.loading && !available.searching && !available.checks.some(({ id }) => id === former.id) ? [former] : [];
  const checks: ChosenCheck[] = [...held, ...available.checks.filter(({ id }) => !taken.includes(id))];
  const checkOption = (row: ChosenCheck) => ({ value: String(row.id), label: `${checkText(row)}, ${formatMoney(row.amount)}` });
  const startCheck = () => change({ check: { draft: emptyCheck(outgoing ? 'own' : 'third_party', date) } });
  const pickCheck = (id: string) => {
    const chosen = checks.find((row) => String(row.id) === id);
    change({ check: { chosen } });
    if (chosen) setValue(chosen.amount);
  };
  // A conta do servidor chega depois: a soma errada não pode fechar a janela antes dela.
  const adjusted = (sale.schedule ?? (purchase && purchasePayload(purchase, [], amount).schedule)) as { amount: string }[] | null | undefined;
  const unbalanced = (card || purchase) && adjusted && adjusted.reduce((sum, row) => sum + toCents(row.amount), 0) !== amount;
  const missing = (): ApiErrors => ({
    ...(method ? {} : { payment_method_id: 'Selecione a forma.' }),
    ...(dateLabel && !date ? { effective_on: 'Informe a data.' } : dateLabel && date > options.today ? { effective_on: 'A data não pode ser futura.' } : {}),
    ...(amount > 0 ? {} : { amount: 'Informe um valor maior que zero.' }),
    ...(!method || card || purchase || check || payment.financial_account_id ? {} : { financial_account_id: 'Selecione o caixa ou banco.' }),
    ...(draft ? missingCheck(draft) : check && !check.chosen ? { 'check.id': 'Selecione o cheque.' } : {}),
    ...(card && !sale.terminal_id ? { 'card.terminal_id': 'Selecione a maquineta.' } : {}),
    ...(card && !sale.modality ? { 'card.modality': 'Selecione a modalidade.' } : {}),
    ...(card && sale.modality === 'installments' && !validCount(sale.installments, 2, Math.max(2, options.terminals.find(({ value: id }) => id === sale.terminal_id)?.limit ?? 12))
      || purchase && !validCount(purchase.installments ?? 1, 1, PURCHASE_LIMIT) ? { 'card.installments': 'Confira a quantidade de parcelas.' } : {}),
    ...(unbalanced ? { 'card.schedule': 'A soma das parcelas precisa fechar com o valor.' } : {}),
    ...(purchase && !corporateId ? { 'card.corporate_card_id': 'Selecione o cartão de crédito.' } : {}),
  });
  // Corrigido o campo, o erro dele sai na hora. O que o servidor recusou vale até a linha mudar.
  const failed = { ...(payment === initial && amount === cents ? errors : {}), ...(attempted ? missing() : {}) };
  const terminalError = !options.terminals.length ? 'Nenhuma maquineta ativa. Cadastre em Cadastros financeiros, Maquinetas.'
    : inactive ? `${card?.terminal_name ?? 'A maquineta'} está inativa. Reative-a ou escolha outra.`
      : simulation.current ? simulation.current.errors['card.terminal_id'] : failed['card.terminal_id'];
  const corporateError = !options.corporate_cards.length ? 'Nenhum cartão ativo. Cadastre em Cadastros financeiros, Cartões de crédito.'
    : stopped ? `${purchase?.card_name ?? 'O cartão'} está inativo. Reative-o ou escolha outro.` : failed['card.corporate_card_id'];

  function save(again: boolean) {
    const next = missing();
    setAttempted(true);
    // O que a simulação recusou já está à vista nos campos.
    if (Object.keys(next).length || inactive || stopped || Object.keys({ ...simulation.current?.errors, ...buying.current?.errors }).length) return false;
    onSave(draft ? { ...payment, check: { draft } } : payment, amount);
    if (again && suggest) {
      setAttempted(false);
      const following = suggest(payment, amount);
      setPayment(following.payment);
      setValue(fromCents(following.cents));
    }
    return true;
  }

  const reference = <Field label={card || purchase ? 'Recibo' : 'Referência'} layout="stacked" maxLength={120} value={payment.reference} error={failed.reference}
    onChange={(event) => change({ reference: event.target.value })} />;
  return <RowDialog title={title} size={card || purchase ? 'large' : undefined} again={suggest !== undefined} onSave={save} onClose={onClose}>
    <div key={payment.key}>
      <div className="form-grid">
        <div data-span="6"><Select label="Forma" layout="stacked" required searchable value={method} error={failed.payment_method_id}
          options={[{ value: '', label: 'Selecione' }, ...methods]} onChange={(next) => change(next === method ? {} : { payment_method_id: next, check: undefined })} /></div>
        <div data-span="6">{card ? <Select label="Maquineta" layout="stacked" required searchable value={inactive ? '' : sale.terminal_id ?? ''} error={terminalError}
          options={[{ value: '', label: 'Selecione' }, ...options.terminals]}
          onChange={(terminal_id) => change({ card: { ...card, terminal_id, first_on: undefined, schedule: undefined } })} />
          : purchase ? <Select label="Cartão de crédito" layout="stacked" required searchable value={stopped ? '' : corporateId ?? ''} error={corporateError}
            options={[{ value: '', label: 'Selecione' }, ...options.corporate_cards]}
            onChange={(corporate_card_id) => change({ purchase: { installments: purchase.installments, corporate_card_id } })} />
            : check ? <Select label="Cheque" layout="stacked" required searchable value={check.chosen ? String(check.chosen.id) : draft ? 'new' : ''}
              error={failed['check.id'] ?? failed.check} placeholder="Selecione" onSearch={canSee ? available.search : undefined} loadingMenu={canSee && available.loading}
              current={check.chosen ? checkOption(check.chosen) : draft && { value: 'new', label: 'Novo cheque' }} options={checks.map(checkOption)}
              emptyText={available.failed ? 'Não foi possível buscar. Tente de novo.' : 'Nenhum cheque disponível.'}
              menuAction={canCreate && !draft ? { label: 'Cadastrar cheque', onSelect: startCheck } : undefined}
              onChange={pickCheck} />
            : <>
              <Select label="Caixa ou banco" layout="stacked" required searchable value={payment.financial_account_id} error={failed.financial_account_id}
                options={[{ value: '', label: 'Selecione' }, ...options.accounts]} onChange={(next) => change({ financial_account_id: next })} />
              {balance !== null && <p className="formField__hint entry-line__hint">Saldo: {formatMoney(balance)}</p>}
            </>}</div>
        {dateLabel && <div data-span="6"><DateField label={dateLabel} layout="stacked" required value={date} max={options.today} error={failed.effective_on}
          onChange={(effective_on) => change({ effective_on })} /></div>}
        <div data-span="6"><MoneyField label="Valor" layout="stacked" required disabled={Boolean(check?.chosen)} value={value} error={failed.amount}
          onValueChange={setValue} /></div>
        {!card && !purchase && <div data-span="6">{reference}</div>}
      </div>
      {draft && (checkOptions.options ? <div className="form-grid check-fields">
        <CheckFields layout="stacked" value={draft} options={checkOptions.options} kinds={[draft.kind]} amount={false}
          errors={rowErrors(failed, 'check.new.')} onChange={(next) => change({ check: { draft: next } })} /></div>
        : checkOptions.failure ? <p role="alert" className="formField__error">{checkOptions.failure}</p> : <BusyRegion busy label="Carregando" />)}
      {card && <CardSaleFields card={card} kind={methods.find((option) => option.value === method)?.card_kind} simulation={simulation} amount={amount} soldOn={date}
        prefix="card" errors={failed} onChange={(next) => change({ card: next })}>{reference}</CardSaleFields>}
      {purchase && <CorporatePurchaseFields purchase={purchase} simulation={buying} cardId={stopped ? null : corporateId} amount={amount} on={date} prefix="card" errors={failed}
        onChange={(next) => change({ purchase: next })}>{reference}</CorporatePurchaseFields>}
    </div>
  </RowDialog>;
}

// Formas de uma baixa, em tabela. Cada uma é preenchida em janela, já com o que falta.
export default function PaymentLines({ payments, amounts, due, on, dateLabel, forecast = '', methods, outgoing, prefix, label, name, error, errors, onChange }: {
  payments: PaymentState[]; amounts: number[]; due: number; on: string;
  // Com o rótulo, cada linha tem a própria data.
  dateLabel?: string;
  forecast?: string; methods: PaymentMethod[]; outgoing: boolean; prefix: string; label: string;
  // Como uma linha é chamada: recebimento, pagamento ou forma.
  name: string;
  // Erro da tabela inteira, como a soma que não fecha.
  error?: string;
  errors: ApiErrors; onChange: (payments: PaymentState[]) => void;
}) {
  const { options } = useEntryScope();
  const { props: { auth } } = useApiPage();
  // Sem ver nem cadastrar cheques, a forma não serve para nada.
  const usable = auth.permissions.some((permission) => permission === 'account.checks.view' || permission === 'account.checks.create')
    ? methods : methods.filter(({ behavior }) => behavior !== 'instrument');
  const [editing, setEditing] = useState<{ payment: PaymentState; cents: number; adding: boolean }>();
  const paid = amounts.reduce((sum, amount) => sum + amount, 0);
  const account = options.accounts.length === 1 ? options.accounts[0].value : '';
  const dateOf = (payment?: PaymentState) => payment?.effective_on ?? on;
  const failure = (index: number) => Object.values(rowErrors(errors, `${prefix}.${index}.`))[0];
  const place = (payment: PaymentState) => {
    const method = payment.payment_method_id;
    if (usesCard(methods, method)) {
      const sale = cardPayload(cardFor(methods, method, payment.card), options.terminals);
      return [options.terminals.find(({ value }) => value === sale.terminal_id)?.label ?? payment.card?.terminal_name,
        sale.installments > 1 ? `${sale.installments}x` : cardModalities.find(({ value }) => value === sale.modality)?.label].filter(Boolean).join(', ');
    }
    if (usesCorporateCard(methods, method)) {
      const bought = purchasePayload(payment.purchase, options.corporate_cards);
      return [options.corporate_cards.find(({ value }) => value === bought.corporate_card_id)?.label ?? payment.purchase?.card_name, `${bought.installments}x`].filter(Boolean).join(', ');
    }
    const check = payment.check?.chosen ?? payment.check?.draft;
    if (usesCheck(methods, method)) return check ? checkText(check) : '';
    return options.accounts.find(({ value }) => value === payment.financial_account_id)?.label ?? '';
  };

  function save(payment: PaymentState, cents: number) {
    const others = payments.reduce((sum, row, index) => row.key === payment.key ? sum : sum + amounts[index], 0);
    // As outras linhas guardam o valor à mostra. Esta acompanha o total enquanto for igual ao que falta. O cheque tem valor próprio.
    const next = { ...payment, effective_on: dateLabel ? dateOf(payment) : undefined, amount: cents === due - others && !usesCheck(methods, payment.payment_method_id) ? undefined : fromCents(cents) };
    const rows = payments.map((row, index) => row.key === payment.key ? next : { ...row, amount: fromCents(amounts[index]) });
    onChange(rows.some(({ key }) => key === payment.key) ? rows : [...rows, next]);
  }

  return <>
    <EditableTable label={label} required error={error} rowInvalid={(index) => failure(index) !== undefined}
      rows={payments} rowKey={({ key }) => key} rowName={(_, index) => `${name} ${index + 1}`} empty={`Nenhum ${name === 'forma' ? 'valor' : name} adicionado.`}
      addLabel={`Adicionar ${name}`} editLabel="Editar" onEdit={(payment, index) => setEditing({ payment, cents: amounts[index], adding: false })}
      onAdd={() => setEditing({
        payment: { ...newPayment(payments.length ? '' : forecast, account), effective_on: dateLabel && dateOf(payments[payments.length - 1]) }, cents: Math.max(0, due - paid), adding: true,
      })}
      onRemove={(keys) => onChange(payments.map((row, index) => ({ ...row, amount: fromCents(amounts[index]) })).filter(({ key }) => !keys.includes(key)))}
      totals={[
        ...(payments.length && due !== paid ? [{ label: due > paid ? 'Faltam' : 'Excedem', value: formatCents(Math.abs(due - paid)), tone: 'danger' as const }] : []),
        { label: 'Total', value: formatCents(paid) },
      ]} columns={[
        ...(dateLabel ? [{ label: 'Data', className: 'form-table__wide form-table__short', render: (payment: PaymentState) => formatDate(dateOf(payment)) }] : []),
        { label: 'Forma', render: (payment, index) => <>{methods.find(({ value }) => value === payment.payment_method_id)?.label ?? 'Não escolhida'}
          <small className="form-table__narrow entry-marks">{[dateLabel && formatDate(dateOf(payment)), place(payment)].filter(Boolean).join(', ')}</small>
          {failure(index) && <span role="alert" className="formField__error">{failure(index)}</span>}</> },
        { label: 'Conta, cartão ou cheque', className: 'form-table__wide', render: place },
        { label: 'Referência', className: 'form-table__wide', render: ({ reference }) => reference },
        { label: 'Valor', className: 'form-table__amount', render: (_, index) => formatCents(amounts[index]) },
      ]} />
    {editing && <PaymentDialog title={`${editing.adding ? 'Adicionar' : 'Editar'} ${name}`} initial={editing.payment} cents={editing.cents} on={on} dateLabel={dateLabel}
      methods={usable} outgoing={outgoing}
      taken={payments.flatMap(({ key, check }) => key !== editing.payment.key && check?.chosen ? [check.chosen.id] : [])}
      errors={editing.adding ? {} : rowErrors(errors, `${prefix}.${payments.findIndex(({ key }) => key === editing.payment.key)}.`)}
      suggest={editing.adding ? (after, cents) => ({ payment: { ...newPayment('', account), effective_on: after.effective_on }, cents: Math.max(0, due - paid - cents) }) : undefined}
      onSave={save} onClose={() => setEditing(undefined)} />}
  </>;
}
