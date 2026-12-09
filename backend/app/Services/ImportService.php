<?php

namespace App\Services;

use App\Enums\Frequency;
use App\Models\Account;
use App\Models\Category;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use RuntimeException;

/**
 * Importação de lançamentos e transferências por planilha (XLSX ou CSV).
 *
 * Fluxo em duas etapas, sem guardar o arquivo no servidor:
 * 1. preview(): lê o arquivo, interpreta cada linha e devolve o resultado com erros/avisos;
 * 2. commit(): recebe de volta as linhas (já interpretadas e revisadas) e grava tudo de uma vez.
 */
class ImportService
{
    public function __construct(private RecurrenceService $recurrences, private OfxParser $ofx) {}

    public const MAX_ROWS = 2000;

    public const HEADERS = ['Data', 'Descrição', 'Valor', 'Tipo', 'Tipo de gasto', 'Parcelas', 'Categoria', 'Conta', 'Pago', 'Observações', 'Conta destino'];

    /** Sinônimos aceitos no cabeçalho (comparados sem acento e em minúsculas). */
    private const FIELD_ALIASES = [
        'date' => ['data', 'date', 'dia', 'data lancamento', 'data do lancamento', 'vencimento'],
        'description' => ['descricao', 'description', 'historico', 'lancamento', 'nome', 'titulo'],
        'amount' => ['valor', 'amount', 'value', 'valor (r$)', 'valor r$', 'quantia'],
        'kind' => ['tipo', 'type', 'natureza', 'entrada/saida'],
        'category' => ['categoria', 'category'],
        'account' => ['conta', 'account', 'conta origem', 'conta de origem', 'carteira', 'banco'],
        'paid' => ['pago', 'paid', 'status', 'pago?', 'recebido', 'pago/recebido'],
        'notes' => ['observacoes', 'observacao', 'obs', 'notes', 'notas'],
        'to_account' => ['conta destino', 'conta de destino', 'destino', 'para'],
        'spending_type' => ['tipo de gasto', 'tipo do gasto', 'modalidade', 'forma', 'recorrencia', 'frequencia', 'tipo de lancamento'],
        'installments' => ['parcelas', 'parcela', 'parcelamento', 'qtd parcelas', 'qtd. parcelas', 'numero de parcelas', 'n parcelas', 'vezes'],
    ];

    // ------------------------------------------------------------------ modelo

