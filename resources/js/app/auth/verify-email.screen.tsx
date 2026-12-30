import { IdentityForm, AuthScreen } from './IdentityForm';

export default function VerifyEmail({ status }: { status?: string }) {
  return (
    <AuthScreen title="Verificar e-mail">
      <p>Confirme seu e-mail pelo link enviado para continuar.</p>
      {status === 'verification-link-sent' && <p role="status">Enviamos um novo link de verificação.</p>}
      <IdentityForm action="/email/verification-notification" submit="Reenviar link" />
      <div className="prospera-account-action"><IdentityForm action="/logout" submit="Sair" /></div>
    </AuthScreen>
  );
}
