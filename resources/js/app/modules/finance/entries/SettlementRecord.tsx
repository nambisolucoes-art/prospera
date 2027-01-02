import { useCallback, useContext, useEffect, useRef, useState } from 'react';
import BusyRegion from '@/components/BusyRegion/BusyRegion';
import Button from '@/components/Button/Button';
import CardBox from '@/components/CardBox/CardBox';
import FactList from '@/components/FactList/FactList';
import FormTable from '@/components/FormTable/FormTable';
import { MainFormFooter } from '@/components/MainForm/MainForm';
import Modal from '@/components/Modal/Modal';
import { RecordTabTitle } from '@/components/PageTabs/RecordTabs';
import { RecordFormContext } from '@/components/PageTabs/RecordTabsContext';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useContextUrl } from '@/hooks/useContextUrl';
import { useMediaQuery } from '@/hooks/useMediaQuery';
import { askToLeave } from '@/utils/leaveGuard';
import { apiRequest } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatCents, formatMoney, toCents } from '@/utils/money';
import DueDate from '@/app/modules/finance/shared/DueDate';
import SettlementForm, { type SettledResult } from './SettlementForm';
import { statusLabels, useEntryScope, type Direction, type EntryDetails } from './Entry.types';
import './Entries.css';

// Um lançamento da sequência, com as parcelas marcadas nele.
export type SettlementStep = { entry: number; number: number; counterparty: string; installments: number[] };
// Sem resultado, o lançamento foi pulado e nada foi registrado nele.
export type SettlementOutcome = { step: SettlementStep; result?: SettledResult };

function Step({ step, submit, onSettled, onSkip, onReady }: {
  step: SettlementStep; submit: string; onSettled: (result: SettledResult) => Promise<unknown>; onSkip?: () => void; onReady: () => void;
}) {
  const { text, direction } = useEntryScope();
  const record = useContext(RecordFormContext);
  const resolve = useContextUrl();
  const columnCount = useMediaQuery('(max-width: 1099px)') ? 3 : 6;
  const [entry, setEntry] = useState<EntryDetails>();
  const [failure, setFailure] = useState('');
  const load = useCallback((signal?: AbortSignal) => apiRequest<EntryDetails>(resolve(`${text.path}/${step.entry}`), { signal })
    .then((details) => { setEntry(details); setFailure(''); })
    .catch((error: unknown) => { if (!signal?.aborted) setFailure(error instanceof Error ? error.message : 'Não foi possível carregar.'); }),
  [resolve, step.entry, text.path]);
  useEffect(() => {
    const request = new AbortController();
    void load(request.signal);
    return () => request.abort();
  }, [load]);

  // Carregado depois de uma falha: o botão em foco saiu da tela.
  const loaded = entry !== undefined;
  useEffect(() => { if (loaded && document.activeElement === document.body) onReady(); }, [loaded]);

  const skip = onSkip && (() => { if (!askToLeave(onSkip)) onSkip(); });
  const footer = <MainFormFooter><Button tone="white" onClick={record?.cancel}>Cancelar</Button>
    {skip && <Button tone="primary" onClick={skip}>Pular</Button>}</MainFormFooter>;
  if (!entry) return failure ? <div className="business-form"><p role="alert" className="formField__error">{failure}</p>
    <Button tone="primary" onClick={() => void load()}>Tentar novamente</Button>{footer}</div>
    : <BusyRegion busy label="Carregando lançamento" />;
  if (entry.status === 'canceled' || !entry.installments.some(({ balance }) => toCents(balance) > 0)) return <div className="business-form">
    <p role="status">O lançamento {entry.number}, de {entry.counterparty.label}, não tem mais saldo em aberto.</p>{footer}</div>;

  return <>
    {failure && <p role="alert" className="formField__error">{failure}</p>}
    <SettlementForm entry={entry} chosen={step.installments} submit={submit} onSkip={skip} onReload={() => load()} onSaved={onSettled}
      header={({ selected }) => <section className="business-form__section settlement-title" aria-label="Lançamento">
        <FactList blocks facts={[
          [direction === 'receivable' ? 'Cliente' : 'Fornecedor', entry.counterparty.label], ['CPF ou CNPJ', entry.counterparty.document], ['Lançamento', String(entry.number)],
          ['Descrição', entry.description ?? entry.items[0]?.description], ['Documento', entry.document_number],
        ]} />
        <FormTable label="Parcelas selecionadas" title="Parcelas selecionadas" striped columnCount={columnCount} header={<>
          <th scope="col" className="entry-cell--sequence">Parcela</th><th scope="col">Vencimento</th><th scope="col" className="form-table__wide form-table__short">Situação</th>
          <th scope="col" className="form-table__wide form-table__amount">Valor</th><th scope="col" className="form-table__wide form-table__amount">Já quitado</th><th scope="col" className="form-table__amount">Saldo</th></>}>
          {entry.installments.filter(({ id }) => selected.includes(String(id))).map((row) => <tr key={row.id}><td className="entry-cell--sequence">{row.sequence}/{entry.last_sequence}</td>
            <td><DueDate on={row.due_on} late={row.overdue} /></td><td className="form-table__wide form-table__short"><TableLabel tone={statusLabels[row.status].tone}>{statusLabels[row.status].label}</TableLabel></td>
            <td className="form-table__wide form-table__amount">{formatMoney(row.amount)}</td><td className="form-table__wide form-table__amount">{formatMoney(row.settled)}</td>
            <td className="form-table__amount"><strong>{formatMoney(row.balance)}</strong></td></tr>)}
          {!selected.length && <tr><td colSpan={columnCount}>Marque ao menos uma parcela.</td></tr>}
        </FormTable>
      </section>} />
  </>;
}

