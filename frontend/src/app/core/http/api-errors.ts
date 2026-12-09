import { HttpErrorResponse } from '@angular/common/http';
import type { ValidationErrorBody } from '../api/models';

/** Extrai os erros por campo de uma resposta 422 (primeira mensagem de cada campo). */
export function fieldErrors(error: unknown): Record<string, string> {
  if (!(error instanceof HttpErrorResponse) || error.status !== 422) return {};
  const body = error.error as ValidationErrorBody | null;
  const result: Record<string, string> = {};
  for (const [field, messages] of Object.entries(body?.errors ?? {})) {
    result[field] = messages[0];
  }
  return result;
}

/** Mensagem amigável para qualquer erro HTTP. */
export function errorMessage(error: unknown): string {
  if (!(error instanceof HttpErrorResponse)) return 'Algo deu errado.';
  if (error.status === 0) return 'Sem conexão com o servidor.';
  if (error.status >= 500) return 'Erro no servidor. Tente novamente.';
  const message = (error.error as { message?: string } | null)?.message;
  return message || 'Não foi possível concluir a operação.';
}
