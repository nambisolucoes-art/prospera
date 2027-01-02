import OrganizationProfileNav from '@/app/modules/organization/OrganizationProfileNav';
import { organizationEntryHref } from '@/app/navigation/organizationNavigation';
import { ownerBase, type Resolved } from '@/app/modules/institutional/InstitutionalProfile.types';
import { useApiForm } from '@/hooks/useApiForm';
import { useState } from 'react';
import { Select } from '@/components/MainForm/FormFields';
import Button from '@/components/Button/Button';
import CardBox from '@/components/CardBox/CardBox';
import Label from '@/components/Label/Label';
import TextInput from '@/components/TextInput/TextInput';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import type { SessionProps } from '@/types/Session.types';
import MediaDetails from './MediaDetails';
import MediaUpload from './MediaUpload';
import { mediaBase, type MediaItem, type MediaLimits, type MediaOwner, type MediaPageData, type MediaPurposeOption } from './Media.types';
import { formatBytes } from '@/utils/formatBytes';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import { useRecordDetails } from '@/app/shared/useRecordDetails';
import '@/app/modules/institutional/Institutional.css';
import './Media.css';

type Filters = { purpose: string; scope: string; search: string };

// Biblioteca de mídia de uma empresa ou de um estabelecimento (S08): miniaturas autorizadas, filtros, envio e detalhes.
export default function MediaLibrary({ owner, media, filters, purposes, canCreate, limits, recordId, canEditRecord, canViewProfile, canUpdateLogo, logo }: {
  recordId: number; canEditRecord: boolean; canViewProfile: boolean; canUpdateLogo: boolean; logo: Resolved | null;
  owner: MediaOwner; media: MediaPageData; filters: Filters; purposes: MediaPurposeOption[]; canCreate: boolean; limits: MediaLimits;
}) {
  const page = useApiPage<SessionProps>();
  const { auth } = page.props;
  const { navigate, url } = page;
  const contextUrl = useContextUrl();
  const writable = auth.inspection_mode !== 'read-only';
  const editor = useRecordDetails();
  const [search, setSearch] = useState(filters.search);
  const base = mediaBase(owner);
  const unit = owner.type === 'establishment';

  const form = useApiForm({});
  const saveLogo = (id: number | null, mode = 'override') => {
    const body = new FormData();
    body.set('mode', mode);
    body.set('value[media_id]', id === null ? '' : String(id));
    void form.submit('patch', `${ownerBase(owner)}/secoes/logo`, { preserveScroll: true }, body);
  };
  const record = canEditRecord ? `@/${unit ? 'estabelecimentos' : 'empresas'}/${recordId}/editar?origem=organizacao` : undefined;
  const go = (next: Partial<Filters>, page?: number) => {
    const query = new URLSearchParams();
    const merged = { ...filters, ...next };
    if (merged.purpose) query.set('purpose', merged.purpose);
    if (merged.scope) query.set('scope', merged.scope);
    if (merged.search) query.set('search', merged.search);
    if (page && page > 1) query.set('page', String(page));
    const qs = query.toString();
    void navigate(`${url.split('?')[0]}${qs ? `?${qs}` : ''}`);
  };

  const upload = writable && canCreate ? (close: () => void) =>
    <MediaUpload owner={owner} purposes={purposes} limits={limits} onClose={close} />
    : undefined;

  return (
    <ModuleLayout
      tenant records recordDetails={editor.details} onCloseRecord={editor.close}
      registration={upload ? { render: upload } : undefined}
      title={unit ? 'Fotos do estabelecimento' : 'Fotos da empresa'}
      breadcrumb={[{ label: 'Organização', href: organizationEntryHref(auth.permissions) }, { label: owner.name, href: record }, { label: 'Fotos' }]}
    >
      <OrganizationProfileNav active="photos" record={record} profile={canViewProfile ? ownerBase(owner) : undefined} photos={base} />
      <CardBox>
        <div className="institutional__owner">
          <div>
            <h2 className="institutional__owner-name">{owner.name}</h2>
            <p className="institutional__note">
              {unit
                ? `Biblioteca local de ${owner.name} e biblioteca corporativa de ${owner.company_name} (somente consulta).`
                : 'Biblioteca corporativa e bibliotecas locais das unidades.'}
            </p>
          </div>
          <Label variant={unit ? 'info' : 'primary'}>{unit ? 'Estabelecimento' : 'Empresa'}</Label>
        </div>
      </CardBox>

      <CardBox>
        {upload && <Button tone="primary" labelIconClass="fa fa-plus" data-tour="media-upload"
          onClick={(event) => editor.open(event.currentTarget, upload)}>Enviar imagem</Button>}
        {typeof logo?.value?.media_id === 'number' && (
          <figure>
            <img width={160} src={contextUrl(`${base}/${logo.value.media_id}/variantes/w160`)} alt={`Logotipo de ${owner.name}`} />
            <figcaption>{logo.mode === 'inherit' ? 'Logotipo herdado da empresa' : 'Logotipo do perfil'}</figcaption>
          </figure>
        )}
        {Object.values(form.errors).map(message => <p role="alert" key={message}>{message}</p>)}
        {logo?.value?.media_id != null && writable && canUpdateLogo && (
          <Button tone="white" disabled={form.processing} onClick={() => saveLogo(null)}>Remover logotipo do perfil</Button>
        )}
        {owner.type === 'establishment' && writable && canUpdateLogo && logo?.mode === 'override' && (
          <Button tone="white" disabled={form.processing} onClick={() => saveLogo(null, 'inherit')}>Herdar logotipo da empresa</Button>
        )}
      </CardBox>
      <CardBox>
        <form className="media__filters" data-tour="media-filters" role="search" onSubmit={(event) => { event.preventDefault(); go({ search }); }}>
          <Select label="Uso" layout="stacked" value={filters.purpose} onChange={(purpose) => go({ purpose })}
            options={[{ value: '', label: 'Todos os usos' }, ...purposes]} />
          <Select label="Biblioteca" layout="stacked" value={filters.scope} onChange={(scope) => go({ scope })}
            options={[{ value: '', label: 'Todas' }, { value: 'corporate', label: 'Corporativa' }, { value: 'local', label: 'Local' }]} />
          <label className="media__search">
            <span className="media__search-label">Buscar no texto alternativo</span>
            <TextInput type="search" value={search} maxLength={100} onChange={(event) => setSearch(event.target.value)} />
          </label>
          <Button type="submit" tone="white">Buscar</Button>
        </form>
      </CardBox>

      {media.data.length === 0 ? (
        <CardBox>
          <p className="institutional__empty" data-tour="media-empty">
            {filters.purpose || filters.scope || filters.search
              ? 'Nenhuma imagem encontrada com estes filtros.'
              : 'Esta biblioteca ainda não tem imagens.'}
            {canCreate && writable && ' Use Enviar imagem para incluir a primeira.'}
          </p>
        </CardBox>
      ) : (
        <ul className="media__grid" data-tour="media-grid" aria-label="Imagens da biblioteca">
          {media.data.map((item: MediaItem) => (
            <li key={item.id} className="media__card">
              <button type="button" className="media__thumb"
                aria-label={`Detalhes da imagem ${item.id}: ${item.purpose_label}${item.alt_text ? `, ${item.alt_text}` : ''}`}
                onClick={(event) => editor.open(event.currentTarget, (close) =>
                  <MediaDetails owner={owner} item={item} writable={writable} onClose={close} />,
                )}>
                {item.thumb_kind
                  ? <img src={contextUrl(`${base}/${item.id}/variantes/${item.thumb_kind}`)} alt={item.alt_text ?? ''} loading="lazy" />
                  : <span className="media__nothumb">Sem miniatura</span>}
              </button>
              <div className="media__meta">
                <strong>{item.purpose_label}</strong>
                {item.id === logo?.value?.media_id ? <span>Logotipo do perfil</span>
                  : item.purpose === 'logo' && item.status === 'ready' && item.scope === (unit ? 'local' : 'corporate') && writable && canUpdateLogo && (
                    <Button tone="primary" size="sm" disabled={form.processing} onClick={() => saveLogo(item.id)}>Usar como logotipo</Button>
                  )}
                <span>{item.width} x {item.height} px, {formatBytes(item.bytes)}</span>
                <div className="institutional__badges">
                  <Label variant={item.scope === 'corporate' ? 'primary' : 'info'}>{item.scope === 'corporate' ? 'Corporativa' : (item.establishment_name ?? 'Local')}</Label>
                  {item.status === 'removal_requested' && <Label variant="warning">Exclusão solicitada</Label>}
                  {!item.alt_text && <Label variant="warning">Sem texto alternativo</Label>}
                </div>
              </div>
            </li>
          ))}
        </ul>
      )}

      {media.last_page > 1 && (
        <nav className="media__pages" aria-label="Paginação">
          <Button tone="white" size="sm" disabled={!media.prev_page_url} onClick={() => go({}, media.current_page - 1)}>Anterior</Button>
          <span>Página {media.current_page} de {media.last_page} ({media.total} imagens)</span>
          <Button tone="white" size="sm" disabled={!media.next_page_url} onClick={() => go({}, media.current_page + 1)}>Próxima</Button>
        </nav>
      )}

    </ModuleLayout>
  );
}
