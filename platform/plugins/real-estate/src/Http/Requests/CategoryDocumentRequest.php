<?php

namespace Botble\RealEstate\Http\Requests;

use Botble\RealEstate\Models\CategoryDocument;
use Botble\Support\Http\Requests\Request;
use Illuminate\Validation\Rule;

class CategoryDocumentRequest extends Request
{
    public function rules()
    {
        return [
            // Only the fixed property types (SCRUM-116).
            'category_id' => ['required', Rule::in(array_keys(CategoryDocument::categoryChoices()))],
            'document_id' => [
                'required',
                'integer',
                Rule::unique('category_documents')->where(function ($query) {
                    return $query->where('category_id', $this->category_id);
                })->ignore($this->route('category_document')),
            ],
        ];
    }

    public function messages()
    {
        return [
            'document_id.unique' => 'Such a record already exists.',
            'category_id.in' => 'Please choose one of the listed property types.',
        ];
    }
}