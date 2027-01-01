import { useEffect, useRef, useState } from 'react';
import SelectChecklist from './SelectChecklist';
import type { SelectOption } from './SelectControl';

const parse = (value: string) => value ? value.split(',') : [];
const ALL = 'all';

// Filtro de múltipla escolha, guardado como lista separada por vírgula. Vazio não filtra.
// Com `all`, a lista começa com tudo marcado: basta desmarcar o que não interessa.
export default function ChecklistFilter({ label, placeholder, all, options, value, onChange }: {
  label: string;
  // Texto do campo quando nada filtra.
  placeholder: string;
  all?: string;
  options: readonly SelectOption[];
  value: string;
  onChange: (value: string) => void;
}) {
  const everything = options.map((option) => option.value);
  const initial = (stored: string) => !stored && all ? everything : parse(stored);
  const [chosen, setChosen] = useState(() => initial(value));
  const submitted = useRef(value);
  const timer = useRef<number | undefined>(undefined);

  useEffect(() => {
    if (value === submitted.current) return;
    submitted.current = value;
    setChosen(initial(value));
  }, [value]);
  useEffect(() => () => window.clearTimeout(timer.current), []);

  function change(id: string, checked: boolean) {
    const next = id === ALL ? checked ? everything : []
      : everything.filter((option) => option === id ? checked : chosen.includes(option));
    setChosen(next);
    // Espera a próxima marcação antes de consultar.
    window.clearTimeout(timer.current);
    timer.current = window.setTimeout(() => {
      const filter = all && next.length === everything.length ? '' : next.join(',');
      if (filter === submitted.current) return;
      submitted.current = filter;
      onChange(filter);
    }, 400);
  }

  const names = options.filter((option) => chosen.includes(option.value)).map((option) => option.label);
  const missing = options.filter((option) => !chosen.includes(option.value));
  const text = !names.length || all && !missing.length ? placeholder
    : names.length <= 2 ? names.join(' e ')
      : all && missing.length === 1 ? `Todas, menos ${missing[0].label.toLowerCase()}` : `${names.length} selecionadas`;

  return <SelectChecklist label={label} menuLabel={label} text={text} onChange={change} options={[
    ...(all ? [{ id: ALL, label: all, checked: !missing.length }] : []),
    ...options.map((option) => ({ id: option.value, label: option.label, checked: chosen.includes(option.value) })),
  ]} />;
}