    /** Gera o arquivo-modelo (XLSX com instruções ou CSV) e devolve o caminho temporário. */
    public function template(User $user, string $format): string
    {
        $all = $user->accounts()->whereNull('archived_at')->orderBy('name')->get(['name', 'type']);
        $accounts = $all->pluck('name');
        // Exemplos usam a conta do dia a dia e, para a transferência, um cofrinho/investimento.
        $main = $all->first(fn ($a) => in_array($a->type->value, ['checking', 'cash'], true)) ?? $all->first();
        $reserve = $all->first(fn ($a) => $a->name !== $main?->name && in_array($a->type->value, ['savings', 'investment'], true))
            ?? $all->first(fn ($a) => $a->name !== $main?->name);
        $first = $main?->name ?? 'Carteira';
        $second = $reserve?->name ?? 'Cofrinho';
        $today = CarbonImmutable::today();

        $examples = [
            [$today->startOfMonth()->format('d/m/Y'), 'Supermercado', '-245,90', 'Despesa', 'Único', '', 'Alimentação', $first, 'Sim', '', ''],
            [$today->startOfMonth()->addDays(4)->format('d/m/Y'), 'Salário', '5000,00', 'Receita', 'Recorrente', '', 'Salário', $first, 'Sim', 'Empresa X', ''],
            [$today->startOfMonth()->addDays(9)->format('d/m/Y'), 'Internet', '-99,90', 'Despesa', 'Recorrente', '', 'Moradia', $first, 'Não', '', ''],
            [$today->startOfMonth()->addDays(9)->format('d/m/Y'), 'Notebook', '-389,90', 'Despesa', 'Parcelado', '3/10', 'Compras', $first, 'Não', '', ''],
            [$today->startOfMonth()->addDays(5)->format('d/m/Y'), 'Guardar no cofrinho', '500,00', 'Transferência', '', '', '', $first, '', '', $second],
        ];

        $path = tempnam(sys_get_temp_dir(), 'ww-tpl-');
        if ($format === 'csv') {
            $fh = fopen($path, 'w');
            fwrite($fh, "\xEF\xBB\xBF"); // BOM: o Excel reconhece UTF-8 (acentos)
            fputcsv($fh, self::HEADERS, ';', '"', '');
            foreach ($examples as $row) {
                fputcsv($fh, $row, ';', '"', '');
            }
            fclose($fh);

            return $path;
        }

        $bold = (new Style)->withFontBold(true)->withBackgroundColor('DBEAFE');
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Lançamentos');
        $sheet->setColumnWidth(12, 1);
        $sheet->setColumnWidth(30, 2);
        $sheet->setColumnWidth(12, 3, 4, 6, 9);
        $sheet->setColumnWidth(14, 5);
        $sheet->setColumnWidth(18, 7, 8, 11);
        $sheet->setColumnWidth(28, 10);
        $writer->addRow(Row::fromValuesWithStyle(self::HEADERS, $bold));
        foreach ($examples as $row) {
            $writer->addRow(Row::fromValues($row));
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('Instruções');
        $writer->getCurrentSheet()->setColumnWidth(110, 1);
        $lines = [
            ['Como preencher (apague as linhas de exemplo da aba Lançamentos antes de importar)'],
            [''],
            ['Data: dia do lançamento, ex.: 05/12/2026.'],
            ['Descrição: obrigatória, até 120 caracteres.'],
            ['Valor: ex.: 245,90. Pode ter R$ e pontos de milhar. Negativo = despesa quando o Tipo estiver vazio.'],
            ['Tipo: Despesa, Receita ou Transferência.'],
            ['Tipo de gasto: Único (padrão, se vazio), Recorrente (repete todo mês, como assinaturas e contas fixas) ou Parcelado.'],
            ['Parcelas: só para Parcelado. "10" = 10 parcelas a partir desta data; "3/10" = esta é a 3ª de 10 (cria da 3ª à 10ª, mês a mês).'],
            ['   No parcelado, o Valor é o de CADA parcela. A parcela também pode vir no fim da descrição, no formato "Descrição (3/10)".'],
            ['   Recorrente cria a conta fixa a partir da data e gera os próximos meses sozinho (encerre no app quando acabar).'],
            ['Categoria: nome igual ao do app (lista abaixo). Se não existir, você escolhe na prévia se quer criá-la.'],
            ['Conta: nome igual ao do app. Vazio = conta padrão escolhida na importação.'],
            ['Pago: Sim/Não. Vazio = "Sim" para datas passadas e "Não" para futuras.'],
            ['Conta destino: só para transferências (ex.: da conta corrente para o cofrinho/CDB).'],
            [''],
            ['Tem o extrato do banco em OFX? Envie o arquivo .ofx direto na importação, sem preencher esta planilha:'],
            ['   escolha a conta do extrato e o app lê data, descrição e valor, marca como pago e sugere a categoria pelo histórico.'],
            [''],
            ['Suas contas:'],
            ...$accounts->map(fn ($n) => ['   • '.$n])->all(),
            [''],
            ['Categorias de despesa:'],
            ...$this->categoryNames($user, 'expense')->map(fn ($n) => ['   • '.$n])->all(),
            [''],
            ['Categorias de receita:'],
            ...$this->categoryNames($user, 'income')->map(fn ($n) => ['   • '.$n])->all(),
        ];
        foreach ($lines as $i => $line) {
            $writer->addRow($i === 0 ? Row::fromValuesWithStyle($line, $bold) : Row::fromValues($line));
        }
        $writer->close();

        return $path;
    }

    // ------------------------------------------------------------------ prévia

    /**
     * @return array{rows: list<array<string, mixed>>, summary: array<string, mixed>, unknown_categories: list<array{name: string, kind: string}>}
     */
    public function preview(User $user, UploadedFile $file, ?int $defaultAccountId): array
    {
        $accounts = $user->accounts()->get();
        $categories = Category::query()->visibleTo($user)->get();
        $today = CarbonImmutable::today();
        $source = ['type' => 'spreadsheet', 'bank' => null, 'account_name' => null];

        if (in_array(strtolower($file->getClientOriginalExtension()), ['ofx', 'qfx'], true)) {
            [$rows, $source] = $this->previewOfx($user, $file, $defaultAccountId, $accounts, $categories, $today);
        } else {
            $raw = $this->readRows($file);
            if ($raw === []) {
                throw new RuntimeException('A planilha está vazia.');
            }

            // Cabeçalho = primeira linha não vazia
            $header = array_shift($raw);
            $map = $this->mapHeader($header['values']);
            foreach (['date' => 'Data', 'description' => 'Descrição', 'amount' => 'Valor'] as $field => $label) {
                if (! isset($map[$field])) {
                    throw new RuntimeException("Coluna obrigatória não encontrada: {$label}. Use o modelo para conferir os nomes das colunas.");
                }
            }
            if (count($raw) > self::MAX_ROWS) {
                throw new RuntimeException('A planilha tem mais de '.self::MAX_ROWS.' linhas. Divida em arquivos menores.');
            }

            $default = $defaultAccountId ? $accounts->firstWhere('id', $defaultAccountId) : $accounts->whereNull('archived_at')->first();

            $rows = [];
            foreach ($raw as $item) {
                $get = fn (string $field) => isset($map[$field]) ? ($item['values'][$map[$field]] ?? null) : null;
                $rows[] = $this->interpret($item['line'], $get, $accounts, $default, $categories, $today);
            }
        }

        $this->flagDuplicates($user, $rows);

        $valid = array_filter($rows, fn ($r) => $r['errors'] === []);
        $unknown = collect($rows)
            ->filter(fn ($r) => $r['errors'] === [] && $r['category_id'] === null && $r['category_name'] && $r['kind'] !== 'transfer')
            ->map(fn ($r) => ['name' => $r['category_name'], 'kind' => $r['kind']])
            ->unique(fn ($c) => $c['kind'].'|'.$this->normalize($c['name']))
            ->values()->all();

        return [
            'source' => $source,
            'rows' => $rows,
            'summary' => [
                'total' => count($rows),
                'valid' => count($valid),
                'with_errors' => count($rows) - count($valid),
                'duplicates' => count(array_filter($rows, fn ($r) => $r['duplicate'])),
                'income' => $this->money(collect($valid)->where('kind', 'income')->sum('amount')),
                'expense' => $this->money(collect($valid)->where('kind', 'expense')->sum('amount')),
                'transfers' => count(array_filter($valid, fn ($r) => $r['kind'] === 'transfer')),
                'recurring' => count(array_filter($valid, fn ($r) => $r['spending_type'] === 'recurring')),
                'installment_plans' => count(array_filter($valid, fn ($r) => $r['spending_type'] === 'installments')),
            ],
            'unknown_categories' => $unknown,
        ];
    }

    /**
     * Prévia de um extrato OFX: todos os lançamentos vão para a mesma conta, já pagos,
     * com o tipo pelo sinal do valor e a categoria sugerida pelo histórico.
     *
     * @param  Collection<int, Account>  $accounts
     * @param  Collection<int, Category>  $categories
     * @return array{0: list<array<string, mixed>>, 1: array<string, mixed>}
     */
    private function previewOfx(User $user, UploadedFile $file, ?int $defaultAccountId, Collection $accounts, Collection $categories, CarbonImmutable $today): array
    {
        $ofx = $this->ofx->parse((string) file_get_contents($file->getRealPath()));
        if ($ofx['transactions'] === []) {
            throw new RuntimeException('O extrato OFX não tem lançamentos no período.');
        }
        if (count($ofx['transactions']) > self::MAX_ROWS) {
            throw new RuntimeException('O extrato tem mais de '.self::MAX_ROWS.' lançamentos. Exporte um período menor.');
        }

        $account = $defaultAccountId
            ? $accounts->firstWhere('id', $defaultAccountId)
            : $this->guessOfxAccount($accounts->whereNull('archived_at')->values(), $ofx['bank'], $ofx['credit_card']);
        if (! $account) {
            throw new RuntimeException('Escolha a conta deste extrato no campo "Conta" antes de enviar o arquivo OFX.');
        }

        $isCard = $account->type->value === 'credit_card';
        $rows = [];
        foreach ($ofx['transactions'] as $i => $t) {
            $memo = $t['memo'] ?? '';
            $name = $t['name'] ?? '';
            // MEMO costuma ser o texto completo; NAME às vezes vem cortado
            $description = $memo !== '' ? $memo : $name;
            if ($memo !== '' && $name !== '' && ! str_contains($this->normalize($memo), $this->normalize($name))) {
                $description = "{$name} - {$memo}";
            }
            $amount = $this->parseAmount($t['amount']);
            $values = [
                'date' => $t['date'],
                'description' => $description,
                'amount' => $t['amount'],
                'kind' => $amount === null ? '' : ($amount < 0 ? 'despesa' : 'receita'),
                'paid' => 'sim',
                'spending_type' => 'unico', // parcelas de cartão vêm uma por fatura: não gera as futuras
            ];
            $row = $this->interpret($i + 1, fn (string $field) => $values[$field] ?? null, $accounts, $account, $categories, $today);
            $row['external_id'] = $t['fitid'];

            if ($isCard && $row['kind'] === 'income' && preg_match('/\b(pagamento|pgto|pag fatura)\b/', $this->normalize($description))) {
                $row['suggest_skip'] = true;
                $row['warnings'][] = 'Parece o pagamento da fatura: ele já sai da conta corrente, então fica desmarcado.';
            }
            $rows[] = $row;
        }

        $this->suggestCategories($user, $rows);

        return [$rows, ['type' => 'ofx', 'bank' => $ofx['bank'], 'account_name' => $account->name]];
    }

    /** Conta do extrato pelo nome do banco no OFX; com uma conta só, usa ela. */
    private function guessOfxAccount(Collection $accounts, ?string $bank, bool $creditCard): ?Account
    {
        if ($accounts->count() === 1) {
            return $accounts->first();
        }
        if (! $bank || is_numeric($bank)) {
            return null;
        }
        $b = $this->normalize($bank);
        $matches = $accounts->filter(function (Account $a) use ($b) {
            foreach ([$a->institution, $a->name] as $label) {
                $l = $this->normalize((string) $label);
                if ($l !== '' && (str_contains($l, $b) || str_contains($b, $l))) {
                    return true;
                }
            }

            return false;
        });
        $sameType = $matches->filter(fn (Account $a) => ($a->type->value === 'credit_card') === $creditCard);
        if ($sameType->count() === 1) {
            return $sameType->first();
        }

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /** Sugere a categoria usada da última vez em um lançamento com a mesma descrição. */
    private function suggestCategories(User $user, array &$rows): void
    {
        $descriptions = array_values(array_unique(array_filter(array_column($rows, 'description'))));
        if ($descriptions === []) {
            return;
        }
        $history = [];
        foreach (array_chunk($descriptions, 500) as $chunk) {
            $user->transactions()->with('category')->whereNotNull('category_id')->whereIn('description', $chunk)
                ->orderByDesc('date')->get()
                ->each(function ($t) use (&$history) {
                    $history[$t->kind->value.'|'.$this->normalize($t->description)] ??= $t->category;
                });
        }
        foreach ($rows as &$row) {
            $category = $history[$row['kind'].'|'.$this->normalize($row['description'])] ?? null;
            if ($row['category_id'] === null && $category) {
                $row['category_id'] = $category->id;
                $row['category_name'] = $category->name;
            }
        }
    }

    // ------------------------------------------------------------------ gravação

    /**
     * Grava as linhas revisadas. Categorias novas são criadas quando `$createCategories` é true.
     *
     * @param  list<array<string, mixed>>  $rows  linhas já validadas pelo ImportCommitRequest
     * @return array{transactions: int, transfers: int, categories_created: int}
     */
    public function commit(User $user, array $rows, bool $createCategories): array
    {
        return DB::transaction(function () use ($user, $rows, $createCategories) {
            $created = ['transactions' => 0, 'transfers' => 0, 'categories_created' => 0, 'recurring' => 0, 'installment_plans' => 0];
            $newCategories = [];

            foreach ($rows as $row) {
                if ($row['kind'] === 'transfer') {
                    $user->transfers()->create([
                        'from_account_id' => $row['account_id'],
                        'to_account_id' => $row['to_account_id'],
                        'amount' => $row['amount'],
                        'date' => $row['date'],
                        'description' => $row['description'],
                        'notes' => $row['notes'] ?? null,
                    ]);
                    $created['transfers']++;

                    continue;
                }

                $categoryId = $row['category_id'] ?? null;
                if (! $categoryId && $createCategories && ! empty($row['category_name'])) {
                    $key = $row['kind'].'|'.$this->normalize($row['category_name']);
                    if (! isset($newCategories[$key])) {
                        $newCategories[$key] = $user->categories()->create([
                            'name' => Str::limit(trim($row['category_name']), 40, ''),
                            'kind' => $row['kind'],
                            'icon' => 'tag',
                            'color' => '#6b7280',
                        ])->id;
                        $created['categories_created']++;
                    }
                    $categoryId = $newCategories[$key];
                }

                $data = [
                    'kind' => $row['kind'],
                    'description' => $row['description'],
                    'amount' => $row['amount'],
                    'date' => $row['date'],
                    'category_id' => $categoryId,
                    'account_id' => $row['account_id'],
                    'paid' => (bool) ($row['paid'] ?? false),
                    'notes' => $row['notes'] ?? null,
                ];

                switch ($row['spending_type'] ?? 'single') {
                    case 'recurring':
                        $recurrence = $this->recurrences->create($user, [
                            ...Arr::except($data, ['date', 'notes']),
                            'frequency' => Frequency::Monthly->value,
                            'start_date' => $data['date'],
                            'end_date' => null,
                        ]);
                        $created['transactions'] += $recurrence->transactions()->count();
                        $created['recurring']++;
                        break;

                    case 'installments':
                        // da parcela atual até a última, mês a mês; o valor é o de cada parcela
                        $group = (string) Str::uuid();
                        $start = CarbonImmutable::parse($data['date']);
                        $current = (int) $row['installment_current'];
                        $total = (int) $row['installment_total'];
                        for ($n = $current; $n <= $total; $n++) {
                            $user->transactions()->create([
                                ...$data,
                                'date' => $start->addMonthsNoOverflow($n - $current)->toDateString(),
                                'paid' => $n === $current ? $data['paid'] : false,
                                'installment_group' => $group,
                                'installment_number' => $n,
                                'installment_total' => $total,
                            ]);
                            $created['transactions']++;
                        }
                        $created['installment_plans']++;
                        break;

                    default:
                        $user->transactions()->create($data);
                        $created['transactions']++;
                }
            }

            return $created;
        });
    }

    // ------------------------------------------------------------------ leitura

    /**
     * @return list<array{line: int, values: list<mixed>}>
     */
    private function readRows(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $rows = [];
        $line = 0;
        $push = function (array $values) use (&$rows, &$line) {
            $line++;
            $hasContent = array_filter($values, fn ($v) => $v !== null && trim((string) ($v instanceof DateTimeInterface ? 'x' : $v)) !== '') !== [];
            if ($hasContent) {
                $rows[] = ['line' => $line, 'values' => array_values($values)];
            }

            return count($rows) <= self::MAX_ROWS + 1; // +1 = cabeçalho; para de ler se passar do limite
        };

        if ($ext === 'xlsx') {
            $reader = new XlsxReader;
            try {
                $reader->open($file->getRealPath());
                foreach ($reader->getSheetIterator() as $sheet) {
                    foreach ($sheet->getRowIterator() as $row) {
                        if (! $push($row->toArray())) {
                            break;
                        }
                    }
                    break; // só a primeira aba
                }
            } catch (\Throwable) {
                throw new RuntimeException('Não foi possível ler a planilha. Salve-a novamente como .xlsx ou .csv.');
            } finally {
                $reader->close();
            }

            return $rows;
        }

        $content = (string) file_get_contents($file->getRealPath());
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252'); // CSV salvo pelo Excel em PT-BR
        }
        $firstLine = strtok($content, "\n") ?: '';
        $delimiter = collect([';', ',', "\t"])->sortByDesc(fn ($d) => substr_count($firstLine, $d))->first();

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $content);
        rewind($fh);
        while (($values = fgetcsv($fh, 0, $delimiter, '"', '')) !== false) {
            if (! $push($values)) {
                break;
            }
        }
        fclose($fh);

        return $rows;
    }

