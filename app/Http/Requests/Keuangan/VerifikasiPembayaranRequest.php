<?php

namespace App\Http\Requests\Keuangan;

use App\Rules\NominalRupiah;
use App\Support\NominalParser;
use Illuminate\Foundation\Http\FormRequest;

class VerifikasiPembayaranRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'nominal'         => ['required', new NominalRupiah(min: 1)],
            'tipe_pembayaran' => 'required|in:TUNAI,TRANSFER',
        ];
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
