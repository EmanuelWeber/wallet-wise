<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AccountType;
use App\Http\Controllers\Concerns\ResolvesMonth;
use App\Http\Controllers\Controller;
use App\Http\Requests\AccountRequest;
use App\Http\Resources\AccountResource;
use App\Models\Account;
use App\Services\AccountBalanceService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AccountController extends Controller
{
    use ResolvesMonth;

    /**
     * Contas do usuário com saldo atual e previsto (fim de `month`, padrão: mês atual).
     * Por padrão oculta as arquivadas (`include_archived=1` para listar todas).
     * `meta.totals` traz o patrimônio: soma das contas marcadas para entrar no total.
     */
    public function index(Request $request, AccountBalanceService $balances): AnonymousResourceCollection
    {
        $month = $this->resolveMonth($request);
        $request->validate(['include_archived' => ['nullable', 'boolean']]);

        $user = $request->user();
        $map = $balances->forUser($user, $month->endOfMonth());

        $accounts = $user->accounts()
            ->when(! $request->boolean('include_archived'), fn ($q) => $q->whereNull('archived_at'))
            ->orderByRaw("CASE type WHEN 'checking' THEN 1 WHEN 'cash' THEN 2 WHEN 'savings' THEN 3 WHEN 'investment' THEN 4 WHEN 'credit_card' THEN 5 ELSE 6 END")
            ->orderBy('name')
            ->get()
            ->each(function (Account $account) use ($map) {
                $account->setAttribute('balance', $map[$account->id]['balance'] ?? 0);
                $account->setAttribute('projected_balance', $map[$account->id]['projected'] ?? 0);
            });

        $counted = $accounts->where('include_in_total', true);
        $sum = fn (string $key, ?callable $filter = null) => number_format(
            ($filter ? $counted->filter($filter) : $counted)->sum(fn (Account $a) => (float) $a->getAttribute($key)), 2, '.', ''
        );

        return AccountResource::collection($accounts)->additional(['meta' => ['totals' => [
            'balance' => $sum('balance'),
            'projected_balance' => $sum('projected_balance'),
            /** Dinheiro guardado: poupança + investimentos (cofrinhos, CDB...). */
            'reserved' => $sum('balance', fn (Account $a) => in_array($a->type, [AccountType::Savings, AccountType::Investment], true)),
            /** Dívida de cartões (valor positivo). */
            'card_debt' => number_format(-$accounts->filter(fn (Account $a) => $a->isCreditCard())->sum(fn (Account $a) => min(0, (float) $a->getAttribute('balance'))), 2, '.', ''),
        ]]]);
    }

    public function store(AccountRequest $request): AccountResource
    {
        $account = $request->user()->accounts()->create($this->attributes($request));

        return new AccountResource($account);
    }

    public function show(Account $account): AccountResource
    {
        $this->authorize('view', $account);

        return new AccountResource($account);
    }

    public function update(AccountRequest $request, Account $account): AccountResource
    {
        $this->authorize('update', $account);
        $account->update($this->attributes($request));

        return new AccountResource($account);
    }

    /** Só é possível excluir contas sem lançamentos; as demais devem ser arquivadas. */
    public function destroy(Account $account): Response
    {
        $this->authorize('delete', $account);

        abort_if(
            $account->transactions()->exists() || $account->transfersIn()->exists() || $account->transfersOut()->exists(),
            409,
            'Esta conta tem lançamentos ou transferências. Arquive-a em vez de excluir.'
        );

        $account->delete();

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function attributes(AccountRequest $request): array
    {
        $data = $request->safe()->except('archived');

        if ($request->has('archived')) {
            $data['archived_at'] = $request->boolean('archived') ? now() : null;
        }

        return $data;
    }
}
