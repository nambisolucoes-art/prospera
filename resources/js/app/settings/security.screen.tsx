import { IdentityForm } from '@/app/auth/IdentityForm';
import PasskeySettings, { type Passkey } from './PasskeySettings';
import TwoFactorSettings from './TwoFactorSettings';
import { MainFormSection } from '@/components/MainForm/MainForm';

type SecurityProps = {
  canManageTwoFactor?: boolean;
  twoFactorEnabled?: boolean;
  twoFactorPending?: boolean;
  canManagePasskeys?: boolean;
  passkeys: Passkey[];
};

export default function Security({ canManageTwoFactor, twoFactorEnabled = false, twoFactorPending = false, canManagePasskeys, passkeys }: SecurityProps) {
  return (
    <>
      <MainFormSection as="section" title="Alterar senha" tourTarget="security-password">
        <IdentityForm standard action="/settings/password" method="put" fields={[
          { name: 'current_password', info: 'Informe a senha que você usa atualmente para autorizar a alteração. A nova senha só será aplicada após salvar.', label: 'Senha atual', type: 'password', autoComplete: 'current-password' },
          { name: 'password', label: 'Nova senha', type: 'password', autoComplete: 'new-password' },
          { name: 'password_confirmation', info: 'Repita a nova senha exatamente como foi digitada no campo anterior.', label: 'Confirme a nova senha', type: 'password', autoComplete: 'new-password' },
        ]} />
      </MainFormSection>
      {canManageTwoFactor && <TwoFactorSettings enabled={twoFactorEnabled} pending={twoFactorPending} />}
      {canManagePasskeys && <PasskeySettings passkeys={passkeys} />}
    </>
  );
}
