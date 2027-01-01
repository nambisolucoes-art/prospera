import MainForm, { MainFormActions } from '@/components/MainForm/MainForm';
import Modal from '@/components/Modal/Modal';
import type { CompanyRow } from '@/app/modules/organization/Organization.types';

export default function PromoteCompanyDialog({ company, onClose }: { company: CompanyRow; onClose: () => void }) {
  return <Modal open bootstrap manageFocus size="small" title="Definir empresa principal" onClose={onClose}>
    <MainForm action={`@/empresas/${company.id}/principal`} method="post" onSuccess={onClose}
      options={{ preserveScroll: true }}>
      {({ errors, processing }) => <>
        <p>
          <strong>{company.name}</strong> passa a responder pelo financeiro da conta.
          Depois do primeiro registro financeiro, a escolha não muda mais.
        </p>
        {errors.company && <p role="alert" className="formField__error">{errors.company}</p>}
        <MainFormActions inline processing={processing} onCancel={onClose} />
      </>}
    </MainForm>
  </Modal>;
}
