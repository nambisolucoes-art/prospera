import assert from 'node:assert/strict';
import { readdirSync } from 'node:fs';
import { test } from 'node:test';
import { applicationScreenFor, screensByRoute } from '../../resources/js/app/applicationScreens.ts';

test('todas as telas da aplicação têm um módulo e uma entrada no registro', () => {
  const app = new URL('../../resources/js/app/', import.meta.url);
  const actual = readdirSync(app, { recursive: true })
    .filter((file) => file.endsWith('.screen.tsx'))
    .map((file) => file.replaceAll('\\', '/').slice(0, -'.screen.tsx'.length));
  const mapped = new Set(Object.values(screensByRoute));
  assert.ok(mapped.delete('theme'));
  mapped.add(applicationScreenFor('password.confirm', true)!);

  assert.deepEqual(mapped, new Set(actual));
  assert.ok(readdirSync(new URL('../../resources/js/reference/', import.meta.url)).includes('ThemePreview.tsx'));
});

test('a resolução aceita apenas nomes de páginas registrados', () => {
  assert.equal(applicationScreenFor('account.items.index'), 'modules/items/catalog/items');
  for (const route of [null, undefined, {}, '__proto__', 'constructor', 'toString', 'account.items.edit',
    'account.items.store', '/contas/exemplo/itens', 'modules/items/catalog/items']) {
    assert.equal(applicationScreenFor(route), null);
  }
});

test('páginas diferentes podem compartilhar o módulo sem perder as variantes de segurança', () => {
  assert.equal(applicationScreenFor('account.financial-registry.plan.index'), 'modules/items/classifications/financial-registry');
  assert.equal(applicationScreenFor('account.financial-registry.center.index'), 'modules/items/classifications/financial-registry');
  assert.equal(applicationScreenFor('saas.accounts.index'), applicationScreenFor('dashboard'));
  assert.equal(applicationScreenFor('password.confirm'), 'auth/confirm-password');
  assert.equal(applicationScreenFor('password.confirm', true), 'settings/confirm-security');
  assert.equal(applicationScreenFor('login', true), 'auth/login');
  assert.equal(applicationScreenFor('saas.theme.preview'), 'theme');
});
