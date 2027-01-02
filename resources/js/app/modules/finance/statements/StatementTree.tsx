import { useState, type ReactNode } from 'react';
import Link from '@/components/AppLink/AppLink';
import BranchDisclosure from '@/components/BranchDisclosure/BranchDisclosure';
import ExpandActions from '@/components/ExpandActions/ExpandActions';
import MainTablePagination from '@/components/MainTable/MainTablePagination';
import RowToggle from '@/components/RowToggle/RowToggle';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { formatDate } from '@/utils/businessDates';
import { formatMoney, fromCents, toCents } from '@/utils/money';
import type { StatementLine, StatementPage, StatementPart } from './Statement.types';
import './Statement.css';

type Props = Pick<Exclude<StatementPage, { pending: true }>, 'rows' | 'days' | 'summary'> & {
  // Sem conta escolhida, a árvore fica vazia.
  selected: boolean;
  // Nome do saldo da conta: Saldo, A receber ou A pagar.
  balance: string;
  // O filtro esconde linhas, e o saldo continua sendo o da conta inteira.
  real: boolean;
  position: (value: string) => string;
  previous: string;
  actions: ReactNode;
  composed: (line: StatementLine) => boolean;
  readParts: (line: StatementLine) => Promise<StatementPart[]>;
  onBill: (id: number) => void;
  // Janela da operação, quando ela tem uma que este usuário pode ver.
  opener: (line: StatementLine) => (() => void) | undefined;
};

const OPENING = 'opening';
const kindOf = (value: string) => toCents(value) < 0 ? 'D' : 'C';
const absolute = (value: string) => formatMoney(fromCents(Math.abs(toCents(value))));

/** A descrição sem o tipo e sem o nome, que já aparecem na mesma linha. */
function subject(line: StatementLine) {
  let text = line.description ?? '';
  if (line.counterparty) text = text.split(` do ${line.counterparty}`).join('').replace(`${line.counterparty}, `, '').replace(line.counterparty, '');
  return text.replace(new RegExp(`^${line.type}(, )?`), '').replace(/[\s,]+$/, '').trim();
}

