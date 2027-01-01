import { useId, type ReactNode } from 'react';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import './ToggleSection.css';

// Seção opcional de uma ficha, ligada pela caixa na legenda.
export default function ToggleSection({ label, checked, disabled, tourTarget, onChange, children }: {
  label: string; checked: boolean; disabled?: boolean; tourTarget?: string;
  onChange: (checked: boolean) => void; children: ReactNode;
}) {
  const id = useId();
  return <fieldset className="toggle-section" data-tour={tourTarget}>
    <legend><ChoiceControl type="checkbox" tone="primary" id={id} label={label} checked={checked} disabled={disabled} onChange={onChange} /></legend>
    {children}
  </fieldset>;
}
