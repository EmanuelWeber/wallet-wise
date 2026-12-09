<?php

namespace App\Console\Commands;

use App\Models\Transaction;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Agrupa em parcelamentos os lançamentos que têm a parcela só na descrição, no formato "Descrição (n/N)".
 * Entram no mesmo parcelamento os lançamentos com mesma descrição-base, conta, tipo, valor e total de
 * parcelas, em meses consecutivos e com numeração sequencial. O sufixo "(n/N)" é removido da descrição.
 */
class GroupImportedInstallments extends Command
{
    protected $signature = 'installments:group-imported {--user= : ID do usuário (padrão: todos)} {--dry-run : Só mostra o que seria feito}';

    protected $description = 'Agrupa em parcelamentos lançamentos importados como "Descrição (n/N)"';

    private const PATTERN = '/^(.*?)\s*\((\d{1,3})\s*\/\s*(\d{1,3})\)$/u';

    public function handle(): int
    {
        $candidates = Transaction::query()
            ->whereNull('installment_group')
            ->whereNull('recurrence_id')
            ->where('description', 'like', '%/%)')
            ->when($this->option('user'), fn ($q, $id) => $q->where('user_id', $id))
            ->orderBy('date')
            ->get()
            ->map(function (Transaction $t) {
                if (! preg_match(self::PATTERN, $t->description, $m) || (int) $m[3] < 2 || (int) $m[2] < 1 || (int) $m[2] > (int) $m[3]) {
                    return null;
                }

                return ['t' => $t, 'base' => trim($m[1]), 'n' => (int) $m[2], 'total' => (int) $m[3]];
            })
            ->filter();

        $chains = $candidates
            ->groupBy(fn ($c) => implode('|', [$c['t']->user_id, $c['t']->account_id, $c['t']->kind->value, mb_strtolower($c['base']), $c['t']->amount, $c['total']]))
            ->flatMap(fn (Collection $items) => $this->chains($items));

        if ($chains->isEmpty()) {
            $this->info('Nenhum lançamento para agrupar.');

            return self::SUCCESS;
        }

        $this->table(['Usuário', 'Descrição', 'Parcelas', 'Valor'], $chains->map(fn ($c) => [
            $c[0]['t']->user_id,
            $c[0]['base'],
            $c->first()['n'].' a '.$c->last()['n'].' de '.$c[0]['total'],
            $c[0]['t']->amount,
        ]));

        if ($this->option('dry-run')) {
            $this->info("{$chains->count()} parcelamento(s) seriam criados (dry-run).");

            return self::SUCCESS;
        }

        DB::transaction(function () use ($chains) {
            foreach ($chains as $chain) {
                $group = (string) Str::uuid();
                foreach ($chain as $c) {
                    $c['t']->update([
                        'description' => $c['base'],
                        'installment_group' => $group,
                        'installment_number' => $c['n'],
                        'installment_total' => $c['total'],
                    ]);
                }
            }
        });
        $this->info("{$chains->count()} parcelamento(s) criados.");

        return self::SUCCESS;
    }

    /**
     * Divide os lançamentos em sequências de parcelas consecutivas (n, n+1, ...), uma por mês.
     * Uma sequência com uma única parcela também forma um parcelamento.
     *
     * @param  Collection<int, array{t: Transaction, base: string, n: int, total: int}>  $items
     * @return list<Collection<int, array{t: Transaction, base: string, n: int, total: int}>>
     */
    private function chains(Collection $items): array
    {
        $chains = [];
        $current = collect();
        foreach ($items->sortBy([['n', 'asc']])->values() as $item) {
            $prev = $current->last();
            $monthGap = $prev ? ($item['t']->date->year - $prev['t']->date->year) * 12 + $item['t']->date->month - $prev['t']->date->month : null;
            if ($prev && ($item['n'] !== $prev['n'] + 1 || $monthGap !== 1)) {
                $chains[] = $current;
                $current = collect();
            }
            $current->push($item);
        }
        if ($current->isNotEmpty()) {
            $chains[] = $current;
        }

        return $chains;
    }
}