    /** @return array<string, int> campo => índice da coluna */
    private function mapHeader(array $header): array
    {
        $map = [];
        foreach ($header as $i => $label) {
            $norm = $this->normalize((string) $label);
            foreach (self::FIELD_ALIASES as $field => $aliases) {
                if (! isset($map[$field]) && in_array($norm, $aliases, true)) {
                    $map[$field] = $i;
                }
            }
        }

        return $map;
    }

    /**
     * Interpreta uma linha. `$get(campo)` devolve o valor bruto da coluna.
     *
     * @param  Collection<int, Account>  $accounts
     * @param  Collection<int, Category>  $categories
     * @return array<string, mixed>
     */
    private function interpret(int $line, callable $get, Collection $accounts, ?Account $default, Collection $categories, CarbonImmutable $today): array
    {
        $errors = [];
        $warnings = [];

        $date = $this->parseDate($get('date'));
        if (! $date) {
            $errors[] = 'Data inválida (use dd/mm/aaaa).';
        }

        $description = Str::limit(trim(preg_replace('/\s+/', ' ', (string) $get('description'))), 120, '');
        if ($description === '') {
            $errors[] = 'Descrição vazia.';
        }

        $amount = $this->parseAmount($get('amount'));
        if ($amount === null || abs($amount) < 0.005) {
            $errors[] = 'Valor inválido.';
        }

        $kind = $this->parseKind((string) $get('kind'));
        if ($kind === null) {
            if (trim((string) $get('kind')) !== '') {
                $errors[] = 'Tipo inválido (use Despesa, Receita ou Transferência).';
            } elseif ($amount !== null) {
                $kind = $amount < 0 ? 'expense' : 'income';
                $warnings[] = 'Tipo deduzido pelo sinal do valor ('.($kind === 'expense' ? 'despesa' : 'receita').').';
            }
        }

        $accountName = trim((string) $get('account'));
        $account = $accountName !== '' ? $this->findByName($accounts, $accountName) : $default;
        if (! $account) {
            $errors[] = $accountName !== '' ? "Conta \"{$accountName}\" não encontrada." : 'Nenhuma conta informada.';
        }

        $toAccount = null;
        if ($kind === 'transfer') {
            $toName = trim((string) $get('to_account'));
            $toAccount = $toName !== '' ? $this->findByName($accounts, $toName) : null;
            if (! $toAccount) {
                $errors[] = $toName !== '' ? "Conta destino \"{$toName}\" não encontrada." : 'Transferência sem conta destino.';
            } elseif ($account && $toAccount->id === $account->id) {
                $errors[] = 'A conta destino deve ser diferente da origem.';
            }
        }

        $categoryName = trim((string) $get('category'));
        $category = null;
        if ($categoryName !== '' && in_array($kind, ['expense', 'income'], true)) {
            $category = $categories->first(fn (Category $c) => $c->kind->value === $kind && $this->normalize($c->name) === $this->normalize($categoryName));
            if (! $category) {
                $warnings[] = "Categoria \"{$categoryName}\" não existe.";
            }
        }

        $paidRaw = $this->normalize((string) $get('paid'));
        $paid = match (true) {
            in_array($paidRaw, ['sim', 's', 'yes', 'y', 'x', 'true', '1', 'pago', 'paga', 'recebido', 'ok'], true) => true,
            in_array($paidRaw, ['nao', 'n', 'no', 'false', '0', 'pendente', 'a pagar', 'a receber'], true) => false,
            default => $date ? $date->lte($today) : false,
        };

        $notes = trim((string) $get('notes'));

        [$spendingType, $current, $total, $description, $typeErrors, $typeWarnings] = $this->parseSpendingType(
            (string) $get('spending_type'), $get('installments'), $description, $kind
        );
        $errors = [...$errors, ...$typeErrors];
        $warnings = [...$warnings, ...$typeWarnings];

        return [
            'line' => $line,
            'date' => $date?->toDateString(),
            'description' => $description,
            'amount' => $amount !== null ? round(abs($amount), 2) : null,
            'kind' => $kind,
            'category_id' => $category?->id,
            'category_name' => $category?->name ?? ($categoryName !== '' ? $categoryName : null),
            'account_id' => $account?->id,
            'account_name' => $account?->name,
            'to_account_id' => $toAccount?->id,
            'to_account_name' => $toAccount?->name,
            'paid' => $kind === 'transfer' ? null : $paid,
            'spending_type' => $spendingType,
            'installment_current' => $current,
            'installment_total' => $total,
            'notes' => $notes !== '' ? Str::limit($notes, 2000, '') : null,
            'errors' => $errors,
            'warnings' => $warnings,
            'duplicate' => false,
            /** Identificador do lançamento no banco (FITID do OFX). */
            'external_id' => null,
            /** Sugestão de deixar desmarcada na prévia (ex.: pagamento de fatura no extrato do cartão). */
            'suggest_skip' => false,
        ];
    }

