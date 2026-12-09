import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';
import { fieldErrors } from '../../core/http/api-errors';

/**
 * "Esqueci minha senha" (`data.mode = 'forgot'`) e redefinição pelo link do e-mail (`'reset'`,
 * com `token` e `email` na URL).
 */
@Component({
  selector: 'app-password-reset',
  imports: [FormsModule, RouterLink],
  changeDetection: ChangeDetectionStrategy.OnPush,
  styleUrl: './auth-page.component.scss',
  template: `
    @let err = errors();
    <div class="auth">
      <div class="auth__brand">
        <img class="auth__mascot" src="favicon.svg" width="72" height="72" alt="" />
    <span class="auth__logo">Wallet Wise</span>
        <p class="auth__tagline">Controle seus gastos de forma simples e inteligente.</p>
      </div>

      <form class="card auth__card" (ngSubmit)="submit()">
        <h1 class="auth__title">{{ isReset() ? 'Nova senha' : 'Esqueci minha senha' }}</h1>

        @if (done()) {
          <p class="auth__done" role="status">{{ done() }}</p>
          <a routerLink="/login" class="btn btn--primary btn--block">Ir para o login</a>
        } @else {
          @if (!isReset()) {
            <p class="auth__text">Informe seu e-mail. Se houver uma conta, enviaremos um link para criar uma nova senha.</p>
          }

          <div class="field">
            <label class="field__label" for="pr-email">E-mail</label>
            <input id="pr-email" class="input" [class.input--invalid]="err['email']" type="email" name="email" autocomplete="email"
                   [ngModel]="email()" (ngModelChange)="email.set($event)" [readonly]="isReset() && !!initialEmail" required />
            @if (err['email']) { <span class="field__error">{{ err['email'] }}</span> }
          </div>

          @if (isReset()) {
            <div class="field">
              <label class="field__label" for="pr-password">Nova senha</label>
              <input id="pr-password" class="input" [class.input--invalid]="err['password']" type="password" name="password"
                     autocomplete="new-password" [ngModel]="password()" (ngModelChange)="password.set($event)" required />
              @if (err['password']) { <span class="field__error">{{ err['password'] }}</span> }
              <span class="field__hint">Mínimo de 8 caracteres, com letras e números.</span>
            </div>
            <div class="field">
              <label class="field__label" for="pr-password2">Confirme a nova senha</label>
              <input id="pr-password2" class="input" type="password" name="password_confirmation" autocomplete="new-password"
                     [ngModel]="passwordConfirmation()" (ngModelChange)="passwordConfirmation.set($event)" required />
            </div>
          }

          <button type="submit" class="btn btn--primary btn--block" [disabled]="submitting()">
            {{ submitting() ? 'Aguarde…' : isReset() ? 'Salvar nova senha' : 'Enviar link' }}
          </button>
          <p class="auth__switch"><a routerLink="/login">Voltar para o login</a></p>
        }
      </form>
    </div>
  `,
})
export class PasswordResetComponent {
  private auth = inject(AuthService);
  private route = inject(ActivatedRoute);
  readonly router = inject(Router);

  readonly mode = signal<'forgot' | 'reset'>(this.route.snapshot.data['mode'] ?? 'forgot');
  readonly isReset = computed(() => this.mode() === 'reset');
  private readonly token = this.route.snapshot.queryParamMap.get('token') ?? '';
  readonly initialEmail = this.route.snapshot.queryParamMap.get('email') ?? '';

  readonly email = signal(this.initialEmail);
  readonly password = signal('');
  readonly passwordConfirmation = signal('');
  readonly errors = signal<Record<string, string>>({});
  readonly submitting = signal(false);
  readonly done = signal<string | null>(null);

  constructor() {
    if (this.isReset() && !this.token) {
      this.errors.set({ email: 'Link inválido. Peça um novo em "Esqueci minha senha".' });
    }
  }

  submit(): void {
    if (this.submitting()) return;
    this.errors.set({});
    this.submitting.set(true);

    const request = this.isReset()
      ? this.auth.resetPassword({ token: this.token, email: this.email().trim(), password: this.password(), password_confirmation: this.passwordConfirmation() })
      : this.auth.forgotPassword(this.email().trim());

    request.subscribe({
      next: (res) => {
        this.submitting.set(false);
        this.done.set(res.message);
      },
      error: (err) => {
        this.submitting.set(false);
        // erros que não são de validação já aparecem como aviso (interceptor)
        this.errors.set(fieldErrors(err));
      },
    });
  }
}
