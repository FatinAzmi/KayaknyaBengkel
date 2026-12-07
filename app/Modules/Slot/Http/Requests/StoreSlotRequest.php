<?php

namespace App\Modules\Slot\Http\Requests;

use App\Modules\Slot\Models\Slot;
use Illuminate\Foundation\Http\FormRequest;

/** E09: admin membuat slot. Hanya empat field ini yang diterima (used_units tidak bisa diisi). */
class StoreSlotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private const TIME_PATTERN = '/^([01]\d|2[0-3]):[0-5]\d(:00)?$/';

    /** Jam diterima sebagai HH:MM atau HH:MM:SS (detik 00) dan disimpan sebagai HH:MM:SS. */
    protected function prepareForValidation(): void
    {
        foreach (['start_time', 'end_time'] as $field) {
            $value = $this->input($field);
            if (is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value)) {
                $this->merge([$field => $value.':00']);
            }
        }
    }

    public function rules(): array
    {
        return [
            'slot_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time' => [
                'bail',
                'required',
                'regex:'.self::TIME_PATTERN,
                function (string $attribute, mixed $value, \Closure $fail) {
                    $date = $this->input('slot_date');

                    // $value sudah dinormalkan ke HH:MM:SS, sama dengan bentuk simpanannya.
                    if (is_string($date) && Slot::where('slot_date', $date)->where('start_time', $value)->exists()) {
                        $fail('Slot pada tanggal dan jam tersebut sudah ada.');
                    }
                },
            ],
            'end_time' => ['required', 'regex:'.self::TIME_PATTERN, 'after:start_time'],
            'capacity_units' => ['required', 'integer', 'min:1', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'slot_date.date_format' => 'Tanggal harus berformat YYYY-MM-DD, misalnya 2026-11-12.',
            'slot_date.after_or_equal' => 'Tanggal slot tidak boleh sebelum hari ini.',
            'start_time.regex' => 'Jam mulai harus berformat HH:MM atau HH:MM:SS, misalnya 10:00:00.',
            'end_time.regex' => 'Jam selesai harus berformat HH:MM atau HH:MM:SS, misalnya 12:00:00.',
            'end_time.after' => 'Jam selesai harus setelah jam mulai.',
        ];
    }
}
