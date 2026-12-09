import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';
import { fieldErrors } from '../../core/http/api-errors';

/** Login e cadastro (o modo vem de `data.mode` na rota). */
@Component({
  selector: 'app-auth-page',
  imports: [FormsModule, RouterLink],
  templateUrl: './auth-page.component.html',
  changeDetection: ChangeDetectionStrategy.OnPush,
  styleUrl: './auth-page.component.scss',
})
export class AuthPageComponent {
  private auth = inject(AuthService);
  private router = inject(Router);

  readonly mode = signal<'login' | 'register'>(inject(ActivatedRoute).snapshot.data['mode'] ?? 'login');
  readonly isRegister = computed(() => this.mode() === 'register');

  readonly name = signal('');
  readonly email = signal('');
  readonly password = signal('');
  readonly passwordConfirmation = signal('');
  readonly errors = signal<Record<string, string>>({});
  readonly submitting = signal(false);

  submit(): void {
    if (this.submitting()) return;
    this.errors.set({});
    this.submitting.set(true);

    const request = this.isRegister()
      ? this.auth.register({
          name: this.name().trim(),
          email: this.email().trim(),
          password: this.password(),
          password_confirmation: this.passwordConfirmation(),
        })
      : this.auth.login(this.email().trim(), this.password());

    request.subscribe({
      next: () => this.router.navigateByUrl('/'),
      error: (err) => {
        this.submitting.set(false);
        this.errors.set(fieldErrors(err));
      },
    });
  }
}
