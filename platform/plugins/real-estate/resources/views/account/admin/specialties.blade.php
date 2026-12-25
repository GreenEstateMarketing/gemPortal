{{--
    SCRUM-126 - admin agent form "Specialty / Expertise": each main category
    with its sub-categories under it, as checkboxes (same as the agent's own
    account settings). Ticking a main category ticks all of its sub-categories
    (agent-form.js).

    Expects: $categories (OfferedCategories::tree()), $checkedIds (int[]).
--}}
<div class="form-group agent-specialties">
    <label class="control-label">{{ trans('plugins/real-estate::account.specialties') }}</label>
    <p class="help-block agent-specialties__hint">{{ trans('plugins/real-estate::account.specialties_hint') }}</p>
    @foreach ($categories as $category)
        <div class="agent-specialties__group" data-check-group>
            <label class="agent-specialties__parent">
                <input type="checkbox" name="specialties[]" value="{{ $category->id }}" data-check-group-parent
                    {{ in_array($category->id, $checkedIds, true) ? 'checked' : '' }}>
                {{ $category->name }}
            </label>
            @if (! empty($category->children))
                <div class="agent-specialties__children">
                    @foreach ($category->children as $subcategory)
                        <label class="agent-specialties__child">
                            <input type="checkbox" name="specialties[]" value="{{ $subcategory->id }}" data-check-group-child
                                {{ in_array($subcategory->id, $checkedIds, true) ? 'checked' : '' }}>
                            {{ $subcategory->name }}
                        </label>
                    @endforeach
                </div>
            @endif
        </div>
    @endforeach
</div>
