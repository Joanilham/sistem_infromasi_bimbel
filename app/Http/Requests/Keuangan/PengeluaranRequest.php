<?php

namespace App\Http\Requests\Keuangan;

use App\Rules\NominalRupiah;
use App\Support\NominalParser;
use Illuminate\Foundation\Http\FormRequest;

class PengeluaranRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'tanggal'     => 'required|date',
            'kategori_id' => 'required|exists:kategori_pengeluaran,id',
            'nominal'     => ['required', new NominalRupiah(min: 1)],
            'keterangan'  => 'nullable|string|max:255',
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
