<?php

namespace App\Http\Requests;

use App\Services\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'field_id' => ['required', 'integer', 'exists:fields,id'],
            'customer_name' => ['required', 'string', 'min:2', 'max:100'],
            'customer_wa' => ['required', 'string', 'max:20'],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_hour' => ['required', 'integer', 'min:0', 'max:23'],
            'end_hour' => ['required', 'integer', 'min:1', 'max:24'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if (! PhoneNumber::isValid($this->input('customer_wa'))) {
                $v->errors()->add('customer_wa', 'Nomor WhatsApp tidak valid. Gunakan nomor Indonesia, misalnya 0812xxxxxxx.');
            }
            if ((int) $this->input('end_hour') <= (int) $this->input('start_hour')) {
                $v->errors()->add('end_hour', 'Jam selesai harus setelah jam mulai.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'field_id.exists' => 'Lapangan tidak ditemukan.',
            'date.date_format' => 'Format tanggal harus YYYY-MM-DD.',
        ];
    }
}
