<?php

namespace App\Modules\Booking\Http\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Booking\Http\Requests\CancelBookingRequest;
use App\Modules\Booking\Http\Requests\CreateBookingRequest;
use App\Modules\Booking\Http\Requests\ListBookingsRequest;
use App\Modules\Booking\Http\Requests\ListMyBookingsRequest;
use App\Modules\Booking\Http\Requests\UpdateBookingStatusRequest;
use App\Modules\Booking\Http\Resources\BookingResource;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Services\BookingService;
use App\Modules\Booking\Services\BookingStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BookingController extends ApiController
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly BookingStatusService $statuses,
    ) {
    }

    /** E11: pelanggan membuat booking dengan validasi kuota. */
    public function store(CreateBookingRequest $request): JsonResponse
    {
        $booking = $this->bookings->create($request->user(), $request->validated());

        return $this->created((new BookingResource($booking))->resolve(), 'Booking berhasil dibuat');
    }

    /** E12: status dan daftar booking milik pelanggan yang login. */
    public function mine(ListMyBookingsRequest $request): JsonResponse
    {
        return $this->paginated(
            $this->bookings->paginateMine($request->user(), $request->validated('status'), $this->perPage($request)),
            BookingResource::class,
        );
    }

    /** E13: daftar booking per tanggal untuk admin dan mekanik. */
    public function index(ListBookingsRequest $request): JsonResponse
    {
        return $this->paginated(
            $this->bookings->paginateByDate(
                $request->user(),
                $request->validated('date'),
                $request->validated('status'),
                $this->perPage($request),
            ),
            BookingResource::class,
            'Berhasil',
            ['date' => $request->validated('date'), 'status_counts' => $this->bookings->statusCountsForDate($request->validated('date'))],
        );
    }

    /** E14: pembatalan oleh pelanggan (miliknya) atau admin. */
    public function cancel(CancelBookingRequest $request, Booking $booking): JsonResponse
    {
        $booking = $this->bookings->cancel($booking, $request->user(), $request->validated('cancel_reason'));

        return $this->success((new BookingResource($booking))->resolve(), 'Booking berhasil dibatalkan');
    }

    /** E15: admin dan mekanik mengubah status pengerjaan sesuai Tabel 15. */
    public function updateStatus(UpdateBookingStatusRequest $request, Booking $booking): JsonResponse
    {
        $booking = $this->statuses->transition($booking, $request->user(), $request->validated());

        return $this->success((new BookingResource($booking))->resolve(), 'Status booking berhasil diperbarui');
    }

    /** Detail satu booking beserta riwayat statusnya. Akses diatur BookingPolicy::view. */
    public function show(Request $request, Booking $booking): JsonResponse
    {
        Gate::authorize('view', $booking);

        $booking->load([
            'vehicle', 'serviceType', 'slot', 'mechanic', 'customer', 'serviceHistory',
            'statusLogs' => fn ($q) => $q->orderBy('id')->with('changedBy'),
        ]);

        return $this->success((new BookingResource($booking))->resolve());
    }
}
