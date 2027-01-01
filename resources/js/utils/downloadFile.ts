/** Baixa um arquivo gerado pelo servidor sem sair da página. Em caso de falha, lança a mensagem da resposta. */
export async function downloadFile(url: string, name: string): Promise<void> {
  const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
  if (!response.ok || !response.headers.get('Content-Disposition')?.startsWith('attachment')) {
    const payload: { message?: unknown } | undefined = await response.json().catch(() => undefined);
    throw new Error(typeof payload?.message === 'string' && payload.message
      ? payload.message : 'Não foi possível exportar.');
  }

  const address = URL.createObjectURL(await response.blob());
  const link = document.createElement('a');
  link.href = address;
  link.download = name;
  document.body.append(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(address), 60_000);
}