    /**
     * Tipo de gasto da linha: único, recorrente ou parcelado (com parcela atual/total).
     * Sem a coluna, um "(3/10)" no fim da descrição também é entendido como parcelado.
     *
     * @return array{0: string, 1: ?int, 2: ?int, 3: string, 4: list<string>, 5: list<string>}
     */
    private function parseSpendingType(string $raw, mixed $installmentsRaw, string $description, ?string $kind): array
    {
        $errors = [];
        $warnings = [];
        $explicitSingle = in_array($this->normalize($raw), ['unico', 'unica', 'gasto unico', 'a vista', 'avista'], true);
        $type = match ($this->normalize($raw)) {
            '', 'unico', 'unica', 'gasto unico', 'a vista', 'avista', 'normal', 'avulso', 'eventual' => null,
            'recorrente', 'recorrencia', 'mensal', 'fixo', 'fixa', 'conta fixa', 'assinatura', 'todo mes' => 'recurring',
            'parcelado', 'parcelada', 'parcelamento', 'parcelas', 'parcela' => 'installments',
            default => false,
        };
        if ($type === false) {
            $errors[] = 'Tipo de gasto inválido (use Único, Recorrente ou Parcelado).';
            $type = null;
        }

        $current = $total = null;
        $parcel = trim((string) ($installmentsRaw instanceof DateTimeInterface ? '' : $installmentsRaw));
        if ($parcel !== '') {
            if (preg_match('/^(\d{1,3})\s*\/\s*(\d{1,3})$/', $parcel, $m)) {
                [$current, $total] = [(int) $m[1], (int) $m[2]];
            } elseif (preg_match('/^(\d{1,3})\s*x?$/i', $parcel, $m)) {
                [$current, $total] = [1, (int) $m[1]];
            } else {
                $errors[] = 'Parcelas inválidas (use "10" ou "3/10").';
            }
        } elseif ($type !== 'recurring' && ! $explicitSingle && preg_match('/^(.*?)\s*[\(\[]\s*(\d{1,3})\s*\/\s*(\d{1,3})\s*[\)\]]$/u', $description, $m) && $m[1] !== '') {
            // formato "Descrição (n/N)" no fim da descrição
            [$description, $current, $total] = [trim($m[1], ' -–:'), (int) $m[2], (int) $m[3]];
            $type ??= 'installments';
            $warnings[] = "Parcela {$current}/{$total} lida da descrição.";
        }

        if ($explicitSingle && $total !== null) {
            $errors[] = 'Gasto único não tem parcelas: use "Parcelado" ou deixe a coluna Parcelas vazia.';
        } elseif ($total !== null && $type === null) {
            $type = 'installments';
        }
        if ($type === 'installments') {
            if ($total === null) {
                $errors[] = 'Parcelado sem o número de parcelas (coluna Parcelas, ex.: "10" ou "3/10").';
            } elseif ($total < 2 || $total > 120 || $current < 1 || $current > $total) {
                $errors[] = 'Parcelas fora do limite (de 2 a 120, e a atual não pode passar do total).';
            }
        } elseif ($type === 'recurring' && $total !== null) {
            $errors[] = 'Recorrente não tem parcelas: deixe a coluna Parcelas vazia.';
        }
        if ($kind === 'transfer' && $type !== null) {
            $errors[] = 'Transferências não podem ser recorrentes nem parceladas na importação.';
        }

        return [$type ?? 'single', $type === 'installments' ? $current : null, $type === 'installments' ? $total : null, $description, $errors, $warnings];
    }

