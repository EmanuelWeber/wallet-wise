<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ImportCommitRequest;
use App\Services\ImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Importação por planilha ou extrato OFX: baixe o modelo (ou use o OFX do banco), envie o arquivo para a prévia e confirme as linhas.
 * O arquivo enviado não é guardado no servidor.
 */
class ImportController extends Controller
{
    public function __construct(private ImportService $imports) {}

    /** Modelo para preencher (`format=xlsx`, padrão, ou `csv`), já com suas contas e categorias. */
    public function template(Request $request): BinaryFileResponse
    {
        $request->validate(['format' => ['nullable', 'in:xlsx,csv']]);
        $format = $request->input('format', 'xlsx');
        $path = $this->imports->template($request->user(), $format);

        return response()->download($path, "modelo-importacao-wallet-wise.{$format}", [
            'Content-Type' => $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /**
     * Lê a planilha (XLSX ou CSV) ou o extrato do banco (OFX), até 2 MB e 2.000 linhas, e devolve cada linha interpretada,
     * com erros, avisos e possíveis duplicadas. Nada é gravado aqui.
     */
    public function preview(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:2048', 'extensions:xlsx,csv,txt,ofx,qfx'],
            'default_account_id' => ['nullable', 'integer'],
        ]);
        $defaultAccount = $request->input('default_account_id');
        if ($defaultAccount && ! $request->user()->accounts()->whereKey($defaultAccount)->exists()) {
            return response()->json(['message' => 'Conta padrão inválida.', 'errors' => ['default_account_id' => ['Conta inválida.']]], 422);
        }

        try {
            $result = $this->imports->preview($request->user(), $request->file('file'), $defaultAccount ? (int) $defaultAccount : null);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['file' => [$e->getMessage()]]], 422);
        }

        return response()->json(['data' => $result]);
    }

    /** Grava as linhas confirmadas (tudo ou nada). */
    public function commit(ImportCommitRequest $request): JsonResponse
    {
        $result = $this->imports->commit($request->user(), $request->validated('rows'), $request->boolean('create_categories'));

        return response()->json(['data' => $result], 201);
    }
}
