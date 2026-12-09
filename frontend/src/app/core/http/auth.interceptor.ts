import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { environment } from '../../../environments/environment';
import { AuthService } from '../auth/auth.service';
import { ToastService } from '../toast/toast.service';
import { errorMessage } from './api-errors';

/**
 * - Envia o token (Bearer) nas chamadas à API.
 * - 401: sessão expirada/revogada → volta para o login.
 * - Erros que não são de validação (422) viram um toast; 422 fica para o formulário.
 */
export const authInterceptor: HttpInterceptorFn = (req, next) => {
  const auth = inject(AuthService);
  const router = inject(Router);
  const toast = inject(ToastService);

  const isApi = req.url.startsWith(environment.apiUrl);
  const token = auth.token();
  const request = isApi && token ? req.clone({ setHeaders: { Authorization: `Bearer ${token}` } }) : req;

  return next(request).pipe(
    catchError((error: unknown) => {
      if (isApi && error instanceof HttpErrorResponse) {
        const isAuthCall = req.url.includes('/auth/');
        if (error.status === 401 && !isAuthCall) {
          auth.clearSession();
          toast.info('Sua sessão expirou. Entre novamente.');
          router.navigateByUrl('/login');
        } else if (error.status !== 422 && error.status !== 401) {
          toast.error(errorMessage(error));
        }
      }
      return throwError(() => error);
    }),
  );
};
