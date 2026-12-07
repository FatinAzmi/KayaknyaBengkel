<?php

namespace App\Core\Exceptions;

use App\Core\Enums\ErrorCode;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Menyeragamkan semua galat API menjadi bentuk:
 * { "success": false, "message": "...", "errors": {...} (khusus 422),
 *   "error": { "code": "...", "message": "...", "details": {...} } }
 *
 * Catatan: Laravel mengubah ModelNotFoundException menjadi 404 dan
 * AuthorizationException menjadi 403 sebelum callback ini dipanggil,
 * sehingga keduanya ditangani lewat HttpExceptionInterface.
 */
class ApiExceptionHandler
{
    public static function register(Exceptions $exceptions): void
    {
        $exceptions->dontReport(ApiException::class);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e) => self::isApi($request)
        );

        $exceptions->render(function (ApiException $e, Request $request) {
            return self::isApi($request)
                ? self::error($e->errorCode, $e->getMessage(), $e->status, $e->details)
                : null;
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            return self::isApi($request)
                ? self::error(ErrorCode::ValidationFailed, 'Data yang dikirim tidak valid', 422, $e->errors())
                : null;
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            return self::isApi($request)
                ? self::error(ErrorCode::Unauthenticated, 'Silakan login terlebih dahulu', 401)
                : null;
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (! self::isApi($request)) {
                return null;
            }

            $status = $e->getStatusCode();

            [$code, $message] = match (true) {
                $status === 401 => [ErrorCode::Unauthenticated, 'Silakan login terlebih dahulu'],
                $status === 403 => [ErrorCode::Forbidden, 'Anda tidak memiliki akses ke sumber daya ini'],
                $status === 404 => [ErrorCode::NotFound, 'Data tidak ditemukan'],
                $status === 405 => [ErrorCode::MethodNotAllowed, 'Metode HTTP tidak diizinkan untuk alamat ini'],
                $status === 413 => [ErrorCode::PayloadTooLarge, 'Ukuran permintaan terlalu besar'],
                $status === 429 => [ErrorCode::TooManyRequests, 'Terlalu banyak permintaan, silakan coba lagi nanti'],
                $status >= 500 => [ErrorCode::ServerError, 'Terjadi kesalahan pada server'],
                default => [ErrorCode::BadRequest, 'Permintaan tidak dapat diproses'],
            };

            // Pertahankan header penting seperti Retry-After pada respons 429.
            return self::error($code, $message, $status, [], $e->getHeaders());
        });

        // Penampung terakhir: galat tak terduga tidak membocorkan detail internal ke klien.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! self::isApi($request)) {
                return null;
            }

            $details = config('app.debug')
                ? ['debug' => ['exception' => $e::class, 'message' => $e->getMessage()]]
                : [];

            return self::error(ErrorCode::ServerError, 'Terjadi kesalahan pada server', 500, $details);
        });
    }

    private static function isApi(Request $request): bool
    {
        return $request->is('api/*') || $request->expectsJson();
    }

    private static function error(
        ErrorCode $code,
        string $message,
        int $status,
        array $details = [],
        array $headers = [],
    ): JsonResponse {
        $error = ['code' => $code->value, 'message' => $message];

        if ($details !== []) {
            $error['details'] = $details;
        }

        // "message" (dan "errors" untuk 422) juga ada di tingkat atas agar klien Flutter dapat membaca
        // {"message": "...", "errors": {"field": ["..."]}}. Objek "error" tetap ada untuk kode galat mesin.
        $body = ['success' => false, 'message' => $message, 'error' => $error];

        if ($code === ErrorCode::ValidationFailed && $details !== []) {
            $body['errors'] = $details;
        }

        return response()->json($body, $status, $headers);
    }
}
