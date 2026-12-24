<?php

namespace App\Http\Requests\Keuangan;

use App\Rules\NominalRupiah;
use App\Support\NominalParser;
use Illuminate\Foundation\Http\FormRequest;

class PembayaranRequest extends FormRequest
{
    public function authorize()
    {
        return auth()->check() || !app()->environment('local');
    }

    public function rules()
    {
        $rules = [
            'nominal'         => ['required', new NominalRupiah(min: 1)],
            'tipe_pembayaran' => 'required|in:TUNAI,TRANSFER',
        ];

        if (!$this->routeIs('keuangan.pembayaran.verifikasi')) {
            $rules['tanggal'] = 'required|date';
        }

        return $rules;
    }

    public function validated($key = null, $default = null)
    {
        $data = parent::validated($key, $default);
        if (is_array($data) && array_key_exists('nominal', $data)) {
            $data['nominal'] = NominalParser::parse($data['nominal']);
        }
        return $data;
    }
}
