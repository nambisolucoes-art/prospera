import { useEffect, useState } from 'react';
import Button from '@/components/Button/Button';
import Modal from '@/components/Modal/Modal';
import StatusLabel from '@/components/StatusLabel/StatusLabel';
import PreviewSection from '@/app/shared/PreviewSection';
import { apiRequest } from '@/utils/apiRequest';
import type { ContextKind, EditorData } from './ItemCatalog.types';

const currency = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const percent = new Intl.NumberFormat('pt-BR', { style: 'percent', maximumFractionDigits: 2 });
const financialSections = { revenue: 'Receita', expense: 'Despesa' } satisfies Record<ContextKind, string>;

export default function ItemPreview({ description, endpoint, onClose }: {
  description: string;
  endpoint: string;
  onClose: () => void;
}) {
  const [data, setData] = useState<EditorData>();
  const [failed, setFailed] = useState(false);
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    const request = new AbortController();
    void apiRequest<EditorData>(endpoint, { signal: request.signal })
      .then((result) => {
        if (request.signal.aborted) return;
        if (result.item) setData(result);
        else setFailed(true);
      })
      .catch(() => {
        if (!request.signal.aborted) setFailed(true);
      });
    return () => request.abort();
  }, [endpoint, attempt]);

  const item = data?.item;

  return <Modal open bootstrap manageFocus size="large" contentClassName="account-preview"
    title={item?.description ?? description} onClose={onClose}>
    {item && data ? <>
      <PreviewSection title="Dados do item">
        <dt>Descrição</dt><dd>{item.description}</dd>
        <dt>Unidade de medida</dt><dd>{data.units.find(({ value }) => value === item.unit)?.label ?? item.unit}</dd>
        <dt>Código interno</dt><dd>{item.code || 'Não informado'}</dd>
        <dt>Preço de venda</dt><dd>{currency.format(Number(item.sale_price))}</dd>
        <dt>Custo de referência</dt><dd>{currency.format(Number(item.reference_cost))}</dd>
        <dt>Situação</dt><dd><StatusLabel active={item.active} masculine /></dd>
      </PreviewSection>
      {(Object.keys(financialSections) as ContextKind[]).map((kind) => {
        const plan = item.linked_references.find((reference) => reference.kind === 'plan' && reference.id === item[`${kind}_plan_id`]);
        const allocation = item[`${kind}_allocation`];
        return <PreviewSection key={kind} title={financialSections[kind]}>
          <dt>Utilização</dt><dd>{item[kind] ? 'Sim' : 'Não'}</dd>
          {item[kind] && <>
            <dt>Plano de contas</dt><dd>{plan?.name ?? 'Sem plano padrão'}</dd>
            <dt>Centros de custos</dt>
            <dd>{allocation.length ? <ul>{allocation.map((rate) => {
              const center = item.linked_references.find((reference) => reference.kind === 'center' && reference.id === rate.center_id);
              return <li key={rate.center_id}>
                {center?.name ?? rate.center_id} ({percent.format(Number(rate.percent) / 100)})
              </li>;
            })}</ul> : 'Nenhum centro de custos informado.'}</dd>
          </>}
        </PreviewSection>;
      })}
    </> : failed ? <>
      <p role="alert">Não foi possível abrir o cadastro.</p>
      <Button tone="primary" onClick={() => {
        setFailed(false);
        setAttempt((current) => current + 1);
      }}>Tentar novamente</Button>
    </> : <p role="status">Carregando…</p>}
  </Modal>;
}
