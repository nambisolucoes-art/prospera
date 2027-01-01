import type { ReactNode } from 'react';

export default function MainTableTotals({ label, items }: {
  label: string;
  items: { label: string; value: ReactNode }[];
}) {
  return <dl className="business-list__totals" aria-label={label}>
    {items.map((item) => <div key={item.label}><dt>{item.label}</dt><dd>{item.value}</dd></div>)}
  </dl>;
}
