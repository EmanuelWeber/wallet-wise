import { TestBed } from '@angular/core/testing';
import { HttpClient, provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Router, provideRouter } from '@angular/router';
import { environment } from '../../../environments/environment';
import { AuthService } from '../auth/auth.service';
import { ToastService } from '../toast/toast.service';
import { authInterceptor } from './auth.interceptor';

describe('authInterceptor', () => {
  let http: HttpClient;
  let backend: HttpTestingController;
  let auth: AuthService;

  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({
      providers: [
        provideRouter([]),
        provideHttpClient(withInterceptors([authInterceptor])),
        provideHttpClientTesting(),
      ],
    });
    http = TestBed.inject(HttpClient);
    backend = TestBed.inject(HttpTestingController);
    auth = TestBed.inject(AuthService);
  });

  afterEach(() => {
    backend.verify();
    localStorage.clear();
  });

  function login(): void {
    auth.login('ana@example.com', 'segredo123').subscribe();
    backend.expectOne(`${environment.apiUrl}/auth/login`).flush({ token: 'abc', user: { id: 1, name: 'Ana', email: 'ana@example.com' } });
  }

  it('sends the bearer token to the API only', () => {
    login();

    http.get(`${environment.apiUrl}/transactions`).subscribe();
    expect(backend.expectOne(`${environment.apiUrl}/transactions`).request.headers.get('Authorization')).toBe('Bearer abc');

    http.get('https://example.com/other').subscribe();
    expect(backend.expectOne('https://example.com/other').request.headers.has('Authorization')).toBe(false);
  });

  it('clears the session and goes to login on 401', () => {
    login();
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigateByUrl').mockResolvedValue(true);

    http.get(`${environment.apiUrl}/transactions`).subscribe({ error: () => {} });
    backend.expectOne(`${environment.apiUrl}/transactions`).flush({ message: 'Unauthenticated.' }, { status: 401, statusText: 'Unauthorized' });

    expect(auth.isAuthenticated()).toBe(false);
    expect(localStorage.getItem('ww.token')).toBeNull();
    expect(navigate).toHaveBeenCalledWith('/login');
  });

  it('shows a toast for server errors but not for validation errors', () => {
    const toast = TestBed.inject(ToastService);

    http.post(`${environment.apiUrl}/transactions`, {}).subscribe({ error: () => {} });
    backend.expectOne(`${environment.apiUrl}/transactions`).flush({ message: 'x', errors: {} }, { status: 422, statusText: 'Unprocessable' });
    expect(toast.toasts().length).toBe(0);

    http.get(`${environment.apiUrl}/summary`).subscribe({ error: () => {} });
    backend.expectOne(`${environment.apiUrl}/summary`).flush({}, { status: 500, statusText: 'Server Error' });
    expect(toast.toasts()[0].kind).toBe('error');
  });
});
