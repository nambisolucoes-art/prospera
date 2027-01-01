import DatePicker from '@/components/DatePicker/DatePicker';

// Par de datas dos filtros. Só aplica quando o intervalo é válido.
export default function PeriodFilter({ id, from, to, onChange }: {
  id: string; from: string; to: string; onChange: (period: { from: string; to: string }) => void;
}) {
  return <>
    <DatePicker id={id + '-from'} label="Data inicial" placeholder="Data inicial" value={from} max={to || undefined}
      onChange={(value) => onChange({ from: value, to })} />
    <DatePicker id={id + '-to'} label="Data final" placeholder="Data final" value={to} min={from || undefined}
      onChange={(value) => onChange({ from, to: value })} />
  </>;
}
