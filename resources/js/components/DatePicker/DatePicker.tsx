import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import InputGroup from '@/components/InputGroup/InputGroup';
import TextInput from '@/components/TextInput/TextInput';
import { loadExternalScript } from '@/utils/loadExternalScript';
import { loadExternalStylesheet } from '@/utils/loadExternalStylesheet';
import { announceEdit } from '@/utils/leaveGuard';
import {
  dateCaret, previewDate, displayDate, displayMonth, isoDate, isoMonth, isValidDatePrefix, maskDate, maskMonth,
} from './DatePicker.utils';
import './DatePicker.css';

type DatePickerCollection = {
  datepicker: (options: Record<string, unknown> | string, value?: unknown) => DatePickerCollection;
  on: (events: string, handler: () => void) => DatePickerCollection;
  off: (events: string) => DatePickerCollection;
  data: (key: string) => { picker?: { 0?: HTMLElement } } | undefined;
};
type DatePickerRuntime = ((element: HTMLElement) => DatePickerCollection) & {
  fn?: { datepicker?: { dates?: Record<string, unknown> } };
};

const locale = {
  days: ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado', 'Domingo'],
  daysShort: ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'],
  daysMin: ['Do', 'Se', 'Te', 'Qu', 'Qu', 'Se', 'Sa', 'Do'],
  months: ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'],
  monthsShort: ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'],
  today: 'Hoje',
  clear: 'Limpar',
  format: 'dd/mm/yyyy',
};

async function loadRuntime(): Promise<DatePickerRuntime> {
  await loadExternalStylesheet('/assets/plugins/bootstrap-datepicker/css/bootstrap-datepicker.min.css');
  await loadExternalScript('/assets/js/jquery.min.js');
  await loadExternalScript('/assets/plugins/bootstrap-datepicker/js/bootstrap-datepicker.min.js');
  const runtime = (window as Window & { jQuery?: DatePickerRuntime }).jQuery;
  const dates = runtime?.fn?.datepicker?.dates;
  if (!runtime || !dates) throw new Error('Calendário indisponível.');
  dates['pt-BR'] ??= locale;
  return runtime;
}

/**
 * Bootstrap Datepicker of the Bold theme.
 * Receives and emits `AAAA-MM-DD`; partial typing is kept locally and only complete dates are emitted.
 */