    /** Marca linhas que já existem no app (mesma data, valor e descrição). */
    private function flagDuplicates(User $user, array &$rows): void
    {
        $dates = array_values(array_unique(array_filter(array_column($rows, 'date'))));
        if ($dates === []) {
            return;
        }
        // Quantas vezes cada (data, valor, descrição) já existe: duas compras iguais no mesmo dia
        // no extrato só contam como duplicadas se já houver duas no app.
        $existing = [];
        foreach (array_chunk($dates, 500) as $chunk) {
            $user->transactions()->whereIn('date', $chunk)->get(['date', 'amount', 'description'])
                ->each(function ($t) use (&$existing) {
                    $key = $t->date->toDateString().'|'.number_format((float) $t->amount, 2, '.', '').'|'.$this->normalize($t->description);
                    $existing[$key] = ($existing[$key] ?? 0) + 1;
                });
            $user->transfers()->whereIn('date', $chunk)->get(['date', 'amount', 'description'])
                ->each(function ($t) use (&$existing) {
                    $key = $t->date->toDateString().'|'.number_format((float) $t->amount, 2, '.', '').'|'.$this->normalize((string) $t->description);
                    $existing[$key] = ($existing[$key] ?? 0) + 1;
                });
        }
        $seen = [];
        foreach ($rows as &$row) {
            if ($row['errors'] !== []) {
                continue;
            }
            $key = $row['date'].'|'.number_format((float) $row['amount'], 2, '.', '').'|'.$this->normalize($row['description']);
            // No OFX cada lançamento tem um identificador próprio (FITID): só é repetido se ele repetir
            $seenKey = $row['external_id'] !== null ? 'id|'.$row['external_id'] : $key;
            if (($existing[$key] ?? 0) > 0) {
                $existing[$key]--;
                $row['duplicate'] = true;
                $row['warnings'][] = 'Parece já existir no app (mesma data, valor e descrição).';
            } elseif (isset($seen[$seenKey])) {
                $row['duplicate'] = true;
                $row['warnings'][] = "Repetida no arquivo (igual à linha {$seen[$seenKey]}).";
            }
            $seen[$seenKey] ??= $row['line'];
        }
    }

