import { useState } from 'react';
import CompactButton from '@/components/CompactButton/CompactButton';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import { useEntryScope, type EntryDetails } from './Entry.types';

// A janela guarda a própria versão: recarregar traz os saldos novos e mantém o que já foi preenchido.
export function useCurrentEntry(opened: EntryDetails) {
  const { text } = useEntryScope();
  const resolve = useContextUrl();
  const [entry, setEntry] = useState(opened);
  return { entry, reload: () => apiRequest<EntryDetails>(resolve(`${text.path}/${opened.id}`)).then(setEntry) };
}

export default function ConflictReload({ form, onReload }: {
  form: { conflict: boolean; clearErrors: () => void }; onReload: () => Promise<void>;
}) {
  const [failure, setFailure] = useState('');
  if (!form.conflict) return null;
  return <p className="entry-links business-form__control-start"><CompactButton icon="fa-refresh" onClick={() => {
    setFailure('');
    onReload().then(() => form.clearErrors(), () => setFailure('Não foi possível atualizar. Tente de novo.'));
  }}>Atualizar saldo</CompactButton><span className="formField__hint">O que você preencheu continua aqui.</span>
    {failure && <span role="alert" className="formField__error">{failure}</span>}</p>;
}
