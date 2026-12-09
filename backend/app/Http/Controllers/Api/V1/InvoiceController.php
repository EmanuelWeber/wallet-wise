<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AccountType;
use App\Http\Controllers\Controller;
use App\Http\Resources\TransactionResource;
use App\Http\Resources\TransferResource;
use App\Models\Account;
use App\Services\CreditCardInvoiceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Faturas de cartão de crédito. `{month}` é o mês de vencimento da fatura (YYYY-MM).
 */
class InvoiceController extends Controller
{
    public function __construct(private CreditCardInvoiceService $invoices) {}

    /**
     * Faturas (de todos os cartões ativos) que VENCEM no mês informado — as "contas a pagar" do cartão.
     * GET /invoices?month=YYYY-MM. Faturas sem compras ficam de fora.
     */
    public function due(Request $request): JsonResponse
    {
        $month = $this->parseMonth((string) $request->query('month', CarbonImmutable::today()->format('Y-m')));

        $list = $request->user()->accounts()
            ->where('type', AccountType::CreditCard->value)
            ->whereNull('archived_at')->whereNotNull('closing_day')->whereNotNull('due_day')
            ->orderBy('name')->get()
            ->map(fn (Account $card) => $this->invoices->show($card, $month, false) + [
                'account' => ['id' => $card->id, 'name' => $card->name, 'color' => $card->color],
            ])
            ->filter(fn (array $invoice) => (float) $invoice['total'] > 0)
            ->sortBy('due_date')
            ->values();

        return response()->json(['data' => $list]);
    }

    /** Faturas recentes e próximas do cartão (6 anteriores, a atual e 2 futuras), sem os lançamentos. */
    public function index(Account $account): JsonResponse
    {
        $this->authorizeCard($account);

        $current = $this->invoices->dueMonthFor($account, CarbonImmutable::today());
        $list = [];
        for ($i = -6; $i <= 2; $i++) {
            $list[] = $this->invoices->show($account, $current->addMonthsNoOverflow($i), false);
        }

        return response()->json(['data' => array_reverse($list), 'meta' => ['current' => $current->format('Y-m')]]);
    }

    /** Detalhe de uma fatura, com as compras do período. */
    public function show(Account $account, string $month): JsonResponse
    {
        $this->authorizeCard($account);
        $invoice = $this->invoices->show($account, $this->parseMonth($month));
        $invoice['transactions'] = TransactionResource::collection($invoice['transactions']);

        return response()->json(['data' => $invoice]);
    }

    /**
     * Paga a fatura: cria uma transferência da conta escolhida para o cartão.
     * Sem `amount`, paga o valor restante; pagando tudo, as compras ficam marcadas como pagas.
     */
    public function pay(Request $request, Account $account, string $month): JsonResponse
    {
        $this->authorizeCard($account);
        $data = $request->validate([
            'from_account_id' => ['required', 'integer'],
            'amount' => ['nullable', 'numeric', 'gt:0', 'max:999999999.99', 'decimal:0,2'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $from = $request->user()->accounts()->whereKey($data['from_account_id'])->first();
        abort_if(! $from || $from->id === $account->id, 422, 'Escolha a conta de onde sai o pagamento.');

        $dueMonth = $this->parseMonth($month);
        $remaining = (float) $this->invoices->show($account, $dueMonth, false)['remaining'];
        abort_if($remaining <= 0 && ! isset($data['amount']), 422, 'Esta fatura não tem valor em aberto.');

        $transfer = $this->invoices->pay(
            $account,
            $dueMonth,
            $from,
            isset($data['amount']) ? (float) $data['amount'] : null,
            isset($data['date']) ? CarbonImmutable::parse($data['date']) : CarbonImmutable::today(),
        );

        return response()->json([
            'data' => $this->invoices->show($account, $dueMonth, false),
            'transfer' => new TransferResource($transfer->load(['fromAccount', 'toAccount'])),
        ], 201);
    }

    private function authorizeCard(Account $account): void
    {
        $this->authorize('view', $account);
        abort_unless($account->isCreditCard() && $account->closing_day && $account->due_day, 422, 'Esta conta não é um cartão com fechamento e vencimento definidos.');
    }

    private function parseMonth(string $month): CarbonImmutable
    {
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1, 422, 'Mês inválido. Use o formato AAAA-MM.');

        return CarbonImmutable::createFromFormat('!Y-m', $month);
    }
}
