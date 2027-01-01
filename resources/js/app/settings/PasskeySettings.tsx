import { useApiPage } from '@/hooks/useApiPage';
import { MainFormActions, MainFormSection } from '@/components/MainForm/MainForm';
import { useFormChanges } from '@/components/UnsavedChanges/useFormChanges';
import { Field } from '@/components/MainForm/FormFields';

import { usePasskeyRegister } from '@laravel/passkeys/react';
import { useState } from 'react';
import { IdentityForm } from '@/app/auth/IdentityForm';

export type Passkey = { id: number | string; name: string };

export default function PasskeySettings({ passkeys }: { passkeys: Passkey[] }) {
  const { navigate, url } = useApiPage();
  const [name, setName] = useState('');
  const changes = useFormChanges();
  const [missingName, setMissingName] = useState(false);
  const { register, isLoading, isSupported, error } = usePasskeyRegister({
    onSuccess: () => {
      setName('');
      changes.saved();
      void navigate(url, { preserveScroll: true });
    },
  });

  const fieldError = missingName ? 'Informe o nome da chave.' : error ?? undefined;

  return (
    <MainFormSection as="section" title="Chaves de acesso" tourTarget="security-passkeys">
      {isSupported && (
        <form className="business-form" noValidate {...changes.watch} onSubmit={(event) => {
          event.preventDefault();
          const keyName = name.trim();
          setMissingName(!keyName);
          if (keyName) void register(keyName);
        }}>
          <Field name="name" label="Nome da chave" value={name} error={fieldError} required
            onChange={(event) => { setName(event.target.value); setMissingName(false); }} />
          <MainFormActions inline processing={isLoading} />
        </form>
      )}
      {!isSupported && <p>Este navegador não permite cadastrar chaves de acesso.</p>}
      {passkeys.map((passkey) => (
        <div className="prospera-account-action" key={passkey.id}>
          <p>{passkey.name}</p>
          <IdentityForm action={`/user/passkeys/${encodeURIComponent(passkey.id)}`} method="delete" />
        </div>
      ))}
    </MainFormSection>
  );
}
