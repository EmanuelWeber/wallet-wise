<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ResolvesMonth;
use App\Http\Controllers\Controller;
use App\Http\Requests\TransferRequest;
use App\Http\Resources\TransferResource;
use App\Models\Transfer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Transferências entre contas do usuário (ex.: conta corrente → cofrinho/CDB).
 * Não contam como receita nem despesa nos resumos; só alteram os saldos das contas.
 */
class TransferController extends Controller
{
    use ResolvesMonth;

    /** Transferências do mês (`month=YYYY-MM`), opcionalmente de uma conta (`account_id`). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $month = $this->resolveMonth($request);
        $request->validate(['account_id' => ['nullable', 'integer']]);

        $transfers = $request->user()->transfers()
            ->inMonth($month)
            ->when($request->input('account_id'), fn ($q, $id) => $q->touching((int) $id))
            ->with(['fromAccount', 'toAccount'])
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get();

        return TransferResource::collection($transfers);
    }

    public function store(TransferRequest $request): TransferResource
    {
        $transfer = $request->user()->transfers()->create($request->validated());

        return new TransferResource($transfer->load(['fromAccount', 'toAccount']));
    }

    public function show(Transfer $transfer): TransferResource
    {
        $this->authorize('view', $transfer);

        return new TransferResource($transfer->load(['fromAccount', 'toAccount']));
    }

    public function update(TransferRequest $request, Transfer $transfer): TransferResource
    {
        $this->authorize('update', $transfer);
        $transfer->update($request->validated());

        return new TransferResource($transfer->load(['fromAccount', 'toAccount']));
    }

    public function destroy(Transfer $transfer): Response
    {
        $this->authorize('delete', $transfer);
        $transfer->delete();

        return response()->noContent();
    }
}
