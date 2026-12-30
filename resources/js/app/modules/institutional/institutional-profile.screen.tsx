import Button from '@/components/Button/Button';
import { MainFormSection } from '@/components/MainForm/MainForm';
import InstitutionalDirectoryTable from './InstitutionalDirectoryTable';
import { useState } from 'react';
import CardBox from '@/components/CardBox/CardBox';
import Label from '@/components/Label/Label';
import InfoTooltip from '@/components/InfoTooltip/InfoTooltip';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import { useApiForm } from '@/hooks/useApiForm';
import { useApiPage } from '@/hooks/useApiPage';
import type { SessionProps } from '@/types/Session.types';
import InstitutionalHoursPanel from './InstitutionalHoursPanel';
import InstitutionalPublish from './InstitutionalPublish';
import Tabs from '@/components/Tabs/Tabs';
import { useContextUrl } from '@/hooks/useContextUrl';
import { organizationEntryHref } from '@/app/navigation/organizationNavigation';
import OrganizationProfileNav from '@/app/modules/organization/OrganizationProfileNav';
import { mediaBase } from '@/app/modules/media/Media.types';
import { InstitutionalSectionEditor } from './InstitutionalSectionEditor';
import InstitutionalSectionSummary from './InstitutionalSectionSummary';
import {
  originText, ownerBase, type HoursOverview, type ProfileFont, type ProfileNetwork, type ProfileOwner, type ProfileSection,
} from './InstitutionalProfile.types';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import '@/app/modules/people/ContactFields.css';
import './Institutional.css';

type Unit = { code: string; name: string; active: boolean; primary: boolean };