// O extrato em árvore: cada dia abre com as movimentações dentro e fecha com o saldo do dia.
export default function StatementTree({ selected, rows, days, summary, balance, real, position, previous, actions, composed, readParts, onBill, opener }: Props) {
  const resolve = useContextUrl();
  const { url, navigate, props: { auth } } = useApiPage();
  const [closed, setClosed] = useState<string[]>([]);
  const [opened, setOpened] = useState<number[]>([]);
  // Composição de cada operação já aberta. Um texto é a falha da leitura.
  const [parts, setParts] = useState<Record<number, StatementPart[] | string>>({});
  const name = real ? `${balance} real` : balance;
  const first = selected && rows.current_page === 1;
  const dates = [...new Set(rows.data.map(({ date }) => date))];
  const groups = first ? [OPENING, ...dates] : dates;
  const toggleDay = (date: string) => setClosed(closed.includes(date) ? closed.filter((other) => other !== date) : [...closed, date]);

  function toggleLine(line: StatementLine) {
    if (opened.includes(line.id)) return setOpened(opened.filter((id) => id !== line.id));
    setOpened([...opened, line.id]);
    if (Array.isArray(parts[line.id])) return;
    void readParts(line).then((found) => found, (error: Error) => error.message).then((found) => setParts((current) => ({ ...current, [line.id]: found })));
  }

  function origin(line: StatementLine): ReactNode {
    const name = `${line.type} ${line.number}`;
    const open = opener(line);
    if (open) return <button type="button" className="statement__origin" aria-haspopup="dialog" onClick={open}>{name}</button>;
    if (!line.origin || !auth.permissions.includes(`account.${line.origin.direction}s.view`)) return name;
    return <Link className="statement__origin" href={resolve(`@/financeiro/${line.origin.direction === 'receivable' ? 'contas-a-receber' : 'contas-a-pagar'}?status=all&parcela=${line.origin.installment_id}`)}>{name}</Link>;
  }

  const amounts = (amount: string, total: string) => <>
    <div role="cell" className="statement__amount" data-tone={toCents(amount) === 0 ? undefined : toCents(amount) < 0 ? 'out' : 'in'}>{absolute(amount)}</div>
    <div role="cell" className="statement__kind"><abbr title={kindOf(amount) === 'C' ? 'Crédito' : 'Débito'}>{kindOf(amount)}</abbr></div>
    <div role="cell" className="statement__balance">{formatMoney(position(total))}</div>
  </>;

  function lineRow(line: StatementLine) {
    const details = [line.reversed_by && `Estornada pela operação ${line.reversed_by}`, line.reason && `Motivo: ${line.reason}`,
      subject(line), line.counterparty, line.tax_document, line.method].filter(Boolean).map((text) => ` - ${text}`).join('');
    const title = `${line.type} ${line.number}${details}${line.registered_on ? ` - Registrado em ${formatDate(line.registered_on)}` : ''}`;
    const open = opened.includes(line.id);
    const found = parts[line.id];
    return <div key={line.id} role="rowgroup" className="statement__entry">
      <div role="row" className="statement__row statement__line">
        <div role="cell" className="statement__document">{line.document}</div>
        <div role="cell" className="statement__description">
          {composed(line) && <RowToggle expanded={open} label={`${line.type} ${line.number}`} onToggle={() => toggleLine(line)} />}
          <div title={title}>{origin(line)}{details}{line.document && <small className="statement__compact">Nº doc. {line.document}</small>}</div>
        </div>
        {amounts(line.amount, line.balance)}
      </div>
      {composed(line) && <BranchDisclosure open={open}>
        {Array.isArray(found) ? found.map((part) => <div key={part.id} role="row" className="statement__row statement__part">
          <div role="cell" className="statement__document" />
          <div role="cell" className="statement__description"><div>{part.bill
            ? <button type="button" className="statement__origin" aria-haspopup="dialog" onClick={() => onBill(part.bill!)}>{part.name}</button> : part.name}{part.note && ` - ${part.note}`}</div></div>
          <div role="cell" className="statement__amount">{formatMoney(fromCents(toCents(line.amount) < 0 ? -toCents(part.amount) : toCents(part.amount)))}</div>
        </div>) : <p role="status" className="statement__row statement__part statement__status">{found ?? 'Carregando...'}</p>}
      </BranchDisclosure>}
    </div>;
  }

  function group(date: string, label: string, closing: string, complete: boolean, note: string, body: ReactNode) {
    const open = !closed.includes(date);
    return <div key={date} role="rowgroup" className="statement__day">
      <div role="row" className="statement__head"><div role="cell">
        <RowToggle expanded={open} label={label} onToggle={() => toggleDay(date)} /><strong>{label}</strong>{note && <small>{note}</small>}
        {!open && <span className="statement__closed">{name} do dia: {formatMoney(position(closing))}</span>}
      </div></div>
      <BranchDisclosure open={open}>
        <div className="statement__lines">{body}</div>
        <div role="row" className="statement__total"><div role="cell">{complete ? <>{name} do dia: {formatMoney(position(closing))}</> : 'Continua na próxima página'}</div></div>
      </BranchDisclosure>
    </div>;
  }

  function pageHref(number: number) {
    const target = new URL(rows.first_page_url, window.location.origin);
    target.searchParams.set('page', String(number));
    return target.pathname + target.search;
  }

  function changePageSize(size: string) {
    const next = new URL(url, window.location.origin);
    next.searchParams.delete('page');
    next.searchParams.set('per_page', size);
    void navigate(next.pathname + next.search, { preserveScroll: true });
  }

  return <div className="statement">
    <div className="statement__toolbar">
      <ExpandActions tourTarget="statement-expand" expanded={closed.length === 0} collapsed={groups.every((date) => closed.includes(date))}
        onExpand={() => setClosed([])} onCollapse={() => setClosed(groups)} />
      {actions}
    </div>
    <div role="table" aria-label="Extrato" data-tour="statement-tree">
      <div role="rowgroup"><div role="row" className="statement__row statement__columns">
        <div role="columnheader" className="statement__document">Número doc.</div><div role="columnheader">Descrição</div>
        <div role="columnheader" className="statement__amount">Valor</div><div role="columnheader" className="statement__kind">Tipo</div>
        <div role="columnheader" className="statement__balance" title={real ? 'Conta todas as movimentações, inclusive as que o filtro esconde' : undefined}>{name}</div>
      </div></div>
      {first && group(OPENING, formatDate(previous), summary.opening, true, '', <div role="row" className="statement__row statement__line">
        <div role="cell" className="statement__document">-</div><div role="cell" className="statement__description"><div>{balance} anterior</div></div>
        {amounts(summary.opening, summary.opening)}
      </div>)}
      {dates.map((date) => {
        const lines = rows.data.filter((line) => line.date === date);
        const day = days[date];
        return group(date, formatDate(date), day.closing, lines[lines.length - 1].id === day.last, lines[0].id === day.first ? '' : 'continuação', lines.map(lineRow));
      })}
    </div>
    {rows.total === 0 && <p className="statement__empty">{selected ? 'Nenhum registro para estes filtros.' : 'Selecione a conta para ver o extrato.'}</p>}
    {rows.total > 0 && <MainTablePagination total={rows.total} from={rows.from} to={rows.to} currentPage={rows.current_page} lastPage={rows.last_page} pageSize={rows.per_page}
      onPageSizeChange={changePageSize} toPage={pageHref} first={rows.prev_page_url ? rows.first_page_url : undefined} previous={rows.prev_page_url ?? undefined}
      next={rows.next_page_url ?? undefined} last={rows.next_page_url ? rows.last_page_url : undefined} />}
  </div>;
}
