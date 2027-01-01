import './TotalCards.css';

// Totais de uma ficha ou janela, em caixas alinhadas à direita.
export default function TotalCards({ totals }: { totals: readonly { label: string; value: string; tone?: 'danger' }[] }) {
  return <dl className="total-cards" aria-live="polite">
    {totals.map(({ label, value, tone }) => <div key={label} data-tone={tone}><dt>{label}</dt><dd>{value}</dd></div>)}
  </dl>;
}
