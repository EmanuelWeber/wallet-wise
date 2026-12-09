import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { LucideDynamicIcon } from '@lucide/angular';
import { AuthService } from '../../core/auth/auth.service';
import { fieldErrors } from '../../core/http/api-errors';
import { ToastService } from '../../core/toast/toast.service';

/** Minha conta: troca de senha e encerramento de sessões. */
@Component({
  selector: 'app-settings',
  imports: [FormsModule, LucideDynamicIcon],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @let err = errors();
    <div class="page page--narrow">
      <header class="page__header">
        <div>
          <h1 class="page__title">Minha conta</h1>
          <p class="page__subtitle">{{ auth.user()?.name }} · {{ auth.user()?.email }}</p>
        </div>
      </header>

      <form class="card settings" (ngSubmit)="changePassword()">
        <h2 class="section-title"><svg lucideIcon="key-round" size="18"></svg> Trocar senha</h2>
        <div class="field">
          <label class="field__label" for="st-current">Senha atual</label>
          <input id="st-current" class="input" [class.input--invalid]="err['current_password']" type="password" name="current_password"
                 autocomplete="current-password" [ngModel]="current()" (ngModelChange)="current.set($event)" required />
          @if (err['current_password']) { <span class="field__error">{{ err['current_password'] }}</span> }
        </div>
        <div class="field">
          <label class="field__label" for="st-new">Nova senha</label>
          <input id="st-new" class="input" [class.input--invalid]="err['password']" type="password" name="password"
                 autocomplete="new-password" [ngModel]="password()" (ngModelChange)="password.set($event)" required />
          @if (err['password']) { <span class="field__error">{{ err['password'] }}</span> }
          <span class="field__hint">Mínimo de 8 caracteres, com letras e números. As outras sessões serão encerradas.</span>
        </div>
        <div class="field">
          <label class="field__label" for="st-confirm">Confirme a nova senha</label>
          <input id="st-confirm" class="input" type="password" name="password_confirmation" autocomplete="new-password"
                 [ngModel]="confirmation()" (ngModelChange)="confirmation.set($event)" required />
        </div>
        <button type="submit" class="btn btn--primary" [disabled]="saving()">{{ saving() ? 'Salvando…' : 'Salvar nova senha' }}</button>
      </form>

      <section class="card settings">
        <h2 class="section-title"><svg lucideIcon="monitor-smartphone" size="18"></svg> Sessões</h2>
        <p class="settings__text">
          Por segurança, cada acesso vale por 30 dias. Se você entrou em um computador que não é seu ou perdeu o celular,
          encerre todas as sessões — será preciso entrar de novo em todos os dispositivos.
        </p>
        <button type="button" class="btn btn--danger" (click)="logoutAll()">Sair de todos os dispositivos</button>
      </section>
    </div>
  `,
  styles: `
    .settings { display: flex; flex-direction: column; gap: 0.9rem; margin-bottom: 1rem; }
    .settings .section-title { display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0; }
    .settings .btn { align-self: flex-start; }
    .settings__text { font-size: 0.9rem; color: var(--c-text-muted); line-height: 1.5; }
  `,
})
export class SettingsComponent {
  readonly auth = inject(AuthService);
  private toast = inject(ToastService);

  readonly current = signal('');
  readonly password = signal('');
  readonly confirmation = signal('');
  readonly errors = signal<Record<string, string>>({});
  readonly saving = signal(false);

  changePassword(): void {
    if (this.saving()) return;
    this.saving.set(true);
    this.errors.set({});
    this.auth.changePassword({ current_password: this.current(), password: this.password(), password_confirmation: this.confirmation() }).subscribe({
      next: (res) => {
        this.saving.set(false);
        this.current.set('');
        this.password.set('');
        this.confirmation.set('');
        this.toast.success(res.message);
      },
      error: (err) => {
        this.saving.set(false);
        this.errors.set(fieldErrors(err));
      },
    });
  }

  logoutAll(): void {
    if (confirm('Encerrar a sessão em todos os dispositivos, inclusive este?')) {
      this.auth.logoutEverywhere();
    }
  }
}
