import './RowToggle.css';

// Botão à esquerda da linha que abre e fecha os detalhes dela. Em links, use só a classe `row-toggle`.
export default function RowToggle({ expanded, label, onToggle }: { expanded: boolean; label: string; onToggle: () => void }) {
  return <button type="button" className="row-toggle" aria-expanded={expanded} title={expanded ? 'Recolher' : 'Expandir'}
    aria-label={`${expanded ? 'Recolher' : 'Expandir'} ${label}`} onClick={onToggle}><span aria-hidden="true" /></button>;
}
