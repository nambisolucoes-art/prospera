import { useId, useState } from 'react';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import type { ApiErrors } from '@/utils/apiRequest';

// Aviso que só segue com a confirmação do operador, como registro anterior a um ajuste de saldo.
export default function AcknowledgeField({ errors, adjustments = false }: {
  errors: ApiErrors;
  // No estorno, oferece desfazer também o ajuste que a contagem fez por causa da operação.
  adjustments?: boolean;
}) {
  const id = useId();
  const [shown, setShown] = useState<string>();
  const [checked, setChecked] = useState(false);
  const [undo, setUndo] = useState(false);
  const message = errors.acknowledged;
  if (message && message !== shown) setShown(message);
  if (!shown) return null;

  return <div className="business-form__control-start">
    <p role="alert" className={checked || undo ? 'formField__hint' : 'formField__error'}>{shown}</p>
    {adjustments && <ChoiceControl type="checkbox" tone="primary" id={id + 'adjustments'} checked={undo} onChange={setUndo}
      label="Estornar também o ajuste de saldo" />}
    {!undo && <ChoiceControl type="checkbox" tone="primary" id={id} checked={checked} onChange={setChecked}
      label={adjustments ? 'Estou ciente e quero manter o ajuste' : 'Estou ciente e quero continuar'} />}
    <input type="hidden" name="acknowledged" value={checked || undo ? '1' : '0'} />
    {adjustments && <input type="hidden" name="with_adjustments" value={undo ? '1' : '0'} />}
  </div>;
}
