<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreBookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title'              => ['required', 'string', 'max:255'],
            'isbn'               => ['nullable', 'string', 'max:20', 'unique:books,isbn'],
            'barcode'            => ['nullable', 'string', 'max:50', 'unique:books,barcode'],
            'description'        => ['nullable', 'string'],
            'year'               => ['nullable', 'integer', 'min:1800', 'max:' . (date('Y') + 1)],
            'pages'              => ['nullable', 'integer', 'min:1'],
            'language'           => ['nullable', 'string', 'max:50'],
            'category_id'        => ['required', 'exists:categories,id'],
            'author_id'          => ['required', 'exists:authors,id'],
            'publisher_id'       => ['required', 'exists:publishers,id'],
            'total_stock'        => ['required', 'integer', 'min:0'],
            'loan_duration_days' => ['nullable', 'integer', 'min:1', 'max:90'],
            'cover_image'        => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'has_ebook'          => ['nullable', 'boolean'],
            'ebook_file'         => ['nullable', 'file', 'mimes:pdf,epub', 'max:102400'],
            'is_featured'        => ['nullable', 'boolean'],
            'is_active'          => ['nullable', 'boolean'],
            'is_new'             => ['nullable', 'boolean'],
        ];
    }
}
