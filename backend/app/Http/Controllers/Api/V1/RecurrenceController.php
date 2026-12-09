<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\RecurrenceRequest;
use App\Http\Resources\RecurrenceResource;
use App\Models\Recurrence;
use App\Services\RecurrenceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Contas fixas/receitas que se repetem. Cada ocorrência vira um lançamento comum.
 */
class RecurrenceController extends Controller
{
    public function __construct(private RecurrenceService $recurrences) {}

    /** Recorrências do usuário. `active=1` lista só as que ainda não terminaram. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['active' => ['nullable', 'boolean']]);

        $items = $request->user()->recurrences()
            ->when($request->boolean('active'), fn ($q) => $q->where(
                fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', CarbonImmutable::today()->toDateString())
            ))
            ->with(['category', 'account'])
            ->orderBy('description')
            ->get();

        return RecurrenceResource::collection($items);
    }

    public function store(RecurrenceRequest $request): RecurrenceResource
    {
        $recurrence = $this->recurrences->create(
            $request->user(),
            $request->safe()->except('apply_to_future'),
        );

        return new RecurrenceResource($recurrence->load(['category', 'account']));
    }

    public function show(Recurrence $recurrence): RecurrenceResource
    {
        $this->authorize('view', $recurrence);

        return new RecurrenceResource($recurrence->load(['category', 'account']));
    }

    /**
     * Altera a recorrência. Por padrão também atualiza os lançamentos a partir de hoje
     * ainda não pagos; com `end_date`, remove os lançamentos não pagos depois dessa data.
     */
    public function update(RecurrenceRequest $request, Recurrence $recurrence): RecurrenceResource
    {
        $this->authorize('update', $recurrence);
        $data = $request->safe()->except('apply_to_future');

        DB::transaction(function () use ($request, $recurrence, $data) {
            $recurrence->update($data);

            $future = $recurrence->transactions()
                ->where('paid', false)
                ->where('date', '>=', CarbonImmutable::today()->toDateString());

            $shared = Arr::only($data, ['description', 'amount', 'category_id', 'account_id']);
            if ($shared && $request->boolean('apply_to_future', true)) {
                (clone $future)->update($shared);
            }

            if ($recurrence->end_date) {
                (clone $future)->where('date', '>', $recurrence->end_date->toDateString())->delete();
            }
        });

        return new RecurrenceResource($recurrence->refresh()->load(['category', 'account']));
    }

    /**
     * Exclui a recorrência e os lançamentos futuros não pagos. O histórico (passado ou pago) é mantido.
     */
    public function destroy(Recurrence $recurrence): Response
    {
        $this->authorize('delete', $recurrence);

        DB::transaction(function () use ($recurrence) {
            $recurrence->transactions()
                ->where('paid', false)
                ->where('date', '>=', CarbonImmutable::today()->toDateString())
                ->delete();
            $recurrence->delete();
        });

        return response()->noContent();
    }
}
