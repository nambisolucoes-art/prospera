import { useId, useRef, useState, type ChangeEvent } from 'react';
import CardBox from '@/components/CardBox/CardBox';
import CompactButton from '@/components/CompactButton/CompactButton';
import FormField from '@/components/FormField/FormField';
import MainForm, { MainFormActions, MainFormSection } from '@/components/MainForm/MainForm';
import TextArea from '@/components/TextArea/TextArea';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import { useApiForm } from '@/hooks/useApiForm';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import './DocumentSettings.css';

const sample: Record<string, string> = {
  data: '11 de Novembro de 2026', contraparte: 'Maria Oliveira', documento: '529.982.247-25', valor: 'R$ 170,00', valor_extenso: 'cento e setenta reais',
};
const fields = [
  ['data', 'Data do recebimento'], ['contraparte', 'Nome do cliente'], ['documento', 'CPF ou CNPJ'], ['valor', 'Valor recebido'], ['valor_extenso', 'Valor por extenso'],
] as const;
const path = '@/configuracoes/documentos';

// Cabeçalho e logo de todos os PDFs da conta, e o texto do recibo. Em branco, vale o padrão.
export default function DocumentSettings({ header, default_header: defaultHeader, receipt_text: receipt, default_receipt_text: defaultReceipt, logo, can_update: canUpdate }: {
  header: string | null; default_header: string; receipt_text: string | null; default_receipt_text: string;
  logo: { name: string; version: string } | null; can_update: boolean;
}) {
  const id = useId();
  const { props } = useApiPage();
  const resolve = useContextUrl();
  const writable = canUpdate && props.auth.inspection_mode !== 'read-only';
  const [lines, setLines] = useState(header ?? defaultHeader);
  const [text, setText] = useState(receipt ?? defaultReceipt);
  const input = useRef<HTMLInputElement>(null);
  const area = useRef<HTMLTextAreaElement>(null);
  const heading = useRef<HTMLTextAreaElement>(null);
  const upload = useApiForm({});
  const shown = lines.trim() === '' ? defaultHeader : lines;
  const filled = (text.trim() === '' ? defaultReceipt : text).replace(/\{([^{}]*)\}/g, (found, name: string) => sample[name] ?? found);

  function send(event: ChangeEvent<HTMLInputElement>) {
    const file = event.target.files?.[0];
    event.target.value = '';
    if (!file) return;
    const body = new FormData();
    body.append('file', file);
    void upload.submit('post', `${path}/logo`, { preserveScroll: true }, body);
  }

  function insert(name: string) {
    const element = area.current;
    const at = element?.selectionStart ?? text.length;
    const field = `{${name}}`;
    setText(text.slice(0, at) + field + text.slice(element?.selectionEnd ?? at));
    requestAnimationFrame(() => { element?.focus(); element?.setSelectionRange(at + field.length, at + field.length); });
  }

  return <ModuleLayout tenant title="Recibos e documentos" breadcrumb={[{ label: 'Configurações' }, { label: 'Recibos e documentos' }]}>
    <CardBox>
      <MainForm action={path} method="patch" options={{ preserveScroll: true }}>
        {({ errors, processing }) => <>
          <MainFormSection title="Cabeçalho dos PDFs" tourTarget="document-header">
            <FormField id={id + 'logo'} label="Logo" error={upload.errors.file ?? upload.errors._form} passiveLabel>
              <div className="document-logo" role="group" aria-labelledby={`${id}logo-label`}>
                <span className="document-logo__image"><img src={resolve(`${path}/logo?v=${logo?.version ?? 'padrao'}`)} alt={logo ? `Logo atual: ${logo.name}` : 'Logo do Prospera'} /></span>
                {writable && <div className="document-logo__actions">
                  <input ref={input} type="file" hidden accept="image/png,image/jpeg" aria-label="Arquivo do logo" onInput={(event) => event.stopPropagation()} onChange={send} />
                  <CompactButton icon="fa-upload" disabled={upload.processing} onClick={() => input.current?.click()}>{upload.processing ? 'Enviando' : 'Alterar logo'}</CompactButton>
                  {logo && <CompactButton icon="fa-undo" disabled={upload.processing}
                    onClick={() => void upload.submit('delete', `${path}/logo`, { preserveScroll: true }, {})}>Usar o do Prospera</CompactButton>}
                  <span className="formField__hint">PNG ou JPG de até 2 MB, de preferência com fundo transparente. Ex.: 240 x 160 px.</span>
                </div>}
              </div>
            </FormField>
            <FormField id={id + 'header'} label="Cabeçalho" error={errors.header}>
              <TextArea ref={heading} id={id + 'header'} name="header" rows={4} maxLength={500} value={lines} disabled={!writable} onChange={(event) => setLines(event.target.value)} />
              {writable && lines !== defaultHeader && <div className="document-settings__tools">
                <CompactButton icon="fa-undo" onClick={() => { setLines(defaultHeader); heading.current?.focus(); }}>Usar os dados da empresa</CompactButton></div>}
            </FormField>
            <FormField id={id + 'preview'} label="Prévia" passiveLabel>
              <div className="document-preview" role="group" aria-labelledby={`${id}preview-label`}>
                <img src={resolve(`${path}/logo?v=${logo?.version ?? 'padrao'}`)} alt="" />
                <div>{shown.split('\n').filter((line) => line.trim()).map((line, index) => <p key={index}>{line}</p>)}</div>
              </div>
            </FormField>
          </MainFormSection>
          <MainFormSection title="Recibo" tourTarget="document-receipt">
            <FormField id={id + 'receipt'} label="Texto do recibo" error={errors.receipt_text}>
              <TextArea ref={area} id={id + 'receipt'} name="receipt_text" rows={5} maxLength={1000} value={text} disabled={!writable} onChange={(event) => setText(event.target.value)} />
              {writable && <div className="document-settings__tools">
                {fields.map(([name, label]) => <CompactButton key={name} icon="fa-plus" onClick={() => insert(name)}>{label}</CompactButton>)}
                {text !== defaultReceipt && <CompactButton icon="fa-undo" onClick={() => { setText(defaultReceipt); area.current?.focus(); }}>Restaurar texto padrão</CompactButton>}
              </div>}
            </FormField>
            <FormField id={id + 'example'} label="Exemplo" passiveLabel><p className="document-preview document-preview--text" role="group" aria-labelledby={`${id}example-label`}>{filled}</p></FormField>
          </MainFormSection>
          {errors._form && <p className="formField__error" role="alert">{errors._form}</p>}
          {writable && <MainFormActions processing={processing} />}
        </>}
      </MainForm>
    </CardBox>
  </ModuleLayout>;
}