// Aba Quitação: um lançamento, ou vários em sequência. O que já foi salvo fica, mesmo que a pessoa pare no meio.
export default function SettlementRecord({ steps, onProgress }: {
  steps: SettlementStep[]; onProgress: (done: SettlementOutcome[]) => void;
}) {
  const { text } = useEntryScope();
  const record = useContext(RecordFormContext);
  const [index, setIndex] = useState(0);
  const done = useRef<SettlementOutcome[]>([]);
  const step = steps[index];
  const last = index === steps.length - 1;
  const section = useRef<HTMLElement>(null);
  useEffect(() => { if (index > 0) section.current?.focus({ preventScroll: true }); }, [index]);

  async function advance(result?: SettledResult) {
    done.current = [...done.current, { step, result }];
    onProgress(done.current);
    if (last) return record?.saved();
    setIndex(index + 1);
    window.scrollTo({ top: 0, behavior: 'instant' });
  }

  return <section ref={section} tabIndex={-1} className="record-tabs__editor entry-form">
    <RecordTabTitle>Quitação da {text.entry} {step.number}{steps.length > 1 && <small className="settlement-progress" role="status"> Título {index + 1} de {steps.length}</small>}</RecordTabTitle>
    <CardBox><Step key={step.entry} step={step} submit={last ? 'Salvar' : 'Salvar e abrir o próximo'} onSettled={advance} onReady={() => section.current?.focus({ preventScroll: true })}
      onSkip={steps.length > 1 ? () => void advance() : undefined} /></CardBox>
  </section>;
}

const outcomes = {
  full: { label: 'Quitado', tone: 'success', one: 'quitado integralmente', many: 'quitados integralmente' },
  partial: { label: 'Parcial', tone: 'info', one: 'quitado parcialmente', many: 'quitados parcialmente' },
  skipped: { label: 'Pulado', tone: 'warning', one: 'pulado', many: 'pulados' },
  pending: { label: 'Pendente', tone: 'danger', one: 'pendente', many: 'pendentes' },
} as const;

// Ao terminar ou parar uma sequência: o que foi quitado, pulado ou nem chegou a ser aberto.
export function SettlementSummary({ steps, done, direction, onClose }: {
  steps: SettlementStep[]; done: SettlementOutcome[]; direction: Direction; onClose: () => void;
}) {
  const columnCount = useMediaQuery('(max-width: 1099px)') ? 3 : 5;
  const rows = steps.map((step) => {
    const outcome = done.find((item) => item.step === step);
    const result = outcome?.result;
    const kind: keyof typeof outcomes = !outcome ? 'pending' : !result ? 'skipped' : result.remaining > 0 ? 'partial' : 'full';
    return { step, result, kind };
  });
  const paid = rows.reduce((total, { result }) => total + (result?.paid ?? 0), 0);
  const counts = (Object.keys(outcomes) as (keyof typeof outcomes)[]).map((kind) => ({ kind, count: rows.filter((row) => row.kind === kind).length }))
    .filter(({ count }) => count > 0).map(({ kind, count }) => `${count} ${count === 1 ? outcomes[kind].one : outcomes[kind].many}`);
  return <Modal open bootstrap manageFocus size="large" title="Resumo da quitação" onClose={onClose}>
    <p className="entry-dialog__subject">{steps.length} títulos: {counts.join(', ')}</p>
    <FormTable label="Títulos da sequência" title="Títulos da sequência" striped columnCount={columnCount}
      footer={<div className="form-table__totals"><span>Total: {formatCents(paid)}</span></div>} header={<>
        <th scope="col" className="entry-cell--sequence">Número</th><th scope="col">{direction === 'receivable' ? 'Cliente' : 'Fornecedor'}</th>
        <th scope="col" className="form-table__wide form-table__short">Situação</th>
        <th scope="col" className="form-table__amount">{direction === 'receivable' ? 'Recebido' : 'Pago'}</th><th scope="col" className="form-table__amount form-table__wide">Saldo do título</th></>}>
      {rows.map(({ step, result, kind }) => <tr key={step.entry}><td className="entry-cell--sequence">{step.number}</td><td>{step.counterparty}
          <span className="form-table__narrow"><TableLabel tone={outcomes[kind].tone}>{outcomes[kind].label}</TableLabel>
            {kind === 'partial' && result && <small className="entry-marks">Saldo {formatCents(result.remaining)}</small>}</span></td>
        <td className="form-table__wide form-table__short"><TableLabel tone={outcomes[kind].tone}>{outcomes[kind].label}</TableLabel></td>
        <td className="form-table__amount">{result ? formatCents(result.paid) : ''}</td><td className="form-table__amount form-table__wide">{result ? formatCents(result.remaining) : ''}</td></tr>)}
    </FormTable>
  </Modal>;
}
