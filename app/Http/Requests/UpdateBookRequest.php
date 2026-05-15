<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBookRequest extends FormRequest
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
        $bookId = $this->route('id') ?? $this->route('book');

        return [
            'title'              => ['sometimes', 'string', 'max:255'],
            'isbn'               => ['nullable', 'string', 'max:20', Rule::unique('books', 'isbn')->ignore($bookId)],
            'barcode'            => ['nullable', 'string', 'max:50', Rule::unique('books', 'barcode')->ignore($bookId)],
            'description'        => ['nullable', 'string'],
            'year'               => ['nullable', 'integer', 'min:1800', 'max:' . (date('Y') + 1)],
            'pages'              => ['nullable', 'integer', 'min:1'],
            'language'           => ['nullable', 'string', 'max:50'],
            'category_id'        => ['sometimes', 'exists:categories,id'],
            'author_id'          => ['sometimes', 'exists:authors,id'],
            'publisher_id'       => ['sometimes', 'exists:publishers,id'],
            'total_stock'        => ['sometimes', 'integer', 'min:0'],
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