// Perfil institucional de uma empresa ou de um estabelecimento (S06): valor efetivo, origem, rascunho e publicação.
export default function InstitutionalProfile({ owner, canUpdate, canPublish, canListMedia, canEditRecord, sections, hours, fonts, networks, units }: {
  owner: ProfileOwner;
  canUpdate: boolean;
  canPublish: boolean;
  canListMedia: boolean;
  canEditRecord: boolean;
  sections: ProfileSection[];
  hours: HoursOverview;
  fonts: ProfileFont[];
  networks: ProfileNetwork[];
  units: Unit[];
}) {
  const { auth } = useApiPage<SessionProps>().props;
  const contextUrl = useContextUrl();
  const writable = auth.inspection_mode !== 'read-only' && owner.active;
  const [publishing, setPublishing] = useState(false);
  const form = useApiForm({});
  const establishment = owner.type === 'establishment';
  const pending = sections.filter((section) => section.pending && section.available);
  const base = ownerBase(owner);
  const recordHref = `@/${establishment ? 'estabelecimentos' : 'empresas'}/${owner.id}/editar?origem=organizacao`;

  const changeAddress = (show: boolean) => {
    const body = new FormData();
    body.set('show', show ? '1' : '0');
    void form.submit('patch', `${base}/endereco-publico`, { preserveScroll: true }, body);
  };

  const draft = (key: string) => sections.find(section => section.key === key)?.draft.value;
  const logoId = draft('logo')?.media_id;
  const about = draft('about');
  const palette = draft('palette');
  const typography = draft('typography');
  const fontName = (key: unknown) => fonts.find(font => font.key === key)?.label;
  const renderSections = (items: ProfileSection[]) => (
    <CardBox>
      <div className="business-form" data-tour="institutional-sections">
        {items.map(section => (
          <MainFormSection key={section.key} title={section.label} as="section">
            <div data-section={section.key}>
              {establishment && <p className="institutional__origin" data-tour="institutional-origin">{originText(section, owner)}</p>}
              {section.pending && <Label variant="info">Rascunho não publicado</Label>}
              {section.key === 'contacts' || section.key === 'social_links' ? (
                <InstitutionalDirectoryTable owner={owner} section={section} networks={networks} writable={writable && canUpdate} />
              ) : writable && canUpdate ? (
                <InstitutionalSectionEditor key={JSON.stringify(section.draft)} owner={owner} section={section} fonts={fonts} />
              ) : <InstitutionalSectionSummary sectionKey={section.key} resolved={section.draft} fonts={fonts} networks={networks} />}
            </div>
          </MainFormSection>
        ))}
      </div>
    </CardBox>
  );

  return (
    <ModuleLayout
      tenant
      title="Perfil institucional"
      breadcrumb={[
        { label: 'Organização', href: organizationEntryHref(auth.permissions) },
        { label: owner.name, href: canEditRecord ? recordHref : undefined },
        { label: 'Perfil institucional' },
      ]}
      actions={writable && canPublish && (
        <span data-tour="institutional-publish">
          <Button tone="primary" labelIconClass="fa fa-cloud-upload" disabled={pending.length === 0}
            onClick={() => setPublishing(true)}>
            Publicar alterações{pending.length > 0 ? ` (${pending.length})` : ''}
          </Button>
        </span>
      )}
    >
      {(canEditRecord || canListMedia) && (
        <OrganizationProfileNav active="profile" record={canEditRecord ? recordHref : undefined} photos={canListMedia ? mediaBase(owner) : undefined}
          profile={base} />
      )}
      {form.errors._form && <p className="formField__error" role="alert">{form.errors._form}</p>}

      <div data-tour="profile-tabs">
      <Tabs items={[
        { id: 'institutional', label: 'Perfil institucional', accessibleLabel: 'Perfil institucional', icon: 'fa fa-building', content: renderSections(sections.filter(section =>
          ['about', 'contacts', 'social_links'].includes(section.key))) },
        { id: 'site', label: 'Site', accessibleLabel: 'Site', icon: 'fa fa-globe', content: <>
          {renderSections(sections.filter(section => ['palette', 'typography', 'seo_defaults'].includes(section.key)))}
          <CardBox><h3>Prévia do rascunho</h3>
            <article style={{ backgroundColor: String(palette?.background ?? 'white'), color: String(palette?.text ?? 'inherit'),
              padding: '1rem', borderTop: `4px solid ${String(palette?.primary ?? 'currentColor')}`,
              fontFamily: fontName(typography?.body) }}>
              {typeof logoId === 'number' && canListMedia && (
                <img width={120} style={{ maxWidth: '100%', height: 'auto' }}
                  src={contextUrl(`${mediaBase(owner)}/${logoId}/variantes/w160`)} alt={`Logotipo de ${owner.name}`} />
              )}
              <h2 style={{ fontFamily: fontName(typography?.heading) }}>{String(about?.title || owner.name)}</h2>
              {typeof about?.description_html === 'string'
                ? <div dangerouslySetInnerHTML={{ __html: about.description_html }} />
                : <p>{String(about?.description ?? '')}</p>}
              {typeof about?.mission === 'string' && about.mission && <section>
                <h3 style={{ fontFamily: fontName(typography?.heading) }}>Missão</h3>
                <p>{about.mission}</p>
              </section>}
              {(['values', 'differentials'] as const).map(key => {
                const entries = about?.[key];
                return Array.isArray(entries) && entries.length > 0 && <section key={key}>
                  <h3 style={{ fontFamily: fontName(typography?.heading) }}>{key === 'values' ? 'Valores' : 'Diferenciais'}</h3>
                  <ul>{entries.map((item, index) => <li key={index}>{String(item)}</li>)}</ul>
                </section>;
              })}
            </article>
          </CardBox>
        </> },
        { id: 'hours', label: 'Horários', accessibleLabel: 'Horários', icon: 'fa fa-clock-o', content: <>
          {renderSections(sections.filter(section => section.key === 'hours_weekly'))}
          <InstitutionalHoursPanel owner={owner} hours={hours} writable={writable && canUpdate} units={units} />
        </> },
      ]} />
      </div>
      {establishment && (
        <CardBox>
          <section className="institutional__section" data-tour="institutional-address" aria-labelledby="section-address">
            <header className="institutional__section-header">
              <h3 id="section-address" className="institutional__section-title">
                Exibir endereço{' '}
                <InfoTooltip label="exibir endereço" text="O endereço é o do cadastro do estabelecimento e nunca é copiado. Por padrão ele não é público. A opção vale ao salvar." />
              </h3>
              <Label variant="warning">Operacional</Label>
            </header>
            <ChoiceControl type="checkbox" tone="primary" id="institutional-address" label="Exibir o endereço deste estabelecimento ao público"
              checked={owner.show_public_address} disabled={!writable || !canUpdate || form.processing}
              onChange={(checked) => changeAddress(checked)} />
            {!owner.has_address && (
              <p className="institutional__note">O estabelecimento ainda não tem cidade e estado no cadastro. Complete o endereço em Organização.</p>
            )}
            {form.errors.show && <p className="formField__error" role="alert">{form.errors.show}</p>}
          </section>
        </CardBox>
      )}

      {!establishment && (
        <CardBox>
          <section className="institutional__section" aria-labelledby="section-units">
            <h3 id="section-units" className="institutional__section-title">Estabelecimentos</h3>
            {units.length === 0 ? (
              <p className="institutional__empty">Nenhum estabelecimento que o seu acesso alcance.</p>
            ) : (
              <ul className="institutional__units">
                {units.map((unit) => (
                  <li key={unit.code}>
                    <Button href={`@/estabelecimento/${unit.code}/institucional`} tone="white" size="sm">
                      {unit.name}{unit.primary ? ' (principal)' : ''}{unit.active ? '' : ' (inativo)'}
                    </Button>
                  </li>
                ))}
              </ul>
            )}
          </section>
        </CardBox>
      )}

      {publishing && <InstitutionalPublish owner={owner} sections={sections} onClose={() => setPublishing(false)} />}
    </ModuleLayout>
  );
}
