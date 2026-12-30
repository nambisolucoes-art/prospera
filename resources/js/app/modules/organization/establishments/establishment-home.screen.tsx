import { useState } from 'react';
import AppLink from '@/components/AppLink/AppLink';
import Button from '@/components/Button/Button';
import CardBox from '@/components/CardBox/CardBox';
import { useApiPage } from '@/hooks/useApiPage';
import { workspaceUrl } from '@/utils/organizationContext';
import type { ContextEstablishment, SessionProps } from '@/types/Session.types';
import EstablishmentLabels from './EstablishmentLabels';
import EstablishmentPreview from './EstablishmentPreview';
import PreviewSection from '@/app/shared/PreviewSection';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import '@/app/modules/organization/Organization.css';

type Establishment = ContextEstablishment & { id: number; can_view: boolean; can_update: boolean };

// Início do estabelecimento (E06): destino do seletor e base das futuras rotas operacionais da unidade.
export default function EstablishmentHome({ establishment, workspace, destination = null }: {
  establishment?: Establishment;
  workspace?: ContextEstablishment[];
  destination?: string | null;
}) {
  if (workspace) {
    const codes = workspace.map((unit) => unit.code).join(',');
    // Destino que opera numa unidade por vez: o usuário escolhe; o sistema nunca escolhe por ele.
    const suffix = destination ? `/${destination}` : '';
    return (
      <ModuleLayout tenant title="Área de trabalho" breadcrumb={[{ label: 'Área de trabalho' }]}>
        <CardBox data-tour="establishment-home-summary">
          <h2>{destination ? 'Escolha o estabelecimento' : 'Estabelecimentos selecionados'}</h2>
          {destination && (
            <p data-tour="establishment-home-destination">
              Esta tela funciona com um estabelecimento por vez. Escolha em qual unidade deseja continuar.
            </p>
          )}
          <ul>
            {workspace.map((unit) => (
              <li key={unit.code}>
                <AppLink href={`@/estabelecimento/${unit.code}${suffix}?voltar-unidades=${codes}`}>
                  {unit.name}
                </AppLink>
                {' ('}{unit.company_name}{')'}
              </li>
            ))}
          </ul>
          <p data-tour="establishment-home-tabs">
            A seleção vale para esta aba. Abra um estabelecimento para operar nele.
          </p>
        </CardBox>
      </ModuleLayout>
    );
  }

  return establishment ? <SingleEstablishment establishment={establishment} /> : null;
}

function SingleEstablishment({ establishment }: { establishment: Establishment }) {
  const { url, props: { auth } } = useApiPage<SessionProps>();
  const returning = new URL(url, window.location.origin).searchParams.get('voltar-unidades')?.split(',') ?? [];
  const workspace = returning.length > 0 && returning.every((code) => /^[a-z0-9][a-z0-9-]{1,39}$/.test(code))
    ? { label: 'Área de trabalho', href: workspaceUrl(returning) }
    : null;
  const [preview, setPreview] = useState(false);
  const writable = auth.inspection_mode !== 'read-only';

  return (
    <ModuleLayout
      tenant
      title={establishment.name}
      breadcrumb={[
        ...(workspace ? [workspace] : []),
        { label: establishment.company_name },
        { label: establishment.name },
      ]}
      actions={
        <>
          {establishment.can_view && (
            <Button tone="default" leftIconClass="fa fa-eye" onClick={() => setPreview(true)}>
              Ver cadastro
            </Button>
          )}
          {writable && establishment.can_update && (
            <Button
              href={`@/estabelecimentos/${establishment.id}/editar`}
              tone="primary"
              leftIconClass="fa fa-pencil"
            >
              Editar
            </Button>
          )}
        </>
      }
    >
      <CardBox className="establishment-home account-preview" data-tour="establishment-home-summary">
        <PreviewSection title="Estabelecimento atual">
          <dt>Estabelecimento</dt>
          <dd>{establishment.name}</dd>
          <dt>Empresa</dt>
          <dd>{establishment.company_name}</dd>
          <dt>Classificação</dt>
          <dd>
            <EstablishmentLabels classification={establishment.classification} primary={establishment.primary} />
          </dd>
        </PreviewSection>
        <p className="establishment-home__note" data-tour="establishment-home-tabs">
          <i className="fa fa-info-circle" aria-hidden="true" /> A unidade escolhida vale somente para esta aba.
          Outras abas continuam na unidade em que foram abertas, e cada operação é conferida pelo servidor.
        </p>
      </CardBox>
      {preview && (
        <EstablishmentPreview
          establishment={{ id: establishment.id, name: establishment.name }}
          onClose={() => setPreview(false)}
        />
      )}
    </ModuleLayout>
  );
}
