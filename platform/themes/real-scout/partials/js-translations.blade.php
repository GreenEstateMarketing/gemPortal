{{--
    English -> current-language map for UI text built in theme JavaScript
    (property-wizard.js, wanted-page.js, property-categories.js read it as
    window.gpTrans). Printed once per page from site-header; English pages
    skip it since the scripts fall back to the English text.
--}}
@if (app()->getLocale() !== 'en')
    @php
        $gpTrans = collect([
            'Please upload a photo in JPG, PNG, or WEBP format.',
            'This image is too large. Please upload a photo smaller than 5MB.',
            'This image resolution is too low. Please upload an image with a minimum resolution of :width × :height pixels.',
            'This image has an unusual shape and can\'t be used. Please upload a normal photo of the property.',
            'This image appears to be corrupted or unsupported. Please upload a different photo.',
            'filled',
            'Saving...',
            'Select facility',
            'Remove',
            ':count of :max added',
            'One photo has a problem - hover over it for details, then remove or replace it to continue.',
            ':count photos have a problem - hover over each for details, then remove or replace them to continue.',
            'Uploaded',
            'Uploading...',
            'Only one photo can be added here - remove the existing one first.',
            'Only one document can be added here - remove the existing one first.',
            'You can add up to :max photos.',
            'You can add up to :max documents.',
            'You can add up to :max videos.',
            'Only :remaining more file(s) can be added (max :max total) - the rest were skipped.',
            'Upload failed',
            'Upload failed, please try again.',
            'This document is required.',
            'One photo has a problem - remove or replace it before continuing.',
            ':count photos have a problem - remove or replace them before continuing.',
            'Please add at least 1 photo.',
            'Please provide a reason for rejecting this listing.',
            'Something went wrong.',
            'Network error, please try again.',
            'Unable to submit right now.',
            'Create Account',
            'Log In & Publish',
            'Unable to continue.',
            'City field is required',
            'City area field is required',
            'Something went wrong. Please try again.',
            'No matching categories',
        ])->mapWithKeys(fn ($text) => [$text => __($text)]);
    @endphp
    <script>window.gpTrans = {!! json_encode($gpTrans, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!};</script>
@endif
