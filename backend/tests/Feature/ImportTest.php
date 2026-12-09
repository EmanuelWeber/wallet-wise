<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Tests\ApiTestCase;

class ImportTest extends ApiTestCase
{
    private function csv(string $content, string $name = 'extrato.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function setUpAccounts(User $user): array
    {
        return [
            Account::factory()->for($user)->create(['name' => 'Nubank', 'type' => 'checking']),
            Account::factory()->for($user)->create(['name' => 'Cofrinho Inter', 'type' => 'investment']),
        ];
    }

    public function test_preview_interprets_brazilian_csv_and_flags_problems(): void
    {
        $this->travelTo('2026-06-20');
        $user = $this->signIn();
        [$bank] = $this->setUpAccounts($user);
        $user->transactions()->create(['kind' => 'expense', 'description' => 'Padaria', 'amount' => 12.5, 'date' => '2026-06-02', 'account_id' => $bank->id]);

        $content = "\xEF\xBB\xBFData;Descrição;Valor;Tipo;Categoria;Conta;Pago;Observações;Conta destino\n"
            ."01/06/2026;Mercado;R$ 1.245,90;Despesa;alimentacao;nubank;;;\n"
            ."05/06/2026;Salário;5000;Receita;Salário;Nubank;sim;Empresa;\n"
            ."06/06/2026;Guardar;500,00;Transferência;;Nubank;;;Cofrinho Inter\n"
            ."02/06/2026;Padaria;-12,50;;;Nubank;;;\n"           // tipo pelo sinal + duplicada
            ."30/06/2026;Academia;99,90;Despesa;Esportes;Nubank;;;\n" // categoria nova + futura (não paga)
            ."31/02/2026;Errada;abc;Despesa;;Conta X;;;\n";

        $res = $this->post('/api/v1/imports/preview', ['file' => $this->csv($content)], ['Accept' => 'application/json'])->assertOk();
        $rows = $res->json('data.rows');

        $this->assertSame(['2026-06-01', 'Mercado', 1245.9, 'expense', 'Alimentação', true], [$rows[0]['date'], $rows[0]['description'], $rows[0]['amount'], $rows[0]['kind'], $rows[0]['category_name'], $rows[0]['paid']]);
        $this->assertNotNull($rows[0]['category_id']);
        $this->assertSame('income', $rows[1]['kind']);
        $this->assertSame(['transfer', 'Cofrinho Inter'], [$rows[2]['kind'], $rows[2]['to_account_name']]);
        $this->assertSame(['expense', true], [$rows[3]['kind'], $rows[3]['duplicate']]);
        $this->assertSame([null, 'Esportes', false], [$rows[4]['category_id'], $rows[4]['category_name'], $rows[4]['paid']]);
        $this->assertCount(3, $rows[5]['errors']); // data, valor, conta

        $res->assertJsonPath('data.summary.total', 6)
            ->assertJsonPath('data.summary.valid', 5)
            ->assertJsonPath('data.summary.duplicates', 1)
            ->assertJsonPath('data.unknown_categories.0.name', 'Esportes');
    }

    public function test_commit_creates_transactions_transfers_and_missing_categories(): void
    {
        $user = $this->signIn();
        [$bank, $piggy] = $this->setUpAccounts($user);

        $this->postJson('/api/v1/imports/commit', [
            'create_categories' => true,
            'rows' => [
                ['kind' => 'expense', 'date' => '2026-06-30', 'description' => 'Academia', 'amount' => 99.9, 'account_id' => $bank->id, 'category_name' => 'Esportes', 'paid' => false],
                ['kind' => 'expense', 'date' => '2026-06-30', 'description' => 'Tênis', 'amount' => 300, 'account_id' => $bank->id, 'category_name' => 'esportes', 'paid' => true],
                ['kind' => 'transfer', 'date' => '2026-06-06', 'description' => 'Guardar', 'amount' => 500, 'account_id' => $bank->id, 'to_account_id' => $piggy->id],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.transactions', 2)
            ->assertJsonPath('data.transfers', 1)
            ->assertJsonPath('data.categories_created', 1);

        $this->assertSame(1, $user->categories()->where('name', 'Esportes')->count());
        $this->assertSame(2, $user->transactions()->whereNotNull('category_id')->count());
        $this->assertSame(1, $user->transfers()->count());
    }

    public function test_commit_rejects_foreign_accounts_and_wrong_category_kind(): void
    {
        $user = $this->signIn();
        [$bank] = $this->setUpAccounts($user);
        $foreign = Account::factory()->create();

        $this->postJson('/api/v1/imports/commit', ['rows' => [
            ['kind' => 'expense', 'date' => '2026-06-01', 'description' => 'X', 'amount' => 10, 'account_id' => $foreign->id],
            ['kind' => 'expense', 'date' => '2026-06-01', 'description' => 'Y', 'amount' => 10, 'account_id' => $bank->id, 'category_id' => $this->systemCategory('Salário')->id],
        ]])->assertUnprocessable()->assertJsonValidationErrors(['rows.0.account_id', 'rows.1.category_id']);

        $this->assertSame(0, $user->transactions()->count());
    }

    public function test_xlsx_template_round_trip(): void
    {
        $user = $this->signIn();
        [$bank, $piggy] = $this->setUpAccounts($user);

        $download = $this->get('/api/v1/imports/template?format=xlsx')->assertOk();
        $this->assertStringContainsString('modelo-importacao-wallet-wise.xlsx', $download->headers->get('content-disposition'));
        $path = $download->baseResponse->getFile()->getPathname();
        $file = new UploadedFile($path, 'modelo.xlsx', null, null, true);

        $rows = $this->post('/api/v1/imports/preview', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()->json('data.rows');

        $this->assertCount(5, $rows);
        $this->assertSame([[], [], [], [], []], array_column($rows, 'errors'));
        $this->assertSame(['expense', 245.9, $bank->id], [$rows[0]['kind'], $rows[0]['amount'], $rows[0]['account_id']]);
        $this->assertSame(['single', 'recurring', 'recurring', 'installments', 'single'], array_column($rows, 'spending_type'));
        $this->assertSame([3, 10], [$rows[3]['installment_current'], $rows[3]['installment_total']]);
        $this->assertSame(['transfer', $piggy->id], [$rows[4]['kind'], $rows[4]['to_account_id']]);

        $this->get('/api/v1/imports/template?format=csv')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_upload_validation(): void
    {
        $this->signIn();
        $this->post('/api/v1/imports/preview', ['file' => UploadedFile::fake()->create('virus.exe', 10)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->post('/api/v1/imports/preview', ['file' => $this->csv("Nome;Coisa\nA;B\n")], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('message', 'Coluna obrigatória não encontrada: Data. Use o modelo para conferir os nomes das colunas.');
    }

    private function ofxSgml(string $transactions, string $org = 'Banco Inter', bool $card = false): UploadedFile
    {
        $acct = $card ? '<CCACCTFROM><ACCTID>5555</CCACCTFROM>' : '<BANKACCTFROM><BANKID>077<ACCTID>12345<ACCTTYPE>CHECKING</BANKACCTFROM>';
        $rs = $card ? 'CCSTMTRS' : 'STMTRS';
        $content = "OFXHEADER:100\r\nDATA:OFXSGML\r\nVERSION:102\r\nENCODING:USASCII\r\nCHARSET:1252\r\n\r\n"
            ."<OFX><SIGNONMSGSRSV1><SONRS><STATUS><CODE>0<SEVERITY>INFO</STATUS><DTSERVER>20261205<LANGUAGE>POR<FI><ORG>{$org}<FID>077</FI></SONRS></SIGNONMSGSRSV1>"
            ."<BANKMSGSRSV1><STMTTRNRS><TRNUID>1<{$rs}><CURDEF>BRL{$acct}<BANKTRANLIST><DTSTART>20261201<DTEND>20261205\r\n"
            .$transactions
            ."</BANKTRANLIST><LEDGERBAL><BALAMT>100.00<DTASOF>20261205</LEDGERBAL></{$rs}></STMTTRNRS></BANKMSGSRSV1></OFX>";

        return UploadedFile::fake()->createWithContent('extrato.ofx', mb_convert_encoding($content, 'Windows-1252', 'UTF-8'));
    }

    private function trn(string $id, string $date, string $amount, string $memo, string $type = 'DEBIT'): string
    {
        return "<STMTTRN>\r\n<TRNTYPE>{$type}\r\n<DTPOSTED>{$date}000000[-3:BRT]\r\n<TRNAMT>{$amount}\r\n<FITID>{$id}\r\n<MEMO>{$memo}\r\n</STMTTRN>\r\n";
    }

    public function test_ofx_preview_reads_bank_statement_and_commit(): void
    {
        $this->travelTo('2026-12-09');
        $user = $this->signIn();
        [$bank] = $this->setUpAccounts($user);
        $inter = Account::factory()->for($user)->create(['name' => 'Conta Inter', 'institution' => 'Banco Inter', 'type' => 'checking']);
        $food = Category::query()->visibleTo($user)->where('kind', 'expense')->where('name', 'Alimentação')->firstOrFail();
        $user->transactions()->create(['kind' => 'expense', 'description' => 'Padaria Pão Quente', 'amount' => 8, 'date' => '2026-11-10', 'account_id' => $inter->id, 'category_id' => $food->id]);
        $user->transactions()->create(['kind' => 'expense', 'description' => 'Café', 'amount' => 6, 'date' => '2026-12-02', 'account_id' => $inter->id]);

        $file = $this->ofxSgml(
            $this->trn('A1', '20261201', '-12.50', 'Padaria Pão Quente')
            .$this->trn('A2', '20261202', '-6.00', 'Café')       // já existe no app
            .$this->trn('A3', '20261202', '-6.00', 'Café')       // segunda igual no mesmo dia: nova
            .$this->trn('A4', '20261203', '3500,00', 'Salário &amp; bônus', 'CREDIT')
        );

        $res = $this->post('/api/v1/imports/preview', ['file' => $file], ['Accept' => 'application/json'])->assertOk();
        $res->assertJsonPath('data.source.type', 'ofx')->assertJsonPath('data.source.account_name', 'Conta Inter');
        $rows = $res->json('data.rows');

        $this->assertCount(4, $rows);
        $this->assertSame([[], [], [], []], array_column($rows, 'errors'));
        $this->assertSame(['2026-12-01', 'Padaria Pão Quente', 12.5, 'expense', $inter->id, true, $food->id],
            [$rows[0]['date'], $rows[0]['description'], $rows[0]['amount'], $rows[0]['kind'], $rows[0]['account_id'], $rows[0]['paid'], $rows[0]['category_id']]);
        $this->assertSame([false, true, false, false], array_column($rows, 'duplicate'));
        $this->assertSame(['income', 3500.0, 'Salário & bônus'], [$rows[3]['kind'], (float) $rows[3]['amount'], $rows[3]['description']]);
        $this->assertSame(['single', 'single', 'single', 'single'], array_column($rows, 'spending_type'));

        $toImport = array_values(array_filter($rows, fn ($r) => ! $r['duplicate']));
        $this->postJson('/api/v1/imports/commit', ['rows' => $toImport])->assertCreated()->assertJsonPath('data.transactions', 3);

        // Reimportar o mesmo extrato marca tudo como duplicado
        $again = $this->post('/api/v1/imports/preview', ['file' => $file], ['Accept' => 'application/json'])->assertOk();
        $again->assertJsonPath('data.summary.duplicates', 4);
    }

    public function test_ofx_requires_account_and_handles_credit_card_xml(): void
    {
        $user = $this->signIn();
        [$bank] = $this->setUpAccounts($user);
        $card = Account::factory()->for($user)->create(['name' => 'Cartão Nubank', 'type' => 'credit_card']);

        // Sem conta escolhida e sem como deduzir pelo banco
        $this->post('/api/v1/imports/preview', ['file' => $this->ofxSgml($this->trn('X', '20261201', '-1', 'A'), 'Banco Desconhecido')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('message', 'Escolha a conta deste extrato no campo "Conta" antes de enviar o arquivo OFX.');

        $xml = '<?xml version="1.0" encoding="UTF-8"?><?OFX OFXHEADER="200" VERSION="211"?>'
            .'<OFX><CREDITCARDMSGSRSV1><CCSTMTTRNRS><CCSTMTRS><CURDEF>BRL</CURDEF><CCACCTFROM><ACCTID>1</ACCTID></CCACCTFROM><BANKTRANLIST>'
            .'<STMTTRN><TRNTYPE>DEBIT</TRNTYPE><DTPOSTED>20261115</DTPOSTED><TRNAMT>-199.90</TRNAMT><FITID>c1</FITID><NAME>Loja X</NAME><MEMO>Loja X - Parcela 2/5</MEMO></STMTTRN>'
            .'<STMTTRN><TRNTYPE>CREDIT</TRNTYPE><DTPOSTED>20261120</DTPOSTED><TRNAMT>1500.00</TRNAMT><FITID>c2</FITID><MEMO>Pagamento recebido</MEMO></STMTTRN>'
            .'</BANKTRANLIST></CCSTMTRS></CCSTMTTRNRS></CREDITCARDMSGSRSV1></OFX>';
        $file = UploadedFile::fake()->createWithContent('fatura.ofx', $xml);

        $rows = $this->post('/api/v1/imports/preview', ['file' => $file, 'default_account_id' => $card->id], ['Accept' => 'application/json'])
            ->assertOk()->json('data.rows');

        $this->assertSame(['Loja X - Parcela 2/5', 'expense', 'single', $card->id, false], [$rows[0]['description'], $rows[0]['kind'], $rows[0]['spending_type'], $rows[0]['account_id'], $rows[0]['suggest_skip']]);
        $this->assertSame(['income', true], [$rows[1]['kind'], $rows[1]['suggest_skip']]);
    }

    public function test_ofx_without_transactions_or_invalid(): void
    {
        $user = $this->signIn();
        $this->setUpAccounts($user);
        $this->post('/api/v1/imports/preview', ['file' => UploadedFile::fake()->createWithContent('x.ofx', 'nada aqui')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('message', 'O arquivo não parece ser um extrato OFX válido.');
        $this->post('/api/v1/imports/preview', ['file' => $this->ofxSgml('')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('message', 'O extrato OFX não tem lançamentos no período.');
    }
}
