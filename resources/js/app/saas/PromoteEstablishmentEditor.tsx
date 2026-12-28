import BusinessForm from '@/components/BusinessForm/BusinessForm';
import Button from '@/components/Button/Button';
import RecordDialog from './RecordDialog';
import { companyName, type EstablishmentRow } from './Organization.types';
export default function PromoteEstablishmentEditor({
  establishment,
  onClose,
  actionSuffix = '',
}: {
  establishment: EstablishmentRow;
  onClose: () => void;
  actionSuffix?: string;
}) {
  return (
    <RecordDialog inline open bootstrap manageFocus size="small" title="Tornar estabelecimento principal" onClose={onClose}>
      <BusinessForm keepRecordOpen action={`@/estabelecimentos/${establishment.id}/principal${actionSuffix}`} method="post" onSuccess={onClose}
        options={{ preserveScroll: true }}>
        {({ processing, errors }) => (
          <>
            <p>
              Tornar {establishment.name} o estabelecimento principal de {companyName(establishment.company)}?
              O principal atual continua ativo e passa a ser uma unidade comum.
            </p>
            {errors.establishment && <p className="formField__error" role="alert">{errors.establishment}</p>}
            <div className="business-form__actions-inline">
              <Button tone="white" disabled={processing} onClick={onClose}>Cancelar</Button>
              <Button type="submit" tone="success" disabled={processing}>Salvar</Button>
            </div>
          </>
        )}
      </BusinessForm>
    </RecordDialog>
  );
}
