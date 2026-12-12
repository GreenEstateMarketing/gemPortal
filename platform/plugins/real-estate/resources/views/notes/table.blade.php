{{--
    Dashboard "Notes" list - shared by the member and agent dashboards
    (member/notes.blade.php, account/notes.blade.php). View / Edit / Delete go
    through the same ajax endpoints as the property page's note modal.
    v-pre: the dashboards mount Vue on #app, which would otherwise evaluate any
    "{{ }}" a user typed into a note.
--}}
@php
    use Botble\RealEstate\Http\Controllers\PropertyNoteController;
@endphp

<div v-pre class="property-notes" data-property-notes data-token="{{ csrf_token() }}"
    data-text-saving="{{ __('Saving...') }}"
    data-text-failed="{{ __('Something went wrong. Please try again.') }}"
    data-text-empty="{{ __('Please write a note first.') }}"
    data-text-confirm="{{ __('Delete this note? This cannot be undone.') }}">
    <div class="property-notes__head">
        <h4>{{ __('Notes') }}</h4>
        <p>{{ __('Your private notes on properties. Only you can see them.') }}</p>
    </div>

    @if ($notes->isEmpty())
        <div class="property-notes__empty">
            <i class="far fa-sticky-note"></i>
            <p>{{ __("You haven't added any notes yet.") }}</p>
            <span>{{ __('Open any property and use "Add Notes" to keep a private note.') }}</span>
        </div>
    @else
        <div class="property-notes__table-wrap">
            <table class="property-notes__table">
                <thead>
                    <tr>
                        <th>{{ __('Property') }}</th>
                        <th>{{ __('Note') }}</th>
                        <th>{{ __('Last updated') }}</th>
                        <th class="text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($notes as $note)
                        @php
                            $property = $note->property;
                            $available = PropertyNoteController::isListingAvailable($property);
                            $propertyName = $property->name ?? __('Deleted listing');
                        @endphp
                        <tr data-note-row
                            data-property-id="{{ $note->property_id }}"
                            data-property-name="{{ $propertyName }}"
                            data-property-url="{{ $available ? $property->url : '' }}"
                            data-save-url="{{ route('property-notes.save', $note->property_id) }}"
                            data-delete-url="{{ route('property-notes.destroy', $note->property_id) }}">
                            <td class="property-notes__property" data-label="{{ __('Property') }}">
                                @if ($available)
                                    <a href="{{ $property->url }}" target="_blank" rel="noopener">{{ $propertyName }} <i class="fas fa-external-link-alt"></i></a>
                                @else
                                    <span class="property-notes__gone-name">{{ $propertyName }}</span>
                                    <span class="property-notes__gone">{{ __('Listing no longer available') }}</span>
                                @endif
                            </td>
                            <td class="property-notes__excerpt" data-label="{{ __('Note') }}">
                                <span data-note-excerpt>{{ Str::limit($note->notes, 80) }}</span>
                                <textarea hidden data-note-full>{{ $note->notes }}</textarea>
                            </td>
                            <td class="property-notes__date" data-label="{{ __('Last updated') }}"><span data-note-date>{{ BaseHelper::formatDate($note->updated_at) }}</span></td>
                            <td class="property-notes__actions" data-label="{{ __('Actions') }}">
                                <button type="button" class="property-notes__icon" data-note-action="view" title="{{ __('View note') }}" aria-label="{{ __('View note') }}"><i class="far fa-eye"></i></button>
                                <button type="button" class="property-notes__icon" data-note-action="edit" title="{{ __('Edit note') }}" aria-label="{{ __('Edit note') }}"><i class="far fa-edit"></i></button>
                                <button type="button" class="property-notes__icon property-notes__icon--danger" data-note-action="delete" title="{{ __('Delete note') }}" aria-label="{{ __('Delete note') }}"><i class="far fa-trash-alt"></i></button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="property-notes__pagination">
            {!! $notes->links() !!}
        </div>
    @endif

    {{-- Self-contained dialog (no Bootstrap dependency on the dashboards) --}}
    <div class="property-notes__dialog" data-note-dialog hidden role="dialog" aria-modal="true" aria-labelledby="property-notes-dialog-title">
        <div class="property-notes__backdrop" data-note-close></div>
        <div class="property-notes__panel">
            <div class="property-notes__panel-head">
                <div>
                    <span class="property-notes__eyebrow" data-note-mode-label
                        data-view="{{ __('Your note') }}" data-edit="{{ __('Edit note') }}"></span>
                    <h5 id="property-notes-dialog-title" data-note-title></h5>
                    <a href="#" target="_blank" rel="noopener" class="property-notes__open" data-note-link hidden>{{ __('Open listing') }} <i class="fas fa-external-link-alt"></i></a>
                </div>
                <button type="button" class="property-notes__close" data-note-close aria-label="{{ __('Close') }}">&times;</button>
            </div>
            <div class="property-notes__panel-body">
                <div class="property-notes__view" data-note-view></div>
                <textarea class="property-notes__textarea" rows="8" maxlength="5000" data-note-input hidden
                    aria-label="{{ __('Notes') }}"></textarea>
                <div class="property-notes__status" data-note-status role="status" aria-live="polite"></div>
            </div>
            <div class="property-notes__panel-foot">
                <button type="button" class="property-notes__btn property-notes__btn--ghost" data-note-close>{{ __('Close') }}</button>
                <button type="button" class="property-notes__btn property-notes__btn--outline" data-note-switch-edit>{{ __('Edit') }}</button>
                <button type="button" class="property-notes__btn property-notes__btn--primary" data-note-save hidden>{{ __('Save note') }}</button>
            </div>
        </div>
    </div>
</div>
