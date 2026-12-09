<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Lê extratos OFX/QFX (versão 1.x em SGML e 2.x em XML), como os exportados pelos bancos.
 *
 * Os bancos brasileiros costumam gerar SGML sem fechar as tags folha e em Windows-1252,
 * então a leitura é feita por expressões regulares, tag a tag, em vez de um parser XML.
 */
class OfxParser
{
    /**
     * @return array{
     *     bank: ?string,
     *     account_number: ?string,
     *     credit_card: bool,
     *     transactions: list<array{fitid: ?string, type: ?string, date: ?string, amount: ?string, name: ?string, memo: ?string}>
     * }
     */
    public function parse(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $start = stripos($content, '<OFX>');
        if ($start === false) {
            throw new RuntimeException('O arquivo não parece ser um extrato OFX válido.');
        }
        $body = substr($content, $start);

        preg_match_all('#<STMTTRN>(.*?)(?=</STMTTRN>|<STMTTRN>|</BANKTRANLIST>)#si', $body, $blocks);
        $transactions = [];
        foreach ($blocks[1] as $block) {
            $transactions[] = [
                'fitid' => $this->tag($block, 'FITID'),
                'type' => $this->tag($block, 'TRNTYPE'),
                'date' => $this->date($this->tag($block, 'DTPOSTED') ?? $this->tag($block, 'DTUSER')),
                'amount' => $this->tag($block, 'TRNAMT'),
                'name' => $this->tag($block, 'NAME'),
                'memo' => $this->tag($block, 'MEMO'),
            ];
        }

        // As informações da conta ficam fora da lista de lançamentos
        $outside = preg_replace('#<BANKTRANLIST>.*?(</BANKTRANLIST>|$)#si', '', $body);

        return [
            'bank' => $this->tag($outside, 'ORG') ?? $this->tag($outside, 'BANKID'),
            'account_number' => $this->tag($outside, 'ACCTID'),
            'credit_card' => stripos($body, '<CCSTMTRS>') !== false || stripos($body, '<CCACCTFROM>') !== false,
            'transactions' => $transactions,
        ];
    }

    /** Valor de uma tag (com ou sem fechamento), já sem espaços e entidades. */
    private function tag(string $block, string $name): ?string
    {
        if (! preg_match('#<'.$name.'>\s*([^<\r\n]*)#i', $block, $m)) {
            return null;
        }
        $value = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8'));

        return $value !== '' ? $value : null;
    }

    /** "20261205", "20261205120000[-3:BRT]" → "2026-12-05". */
    private function date(?string $value): ?string
    {
        if ($value === null || ! preg_match('/^(\d{4})(\d{2})(\d{2})/', $value, $m)) {
            return null;
        }
        if (! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3])->toDateString();
    }
}
