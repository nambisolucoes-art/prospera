import Button from '@/components/Button/Button';
import './ExpandActions.css';

// Expandir e recolher todos os grupos de uma árvore.
export default function ExpandActions({ expanded, collapsed, onExpand, onCollapse, tourTarget }: {
  expanded: boolean; collapsed: boolean; onExpand: () => void; onCollapse: () => void; tourTarget?: string;
}) {
  return <div className="expand-actions" data-tour={tourTarget}>
    <Button tone="inverse" size="sm" iconOnly leftIconClass="fa fa-plus-circle" title="Expandir tudo" aria-label="Expandir tudo"
      disabled={expanded} onClick={onExpand} />
    <Button tone="inverse" size="sm" iconOnly leftIconClass="fa fa-minus-circle" title="Recolher tudo" aria-label="Recolher tudo"
      disabled={collapsed} onClick={onCollapse} />
  </div>;
}
