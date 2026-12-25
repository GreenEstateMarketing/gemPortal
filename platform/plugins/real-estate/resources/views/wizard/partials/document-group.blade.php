{{--
    SCRUM-119 - one heading group of category documents on the Documents &
    Media step: "1. Ownership", then an upload slot per document labelled by
    its sub heading (falling back to the document name). Groups with several
    documents (Project Approval: LOP | NOC) sit side by side.

    Expects: $rows (CategoryDocument rows sharing a heading), $number,
             $documentItemsByType (already uploaded items, by document id).
--}}
@php
    $heading = trim((string) $rows->first()->heading) ?: $rows->first()->document->name;
@endphp
<div class="wizard-doc-group">
    <h4 class="wizard-doc-group__title">{{ $number }}. {{ __($heading) }}</h4>
    <div class="wizard-field-grid">
        @foreach ($rows as $categoryDocument)
            @php
                $document = $categoryDocument->document;
                $accept = collect(explode(',', $document->type ?? ''))->filter()->implode(',');
                $slotItems = $documentItemsByType->get($document->id, collect())->values()->all();
                $label = trim((string) $categoryDocument->sub_heading) ?: $document->name;
            @endphp
            <div class="wizard-field">
                <label class="{{ $categoryDocument->required ? 'required' : '' }}">
                    {{ __($label) }}
                    @unless ($categoryDocument->required)
                        <span class="wizard-hint">({{ __('optional') }})</span>
                    @endunless
                </label>
                <div data-uploader="documents_{{ $document->id }}" data-document-label="{{ $label }}">
                    <div class="wizard-upload wizard-upload--compact">
                        <i class="fas fa-file-upload"></i>
                        {{ __('Click or drag file here to upload') }}
                        @if ($accept)
                            <span class="wizard-hint">({{ $accept }})</span>
                        @endif
                        <input type="file" accept="{{ $accept }}">
                    </div>
                    <input type="hidden" data-uploader-value="documents_{{ $document->id }}" data-document-id="{{ $document->id }}" data-document-required="{{ $categoryDocument->required ? '1' : '0' }}" value="{{ json_encode($slotItems) }}">
                    <div class="wizard-thumbs" data-uploader-thumbs></div>
                </div>
                <div class="wizard-error" data-error-for="document_{{ $document->id }}"></div>
            </div>
        @endforeach
    </div>
</div>
