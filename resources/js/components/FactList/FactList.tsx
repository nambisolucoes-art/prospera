import type { ReactNode } from 'react';
import './FactList.css';

// Consulta em pares de rótulo e valor. Pares sem valor não aparecem.
export default function FactList({ facts, blocks = false }: {
  facts: readonly (readonly [string, ReactNode])[];
  // Rótulo acima do valor, lado a lado. Para detalhes abertos dentro de uma tabela.
  blocks?: boolean;
}) {
  return <dl className={blocks ? 'fact-list fact-list--blocks' : 'fact-list'}>
    {facts.filter(([, value]) => value !== null && value !== undefined && value !== false && value !== '')
      .map(([label, value]) => <div key={label}><dt>{label}</dt><dd>{value}</dd></div>)}
  </dl>;
}
