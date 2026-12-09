<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Transfer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Faturas de cartão de crédito, identificadas pelo mês de VENCIMENTO (YYYY-MM).
 *
 * Ex.: fecha dia 25 e vence dia 5 → a fatura de março/2026 reúne as compras de 26/jan a 25/fev
 * e vence em 05/mar. Fecha dia 5 e vence dia 15 → fatura de março: compras de 06/fev a 05/mar.
 */
class CreditCardInvoiceService
{
    /**
     * @return array{month: string, period_start: CarbonImmutable, period_end: CarbonImmutable, closing_date: CarbonImmutable, due_date: CarbonImmutable}
     */
    public function cycle(Account $card, CarbonImmutable $dueMonth): array
    {
        $dueMonth = $dueMonth->startOfMonth();
        $closing = $this->closingDateFor($card, $dueMonth);
        $previousClosing = $this->closingDateFor($card, $dueMonth->subMonthNoOverflow());

        return [
            'month' => $dueMonth->format('Y-m'),
            'period_start' => $previousClosing->addDay(),
            'period_end' => $closing,
            'closing_date' => $closing,
            'due_date' => $this->day($dueMonth, $card->due_day),
        ];
    }

    /** Mês de vencimento da fatura em que cai uma compra feita em `$date`. */
    public function dueMonthFor(Account $card, CarbonImmutable $date): CarbonImmutable
    {
        $closingThisMonth = $this->day($date, $card->closing_day);
        $closingMonth = $date->lte($closingThisMonth) ? $date->startOfMonth() : $date->startOfMonth()->addMonthNoOverflow();

        return $this->closesSameMonth($card) ? $closingMonth : $closingMonth->addMonthNoOverflow();
    }

    /**
     * @return array<string, mixed>
     */
    public function show(Account $card, CarbonImmutable $dueMonth, bool $withTransactions = true): array
    {
        $cycle = $this->cycle($card, $dueMonth);
        $base = $card->transactions()->whereBetween('date', [$cycle['period_start']->toDateString(), $cycle['period_end']->toDateString()]);

        $expenses = (float) (clone $base)->where('kind', 'expense')->sum('amount');
        $credits = (float) (clone $base)->where('kind', 'income')->sum('amount'); // estornos/créditos
        $total = round($expenses - $credits, 2);
        $paid = round((float) Transfer::query()->where('to_account_id', $card->id)->where('invoice_month', $cycle['month'])->sum('amount'), 2);
        $remaining = round(max(0, $total - $paid), 2);

        $today = CarbonImmutable::today();
        $status = match (true) {
            $total <= 0 => 'empty',
            $remaining <= 0 => 'paid',
            $today->lte($cycle['closing_date']) => 'open',
            $today->lte($cycle['due_date']) => 'closed',
            default => 'overdue',
        };

        $data = [
            'account_id' => $card->id,
            'month' => $cycle['month'],
            'period_start' => $cycle['period_start']->toDateString(),
            'period_end' => $cycle['period_end']->toDateString(),
            'closing_date' => $cycle['closing_date']->toDateString(),
            'due_date' => $cycle['due_date']->toDateString(),
            'total' => $this->money($total),
            'paid_amount' => $this->money($paid),
            'remaining' => $this->money($remaining),
            'status' => $status,
            'count' => (clone $base)->count(),
        ];

        if ($withTransactions) {
            $data['transactions'] = (clone $base)->with(['category', 'account'])->orderByDesc('date')->orderByDesc('id')->get();
        }

        return $data;
    }

    /**
     * Paga a fatura com uma transferência da conta escolhida para o cartão.
     * Pagando o total, as compras da fatura ficam marcadas como pagas.
     */
    public function pay(Account $card, CarbonImmutable $dueMonth, Account $from, ?float $amount, CarbonImmutable $date): Transfer
    {
        $invoice = $this->show($card, $dueMonth, false);
        $amount = round($amount ?? (float) $invoice['remaining'], 2);
        $cycle = $this->cycle($card, $dueMonth);

        return DB::transaction(function () use ($card, $from, $amount, $date, $invoice, $cycle) {
            $transfer = $card->user->transfers()->create([
                'from_account_id' => $from->id,
                'to_account_id' => $card->id,
                'amount' => $amount,
                'date' => $date,
                'description' => 'Pagamento da fatura '.$card->name.' '.$cycle['due_date']->format('m/Y'),
                'invoice_month' => $invoice['month'],
            ]);

            if ($amount + 0.001 >= (float) $invoice['remaining']) {
                $card->transactions()
                    ->whereBetween('date', [$cycle['period_start']->toDateString(), $cycle['period_end']->toDateString()])
                    ->update(['paid' => true]);
            }

            return $transfer;
        });
    }

    private function closingDateFor(Account $card, CarbonImmutable $dueMonth): CarbonImmutable
    {
        $closingMonth = $this->closesSameMonth($card) ? $dueMonth : $dueMonth->subMonthNoOverflow();

        return $this->day($closingMonth, $card->closing_day);
    }

    /** Fecha e vence no mesmo mês quando o vencimento vem depois do fechamento (ex.: fecha 5, vence 15). */
    private function closesSameMonth(Account $card): bool
    {
        return $card->due_day > $card->closing_day;
    }

    /** Dia `$day` do mês de `$month`, limitado ao último dia (ex.: 31 em fevereiro → 28/29). */
    private function day(CarbonImmutable $month, int $day): CarbonImmutable
    {
        return $month->startOfMonth()->setDay(min($day, $month->daysInMonth))->startOfDay();
    }

    private function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
