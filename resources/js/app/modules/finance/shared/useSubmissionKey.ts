import { useState } from 'react';

export const newSubmissionKey = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');

// Uma chave por ficha aberta: reenviar o mesmo formulário nunca registra duas vezes.
export function useSubmissionKey() {
  return useState(newSubmissionKey)[0];
}
