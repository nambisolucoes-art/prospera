import { IdentityForm, AuthScreen } from './IdentityForm';

export default function ConfirmPassword() {
  return (
    <AuthScreen title="Confirmar acesso">
      <IdentityForm action="/user/confirm-password" submit="Confirmar senha" fields={[
        { name: 'password', label: 'Senha', type: 'password', autoComplete: 'current-password' },
      ]} />
    </AuthScreen>
  );
}
