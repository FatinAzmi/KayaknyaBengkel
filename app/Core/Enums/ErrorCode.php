<?php

namespace App\Core\Enums;

/**
 * Kode galat yang dikirim ke klien Flutter pada setiap respons gagal.
 * Klien cukup mencocokkan kode ini, bukan teks pesan.
 */
enum ErrorCode: string
{
    case BadRequest = 'BAD_REQUEST';
    case Unauthenticated = 'UNAUTHENTICATED';
    case InvalidCredentials = 'INVALID_CREDENTIALS';
    case Forbidden = 'FORBIDDEN';
    case NotFound = 'NOT_FOUND';
    case MethodNotAllowed = 'METHOD_NOT_ALLOWED';
    case Conflict = 'CONFLICT';
    case SlotFull = 'SLOT_FULL';
    case InvalidStatusTransition = 'INVALID_STATUS_TRANSITION';
    case BookingLimitReached = 'BOOKING_LIMIT_REACHED';
    case CancelWindowPassed = 'CANCEL_WINDOW_PASSED';
    case ValidationFailed = 'VALIDATION_FAILED';
    case TooManyRequests = 'TOO_MANY_REQUESTS';
    case PayloadTooLarge = 'PAYLOAD_TOO_LARGE';
    case ServerError = 'SERVER_ERROR';
}