    private function parseDate(mixed $value): ?CarbonImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->startOfDay();
        }
        if (is_numeric($value) && $value > 20000 && $value < 80000) {
            // número de série de data do Excel
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $value);
        }
        $s = trim((string) $value);
        foreach (['!d/m/Y', '!d/m/y', '!Y-m-d', '!d-m-Y', '!d.m.Y', '!Y/m/d'] as $format) {
            try {
                $d = CarbonImmutable::createFromFormat($format, $s);
            } catch (\Throwable) {
                continue;
            }
            if ($d && $d->format(ltrim($format, '!')) === $s && $d->year >= 1990 && $d->year <= 2100) {
                return $d;
            }
        }
        // "5/1/2026" (sem zero à esquerda)
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{2}|\d{4})$#', $s, $m)) {
            $year = strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3];
            if (checkdate((int) $m[2], (int) $m[1], $year)) {
                return CarbonImmutable::create($year, (int) $m[2], (int) $m[1]);
            }
        }

        return null;
    }

    private function parseAmount(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        $s = trim((string) $value);
        if ($s === '') {
            return null;
        }
        $negative = str_starts_with($s, '-') || str_ends_with($s, '-') || (str_starts_with($s, '(') && str_ends_with($s, ')')) || str_contains($s, '−');
        $s = preg_replace('/[^\d,.]/', '', $s);
        if ($s === '') {
            return null;
        }
        $lastComma = strrpos($s, ',');
        $lastDot = strrpos($s, '.');
        if ($lastComma !== false && ($lastDot === false || $lastComma > $lastDot)) {
            $s = str_replace(['.', ','], ['', '.'], $s); // 1.234,56
        } elseif ($lastDot !== false && $lastComma !== false) {
            $s = str_replace(',', '', $s);                 // 1,234.56
        } elseif ($lastDot !== false && substr_count($s, '.') > 1) {
            $s = str_replace('.', '', $s);                 // 1.234.567
        }
        if (! is_numeric($s)) {
            return null;
        }

        return ($negative ? -1 : 1) * (float) $s;
    }

    private function parseKind(string $value): ?string
    {
        $v = $this->normalize($value);

        return match (true) {
            in_array($v, ['despesa', 'despesas', 'gasto', 'saida', 'debito', 'd', 'expense', 'pagamento'], true) => 'expense',
            in_array($v, ['receita', 'receitas', 'entrada', 'credito', 'c', 'income', 'recebimento'], true) => 'income',
            in_array($v, ['transferencia', 'transferencias', 'transfer', 't', 'movimentacao'], true) => 'transfer',
            default => null,
        };
    }

    /** Busca conta/categoria pelo nome, sem diferenciar acentos e maiúsculas. */
    private function findByName(Collection $items, string $name): mixed
    {
        $n = $this->normalize($name);

        return $items->first(fn ($i) => $this->normalize($i->name) === $n);
    }

    private function categoryNames(User $user, string $kind): Collection
    {
        return Category::query()->visibleTo($user)->where('kind', $kind)->orderBy('name')->pluck('name');
    }

    private function normalize(string $value): string
    {
        return Str::of($value)->ascii()->lower()->squish()->toString();
    }

    private function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
