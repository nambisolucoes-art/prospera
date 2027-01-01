import assert from 'node:assert/strict';

// Execute contra um laboratório E09 descartável, com o build atual.
const { chromium } = await import(process.env.ROUTING_PLAYWRIGHT || 'playwright');
const origin = process.env.ROUTING_URL || 'http://127.0.0.1:18137';
const first = origin + '/contas/laboratorio-conta-1';
const second = origin + '/contas/laboratorio-conta-2';
const browser = await chromium.launch({ args: ['--no-sandbox'] });
const errors = [];

function observe(page) {
  page.on('pageerror', (error) => errors.push(error.message));
}

async function login(page, email, destination) {
  await page.goto(origin + '/login');
  await page.locator('input[name=email]').fill(email);
  await page.locator('input[name=password]').fill('password');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await page.waitForURL(origin + destination);
}

async function ensureUnit(context, page, account) {
  const registration = await page.request.get(account + '/itens/cadastrar', { headers: { Accept: 'application/json' } });
  assert.equal(registration.status(), 200);
  const { units } = await registration.json();
  if (units.length) return;

  const csrf = (await context.cookies(account)).find(({ name }) => name === 'XSRF-TOKEN');
  assert.ok(csrf);
  const created = await page.request.post(account + '/unidades-de-medida', {
    headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) },
    data: { name: 'Unidade de teste', abbreviation: 'UN' },
  });
  assert.equal(created.status(), 200);
}

const heading = (page, name) => page.getByRole('heading', { name, exact: true });
const description = (page) => page.locator('[data-tour="items-editor"] input[name="description"]');

