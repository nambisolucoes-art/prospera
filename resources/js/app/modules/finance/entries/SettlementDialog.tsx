import { useState } from 'react';
import Modal from '@/components/Modal/Modal';
import { useCurrentEntry } from './ConflictReload';
import SettlementForm from './SettlementForm';
import { useEntryScope, type EntryDetails, type SettlementDetails } from './Entry.types';

// Corrigir uma baixa: estorna a anterior e registra a nova na mesma gravação.
export default function SettlementDialog({ details, replaces, onClose, onSaved }: {
  details: EntryDetails; replaces: SettlementDetails; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const { text } = useEntryScope();
  const { entry, reload } = useCurrentEntry(details);
  const [failure, setFailure] = useState('');
  return <Modal open bootstrap manageFocus form size="large" title={`Corrigir ${text.settlement} ${replaces.number}`} onClose={onClose}>
    {failure && <p role="alert" className="formField__error">{failure}</p>}
    <SettlementForm entry={entry} replaces={replaces} onClose={onClose} onSaved={onSaved}
      onReload={() => reload().catch(() => setFailure('Não foi possível atualizar. Tente de novo.'))}
      header={() => <p className="entry-dialog__subject">{[entry.counterparty.label, `lançamento ${entry.number}`, entry.document_number && `documento ${entry.document_number}`]
        .filter(Boolean).join(', ')}</p>} />
  </Modal>;
}
