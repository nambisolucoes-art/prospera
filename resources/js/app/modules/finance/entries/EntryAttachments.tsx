import { useEffect, useRef, useState, type ChangeEvent } from 'react';
import Button from '@/components/Button/Button';
import CompactButton from '@/components/CompactButton/CompactButton';
import FormTable from '@/components/FormTable/FormTable';
import MainForm, { MainFormActions } from '@/components/MainForm/MainForm';
import Modal from '@/components/Modal/Modal';
import { useContextUrl } from '@/hooks/useContextUrl';
import { ApiError, apiRequest } from '@/utils/apiRequest';
import { formatTimestamp } from '@/utils/businessDates';
import { useEntryScope, type Attachment, type EntryDetails } from './Entry.types';

const limit = 5 * 1024 * 1024;
const size = (bytes: number) => bytes >= 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(1).replace('.', ',')} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;

// Anexos do lançamento gravado. Enviar ou excluir vale na hora e não mexe no que está digitado na ficha.
export default function EntryAttachments({ entry, readOnly }: { entry: EntryDetails; readOnly: boolean }) {
  const { text } = useEntryScope();
  const resolve = useContextUrl();
  const input = useRef<HTMLInputElement>(null);
  const [rows, setRows] = useState<Attachment[]>(entry.attachments);
  const [sending, setSending] = useState<string>();
  const [failures, setFailures] = useState<string[]>([]);
  const [removing, setRemoving] = useState<Attachment>();
  const path = `${text.path}/${entry.id}/anexos`;
  const sent = useRef(false);

  // O botão fica desabilitado no envio e perderia o foco do teclado.
  useEffect(() => {
    if (sending) sent.current = true;
    else if (sent.current) {
      sent.current = false;
      if (document.activeElement === document.body) input.current?.parentElement?.querySelector('button')?.focus({ preventScroll: true });
    }
  }, [sending]);

  async function send(event: ChangeEvent<HTMLInputElement>) {
    const files = [...event.target.files ?? []];
    event.target.value = '';
    const refused: string[] = [];
    setFailures([]);
    for (const [index, file] of files.entries()) {
      setSending(files.length > 1 ? `Enviando ${index + 1} de ${files.length}` : 'Enviando');
      if (file.size > limit) {
        refused.push(`${file.name}: O arquivo passa de 5 MB.`);
        continue;
      }
      const body = new FormData();
      body.append('file', file);
      try {
        setRows((await apiRequest<{ attachments: Attachment[] }>(resolve(path), { method: 'POST', body })).attachments);
      } catch (error) {
        refused.push(`${file.name}: ${error instanceof ApiError ? error.errors.file ?? error.errors._form ?? error.message : 'Não foi possível enviar. Tente de novo.'}`);
      }
    }
    setFailures(refused);
    setSending(undefined);
  }

  // Os eventos do campo de arquivo ficam aqui: a ficha não passa a ter alteração pendente.
  return <section className="business-form__section entry-attachments" data-tour="entry-attachments" onInput={(event) => event.stopPropagation()}>
    <FormTable label="Anexos" title="Anexos" columnCount={2} header={<>
      <th scope="col">Arquivo</th><th scope="col" className="entry-cell--remove">Ações</th>
    </>}>
      {rows.length === 0 && <tr><td colSpan={2}>Nenhum arquivo anexado.</td></tr>}
      {rows.map((row) => <tr key={row.id}>
        <td><a href={resolve(`${path}/${row.id}`)} target="_blank" rel="noreferrer">{row.name}</a>
          <small className="entry-marks">{size(row.bytes)}, {row.user}, {formatTimestamp(row.at)}</small></td>
        <td className="entry-cell--remove"><div className="business-list__actions">
          {!readOnly && <Button tone="danger" iconOnly leftIconClass="fa fa-eraser" title="Excluir" aria-haspopup="dialog"
            aria-label={`Excluir ${row.name}`} onClick={() => { setFailures([]); setRemoving(row); }} />}
        </div></td>
      </tr>)}
    </FormTable>
    {failures.map((message) => <p key={message} role="alert" className="formField__error">{message}</p>)}
    {!readOnly && <div className="entry-links">
      <input ref={input} type="file" hidden multiple accept="application/pdf,image/jpeg,image/png,image/webp" aria-label="Arquivos para anexar" onChange={(event) => void send(event)} />
      <CompactButton icon="fa-paperclip" disabled={Boolean(sending)} onClick={() => input.current?.click()}>{sending ?? 'Anexar arquivo'}</CompactButton>
      <span className="formField__hint">PDF, JPG, PNG ou WebP de até 5 MB. Guardado na hora, sem precisar salvar.</span>
    </div>}
    {removing && <Modal open bootstrap manageFocus form title="Excluir anexo" onClose={() => setRemoving(undefined)}>
      <MainForm action={`${path}/${removing.id}`} method="delete" options={{ afterSave: async () => {
        setRows((current) => current.filter(({ id }) => id !== removing.id));
        setRemoving(undefined);
      } }}>
        {({ errors, processing }) => <>
          <p>{removing.name} sai desta ficha.</p>
          {errors._form && <p role="alert" className="formField__error">{errors._form}</p>}
          <MainFormActions inline processing={processing} onCancel={() => setRemoving(undefined)} tone="danger" submit="Excluir" />
        </>}
      </MainForm>
    </Modal>}
  </section>;
}