try {
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const desktop = await context.newPage();
  observe(desktop);
  await login(desktop, 'five@e09.test', '/contas');
  await ensureUnit(context, desktop, first);
  await ensureUnit(context, desktop, second);

  await desktop.goto(first + '/itens/?status=active#listagem');
  await heading(desktop, 'Itens').waitFor();
  await desktop.waitForURL(first + '/itens?status=active#listagem');
  await desktop.evaluate(() => { window.routingDocument = true; });
  await desktop.getByRole('link', { name: 'Unidades de medida', exact: true }).click();
  await heading(desktop, 'Unidades de medida').waitFor();
  assert.equal(await desktop.evaluate(() => window.routingDocument), true);
  await desktop.goBack();
  await heading(desktop, 'Itens').waitFor();
  await desktop.goForward();
  await heading(desktop, 'Unidades de medida').waitFor();
  await desktop.goBack();
  await heading(desktop, 'Itens').waitFor();
  assert.equal(desktop.url(), first + '/itens?status=active#listagem');

  const formRequest = desktop.waitForResponse((response) => response.url() === first + '/itens/cadastrar');
  await desktop.getByRole('tab', { name: 'Cadastro' }).click();
  await heading(desktop, 'Cadastrar item').waitFor();
  assert.equal((await formRequest).status(), 200);
  assert.equal(desktop.url(), first + '/itens?status=active#listagem');
  await desktop.getByRole('button', { name: 'Cancelar', exact: true }).click();
  await heading(desktop, 'Itens').waitFor();
  assert.equal(desktop.url(), first + '/itens?status=active#listagem');

  const item = `Item de navegação ${Date.now()}`;
  await desktop.getByRole('button', { name: 'Cadastrar', exact: true }).click();
  await description(desktop).fill(item);
  await desktop.getByRole('button', { name: 'Salvar', exact: true }).click();
  await desktop.getByText(item, { exact: true }).waitFor();
  await desktop.getByRole('button', { name: 'Visualizar ' + item, exact: true }).click();
  await heading(desktop, 'Visualizar item').waitFor();
  await desktop.getByRole('button', { name: 'Editar', exact: true }).click();
  await heading(desktop, 'Editar item').waitFor();
  assert.equal(await description(desktop).inputValue(), item);
  await description(desktop).fill(item + ' revisado');
  await desktop.getByRole('button', { name: 'Salvar', exact: true }).click();
  await desktop.getByText(item + ' revisado', { exact: true }).waitFor();

  const filteredPage = first + '/itens?status=active&per_page=10&page=2';
  await desktop.goto(filteredPage);
  await heading(desktop, 'Itens').waitFor();
  await desktop.getByRole('tab', { name: 'Cadastro' }).click();
  await heading(desktop, 'Cadastrar item').waitFor();
  assert.equal(desktop.url(), filteredPage);
  await desktop.getByRole('button', { name: 'Cancelar', exact: true }).click();
  await heading(desktop, 'Itens').waitFor();
  assert.equal(desktop.url(), filteredPage);

  const mobile = await context.newPage();
  await mobile.setViewportSize({ width: 390, height: 844 });
  observe(mobile);
  await mobile.goto(second + '/itens');
  await heading(mobile, 'Itens').waitFor();
  assert.equal(await mobile.getByText(item + ' revisado', { exact: true }).count(), 0);
  await mobile.getByRole('tab', { name: 'Cadastro' }).click();
  await description(mobile).fill('Rascunho em outra aba');
  assert.equal(mobile.url(), second + '/itens');

  await desktop.getByRole('tab', { name: 'Cadastro' }).click();
  await description(desktop).fill('Rascunho da primeira conta');
  await desktop.evaluate((next) => {
    window.routingDocument = true;
    window.previousRecordTabs = document.querySelector('[data-tour="record-tabs"]');
    history.pushState(null, '', next);
    window.dispatchEvent(new PopStateEvent('popstate'));
  }, second + '/itens');
  await desktop.waitForFunction(() => window.previousRecordTabs && !window.previousRecordTabs.isConnected);
  await heading(desktop, 'Itens').waitFor();
  assert.equal(await desktop.evaluate(() => window.routingDocument), true);
  assert.equal(await description(desktop).count(), 0);
  await desktop.getByRole('tab', { name: 'Cadastro' }).click();
  assert.equal(await description(desktop).inputValue(), '');
  assert.equal(await description(mobile).inputValue(), 'Rascunho em outra aba');
  await mobile.getByRole('button', { name: 'Cancelar', exact: true }).click();
  await heading(mobile, 'Itens').waitFor();
  assert.equal(mobile.url(), second + '/itens');

  await desktop.goto(origin + '/settings/security');
  await desktop.waitForURL(origin + '/user/confirm-password');
  await desktop.locator('[data-tour="security-confirm"] input[name=password]').fill('password');
  await desktop.getByRole('button', { name: 'Confirmar senha', exact: true }).click();
  await desktop.waitForURL(origin + '/settings/security');
  await desktop.goto(first + '/cargos/cadastrar');
  await desktop.locator('input[name=name]').waitFor();
  await desktop.goto(first + '/plano-de-contas');
  await heading(desktop, 'Plano de contas').waitFor();
  await desktop.getByRole('link', { name: 'Centros de custos', exact: true }).click();
  await heading(desktop, 'Centros de custos').waitFor();

  for (const [segment, label, noun] of [
    ['departamentos', 'Departamentos', 'departamento'],
    ['funcoes', 'Funções', 'função'],
  ]) {
    const address = first + '/' + segment + '?status=active';
    const name = `Cadastro de navegação ${Date.now()}`;
    await desktop.goto(address);
    await heading(desktop, label).waitFor();
    await desktop.getByRole('button', { name: 'Cadastrar', exact: true }).click();
    await heading(desktop, 'Cadastrar ' + noun).waitFor();
    await desktop.locator('input[name=name]').fill(name);
    await desktop.getByRole('button', { name: 'Salvar', exact: true }).click();
    await desktop.getByText(name, { exact: true }).waitFor();
    assert.equal(desktop.url(), address);
    await desktop.getByRole('button', { name: `Editar ${noun} ${name}`, exact: true }).click();
    await heading(desktop, `Editar ${noun}: ${name}`).waitFor();
    assert.equal(await desktop.locator('input[name=name]').inputValue(), name);
    await desktop.getByRole('button', { name: 'Cancelar', exact: true }).click();
    await heading(desktop, label).waitFor();
    assert.equal(desktop.url(), address);
  }
  await context.close();

  const platform = await browser.newPage();
  observe(platform);
  await login(platform, 'platform@e09.test', '/dashboard');
  await heading(platform, 'Contas').waitFor();
  await platform.goto(origin + '/saas/contas');
  await heading(platform, 'Contas').waitFor();
  await platform.goto(origin + '/ui-buttons.html');
  await platform.getByText('Botões padrão', { exact: true }).waitFor();

  assert.deepEqual(errors, []);
  console.log('Navegação SPA, histórico, contas, cadastro e confirmação verificados em Chromium.');
} finally {
  await browser.close();
}
