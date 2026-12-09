import { Injectable, Injector, PLATFORM_ID, computed, inject, signal } from '@angular/core';
import { isPlatformBrowser } from '@angular/common';
import { HttpClient } from '@angular/common/http';
import { Router } from '@angular/router';
import { Observable, tap } from 'rxjs';
import { environment } from '../../../environments/environment';
import type { ApiItem, AuthResponse, User } from '../api/models';
import { AccountsService } from '../../shared/services/accounts.service';
import { CategoriesService } from '../../shared/services/categories.service';

const TOKEN_KEY = 'ww.token';
const USER_KEY = 'ww.user';

@Injectable({ providedIn: 'root' })
export class AuthService {
  private http = inject(HttpClient);
  private router = inject(Router);
  private injector = inject(Injector);
  private isBrowser = isPlatformBrowser(inject(PLATFORM_ID));
  private readonly api = `${environment.apiUrl}/auth`;

  private readonly tokenSignal = signal<string | null>(this.read(TOKEN_KEY));
  private readonly userSignal = signal<User | null>(this.readUser());

  readonly token = this.tokenSignal.asReadonly();
  readonly user = this.userSignal.asReadonly();
  readonly isAuthenticated = computed(() => this.tokenSignal() !== null);

  login(email: string, password: string): Observable<AuthResponse> {
    return this.http
      .post<AuthResponse>(`${this.api}/login`, { email, password, device_name: 'web' })
      .pipe(tap((res) => this.startSession(res)));
  }

  register(data: { name: string; email: string; password: string; password_confirmation: string }): Observable<AuthResponse> {
    return this.http
      .post<AuthResponse>(`${this.api}/register`, { ...data, device_name: 'web' })
      .pipe(tap((res) => this.startSession(res)));
  }

  /** Pede o link de redefinição (a resposta é a mesma exista ou não a conta). */
  forgotPassword(email: string): Observable<{ message: string }> {
    return this.http.post<{ message: string }>(`${this.api}/forgot-password`, { email });
  }

  resetPassword(data: { token: string; email: string; password: string; password_confirmation: string }): Observable<{ message: string }> {
    return this.http.post<{ message: string }>(`${this.api}/reset-password`, data);
  }

  /** Troca a senha; as outras sessões são encerradas no servidor. */
  changePassword(data: { current_password: string; password: string; password_confirmation: string }): Observable<{ message: string }> {
    return this.http.put<{ message: string }>(`${this.api}/password`, data);
  }

  /** Encerra todas as sessões (todos os dispositivos), inclusive esta. */
  logoutEverywhere(): void {
    this.http.post(`${this.api}/logout-all`, {}).subscribe({
      complete: () => {
        this.clearSession();
        this.router.navigateByUrl('/login');
      },
      error: () => {
        this.clearSession();
        this.router.navigateByUrl('/login');
      },
    });
  }

  /** Atualiza os dados do usuário (ex.: ao abrir o app com token salvo). */
  refreshUser(): void {
    if (!this.tokenSignal()) return;
    this.http.get<ApiItem<User>>(`${this.api}/me`).subscribe({
      next: (res) => this.setUser(res.data),
    });
  }

  logout(): void {
    if (this.tokenSignal()) {
      // revoga no servidor; a sessão local é encerrada de qualquer forma
      this.http.post(`${this.api}/logout`, {}).subscribe({ error: () => {} });
    }
    this.clearSession();
    this.router.navigateByUrl('/login');
  }

  /** Encerra só a sessão local (usado quando a API responde 401). */
  clearSession(): void {
    this.tokenSignal.set(null);
    this.userSignal.set(null);
    this.remove(TOKEN_KEY);
    this.remove(USER_KEY);
    // dados em cache são do usuário que saiu
    this.injector.get(CategoriesService).reset();
    this.injector.get(AccountsService).reset();
  }

  private startSession(res: AuthResponse): void {
    this.tokenSignal.set(res.token);
    this.write(TOKEN_KEY, res.token);
    this.setUser(res.user);
  }

  private setUser(user: User): void {
    this.userSignal.set(user);
    this.write(USER_KEY, JSON.stringify(user));
  }

  private readUser(): User | null {
    const raw = this.read(USER_KEY);
    try {
      return raw ? (JSON.parse(raw) as User) : null;
    } catch {
      return null;
    }
  }

  private read(key: string): string | null {
    return this.isBrowser ? localStorage.getItem(key) : null;
  }

  private write(key: string, value: string): void {
    if (this.isBrowser) localStorage.setItem(key, value);
  }

  private remove(key: string): void {
    if (this.isBrowser) localStorage.removeItem(key);
  }
}
