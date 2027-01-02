import { useState } from 'react';
import CompactButton from '@/components/CompactButton/CompactButton';
import MainForm, { MainFormActions, MainFormSection } from '@/components/MainForm/MainForm';
import { useApiPage } from '@/hooks/useApiPage';
import RecordDialog from '@/app/shared/RecordDialog';
import CheckFields, { emptyCheck, useCheckOptions } from './CheckFields';
import { checksPath, draftOf, type CheckRow } from './Check.types';

export default function CheckForm({ row, today, onClose }: { row?: CheckRow; today: string; onClose: () => void }) {
  const { url, navigate } = useApiPage();
  const { options, failure } = useCheckOptions();
  const [draft, setDraft] = useState(() => row ? draftOf(row) : emptyCheck('third_party', today));

  return <RecordDialog open manageFocus title={row ? `Editar cheque ${row.number}` : 'Cadastrar cheque'} onClose={onClose}>
    {failure ? <p role="alert" className="formField__error">{failure}</p> : !options ? <p role="status">Carregando...</p>
      : <MainForm action={row ? `${checksPath}/${row.id}` : checksPath} method={row ? 'patch' : 'post'}>
        {({ errors, processing, conflict }) => <>
          <MainFormSection title="Dados do cheque" tourTarget="check-form">
            {Object.entries(draft).map(([name, value]) => <input key={name} type="hidden" name={name} value={value} />)}
            {row && <input type="hidden" name="version" value={row.version} />}
            <CheckFields value={draft} errors={errors} onChange={setDraft} options={options} kinds={['third_party', 'own']} amount />
            {conflict && <p className="business-form__control-start"><CompactButton icon="fa-refresh" onClick={() => {
              onClose();
              void navigate(url, { replace: true, preserveScroll: true });
            }}>Carregar versão atual</CompactButton> <span className="formField__hint">A ficha fecha, e o que você digitou é descartado.</span></p>}
          </MainFormSection>
          <MainFormActions processing={processing} onCancel={onClose} />
        </>}
      </MainForm>}
  </RecordDialog>;
}
