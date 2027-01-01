import { useEffect, useId, useState } from 'react';
import { Field, Select } from '@/components/MainForm/FormFields';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import FormField from '@/components/FormField/FormField';
import type { RegistryEdit } from '@/app/modules/items/ItemRegistryEditor';
import { apiRequest, type ApiErrors } from '@/utils/apiRequest';
import Button from '@/components/Button/Button';
import FinancialChildCodeField from './FinancialChildCodeField';

export const natureLabels = {
  asset: 'Ativo', liability: 'Passivo', equity: 'Patrimônio Líquido', result: 'Resultado',
};
export const resultLabels = { revenue: 'Receita', expense: 'Despesa', cost: 'Custo' };

export function registryTypeLabel(analytical: boolean) {
  return analytical ? 'Analítico' : 'Sintético';
}

type ParentOption = {
  id: number; name: string; code?: string; nature?: keyof typeof natureLabels | null;
  result_classification?: keyof typeof resultLabels | null;
  protected_root?: boolean;
};

const natureOptions = Object.entries(natureLabels).map(([value, label]) => ({ value, label }));
const resultOptions = Object.entries(resultLabels).map(([value, label]) => ({ value, label }));

export default function FinancialRegistryFields({ edit, errors, onCodeBlocked }: {
  edit: RegistryEdit; errors: ApiErrors; onCodeBlocked: (blocked: boolean) => void;
}) {
  const { entry, parent } = edit;
  const protectedRoot = Boolean(entry?.protected_root);
  const plan = edit.kind === 'plan';
  const initialParent = parent?.id ?? entry?.parent_id ?? null;
  const [parentId, setParentId] = useState(initialParent ? String(initialParent) : '');
  const [parents, setParents] = useState<ParentOption[]>([]);
  const [optionsStatus, setOptionsStatus] = useState<'loading' | 'ready' | 'failed'>('loading');
  const [reload, setReload] = useState(0);
  const [suggestedCode, setSuggestedCode] = useState('');
  const [subtree, setSubtree] = useState<Record<string, number>>({});
  const [classification, setClassification] = useState<string>(entry?.result_classification ?? '');
  const [typedCode, setCode] = useState<string | null>(entry?.code ?? null);
  const code = typedCode ?? suggestedCode;
  const [rootNature, setRootNature] = useState<string>(entry?.nature ?? parent?.nature ?? '');
  const fallbackParent = parent ?? (entry?.parent_id && entry.parent_name ? {
    id: entry.parent_id, code: entry.parent_code ?? undefined, name: entry.parent_name, nature: entry.parent_nature,
    result_classification: entry.parent_result_classification,
  } : undefined);
  const available = fallbackParent && !parents.some(({ id }) => id === fallbackParent.id)
    ? [fallbackParent, ...parents] : parents;
  const prefix = code.includes('.') ? code.slice(0, code.lastIndexOf('.')) : '';
  const superior = entry || parent
    ? available.find(({ id }) => String(id) === parentId)
    : available.find((option) => option.code === prefix);
  const hasSuperior = Boolean(entry || parent ? parentId : prefix);
  const nature = hasSuperior ? superior?.nature ?? '' : rootNature;
  const inheritedResult = superior?.result_classification;
  const noSuperior = plan ? 'Sem conta superior' : 'Sem centro de custos superior';
  const superiorLabel = plan ? 'Conta superior' : 'Centro de custos superior';
  const optionsUrl = entry ? edit.base + '/' + entry.id + '/editar'
    : edit.base + '/cadastrar' + (parent ? '?parent=' + parent.id : '');
  const [analytical, setAnalytical] = useState(Boolean(entry?.analytical ?? true));
  const [transitory, setTransitory] = useState(Boolean(entry?.transitory));
  const [passThrough, setPassThrough] = useState(Boolean(entry?.pass_through));
  const typeId = useId();
  const result = plan && nature === 'result' && !protectedRoot;
  const resultRequired = analytical || Boolean(superior?.protected_root);
  const effectiveResult = inheritedResult ?? classification;
  const affected = result && !analytical && effectiveResult
    ? Object.entries(subtree).reduce((total, [current, count]) => total + (current === effectiveResult ? 0 : count), 0)
    : 0;

  useEffect(() => {
    const request = new AbortController();
    void apiRequest<{
      parents: ParentOption[]; suggested_code?: string | null; subtree_classifications?: Record<string, number>;
    }>(optionsUrl, { signal: request.signal }).then((response) => {
      if (request.signal.aborted) return;
      setParents(response.parents);
      setSuggestedCode(response.suggested_code ?? '');
      setSubtree(response.subtree_classifications ?? {});
      setOptionsStatus('ready');
    }).catch(() => {
      if (!request.signal.aborted) setOptionsStatus('failed');
    });
    return () => request.abort();
  }, [optionsUrl, reload]);

  function changeParent(value: string) {
    if (parentId === value) return;
    if (!value && nature) setRootNature(nature);
    setParentId(value);
    setCode(value === (initialParent ? String(initialParent) : '') ? entry?.code ?? '' : '');
  }

  return <>
    {!entry && !parent && <Field label="Código" name="code" value={code} maxLength={240} placeholder="Automático"
      onChange={(event) => setCode(event.target.value)} error={errors.code} />}
    {entry
      ? protectedRoot ? <Field label={superiorLabel} value={noSuperior} readOnly error={errors.parent_id} />
      : <Select label={superiorLabel} name="parent_id" value={parentId}
        onChange={changeParent} searchable loadingMenu={optionsStatus === 'loading'}
        options={[{ value: '', label: noSuperior },
          ...available.map(({ id, code: parentCode, name }) => ({
            value: String(id), label: [parentCode, name].filter(Boolean).join(' '),
          }))]}
        error={errors.parent_id} />
      : <>
        {parent && <input type="hidden" name="parent_id" value={parent.id} />}
        <Field label={superiorLabel} readOnly error={errors.parent_id}
          value={superior ? [superior.code, superior.name].filter(Boolean).join(' ')
            : hasSuperior ? prefix : noSuperior} />
      </>}
    {optionsStatus === 'failed' && <div className="business-form__control-start">
      <Button tone="white" onClick={() => { setOptionsStatus('loading'); setReload((value) => value + 1); }}>
        Tentar novamente
      </Button>
    </div>}
    {parent && <FinancialChildCodeField base={edit.base} parentId={parent.id}
      prefix={parent.code + '.'} suggestion={suggestedCode} error={errors.code} onBlocked={onCodeBlocked} />}
    {entry && <Field label="Código" name="code" value={code} maxLength={240} placeholder="Automático"
      readOnly={protectedRoot} info={protectedRoot ? 'Código fixo do modelo padrão.' : undefined}
      onChange={(event) => setCode(event.target.value)} error={errors.code} />}
    <Field label="Descrição" name="name" required maxLength={120} defaultValue={entry?.name} error={errors.name} />
    <FormField id={typeId} label="Tipo" passiveLabel layout="horizontal" error={errors.analytical}>
      <div className="business-form__choices" role="radiogroup" aria-labelledby={typeId + '-label'}
        aria-describedby={errors.analytical ? typeId + '-error' : undefined}>
        <input type="hidden" name="analytical" value={analytical ? '1' : '0'} />
        <ChoiceControl type="radio" name={typeId} tone="primary" id={typeId + '-analytical'}
          label={registryTypeLabel(true)} disabled={protectedRoot} checked={analytical} onChange={() => setAnalytical(true)} />
        <ChoiceControl type="radio" name={typeId} tone="primary" id={typeId + '-synthetic'}
          label={registryTypeLabel(false)} disabled={protectedRoot} checked={!analytical} onChange={() => setAnalytical(false)} />
      </div>
    </FormField>
    {plan && (protectedRoot
      ? <Field label="Natureza contábil" value={entry?.nature ? natureLabels[entry.nature] : ''} readOnly
        info="Natureza fixa do modelo padrão." error={errors.nature} />
      : hasSuperior
      ? <Field label="Natureza contábil" value={superior?.nature ? natureLabels[superior.nature] : 'Configuração pendente'}
        info="Herdada da conta superior." readOnly error={errors.nature} />
      : <Select label="Natureza contábil" name="nature" required value={nature} onChange={setRootNature}
        options={natureOptions} placeholder="Selecione" error={errors.nature} />)}
    {result && (inheritedResult
      ? <Field label="Classificação de resultado" value={resultLabels[inheritedResult]} readOnly
        info="Herdada da conta superior." error={errors.result_classification} />
      : <Select label="Classificação de resultado" name="result_classification" required={resultRequired}
        value={classification} onChange={setClassification}
        options={resultRequired ? resultOptions : [{ value: '', label: 'Sem classificação no grupo' }, ...resultOptions]}
        placeholder="Selecione" info={analytical ? undefined : 'As contas filhas herdam a classificação do grupo.'}
        error={errors.result_classification} />)}
    {affected > 0 && <p role="status" className="business-form__control-start">
      {affected === 1 ? '1 registro descendente receberá' : affected + ' registros descendentes receberão'}
      {' a classificação ' + resultLabels[effectiveResult as keyof typeof resultLabels] + ' ao salvar.'}
    </p>}
    {plan && analytical && nature && <FormField label="Indicadores" id={typeId + '-flags'} passiveLabel layout="horizontal"
      info="Use Conta transitória para valores temporários e Repasse de terceiros para valores destinados a terceiros."
      error={errors.transitory ?? errors.pass_through}>
      <div className="business-form__choices" role="group" aria-labelledby={typeId + '-flags-label'}>
        <input name="transitory" type="hidden" value={transitory ? '1' : '0'} />
        <input name="pass_through" type="hidden" value={passThrough ? '1' : '0'} />
        <ChoiceControl id={typeId + '-transitory'} type="checkbox" tone="primary" label="Conta transitória"
          checked={transitory} onChange={setTransitory} />
        <ChoiceControl id={typeId + '-pass-through'} type="checkbox" tone="primary" label="Repasse de terceiros"
          checked={passThrough} onChange={setPassThrough} />
      </div>
    </FormField>}
    <Select label="Situação" name="active" disabled={!edit.canChangeStatus} defaultValue={entry && !entry.active ? '0' : '1'}
      options={[{ value: '1', label: 'Ativa' }, { value: '0', label: 'Inativa' }]} error={errors.active} info={!edit.canChangeStatus ? 'Seu cargo precisa de permissão para alterar a situação.' : undefined} />
  </>;
}
