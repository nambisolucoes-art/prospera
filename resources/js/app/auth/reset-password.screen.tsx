import { IdentityForm, AuthScreen } from './IdentityForm';

export default function ResetPassword({ email, token }: { email: string; token: string }) {
  return (
    <AuthScreen title="Redefinir senha">
      <IdentityForm action="/reset-password" submit="Redefinir senha" fields={[
        { name: 'email', label: 'E-mail', type: 'email', autoComplete: 'email', value: email },
        { name: 'password', label: 'Nova senha', type: 'password', autoComplete: 'new-password' },
        { name: 'password_confirmation', info: 'Repita a nova senha exatamente como foi digitada no campo anterior.', label: 'Confirme a nova senha', type: 'password', autoComplete: 'new-password' },
      ]}>
        <input type="hidden" name="token" value={token} />
      </IdentityForm>
    </AuthScreen>
  );
}
