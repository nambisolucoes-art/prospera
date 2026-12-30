import { IdentityForm } from '@/app/auth/IdentityForm';
import { MainFormSection } from '@/components/MainForm/MainForm';

export default function ConfirmSecurity() {
  return (
    <MainFormSection as="section" title="Confirmar acesso" tourTarget="security-confirm">
      <IdentityForm standard action="/user/confirm-password" submit="Confirmar senha" fields={[
        { name: 'password', label: 'Senha', type: 'password', autoComplete: 'current-password' },
      ]} />
    </MainFormSection>
  );
}
