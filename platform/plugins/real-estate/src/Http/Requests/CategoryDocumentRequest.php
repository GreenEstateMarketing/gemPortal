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
                })->ignore($this->categoryDocumentId()),
            ],
            'heading' => 'nullable|string|max:120',
            'sub_heading' => 'nullable|string|max:120',
        ];
    }

    /**
     * The row being edited, so the unique rule ignores it. The resource
     * parameter is named "category-document" (routes/web.php), not
     * "category_document", and it may arrive as a model or a raw id.
     */
    protected function categoryDocumentId()
    {
        $value = $this->route('category-document') ?? $this->route('category_document');

        return $value instanceof CategoryDocument ? $value->getKey() : $value;
    }

    public function messages()
    {
        return [
            'document_id.unique' => 'Such a record already exists.',
            'category_id.in' => 'Please choose one of the listed property types.',
        ];
    }
}