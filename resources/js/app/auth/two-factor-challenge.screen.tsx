import Button from '@/components/Button/Button';
import { useState } from 'react';
import { IdentityForm, AuthScreen } from './IdentityForm';

export default function TwoFactorChallenge() {
  const [recovery, setRecovery] = useState(false);

  return (
    <AuthScreen title="Verificação em duas etapas">
      <IdentityForm action="/two-factor-challenge" submit="Verificar" fields={[
        recovery
          ? { name: 'recovery_code', label: 'Código de recuperação' }
          : { name: 'code', label: 'Código do autenticador', autoComplete: 'one-time-code' },
      ]} />
      <Button className="prospera-account-action" type="button" onClick={() => setRecovery(!recovery)}>
        {recovery ? 'Usar o autenticador' : 'Usar código de recuperação'}
      </Button>
    </AuthScreen>
  );
}