export default function DatePicker({
  id, label, value, onChange, name, min, max, month = false, placeholder = month ? 'MM/AAAA' : 'DD/MM/AAAA',
  required = false, disabled = false, invalid = false, describedBy, onImpossible,
}: {
  id: string; label: string; value: string; onChange: (value: string) => void; name?: string;
  min?: string; max?: string; placeholder?: string; required?: boolean; disabled?: boolean;
  invalid?: boolean; describedBy?: string;
  // Avisa quando o que foi digitado não é uma data, para quem usa não repetir a mensagem.
  onImpossible?: (impossible: boolean) => void;
  // Escolhe só mês e ano, com valor `AAAA-MM`. Não muda depois de montado.
  month?: boolean;
}) {
  const show = month ? displayMonth : displayDate;
  const read = month ? isoMonth : isoDate;
  const mask = month ? maskMonth : maskDate;
  const complete = month ? 7 : 10;
  const input = useRef<HTMLInputElement>(null);
  const instance = useRef<DatePickerCollection | undefined>(undefined);
  const [display, setDisplay] = useState(() => show(value));
  const [invalidEntry, setInvalidEntry] = useState(false);
  const [loadFailed, setLoadFailed] = useState(false);
  const callback = useRef(onChange);
  callback.current = onChange;
  useEffect(() => { onImpossible?.(invalidEntry); }, [invalidEntry]);
  const emitted = useRef(value);
  const syncing = useRef(false);
  const pendingCaret = useRef<number | null>(null);
  const viewBase = useRef(new Date());
  const displayRef = useRef(display);

  function emit(next: string) {
    if (next === emitted.current) return;
    emitted.current = next;
    callback.current(next);
  }

  function edit(rawValue: string, caret: number) {
    const formatted = mask(rawValue);
    pendingCaret.current = dateCaret(formatted, rawValue.slice(0, caret).replace(/\D/g, '').length);
    setDisplay(formatted);
    setInvalidEntry(month ? Number(formatted.slice(0, 2)) > 12 : !isValidDatePrefix(formatted));
    if (!formatted) emit('');
    else if (formatted.length === complete && read(formatted)) emit(read(formatted));
  }

  useLayoutEffect(() => {
    if (pendingCaret.current === null || document.activeElement !== input.current) return;
    input.current?.setSelectionRange(pendingCaret.current, pendingCaret.current);
    pendingCaret.current = null;
  });

  useEffect(() => {
    if (value === emitted.current) return;
    emitted.current = value;
    setDisplay(show(value));
    setInvalidEntry(false);
  }, [value]);

  // O calendário acompanha a digitação desde o dia: o que falta (mês ou ano) vem do último mês e ano já digitados (no
  // início, de hoje), só para marcar e navegar. O texto do campo não muda e o valor só é emitido com a data completa.
  function previewTyped() {
    const field = input.current;
    if (!field) return;
    const typed = displayRef.current;
    if (month) {
      if (read(typed)) instance.current?.datepicker('update');
      return;
    }
    const [, typedMonth = '', typedYear = ''] = typed.split('/');
    if (/^(0[1-9]|1[0-2])$/.test(typedMonth)) viewBase.current.setMonth(Number(typedMonth) - 1, 1);
    if (typedYear.length === 4) viewBase.current.setFullYear(Number(typedYear));
    const candidate = previewDate(typed, viewBase.current);
    if (candidate && candidate !== typed) field.value = candidate;
    try {
      syncing.current = true;
      instance.current?.datepicker('update');
    } finally {
      syncing.current = false;
      if (field.value !== typed) field.value = typed;
    }
  }
  const previewRef = useRef(previewTyped);
  previewRef.current = previewTyped;
  displayRef.current = display;

  useEffect(() => { previewRef.current(); }, [display]);

  useEffect(() => {
    // O plugin relê o texto parcial a cada tecla e apagaria a seleção, o que piscava o calendário antes da prévia. A
    // digitação (teclas que mudam o texto) não chega a ele: a prévia acima já cuida do calendário.
    const field = input.current;
    const navigation = ['Escape', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Enter', 'Tab', ' '];
    const block = (event: KeyboardEvent) => { if (!navigation.includes(event.key)) event.stopImmediatePropagation(); };
    // Com texto incompleto ou impossível, Enter no plugin trocaria a data pela de hoje.
    const keep = (event: KeyboardEvent) => { if (event.key === 'Enter' && field?.value && !read(field.value)) event.stopImmediatePropagation(); };
    field?.addEventListener('keyup', block, true);
    // Foco vindo de uma validação: o calendário cobriria a mensagem de erro.
    const quiet = (event: FocusEvent) => { if (field?.dataset.quietFocus) event.stopImmediatePropagation(); };
    // Esc fecha só o calendário, e clicar no campo já focado abre.
    const calendar = () => document.querySelector('.datepicker-dropdown') !== null;
    let shown = false;
    const before = () => { shown = calendar(); };
    const contain = (event: KeyboardEvent) => { if (event.key === 'Escape' && shown) event.stopPropagation(); };
    const reopen = () => { if (field && !field.readOnly && !field.disabled && !calendar()) instance.current?.datepicker('show'); };
    field?.addEventListener('keydown', before, true);
    field?.addEventListener('keydown', contain);
    field?.addEventListener('click', reopen);
    field?.addEventListener('keydown', keep, true);
    field?.addEventListener('focus', quiet, true);
    return () => {
      field?.removeEventListener('keydown', before, true);
      field?.removeEventListener('keydown', contain);
      field?.removeEventListener('click', reopen);
      field?.removeEventListener('keyup', block, true);
      field?.removeEventListener('keydown', keep, true);
      field?.removeEventListener('focus', quiet, true);
    };
  }, []);

  useEffect(() => {
    // Mudar o limite faz o plugin reler o campo. Se o valor mudou junto, ele ainda leria o anterior e o devolveria.
    syncing.current = true;
    try {
      instance.current?.datepicker('setStartDate', min ? displayDate(min) : '');
      instance.current?.datepicker('setEndDate', max ? displayDate(max) : '');
    } finally {
      syncing.current = false;
    }
  }, [min, max]);

  useEffect(() => {
    if (disabled) instance.current?.datepicker('hide');
  }, [disabled]);

  useEffect(() => {
    let cancelled = false;
    let picker: DatePickerCollection | undefined;
    loadRuntime().then((runtime) => {
      if (cancelled || !input.current) return;
      picker = runtime(input.current);
      picker.datepicker({
        language: 'pt-BR',
        format: month ? 'mm/yyyy' : 'dd/mm/yyyy',
        ...(month ? { minViewMode: 1, startView: 1 } : {}),
        autoclose: true,
        todayHighlight: true,
        orientation: 'top auto', // no plugin, "top" abre o calendário abaixo do campo
        forceParse: false,
        clearBtn: true,
        startDate: min ? displayDate(min) : undefined,
        endDate: max ? displayDate(max) : undefined,
      });
      picker.data('datepicker')?.picker?.[0]?.classList.add('datePicker__popup');
      picker.on('changeDate.prosperaDatePicker clearDate.prosperaDatePicker', () => {
        if (cancelled || syncing.current) return;
        const selected = input.current?.value ?? '';
        setDisplay(selected);
        setInvalidEntry(false);
        emit(read(selected));
        announceEdit(input.current);
      });
      instance.current = picker;
    }).catch(() => {
      if (!cancelled) setLoadFailed(true);
    });
    return () => {
      cancelled = true;
      picker?.off('.prosperaDatePicker');
      picker?.datepicker('remove');
      instance.current = undefined;
    };
    // The plugin is created once; limits and value are synchronized by the effects above.
  }, []);

  const description = [describedBy, invalidEntry && `${id}-date-error`, loadFailed && `${id}-picker-error`]
    .filter(Boolean).join(' ') || undefined;

  return (
    <div className="datePicker">
      <InputGroup action={
        <button type="button" className="inputGroup__button datePicker__toggle waves-effect" disabled={disabled || loadFailed}
          aria-label={`Abrir calendário: ${label}`} title="Abrir calendário"
          onClick={() => { input.current?.focus(); instance.current?.datepicker('show'); }}>
          <i className="fa fa-calendar" aria-hidden="true" />
        </button>
      }>
        <TextInput ref={input} id={id} value={display} placeholder={placeholder} required={required}
          disabled={disabled} invalid={invalid || invalidEntry} inputMode="numeric" autoComplete="off"
          aria-label={label} aria-describedby={description}
          onChange={(event) => edit(event.target.value, event.target.selectionStart ?? event.target.value.length)}
          onBlur={() => {
            // Incomplete or impossible dates are not kept as a value.
            if (display && !read(display)) { setInvalidEntry(true); emit(''); }
          }}
          onKeyDown={(event) => {
            const control = event.currentTarget;
            const start = control.selectionStart ?? 0;
            if (start !== control.selectionEnd) return;
            // Remove the adjacent digit when the caret crosses an automatic slash.
            if (event.key === 'Backspace' && control.value[start - 1] === '/') {
              event.preventDefault();
              edit(control.value.slice(0, start - 2) + control.value.slice(start), start - 2);
            } else if (event.key === 'Delete' && control.value[start] === '/') {
              event.preventDefault();
              edit(control.value.slice(0, start) + control.value.slice(start + 2), start);
            }
          }} />
      </InputGroup>
      {/* O campo visível mostra DD/MM/AAAA; o formulário recebe sempre AAAA-MM-DD, só quando a data está completa. */}
      {name && <input type="hidden" name={name} value={value} />}
      {invalidEntry && <span id={`${id}-date-error`} role="alert" className="datePicker__error">{month ? 'Informe o mês e o ano no formato MM/AAAA.' : 'Informe uma data real no formato DD/MM/AAAA.'}</span>}
      {loadFailed && <span id={`${id}-picker-error`} role="alert" className="datePicker__error">Não foi possível carregar o calendário. Digite no formato {placeholder}.</span>}
    </div>
  );
}
