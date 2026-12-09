<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Frequency;
use App\Http\Controllers\Concerns\ResolvesMonth;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTransactionRequest;
use App\Http\Requests\UpdateTransactionRequest;
use App\Http\Resources\TransactionResource;
use App\Models\Transaction;
use App\Services\InstallmentService;
use App\Services\RecurrenceService;
use App\Services\SpendingTypeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TransactionController extends Controller
{
    use ResolvesMonth;

    /** Campos que podem ser propagados para outras parcelas/ocorrências. */
    private const SHARED_FIELDS = ['description', 'amount', 'category_id', 'account_id', 'notes', 'third_party', 'third_party_name'];

    public function __construct(
        private InstallmentService $installments,
        private RecurrenceService $recurrences,
    ) {}

    /**
     * Lançamentos de um mês (`month=YYYY-MM`, padrão: mês atual), do mais recente para o mais antigo.
     * Ocorrências de contas recorrentes são geradas automaticamente ao consultar o mês.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $month = $this->resolveMonth($request);
        $request->validate([
            'kind' => ['nullable', 'in:expense,income'],
            'category_id' => ['nullable', 'integer'],
            'account_id' => ['nullable', 'integer'],
            'paid' => ['nullable', 'boolean'],
            'third_party' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $this->recurrences->materializeUntil($user, $month->endOfMonth());

        $transactions = $user->transactions()
            ->inMonth($month)
            ->when($request->input('kind'), fn ($q, $v) => $q->where('kind', $v))
            ->when($request->input('category_id'), fn ($q, $v) => $q->where('category_id', $v))
            ->when($request->input('account_id'), fn ($q, $v) => $q->where('account_id', $v))
            ->when($request->has('paid'), fn ($q) => $q->where('paid', $request->boolean('paid')))
            ->when($request->has('third_party'), fn ($q) => $q->where('third_party', $request->boolean('third_party')))
            ->with(['category', 'account'])
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get();

        return TransactionResource::collection($transactions);
    }

    /**
     * Cria um lançamento. Com `installments`, cria as N parcelas; com `repeat`, cria a
     * recorrência e as ocorrências até o fim do mês atual. Sempre devolve a lista criada.
     */
    public function store(StoreTransactionRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->safe()->except(['installments', 'repeat']);

        if ($request->filled('installments')) {
            $created = $this->installments->create($user, $data, (int) $request->input('installments'));
        } elseif ($request->filled('repeat')) {
            $recurrence = $this->recurrences->create($user, [
                ...Arr::except($data, ['date', 'notes', 'reimbursed']),
                'frequency' => $request->input('repeat.frequency'),
                'start_date' => $data['date'],
                'end_date' => $request->input('repeat.end_date'),
            ]);
            $created = $recurrence->transactions()->orderBy('date')->get();
        } else {
            $created = collect([$user->transactions()->create($data)]);
        }

        $created->each->load(['category', 'account']);

        return TransactionResource::collection($created)->response()->setStatusCode(201);
    }

    public function show(Transaction $transaction): TransactionResource
    {
        $this->authorize('view', $transaction);

        return new TransactionResource($transaction->load(['category', 'account']));
    }

    public function update(UpdateTransactionRequest $request, Transaction $transaction): TransactionResource
    {
        $this->authorize('update', $transaction);

        $data = $request->safe()->except('scope');
        $scope = $request->input('scope', 'this');
        $shared = Arr::only($data, self::SHARED_FIELDS);

        DB::transaction(function () use ($transaction, $data, $scope, $shared) {
            if ($scope !== 'this' && $shared && ($siblings = $this->related($transaction, $scope))) {
                $siblings->update($shared);

                // recorrência: as próximas ocorrências geradas também usam os novos valores
                if ($transaction->recurrence) {
                    $transaction->recurrence->update(Arr::except($shared, 'notes'));
                }
            }

            $transaction->update($data);
        });

        return new TransactionResource($transaction->refresh()->load(['category', 'account']));
    }

    /**
     * Muda o tipo de gasto: `single` (único), `recurring` (recorrente) ou `installments` (parcelado).
     * Parcelado: `installments` (total de parcelas), `current` (esta é a parcela nº, padrão 1) e
     * `amount_is` (`installment` = o valor é de cada parcela; `total` = valor total, dividido).
     * Recorrente: `frequency` e `end_date` opcionais. Devolve o lançamento atualizado.
     */
    public function changeType(Request $request, Transaction $transaction, SpendingTypeService $types): TransactionResource
    {
        $this->authorize('update', $transaction);
        $data = $request->validate([
            'type' => ['required', 'in:single,recurring,installments'],
            'installments' => ['required_if:type,installments', 'nullable', 'integer', 'between:2,120'],
            'current' => ['nullable', 'integer', 'min:1', 'lte:installments'],
            'amount_is' => ['nullable', 'in:installment,total'],
            'frequency' => ['nullable', Rule::enum(Frequency::class)],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $updated = $types->change($request->user(), $transaction, $data);

        return new TransactionResource($updated->load(['category', 'account']));
    }

    /**
     * Exclui um lançamento. Para parcelados/recorrentes use `scope=this|future|all`.
     * Excluir `future` de uma recorrência a encerra na data anterior a este lançamento.
     */
    public function destroy(Request $request, Transaction $transaction): Response
    {
        $this->authorize('delete', $transaction);
        $request->validate(['scope' => ['nullable', 'in:this,future,all']]);
        $scope = $request->input('scope', 'this');

        DB::transaction(function () use ($transaction, $scope) {
            $recurrence = $transaction->recurrence;
            $related = $scope === 'this' ? null : $this->related($transaction, $scope);

            if (! $related) {
                $transaction->delete();

                return;
            }

            $related->delete();

            if ($recurrence && $scope === 'all') {
                $recurrence->delete();
            } elseif ($recurrence && $scope === 'future') {
                $recurrence->update(['end_date' => $transaction->date->subDay()]);
            }
        });

        return response()->noContent();
    }

    /** Lançamentos do mesmo parcelamento/recorrência (incluindo o próprio), conforme o escopo. */
    private function related(Transaction $transaction, string $scope): ?Builder
    {
        if ($transaction->installment_group) {
            return Transaction::query()
                ->where('user_id', $transaction->user_id)
                ->where('installment_group', $transaction->installment_group)
                ->when($scope === 'future', fn ($q) => $q->where('installment_number', '>=', $transaction->installment_number));
        }

        if ($transaction->recurrence_id) {
            return Transaction::query()
                ->where('user_id', $transaction->user_id)
                ->where('recurrence_id', $transaction->recurrence_id)
                ->when($scope === 'future', fn ($q) => $q->where('date', '>=', $transaction->date->toDateString()));
        }

        return null;
    }
}
