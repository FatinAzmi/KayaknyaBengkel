<?php

namespace App\Core\Exceptions;

use App\Core\Enums\ErrorCode;
use RuntimeException;
use Throwable;

/**
 * Galat bisnis yang boleh ditampilkan ke klien. Dilempar dari Service,
 * lalu diubah menjadi respons JSON seragam oleh ApiExceptionHandler.
 */
class ApiException extends RuntimeException
{
    public function __construct(
        public readonly ErrorCode $errorCode,
        string $message,
        public readonly int $status = 400,
        public readonly array $details = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function invalidCredentials(): self
    {
        // Pesan sengaja umum agar tidak membocorkan apakah nomor HP atau email terdaftar.
        return new self(ErrorCode::InvalidCredentials, 'Nomor HP/email atau password salah', 401);
    }

    public static function forbidden(string $message = 'Anda tidak memiliki akses ke sumber daya ini'): self
    {
        return new self(ErrorCode::Forbidden, $message, 403);
    }

    public static function notFound(string $message = 'Data tidak ditemukan'): self
    {
        return new self(ErrorCode::NotFound, $message, 404);
    }

    public static function conflict(string $message, ErrorCode $code = ErrorCode::Conflict, array $details = []): self
    {
        return new self($code, $message, 409, $details);
    }

    public static function slotFull(): self
    {
        return self::conflict('Slot sudah penuh, silakan pilih slot lain', ErrorCode::SlotFull);
    }

    public static function invalidStatusTransition(string $from, string $to): self
    {
        return self::conflict(
            "Status tidak dapat diubah dari {$from} ke {$to}",
            ErrorCode::InvalidStatusTransition,
            ['from' => $from, 'to' => $to],
        );
    }
}
