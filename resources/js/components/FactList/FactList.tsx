import type { ReactNode } from 'react';
import './FactList.css';

// Consulta em pares de rótulo e valor. Pares sem valor não aparecem.
export default function FactList({ facts }: { facts: readonly (readonly [string, ReactNode])[] }) {
  return <dl className="fact-list">
    {facts.filter(([, value]) => value !== null && value !== undefined && value !== false && value !== '')
      .map(([label, value]) => <div key={label}><dt>{label}</dt><dd>{value}</dd></div>)}
  </dl>;
}
