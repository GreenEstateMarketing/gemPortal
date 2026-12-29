<?php

namespace Botble\RealEstate\Http\Controllers;

use Botble\Base\Enums\BaseStatusEnum;
use Botble\Base\Events\CreatedContentEvent;
use Botble\Base\Events\UpdatedContentEvent;
use Botble\Base\Http\Responses\BaseHttpResponse;
use Botble\Location\Models\Country;
use Botble\RealEstate\Enums\ModerationStatusEnum;
use Botble\RealEstate\Enums\PropertyStatusEnum;
use Botble\RealEstate\Http\Requests\PropertyWizardAgentStepRequest;
use Botble\RealEstate\Http\Requests\PropertyWizardInformationStepRequest;
use Botble\RealEstate\Http\Requests\PropertyWizardMediaStepRequest;
use Botble\RealEstate\Models\Account;
use Botble\RealEstate\Models\Buyer;
use Botble\RealEstate\Models\Category;
use Botble\RealEstate\Models\Comment;
use Botble\RealEstate\Models\CategoryDocument;
use Botble\RealEstate\Models\Currency;
use Botble\RealEstate\Models\Facility;
use Botble\RealEstate\Mail\MemberVerificationMail;
use Botble\RealEstate\Models\Member;
use Botble\RealEstate\Models\Project;
use Botble\RealEstate\Models\Property;
use Botble\RealEstate\Models\PropertyStatusLog;
use Botble\RealEstate\Services\PropertyContractService;
use Botble\RealEstate\Services\PropertyImageValidationService;
use Botble\RealEstate\Supports\FeatureFlag;
use Botble\RealEstate\Services\PropertySubmissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Routing\Controller;
use SeoHelper;
use Theme;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use EmailHandler;
use RvMedia;

class PropertyWizardController extends Controller
{
    /**
     * @var PropertySubmissionService
     */
    protected $service;

    /**
     * @var PropertyContractService
     */
    protected $contractService;

    public function __construct(PropertySubmissionService $service, PropertyContractService $contractService)
    {
        $this->service = $service;
        $this->contractService = $contractService;
    }

    /**
     * Load the wizard: resumes an in-progress draft, opens an existing
     * property for edit, or starts a brand new draft.
     */
    public function show(Request $request, ?Property $property = null)
    {
        $role = $this->currentRole($request);

        if ($role === 'guest' && ! $property) {
            if (auth('member')->check()) {
                return redirect()->route('public.member.properties.wizard.show');
            }

            if (auth('account')->check()) {
                return redirect()->route('public.account.properties.wizard.show');
            }
        }

        if ($role === 'admin') {
            abort_unless(
                auth()->user() && auth()->user()->hasPermission($property ? 'property.edit' : 'property.create'),
                403
            );
        }

        $property = $this->resolveForShow($role, $property);

        // Opening an already-submitted property should land wherever it
        // actually left off in the overall journey (Choose Agent, or Ad
        // Verification once an agent's assigned) rather than always
        // restarting at Submit Ad's first step - unless a specific step
        // was explicitly requested (e.g. the global header's "Submit Ad"
        // link, or deliberately revisiting a step to edit it). Once the
        // listing is approved there's no "where it left off" anymore - the
        // whole journey is finished and permanently read-only (see
        // isLocked()) - so it always opens at Submit Ad's first step, the
        // natural starting point for a read-only walkthrough.
        if ($property->isSubmitted() && ! $this->isLocked($property) && !$request->has('step')) {
            return redirect()->route(
                $this->routeName($role, $this->hasAssignedAgent($property) ? 'ad-verification' : 'choose-agent'),
                ['property' => $property->id]
            );
        }

        // A brand new listing isn't saved until its first "Save & Continue"
        // (see resolveForShow()), so until then only Step 1 exists.
        $isNew = ! $property->exists;

        // SCRUM-119 - 3 sub-steps: Property Information, Documents & Media, Review & Save.
        $furthestReachable = $property->isSubmitted() ? 3 : min(3, ((int) $property->wizard_step) + 1);

        $activeStep = (int) $request->query('step', $this->defaultStepFor($property));
        $activeStep = max(1, min($furthestReachable, $activeStep));

        if ($activeStep === 3) {
            $property = $this->service->markReviewReached($property);
        }

        $showBaseUrl = $isNew
            ? route($this->routeName($role, 'show'))
            : route($this->routeName($role, 'show'), ['property' => $property->id]);

        $data = [
            'role' => $role,
            'property' => $property,
            'activeStep' => $activeStep,
            'furthestReachable' => $furthestReachable,
            'wizardContext' => $this->wizardContext($role),
            'isGated' => $property->isDraft(),
            'isLocked' => $this->isEditingLocked($property, $role),
            'descriptionEditable' => FeatureFlag::enabled(FeatureFlag::WIZARD_DESCRIPTION_EDITABLE),
            'showBaseUrl' => $showBaseUrl,
            'stepUrls' => $isNew ? [
                // Posting Step 1 here is what creates the record.
                'information' => route($this->routeName($role, 'information.create')),
                'media' => null,
                'finalize' => null,
                'description_preview' => route($this->routeName($role, 'description-preview.create')),
                'details_form' => route($this->routeName($role, 'details-form.create')),
            ] : [
                'information' => route($this->routeName($role, 'information'), ['property' => $property->id]),
                'media' => route($this->routeName($role, 'media'), ['property' => $property->id]),
                'finalize' => route($this->routeName($role, 'finalize'), ['property' => $property->id]),
                'description_preview' => route($this->routeName($role, 'description-preview'), ['property' => $property->id]),
                'details_form' => route($this->routeName($role, 'details-form'), ['property' => $property->id]),
            ],
            'chooseAgentUrl' => ! $isNew && $property->isSubmitted()
                ? route($this->routeName($role, 'choose-agent'), ['property' => $property->id])
                : null,
            'adVerificationUrl' => ! $isNew && $this->hasAssignedAgent($property)
                ? route($this->routeName($role, 'ad-verification'), ['property' => $property->id])
                : null,
            'signContractUrl' => ! $isNew && $this->isFullyVerified($property)
                ? route($this->routeName($role, 'sign-contract'), ['property' => $property->id])
                : null,
            'listingPaymentUrl' => ! $isNew && $this->isContractFullySigned($property)
                ? route($this->routeName($role, 'listing-payment'), ['property' => $property->id])
                : null,
            'payerRole' => $this->payerRoleFor($property),
            'adListingUrl' => ! $isNew && $this->isPaymentComplete($property)
                ? route($this->routeName($role, 'ad-listing'), ['property' => $property->id])
                : null,
            'uploadUrl' => $this->uploadUrlFor($role),
            'authenticateUrl' => $role === 'guest' ? route('general-property-wizard.authenticate') : null,
            // These reference lists are admin-managed and change rarely, but
            // show() re-runs on every single wizard step (Basics, Location,
            // Media, Review, ...) - caching them turns 6 queries per step
            // into 6 cache hits after the first.
            // Cache key versioned (v2) so the new for_sale/for_rent flags
            // show up immediately after deploy instead of waiting out
            // whatever TTL was left on an already-cached v1 entry.
            'categories' => Cache::remember('wizard_ref_categories_v3', now()->addMinutes(30), function () {
                return Category::where('status', BaseStatusEnum::PUBLISHED)->orderBy('order')->orderBy('name')->get(['id', 'name', 'code', 'parent_id', 'for_sale', 'for_rent']);
            }),
            // Project has no draft/published concept of its own (its 'status'
            // column is a sale/rent lifecycle state, not visibility), so
            // every project is a valid choice here.
            'projects' => Cache::remember('wizard_ref_projects', now()->addMinutes(30), function () {
                return Project::orderBy('name')->get(['id', 'name']);
            }),
            'currencies' => Cache::remember('wizard_ref_currencies', now()->addMinutes(30), function () {
                return Currency::orderBy('order')->get(['id', 'title', 'symbol', 'is_default']);
            }),
            'countries' => Cache::remember('wizard_ref_countries', now()->addMinutes(30), function () {
                return Country::where('status', BaseStatusEnum::PUBLISHED)->orderBy('name')->get(['id', 'name']);
            }),
            'facilities' => Cache::remember('wizard_ref_facilities', now()->addMinutes(30), function () {
                return Facility::where('status', BaseStatusEnum::PUBLISHED)->orderBy('name')->get([
                    'id',
                    'name',
                    'google_place_type',
                    'google_place_keyword',
                    'google_place_radius',
                ]);
            }),
            // Which document types the property's chosen category requires
            // (set up by admins in Real Estate > Category Documents) - the
            // media step turns each of these into its own upload slot.
            'categoryDocuments' => $this->categoryDocumentsFor($property),
        ];

        if ($role === 'guest') {
            // Guests get the real site theme (header/footer/assets), rendered
            // through Theme::scope() so the theme's normal asset-registration
            // events fire - Theme::partial() alone does not trigger them.
            SeoHelper::setTitle(__('Add Property'));

            return Theme::scope(
                'real-estate.property-wizard',
                $data,
                'plugins/real-estate::wizard.index'
            )->render();
        }

        $wrapperViews = [
            'admin' => 'plugins/real-estate::admin.wizard.show',
            'agent' => 'plugins/real-estate::account.wizard.show',
            'member' => 'plugins/real-estate::member.wizard.show',
        ];

        return view($wrapperViews[$role], $data);
    }

    protected function uploadUrlFor(string $role): string
    {
        switch ($role) {
            case 'admin':
                return route('property.wizard.upload');
            case 'agent':
                return route('public.account.upload');
            default:
                return route('public.member.upload');
        }
    }

    /**
     * Admin's own upload endpoint for the wizard's photo/document uploaders -
     * deliberately NOT the generic media.files.upload (MediaFileController),
     * since that's the sitewide admin Media Library endpoint used for every
     * other upload in the admin panel (logos, blog images, banners, etc.).
     * Reusing it here would mean the property-photo resolution/aspect-ratio
     * rules below would wrongly apply to all of those too. This mirrors the
     * same shape as PublicAccountController::postUpload() (agent) and
     * GeneralPropertyController::postUpload() (member).
     */
    public function postUpload(Request $request, BaseHttpResponse $response, PropertyImageValidationService $propertyImageValidationService)
    {
        // SCRUM-122 - Property Video (House): its own size/format check.
        if ($request->input('type') === 'video') {
            if ($videoError = \Botble\RealEstate\Services\PropertySubmissionService::videoUploadError($request)) {
                return $response->setError()->setMessage($videoError);
            }

            $result = \Botble\RealEstate\Services\PropertySubmissionService::storeVideo($request, null);

            if ($result['error']) {
                return $response->setError(true)->setMessage($result['message']);
            }

            return $response->setData($result['data']);
        }

        $isDocument = $request->input('type') === 'document';

        if ($isDocument) {
            $validator = Validator::make($request->all(), [
                'file.0' => 'required|file',
            ]);

            if ($validator->fails()) {
                return $response->setError()->setMessage($validator->getMessageBag()->first());
            }
        } else {
            $file = Arr::first((array) $request->file('file'));

            if (! $file) {
                return $response->setError()->setMessage('Please select a photo to upload.');
            }

            $error = $propertyImageValidationService->validate($file);

            if ($error) {
                return $response->setError()->setMessage($error);
            }
        }

        // Images already went through PropertyImageValidationService above,
        // which is stricter and image-specific - skip RvMedia's own generic
        // sitewide mime check here so a type it approved (e.g. webp, which
        // isn't in core.media.media.allowed_mime_types) can't still get
        // rejected with a confusing "must be a file of type: ...zip, mp3,
        // doc..." message. Documents still go through it as a safety net,
        // since they don't have an image-specific check of their own.
        $result = RvMedia::handleUpload(Arr::first($request->file('file')), 0, null, ! $isDocument);

        if ($result['error']) {
            return $response->setError(true)->setMessage($result['message']);
        }

        return $response->setData($result['data']);
    }

    /**
     * Where the "back to your listings" link on the final Ad Listing screen
     * should go for each role.
     */
    protected function dashboardUrlFor(string $role): string
    {
        switch ($role) {
            case 'admin':
                return route('property.index');
            case 'agent':
                return route('public.account.properties.index');
            default:
                return route('public.member.properties.index');
        }
    }

    /**
     * SCRUM-119 - documents a category asks for, in heading groups: rows
     * sharing a heading stay together, groups in the order their first row
     * was added. Rows without a heading are each their own group.
     */
    protected function categoryDocumentsFor(Property $property)
    {
        if (! $property->category_id) {
            return collect();
        }

        $rows = CategoryDocument::with('document')
            ->where('category_id', $property->category_id)
            ->orderBy('id')
            ->get()
            ->filter(fn ($row) => $row->document);

        $groupOrder = [];
        foreach ($rows as $row) {
            $groupKey = trim((string) $row->heading) !== '' ? mb_strtolower(trim($row->heading)) : 'doc-' . $row->id;
            $groupOrder[$groupKey] = $groupOrder[$groupKey] ?? count($groupOrder);
            $row->setAttribute('group_key', $groupKey);
        }

        return $rows->sortBy(fn ($row) => [$groupOrder[$row->group_key], $row->id])->values();
    }

    /**
     * SCRUM-119 - re-render the sub-category dependent parts of Step 1
     * (specifications + details sections) when the user switches
     * sub-category, with this property's current values filled in.
     */
    public function detailsForm(Request $request, ?Property $property = null)
    {
        $role = $this->currentRole($request);

        if ($property) {
            $this->authorizeAccess($role, $property);
        } else {
            $property = $this->service->newDraft($this->contextFor($role));
        }

        $code = \Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::codeFor(Category::find($request->input('category_id')));
        // The unit selected on the page wins over the cookie: the request
        // that saves a just-changed unit to the cookie may not have landed.
        $requestedAreaUnit = $request->input('area_units');
        $detailsAreaUnit = is_string($requestedAreaUnit)
            && array_key_exists($requestedAreaUnit, \Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::AREA_INPUT_UNITS)
            ? $requestedAreaUnit
            : (['ft²' => 'ft2', 'm²' => 'm2', 'marla' => 'marla', 'yards' => 'yards'][area_unit()] ?? 'ft2');

        $render = fn (string $part) => view('plugins/real-estate::wizard.partials.information-dynamic', [
            'part' => $part,
            'code' => $code,
            'p' => $property,
            'details' => $property->details ?: [],
            'detailsAreaUnit' => $detailsAreaUnit,
        ])->render();

        return response()->json([
            'basic' => $render('basic'),
            'price' => $render('price'),
            'specs' => $render('specs'),
            'sections' => $render('sections'),
            'facilities' => ! $code || \Botble\RealEstate\Supports\PropertyAttributes\TypeSchemas::usesFacilities($code),
        ]);
    }

    public function saveInformation(PropertyWizardInformationStepRequest $request, ?Property $property = null)
    {
        $role = $this->currentRole($request);

        if ($property) {
            $this->authorizeAccess($role, $property);

            abort_if($this->isEditingLocked($property, $role), 403);
        } elseif ($role === 'admin') {
            abort_unless(auth()->user() && auth()->user()->hasPermission('property.create'), 403);
        }

        // Whether this property already has a slugs row - checked before
        // saving name changes below, since CreatedContentEvent vs
        // UpdatedContentEvent must reflect the state *before* this save.
        $hadSlug = $property && $property->slugable;

        // No property yet = the first "Save & Continue" of a new listing:
        // the record is only created now (validation has already passed),
        // in one transaction with the Step 1 data.
        $property = DB::transaction(function () use ($property, $role, $request) {
            $property = $property ?: $this->service->startDraft($this->contextFor($role));

            return $this->service->saveInformation(
                $property,
                $request->validated(),
                app(\Botble\RealEstate\Services\SaveFacilitiesService::class)
            );
        });

        if ($role === 'guest') {
            session(['wizard_draft_id' => $property->id]);
        }

        // The wizard bypasses the old admin CRUD controller entirely, which
        // is what used to fire these - without it, a property never gets a
        // row in the polymorphic slugs table, so $property->url silently
        // falls back to the bare site root everywhere it's linked from.
        // Property Information is the first (and only) step that sets a real name.
        // Deliberately NOT always using UpdatedContentEvent: its "no
        // existing row" fallback stores the raw name unslugified (a quirk
        // in Botble\Slug\Listeners\UpdatedContentListener - only the
        // "existing row" branch runs the value through SlugService::create()).
        // CreatedContentListener always slugifies, so it's used for the
        // property's first-ever slug; every later rename goes through
        // UpdatedContentEvent, which by then finds the existing row.
        // The slug listeners read the request's "name" first; the title is
        // composed from the location server-side (SCRUM-119), so hand it over.
        $request->merge(['name' => $property->name]);

        if ($hadSlug) {
            event(new UpdatedContentEvent(PROPERTY_MODULE_SCREEN_NAME, $request, $property));
        } else {
            event(new CreatedContentEvent(PROPERTY_MODULE_SCREEN_NAME, $request, $property));
        }

        return $this->stepSavedResponse($role, $property, 2);
    }

    /**
     * Live preview of the generated description for the Step 1 values the
     * user has entered so far (nothing is saved). Rendered by the same
     * server-side DescriptionTemplate code that fills it on save.
     */
    public function previewDescription(Request $request, ?Property $property = null)
    {
        $role = $this->currentRole($request);

        if ($property) {
            $this->authorizeAccess($role, $property);

            $draft = $property->replicate();
            $draft->id = $property->id;
            $draft->setRelations([]);
        } else {
            // New listing, not saved yet.
            $draft = $this->service->newDraft($this->contextFor($role));
        }

        $this->service->fillBasics($draft, $request->only([
            'name', 'type', 'category_id', 'industry_type', 'project_id', 'price', 'currency_id',
            'price_unit', 'square', 'area_units', 'number_bedroom', 'number_bathroom', 'number_floor', 'built_in',
        ]));

        // SCRUM-119 - details and location are on the same step now, so the
        // preview can use them too ({city}, {development_status}...).
        if (is_array($request->input('details'))) {
            $draft->details = \Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::mergeStep(
                \Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::codeForProperty($draft),
                $draft->details ?: [],
                $request->input('details'),
                (string) ($request->input('details_area_unit') ?: 'ft2'),
                \Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::STEP_INFORMATION
            ) ?: null;
            $this->service->applyTypedLocation($draft, $draft->details ?: []);
        }

        return response()->json([
            'description' => \Botble\RealEstate\Supports\PropertyAttributes\DescriptionTemplate::generate($draft),
        ]);
    }

    public function saveMedia(PropertyWizardMediaStepRequest $request, Property $property)
    {
        $role = $this->currentRole($request);
        $this->authorizeAccess($role, $property);

        abort_if($this->isEditingLocked($property, $role), 403);

        $data = $request->validated();

        // "Feature this listing" is hidden from the wizard for now (see
        // steps/media.blade.php) - restore this admin-only filter together
        // with the checkbox and its validation rule if it comes back.
        // $context = $this->wizardContext($role);
        // if (! $context['can']['setFeatured']) {
        //     unset($data['is_featured']);
        // }

        // Moderation status is no longer part of this step - admins set it
        // from the separate "Manage Moderation Status" modal
        // (updateModerationStatus()), so saving the wizard can never reset
        // an approved listing.

        $property = $this->service->saveMedia($property, $data);

        return $this->stepSavedResponse($role, $property, 3);
    }

    public function finalize(Request $request, Property $property)
    {
        $role = $this->currentRole($request);
        $this->authorizeAccess($role, $property);

        abort_if($this->isEditingLocked($property, $role), 403);

        if ($role === 'guest' && ! $property->member_id) {
            return response()->json([
                'success' => false,
                'require_auth' => true,
            ], 422);
        }

        $wasSubmitted = $property->isSubmitted();
        $property = $this->service->finalize($property);

        if (! $wasSubmitted) {
            $this->notifyPropertySubmitted($property);
        } else {
            // Already submitted before (e.g. revisiting the wizard on a
            // property that's already past Choose Agent) - this is an edit,
            // not a first-time submission.
            $this->notifyPropertyUpdated($property);
        }

        return response()->json([
            'success' => true,
            'redirect_url' => route(
                $this->routeName($role, $this->hasAssignedAgent($property) ? 'ad-verification' : 'choose-agent'),
                ['property' => $property->id]
            ),
        ]);
    }

    /**
     * The guest-only "log in or sign up" gate at Review time, reusing the
     * same existing-member/new-member validation the old single-form guest
     * flow already relied on.
     */
    public function authenticateGuest(Request $request)
    {
        $sessionId = session('wizard_draft_id');
        abort_unless($sessionId, 403);

        $property = Property::findOrFail($sessionId);

        if ($request->input('member_status') === 'new_user') {
            $validator = Validator::make($request->all(), [
                'full_name' => ['required', 'string', 'min:3', 'max:100', 'regex:/^[a-zA-Z]{3,}(?: [a-zA-Z]+){0,2}$/'],
                'new_email' => 'required|email|string|unique:members,email',
                'mobile_number' => ['required', 'regex:/^\+?[1-9][0-9]{7,14}$/'],
                'cnic' => ['required', 'regex:/^\d{5}-\d{7}-\d{1}$/', 'unique:members,cnic'],
                'new_password' => 'required|min:6',
                'terms' => 'required|accepted',
            ], [
                'terms.required' => 'Please accept the terms & conditions.',
                'mobile_number.regex' => 'The phone number format is invalid. It must be a valid international number, e.g., +1234567890.',
                'new_email.unique' => 'An account with this email already exists.',
                'cnic.regex' => 'The CNIC format is invalid. It must be in the format 11111-1111111-1.',
                'cnic.unique' => 'This CNIC is already registered to another account.',
            ]);

            if ($validator->fails()) {
                return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
            }

            $member = Member::create([
                'full_name' => $request->input('full_name'),
                'email' => $request->input('new_email'),
                'mobile_no' => $request->input('mobile_number'),
                'cnic' => $request->input('cnic'),
                'password' => Hash::make($request->input('new_password')),
                'verification_token' => Str::random(64),
                'email_verified' => false,
            ]);

            // Attach ownership now (safe - this only tags the draft, it
            // doesn't submit it) rather than waiting for verification: the
            // member may click the email link on a different device, or
            // long after this guest session has expired, so verifyMemberEmail()
            // needs to be able to find this draft from the member alone.
            $this->service->claimGuestDraftForMember($property, $member);
            $this->sendMemberVerificationEmail($member);

            session()->forget('wizard_draft_id');

            return response()->json([
                'success' => true,
                'require_email_verification' => true,
            ]);
        } else {
            $validator = Validator::make($request->all(), [
                'email' => 'required|email|string',
                'password' => 'required|min:6',
                'terms' => 'required|accepted',
            ], [
                'terms.required' => 'Please accept the terms & conditions.',
            ]);

            if ($validator->fails()) {
                return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
            }

            $member = Member::where('email', $request->input('email'))->first();

            if (! $member || ! Hash::check($request->input('password'), $member->password)) {
                return response()->json([
                    'success' => false,
                    'errors' => ['email' => ['Invalid email or password.']],
                ], 422);
            }
        }

        $this->service->claimGuestDraftForMember($property, $member);
        $wasSubmitted = $property->isSubmitted();
        $property = $this->service->finalize($property);

        if (! $wasSubmitted) {
            $this->notifyPropertySubmitted($property);
        }

        Auth::guard('member')->login($member);

        session()->forget('wizard_draft_id');

        return response()->json([
            'success' => true,
            'redirect_url' => route('public.member.properties.wizard.choose-agent', ['property' => $property->id]),
        ]);
    }

    /**
     * Same verification email/token/link as the regular member-signup form
     * (GeneralPropertyController::createMember()), so a wizard-created
     * account goes through the exact same security model as any other.
     */
    protected function sendMemberVerificationEmail(Member $member): void
    {
        $link = url('/member/verify/' . $member->verification_token);

        Mail::to($member->email)->send(new MemberVerificationMail($link));
    }

    /**
     * Handles /member/verify/{token} for both the regular member-signup
     * form and the wizard's guest "create a new account" path. If the
     * member owns a draft property (only true for the wizard path -
     * claimGuestDraftForMember() tags it at account-creation time, before
     * verification), finalize it and drop them back into the wizard;
     * otherwise fall back to the original "verified, please log in" flow.
     */
    public function verifyMemberEmail(string $token)
    {
        $member = Member::where('verification_token', $token)->first();

        if (! $member) {
            return redirect()->route('member.login')->with('error_msg', __('Invalid verification link.'));
        }

        $member->email_verified = true;
        $member->verification_token = null;
        $member->save();

        $draft = Property::where('member_id', $member->id)
            ->where('submission_status', 'draft')
            ->where('is_deleted', 0)
            ->latest('id')
            ->first();

        if (! $draft) {
            return redirect()->route('member.login')->with('success_msg', __('Email verified successfully. You may now login.'));
        }

        Auth::guard('member')->login($member);

        $draft = $this->service->finalize($draft);
        $this->notifyPropertySubmitted($draft);

        return redirect()
            ->route('public.member.properties.wizard.choose-agent', ['property' => $draft->id])
            ->with('success_msg', __('Your email has been verified. You can continue adding your property.'));
    }

    public function chooseAgentPlaceholder(Request $request, Property $property)
    {
        $role = $this->currentRole($request);
        $this->authorizeAccess($role, $property);

        // An agent submitting their own listing is already its assigned
        // agent - there's nobody for them to choose, so this step doesn't
        // apply to them even if they land here via a stale link.
        if ($role === 'agent') {
            return redirect()->route($this->routeName($role, 'ad-verification'), ['property' => $property->id]);
        }

        return view('plugins/real-estate::wizard.choose-agent-placeholder', [
            'role' => $role,
            'property' => $property,
            'locked' => $this->isEditingLocked($property, $role),
            'chooseAgentUrl' => route($this->routeName($role, 'choose-agent'), ['property' => $property->id]),
            'saveAgentUrl' => route($this->routeName($role, 'save-agent'), ['property' => $property->id]),
            'showBaseUrl' => route($this->routeName($role, 'show'), ['property' => $property->id]),
            'adVerificationUrl' => $this->hasAssignedAgent($property)
                ? route($this->routeName($role, 'ad-verification'), ['property' => $property->id])
                : null,
            'nearbyAgents' => $this->nearbyAgentsFor($property, $role),
            'listingPaymentUrl' => route($this->routeName($role, 'listing-payment'), ['property' => $property->id]),
            'adListingUrl' => $this->isPaymentComplete($property)
                ? route($this->routeName($role, 'ad-listing'), ['property' => $property->id])
                : null,
            'payerRole' => $this->payerRoleFor($property),
        ]);
    }

    public function saveAgent(PropertyWizardAgentStepRequest $request, Property $property)
    {
        $role = $this->currentRole($request);
        $this->authorizeAccess($role, $property);

        if ($this->isEditingLocked($property, $role)) {
            return response()->json([
                'success' => false,
                'message' => __('This listing has already been approved and can no longer be edited.'),
            ], 403);
        }

        $newAgentId = (int) $request->validated()['agent_id'];
        $agentChanged = ! $this->hasAssignedAgent($property) || (int) $property->author_id !== $newAgentId;

        $property->author_id = $newAgentId;
        $property->author_type = Account::class;
        $property->save();

        // Revisiting this step and re-saving the same agent (e.g. just
        // passing back through the wizard on a property that's already past
        // this point) shouldn't re-notify anyone - only an actual change of
        // agent should.
        if ($agentChanged) {
            $this->notifyAgentAssigned($property);
        }

        return response()->json([
            'success' => true,
            'next_url' => route($this->routeName($role, 'ad-verification'), ['property' => $property->id]),
        ]);
    }

    /**
     * Ad Verification (global step 3) - unlocked once an agent is assigned.
     * The agent verifies the listing first, then the admin verifies it too;
     * nobody can move on to the next step until both have signed off.
     */
    public function adVerificationPlaceholder(Request $request, Property $property)
    {
        $role = $this->currentRole($request);
        $this->authorizeAccess($role, $property);

        if (!$this->hasAssignedAgent($property)) {
            return redirect()->route($this->routeName($role, 'choose-agent'), ['property' => $property->id]);
        }

        return view('plugins/real-estate::wizard.ad-verification-placeholder', [
            'role' => $role,
            'property' => $property,
            'locked' => $this->isEditingLocked($property, $role),
            'verified' => (bool) $property->verified,
            'verifiedByAdmin' => (bool) $property->verified_by_admin,
            'comments' => $property->comments()->orderBy('created_at')->get(),
            'categoryDocuments' => $this->categoryDocumentsFor($property),
            'chooseAgentUrl' => route($this->routeName($role, 'choose-agent'), ['property' => $property->id]),
            'showBaseUrl' => route($this->routeName($role, 'show'), ['property' => $property->id]),
            'verifyAgentUrl' => $role === 'agent'
                ? route($this->routeName($role, 'ad-verification.verify-agent'), ['property' => $property->id])
                : null,
            'verifyAdminUrl' => $role === 'admin'
                ? route($this->routeName($role, 'ad-verification.verify-admin'), ['property' => $property->id])
                : null,
            'commentStoreUrl' => in_array($role, ['agent', 'member'], true)
                ? route($this->routeName($role, 'ad-verification.comment'), ['property' => $property->id])
                : null,
            'signContractUrl' => $this->isFullyVerified($property)
                ? route($this->routeName($role, 'sign-contract'), ['property' => $property->id])
                : null,
            'listingPaymentUrl' => route($this->routeName($role, 'listing-payment'), ['property' => $property->id]),
            'adListingUrl' => $this->isPaymentComplete($property)
                ? route($this->routeName($role, 'ad-listing'), ['property' => $property->id])
                : null,
            'payerRole' => $this->payerRoleFor($property),
        ]);
    }

    /**
     * Sign Contract (global step 4) - unlocked once both the agent and admin
     * have verified the property. Only the member (seller) and agent need to
     * sign now - each one's signature is pulled automatically from their own
     * account (captured once on their settings page, not per-property). This
     * page never auto-redirects a party away for a missing signature - it
     * always renders, and whoever is missing their own signature sees a
     * link to their settings page (with a return_to flag) right on their
     * own status row, which bounces them back here once saved.
     *
     * The contract document itself is always visible - a live preview
     * renders from whatever data currently exists (blank signature boxes
     * for whoever hasn't signed yet), regardless of whether both parties
     * are done, and regardless of whether it's been finalized before. Once
     * finalized (contract_finalized_at set), "Save & Continue" is available
     * again on any later pass through this step and simply regenerates an
     * up-to-date copy on disk - without re-emailing, since that only ever
     * goes out once - see finalizeContract().
     */
    public function signContractPlaceholder(Request $request, Property $property)
    {
        $role = $this->currentRole($request);
        $this->authorizeAccess($role, $property);

        if (! $this->isFullyVerified($property)) {
            return redirect()->route($this->routeName($role, 'ad-verification'), ['property' => $property->id]);
        }

        $requiresMember = $this->contractService->requiresMember($property);
        $memberSigned = $this->contractService->memberHasSignature($property);
        $agentSigned = $this->contractService->agentHasSignature($property);
        $readyToSign = $this->contractService->isReadyToGenerate($property);
        $alreadyFinalized = (bool) $property->contract_finalized_at;

        return view('plugins/real-estate::wizard.sign-contract-placeholder', [
            'role' => $role,
            'property' => $property,
            'requiresMember' => $requiresMember,
            'memberSigned' => $memberSigned,
            'agentSigned' => $agentSigned,
            'readyToSign' => $readyToSign,
            'alreadyFinalized' => $alreadyFinalized,
            'memberSignatureUrl' => route('member.settings', ['return_to' => 'wizard-contract', 'property' => $property->id]),
            'agentSignatureUrl' => route('public.account.settings', ['return_to' => 'wizard-contract', 'property' => $property->id]),
            'downloadUrl' => route($this->routeName($role, 'sign-contract.download'), [
                'property' => $property->id,
                'copy' => $role === 'member' ? 'member' : 'agent',
            ]),
            'finalizeUrl' => route($this->routeName($role, 'sign-contract.finalize'), ['property' => $property->id]),
            'chooseAgentUrl' => route($this->routeName($role, 'choose-agent'), ['property' => $property->id]),
            'adVerificationUrl' => route($this->routeName($role, 'ad-verification'), ['property' => $property->id]),
            'showBaseUrl' => route($this->routeName($role, 'show'), ['property' => $property->id]),
            'listingPaymentUrl' => $alreadyFinalized
                ? route($this->routeName($role, 'listing-payment'), ['property' => $property->id])
                : null,
            'adListingUrl' => $this->isPaymentComplete($property)
                ? route($this->routeName($role, 'ad-listing'), ['property' => $property->id])
                : null,
            'payerRole' => $this->payerRoleFor($property),
        ]);
    }

    /**
     * The "Save & Continue" action: finalizes the contract - renders it
     * fresh from whatever data currently exists and writes both permanent
     * copies to disk (each under its own new timestamped filename - see
     * PropertyContractService::generate()) - then moves on to Listing
     * Payment. Only reachable once both required signatures actually exist.
     * Every submission regenerates the PDFs: nothing about the files is
     * write-once - a property can cycle back through earlier steps (e.g.
     * the price changes), return here, and the next "Save & Continue"
     * produces an up-to-date contract reflecting that.
     *
     * The notification email is different: it goes out exactly once, on
     * the very first submission (contract_finalized_at not yet set) -
     * later regenerations are silent so re-visiting this step to pick up a
     * data change doesn't re-spam both parties' inboxes every click.
     */
    public function finalizeContract(Request $request, Property $property)
    {
        $role = $this->currentRole($request);
        $this->authorizeAccess($role, $property);

        abort_if($this->isEditingLocked($property, $role), 403);
        abort_unless($this->contractService->isReadyToGenerate($property), 403);

        $isFirstFinalization = ! $property->contract_finalized_at;

        $plaintext = $this->contractService->generate($property);

        if ($isFirstFinalization) {
            $this->notifyContractFinalized($property, $plaintext);
            $property->contract_finalized_at = now();
            $property->save();
        }

        return redirect()->route($this->routeName($role, 'listing-payment'), ['property' => $property->id]);
    }

    /**
     * Streams one party's copy of the contract PDF. Always rendered fresh
     * from whatever property/member/agent data currently exists - never
     * from the encrypted, previously-emailed copy on disk - so the page
     * never shows stale terms after e.g. the price is edited on an earlier
     * step. The encrypted copies written by finalizeContract() exist purely
     * as an audit trail of what was actually emailed at each point in time,
     * not as the source for this preview. Reuses the same ownership gate
     * every other wizard action uses, so a party can never fetch another
     * property's contract by guessing an id.
     */
    public function downloadContract(Request $request, Property $property, string $copy)
    {
        $role = $this->currentRole($request);
        $this->authorizeAccess($role, $property);

        abort_unless(in_array($copy, ['member', 'agent'], true), 404);

        $pdfContent = $this->contractService->renderPdf($property);

        return response($pdfContent, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"signed-contract-{$copy}-copy.pdf\"",
        ]);
    }

    /**
     * Listing Payment (global step 5) - unlocked once all three parties have
     * signed the contract. The member spends 1 credit to publish; agent and
     * admin are just kept informed.
     */
    public function listingPaymentPlaceholder(Request $request, Property $property)
    {
        $role = $this->currentRole($request);
        $this->authorizeAccess($role, $property);

        if (! $this->isContractFullySigned($property)) {
            return redirect()->route($this->routeName($role, 'sign-contract'), ['property' => $property->id]);
        }

        [$payer, $payerRole] = $this->payerFor($property);
        $isPaid = $this->isPaymentComplete($property);

        return view('plugins/real-estate::wizard.listing-payment-placeholder', [
            'role' => $role,
            'property' => $property,
            'isPaid' => $isPaid,
            'isPublished' => $property->isPublished(),
            'needsRepublish' => $property->needsRepublish(),
            'payerRole' => $payerRole,
            'payerName' => $payer
                ? ($payerRole === 'member' ? $payer->full_name : $payer->getFullName())
                : __('the member'),
            'hasCredits' => (bool) $payer && $payer->credits >= 1,
            'isPrepaid' => ! $property->isPublished() && $property->hasPaidPublishWindow(),
            'prepaidUntil' => $property->date_published ? $property->publishWindowEndsAt() : null,
            'credits' => $payer ? $payer->credits : null,
            'chooseAgentUrl' => route($this->routeName($role, 'choose-agent'), ['property' => $property->id]),
            'adVerificationUrl' => route($this->routeName($role, 'ad-verification'), ['property' => $property->id]),
            'signContractUrl' => route($this->routeName($role, 'sign-contract'), ['property' => $property->id]),
            'showBaseUrl' => route($this->routeName($role, 'show'), ['property' => $property->id]),
            'confirmPaymentUrl' => $role === $payerRole
                ? route($this->routeName($role, 'listing-payment.confirm'), ['property' => $property->id])
                : null,
            'buyCreditsUrl' => $payerRole === 'agent'
                ? route('public.account.packages', [
                    'redirect_to' => route($this->routeName($role, 'listing-payment'), ['property' => $property->id]),
                ])
                : route('public.member.packages', [
                    'redirect_to' => route($this->routeName($role, 'listing-payment'), ['property' => $property->id]),
                ]),
            'adListingUrl' => $isPaid
                ? route($this->routeName($role, 'ad-listing'), ['property' => $property->id])
                : null,
        ]);
    }

    /**
     * The payer confirms payment: 1 credit is deducted and the property is
     * approved for listing. Everyone else just sees the resulting state on
     * their next visit to this page - no action of their own here.
     */
    public function confirmListingPayment(Request $request, Property $property)
    {
        $role = $this->currentRole($request);
        $this->authorizeAccess($role, $property);

        [$payer, $payerRole] = $this->payerFor($property);

        abort_unless($payer && $role === $payerRole, 403);

        if (! $property->isPublished()) {
            if ($property->hasPaidPublishWindow()) {
                // Already paid for and still inside that 3-month window -
                // it was only taken off Approved by an admin's moderation
                // change - so it's approved again for free, keeping the
                // original date_published (and so the original window).
                $property->moderation_status = ModerationStatusEnum::APPROVED;
                $property->save();
            } else {
                abort_unless($payer->credits >= 1, 422);

                $payer->credits--;
                $payer->save();

                $property->moderation_status = ModerationStatusEnum::APPROVED;
                $property->date_published = now();
                $property->save();

                $this->notifyListingPaymentConfirmed($property, $payer);
            }
        }

        return redirect()->route($this->routeName($role, 'listing-payment'), ['property' => $property->id]);
    }

    /**
     * Who owes the 1-credit listing payment: the member for a member-owned
     * listing, or the assigned agent themselves for a listing with no
     * member (e.g. an agent's own submission). [null, null] if neither
     * applies yet (shouldn't normally be reachable - Sign Contract requires
     * an assigned agent at minimum before this step ever unlocks).
     *
     * @return array{0: Member|Account|null, 1: string|null}
     */
    protected function payerFor(Property $property): array
    {
        if ($property->member) {
            return [$property->member, 'member'];
        }

        if ($this->hasAssignedAgent($property)) {
            return [Account::find($property->author_id), 'agent'];
        }

        return [null, null];
    }

    /**
     * Just the role half of payerFor() - who's on the hook for the 1-credit
     * (re)listing payment. Used wherever a view needs to gate a "Renew
     * Listing" action to only the party who'd actually be charged, without
     * needing the full payer model.
     */
    protected function payerRoleFor(Property $property): ?string
    {
        return $this->payerFor($property)[1];
    }

    /**
     * Ad Listing (global step 6) - the final "you're live" screen, unlocked
     * once the listing payment has gone through.
     */
    public function adListing(Request $request, Property $property)
    {
        $role = $this->currentRole($request);
        $this->authorizeAccess($role, $property);

        if (! $this->isPaymentComplete($property)) {
            return redirect()->route($this->routeName($role, 'listing-payment'), ['property' => $property->id]);
        }

        return view('plugins/real-estate::wizard.ad-listing-placeholder', [
            'role' => $role,
            'property' => $property,
            'dashboardUrl' => $this->dashboardUrlFor($role),
            'publicUrl' => $property->url,
            'needsRepublish' => $property->needsRepublish(),
            // Reaching this step at all means every earlier step is already
            // behind us, so - unlike the conditional "is this reachable yet"
            // URLs passed from earlier steps - these are always safe to hand
            // out unconditionally (same convention already used by e.g.
            // chooseAgentPlaceholder()'s own chooseAgentUrl).
            'showBaseUrl' => route($this->routeName($role, 'show'), ['property' => $property->id]),
            'chooseAgentUrl' => route($this->routeName($role, 'choose-agent'), ['property' => $property->id]),
            'adVerificationUrl' => route($this->routeName($role, 'ad-verification'), ['property' => $property->id]),
            'signContractUrl' => route($this->routeName($role, 'sign-contract'), ['property' => $property->id]),
            'listingPaymentUrl' => route($this->routeName($role, 'listing-payment'), ['property' => $property->id]),
            'payerRole' => $this->payerRoleFor($property),
        ]);
    }

    /**
     * Admin-only: change a property's listing status (selling/sold/renting/
     * rented/etc - Property::$status, PropertyStatusEnum) once it's already
     * approved. Deliberately separate from moderation_status/isLocked(),
     * which gate the wizard's submission journey itself and stay frozen
     * forever once approved - this is the one thing admins can still change
     * on an approved listing, tracked as its own thing via PropertyStatusLog
     * rather than reusing the Ad Verification chat's Comment/commentable
     * plumbing (a status change is a structured audit entry with an
     * optional note, not a chat message). Marking a property sold/rented
     * also upserts its Buyer record (name/phone/email/amount) - one row per
     * property, shared between the sold and rented cases since neither the
     * DB schema nor the rest of the app distinguishes a buyer from a
     * renter beyond that row's transaction_type.
     */
    /**
     * Admin-only "Manage Moderation Status" modal. Kept apart from the
     * wizard's save steps on purpose: saving the wizard never touches
     * moderation_status for any role, so editing an approved listing can
     * no longer knock it back to pending (and make it cost another credit).
     *
     * Approved isn't offered here - approval comes from the Listing Payment
     * step. Not gated by the approved lock either: moderating a listing
     * isn't editing it.
     */
    public function updateModerationStatus(Request $request, Property $property)
    {
        $role = $this->currentRole($request);
        abort_unless($role === 'admin', 403);
        $this->authorizeAccess($role, $property);

        $statuses = [
            ModerationStatusEnum::PENDING,
            ModerationStatusEnum::REJECTED,
            ModerationStatusEnum::CLOSED,
        ];

        // Re-saving an approved listing unchanged is a no-op, not an error.
        if ($this->isLocked($property)) {
            $statuses[] = ModerationStatusEnum::APPROVED;
        }

        $validator = Validator::make($request->all(), [
            'moderation_status' => ['required', 'string', 'in:' . implode(',', $statuses)],
            'reject_reason' => ['nullable', 'string', 'max:2000', 'required_if:moderation_status,' . ModerationStatusEnum::REJECTED],
        ], [
            'reject_reason.required_if' => __('Please give a reason for rejecting this listing.'),
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $data = $validator->validated();

        $property->moderation_status = $data['moderation_status'];
        // Only keep a reason while the listing is actually rejected - stale
        // text shouldn't linger once it's cleared.
        $property->reject_reason = $data['moderation_status'] === ModerationStatusEnum::REJECTED
            ? $data['reject_reason']
            : null;
        $property->save();

        session()->flash('success_msg', __('Moderation status updated to :status.', [
            'status' => ModerationStatusEnum::labels()[$data['moderation_status']] ?? $data['moderation_status'],
        ]));

        return response()->json(['success' => true]);
    }

    public function updateStatus(Request $request, Property $property)
    {
        $role = $this->currentRole($request);
        abort_unless($role === 'admin', 403);
        $this->authorizeAccess($role, $property);
        abort_unless($this->isLocked($property), 403);

        $buyerRequiredStatuses = [PropertyStatusEnum::SOLD, PropertyStatusEnum::RENTED];

        $validator = Validator::make($request->all(), [
            'new_status' => ['required', 'string', 'in:' . implode(',', PropertyStatusEnum::values())],
            'comment' => ['nullable', 'string', 'max:2000'],
            'buyer_name' => ['required_if:new_status,' . implode(',', $buyerRequiredStatuses), 'nullable', 'string', 'max:255'],
            'buyer_phone' => ['required_if:new_status,' . implode(',', $buyerRequiredStatuses), 'nullable', 'regex:/^\+?[1-9][0-9]{7,14}$/'],
            'buyer_email' => ['nullable', 'email', 'max:255'],
            'buyer_amount' => ['nullable', 'numeric', 'min:0'],
        ], [
            'buyer_phone.regex' => __('The phone number format is invalid. It must be a valid international number, e.g., +1234567890.'),
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $data = $validator->validated();
        $oldStatus = (string) $property->status;

        $property->status = $data['new_status'];
        $property->save();

        PropertyStatusLog::create([
            'property_id' => $property->id,
            'admin_id' => auth()->id(),
            'old_status' => $oldStatus,
            'new_status' => $data['new_status'],
            'comment' => $data['comment'] ?? null,
        ]);

        if (in_array($data['new_status'], $buyerRequiredStatuses, true)) {
            Buyer::updateOrCreate(
                ['property_id' => $property->id],
                [
                    'name' => $data['buyer_name'],
                    'phone' => $data['buyer_phone'],
                    'email' => $data['buyer_email'] ?? null,
                    'amount' => $data['buyer_amount'] ?? null,
                    'seller_id' => $property->member_id,
                    'agent_id' => $property->author_type === Account::class ? $property->author_id : null,
                    'transaction_type' => $data['new_status'],
                ]
            );
        }

        // Flashed rather than returned only in the JSON body: the page
        // reloads right after this on the frontend (to refresh the Current
        // Status badge, global-header lock state, etc.), and that reload is
        // just another request to the admin panel - session flash data
        // survives exactly one request forward, so it's picked up there by
        // the same success_msg/Botble.showSuccess() toast every other admin
        // action already uses (see core/base::elements.common), rather than
        // needing bespoke toast UI/JS of its own.
        session()->flash('success_msg', __('Status updated to :status.', [
            'status' => PropertyStatusEnum::labels()[$data['new_status']] ?? $data['new_status'],
        ]));

        return response()->json(['success' => true]);
    }

    /**
     * The agent's sign-off on the Ad Verification step. Only flips the flag
     * and notifies admin/member - moving on to the next step still waits for
     * the admin's own sign-off below.
     */
    public function verifyByAgent(Request $request, Property $property)
    {
        $role = $this->currentRole($request);
        $this->authorizeAccess($role, $property);

        abort_if($this->isEditingLocked($property, $role), 403);

        $account = auth('account')->user();

        $property->verified = true;
        $property->save();

        $this->notifyVerifiedByAgent($property, $account);

        return redirect()->route($this->routeName($role, 'ad-verification'), ['property' => $property->id]);
    }

    /**
     * The admin's sign-off, blocked server-side (not just in the UI) until
     * the agent has already verified.
     */
    public function verifyByAdmin(Request $request, Property $property)
    {
        $role = $this->currentRole($request);
        $this->authorizeAccess($role, $property);

        abort_if($this->isEditingLocked($property, $role), 403);
        abort_unless($property->verified, 403);

        $property->verified_by_admin = true;
        $property->save();

        $this->notifyVerifiedByAdmin($property);

        return redirect()->route($this->routeName($role, 'ad-verification'), ['property' => $property->id]);
    }

    /**
     * A message on the Ad Verification step's comment thread between the
     * agent and the member - admin can read it but has no route to post to.
     */
    public function storeComment(Request $request, Property $property)
    {
        $role = $this->currentRole($request);
        $this->authorizeAccess($role, $property);

        abort_if($this->isEditingLocked($property, $role), 403);
        abort_unless(in_array($role, ['agent', 'member'], true), 403);

        $data = $request->validate([
            'comment' => ['required', 'string', 'max:2000'],
        ]);

        $comment = new Comment(['comment' => $data['comment']]);

        if ($role === 'agent') {
            $comment->user()->associate(auth('account')->user());
        } else {
            $comment->member_id = auth('member')->id();
        }

        $property->comments()->save($comment);

        return redirect()->route($this->routeName($role, 'ad-verification'), ['property' => $property->id]);
    }

    /**
     * Member submitted the wizard - notify the member (confirmation) and
     * admin (heads up). Only fires for real member submissions, not an
     * admin/agent submitting a listing of their own with no member attached.
     */
    protected function notifyPropertySubmitted(Property $property): void
    {
        $member = $property->member;

        if (! $member) {
            return;
        }

        $this->sendWizardEmail('property_submitted_member', $member->email, [
            'recipient_name' => $member->full_name,
            'member_name' => $member->full_name,
            'property_title' => $property->name,
            'property_url' => route('public.member.properties.edit', ['property' => $property->id]),
        ]);

        $this->sendWizardEmail('property_submitted_admin', setting('admin_email'), [
            'recipient_name' => __('Admin'),
            'member_name' => $member->full_name,
            'property_title' => $property->name,
            'property_url' => route('property.edit', ['property' => $property->id]),
        ]);
    }

    /**
     * The wizard was submitted again on a property that was already
     * submitted before - an edit, not a first-time submission. Only member
     * and agent are told (not admin, per spec).
     */
    protected function notifyPropertyUpdated(Property $property): void
    {
        $member = $property->member;
        $agent = $property->author_type === Account::class ? Account::find($property->author_id) : null;

        if ($member) {
            $this->sendWizardEmail('property_updated_member', $member->email, [
                'recipient_name' => $member->full_name,
                'property_title' => $property->name,
                'property_url' => route('public.member.properties.edit', ['property' => $property->id]),
            ]);
        }

        if ($agent) {
            $this->sendWizardEmail('property_updated_agent', $agent->email, [
                'recipient_name' => $agent->getFullName(),
                'property_title' => $property->name,
                'property_url' => route('public.account.properties.edit', ['property' => $property->id]),
            ]);
        }
    }

    /**
     * An agent was assigned (by whoever - member or admin) - notify all
     * three parties: the agent, the member (if any), and admin.
     */
    protected function notifyAgentAssigned(Property $property): void
    {
        $agent = Account::find($property->author_id);
        $member = $property->member;

        if ($agent) {
            $this->sendWizardEmail('agent_assigned_agent', $agent->email, [
                'recipient_name' => $agent->getFullName(),
                'agent_name' => $agent->getFullName(),
                'member_name' => $member ? $member->full_name : __('N/A'),
                'property_title' => $property->name,
                'property_url' => route('public.account.properties.edit', ['property' => $property->id]),
            ]);
        }

        if ($member) {
            $this->sendWizardEmail('agent_assigned_member', $member->email, [
                'recipient_name' => $member->full_name,
                'agent_name' => $agent ? $agent->getFullName() : __('N/A'),
                'member_name' => $member->full_name,
                'property_title' => $property->name,
                'property_url' => route('public.member.properties.edit', ['property' => $property->id]),
            ]);
        }

        $this->sendWizardEmail('agent_assigned_admin', setting('admin_email'), [
            'recipient_name' => __('Admin'),
            'agent_name' => $agent ? $agent->getFullName() : __('N/A'),
            'member_name' => $member ? $member->full_name : __('N/A'),
            'property_title' => $property->name,
            'property_url' => route('property.edit', ['property' => $property->id]),
        ]);
    }

    /**
     * Agent verified the listing - notify the member and admin. The agent
     * themselves doesn't need telling, they just did it.
     */
    protected function notifyVerifiedByAgent(Property $property, Account $agent): void
    {
        $member = $property->member;

        if ($member) {
            $this->sendWizardEmail('property_verified_by_agent_member', $member->email, [
                'recipient_name' => $member->full_name,
                'agent_name' => $agent->getFullName(),
                'property_title' => $property->name,
                'property_url' => route('public.member.properties.edit', ['property' => $property->id]),
            ]);
        }

        $this->sendWizardEmail('property_verified_by_agent_admin', setting('admin_email'), [
            'recipient_name' => __('Admin'),
            'agent_name' => $agent->getFullName(),
            'property_title' => $property->name,
            'property_url' => route('property.edit', ['property' => $property->id]),
        ]);
    }

    /**
     * Admin gave the final sign-off - notify the member and the agent.
     * Admin doesn't need telling, they just did it.
     */
    protected function notifyVerifiedByAdmin(Property $property): void
    {
        $member = $property->member;
        $agent = $property->author_type === Account::class ? Account::find($property->author_id) : null;

        if ($member) {
            $this->sendWizardEmail('property_verified_by_admin_member', $member->email, [
                'recipient_name' => $member->full_name,
                'property_title' => $property->name,
                'property_url' => route('public.member.properties.edit', ['property' => $property->id]),
            ]);
        }

        if ($agent) {
            $this->sendWizardEmail('property_verified_by_admin_agent', $agent->email, [
                'recipient_name' => $agent->getFullName(),
                'property_title' => $property->name,
                'property_url' => route('public.account.properties.edit', ['property' => $property->id]),
            ]);
        }
    }

    /**
     * The payer's payment went through - only the payer is emailed here (per
     * spec); agent/admin just see the updated state on the page. The payer
     * is the member for a member-owned listing, or the assigned agent
     * themselves for a listing with no member (e.g. an agent's own
     * submission).
     *
     * @param Member|Account $payer
     */
    protected function notifyListingPaymentConfirmed(Property $property, $payer): void
    {
        if ($payer instanceof Member) {
            $this->sendWizardEmail('listing_payment_confirmed_member', $payer->email, [
                'recipient_name' => $payer->full_name,
                'property_title' => $property->name,
                'property_url' => route('public.member.properties.edit', ['property' => $property->id]),
            ]);

            return;
        }

        $this->sendWizardEmail('listing_payment_confirmed_agent', $payer->email, [
            'recipient_name' => $payer->getFullName(),
            'property_title' => $property->name,
            'property_url' => route('public.account.properties.edit', ['property' => $property->id]),
        ]);
    }

    /**
     * The contract was just finalized (both required signatures were
     * present, "Save & Continue" was clicked) - each party gets their own
     * named copy attached. A property with no member (an agent's own
     * listing) simply has no member email to send.
     *
     * $plaintext is the same in-memory bytes PropertyContractService::
     * generate() just encrypted for storage - attached here directly from
     * memory (never re-read/decrypted from disk) so the plaintext PDF only
     * ever exists transiently in this one request, never persisted.
     */
    protected function notifyContractFinalized(Property $property, string $plaintext): void
    {
        $member = $property->member;
        $agent = $property->author_type === Account::class ? Account::find($property->author_id) : null;

        if ($member) {
            $this->sendWizardEmail('contract_finalized_member', $member->email, [
                'recipient_name' => $member->full_name,
                'property_title' => $property->name,
                'property_url' => route('public.member.properties.wizard.sign-contract', ['property' => $property->id]),
            ], [
                ['data' => $plaintext, 'name' => 'signed-contract-member-copy.pdf'],
            ]);
        }

        if ($agent) {
            $this->sendWizardEmail('contract_finalized_agent', $agent->email, [
                'recipient_name' => $agent->getFullName(),
                'property_title' => $property->name,
                'property_url' => route('public.account.properties.wizard.sign-contract', ['property' => $property->id]),
            ], [
                ['data' => $plaintext, 'name' => 'signed-contract-agent-copy.pdf'],
            ]);
        }
    }

    /**
     * Every wizard notification email funnels through here - registered
     * under module 'real-estate' (see RealEstateServiceProvider::boot()) so
     * each template's body and on/off toggle are editable from Admin >
     * Settings > Email, same as every other template in this plugin.
     *
     * $attachData items are ['data' => raw bytes, 'name' => filename] pairs
     * attached directly from memory (EmailAbstract::build()'s attach_data
     * support) - not file paths - since the only on-disk copy of a
     * finalized contract is encrypted, not a real PDF.
     */
    protected function sendWizardEmail(string $template, ?string $email, array $values, array $attachData = []): void
    {
        if (! $email) {
            return;
        }

        // The subject is passed explicitly (from this same config, so it
        // stays in one place) rather than left for EmailHandler to resolve
        // itself: get_setting_email_subject() only checks config keyed by
        // the literal filename "email.php" for a module, which these
        // wizard-only templates deliberately don't live in (keeps them from
        // cluttering the unrelated consult-form email settings group).
        // Passed subjects still get their own {{ variable }} substitution,
        // same as the body - see EmailHandler::send()'s $title handling.
        $subject = config("plugins.real-estate.wizard-email.templates.$template.subject");

        $args = $attachData ? ['attach_data' => $attachData] : [];

        EmailHandler::setModule('real-estate')
            ->addVariables(config('plugins.real-estate.wizard-email.variables', []))
            ->setVariableValues($values)
            ->sendUsingTemplate($template, $email, $args, false, 'plugins', $subject);
    }

    /**
     * Whether this property has an agent (as opposed to an admin/member)
     * assigned as its author - i.e. whether the Choose Agent step is done.
     */
    protected function hasAssignedAgent(Property $property): bool
    {
        return $property->author_type === Account::class && (bool) $property->author_id;
    }

    /**
     * Whether both the agent and admin have signed off on the Ad
     * Verification step - i.e. whether Sign Contract is unlocked.
     */
    protected function isFullyVerified(Property $property): bool
    {
        return (bool) $property->verified && (bool) $property->verified_by_admin;
    }

    /**
     * Once a listing is approved, it's done - nobody (member, agent, or
     * admin) can change anything about it or its wizard state any further,
     * and no wizard action should ever notify anyone again. Every mutating
     * wizard action checks this before doing anything; view-only actions
     * don't - people can still browse through the wizard's pages to see
     * what happened, they just can't act on any of them anymore.
     */
    protected function isLocked(Property $property): bool
    {
        return (string) $property->moderation_status === ModerationStatusEnum::APPROVED;
    }

    /**
     * Agent/admin exception to the approved lock, gated behind the
     * "property_wizard_edit_after_approval" feature flag (off by default -
     * see FeatureFlag). Members are never allowed to bypass it, regardless
     * of the flag.
     */
    protected function canBypassApprovedLock(string $role): bool
    {
        return in_array($role, ['agent', 'admin'], true)
            && FeatureFlag::enabled(FeatureFlag::PROPERTY_WIZARD_EDIT_AFTER_APPROVAL);
    }

    /**
     * The actual editing gate used by every mutating wizard action and by
     * the views that swap Save/Continue for a plain "Next" link. Unlike
     * isLocked() (which stays a pure "is this approved" check, since
     * updateStatus() depends on that exact meaning), this also accounts for
     * the agent/admin bypass above.
     */
    protected function isEditingLocked(Property $property, string $role): bool
    {
        return $this->isLocked($property) && ! $this->canBypassApprovedLock($role);
    }

    /**
     * Whether the contract has actually been finalized - both PDF copies
     * written and both parties emailed - i.e. whether Listing Payment is
     * unlocked. contract_finalized_at is the single source of truth here,
     * not "do the PDF files exist" (files can exist without an email ever
     * having been sent - see PropertyContractService/finalizeContract()).
     */
    protected function isContractFullySigned(Property $property): bool
    {
        return (bool) $property->contract_finalized_at;
    }

    /**
     * Whether the member's listing payment has gone through - i.e. whether
     * Ad Listing is unlocked. moderation_status is set to APPROVED
     * exclusively by confirmListingPayment(), so this doubles as "has the
     * member paid" without needing a separate column.
     */
    protected function isPaymentComplete(Property $property): bool
    {
        return (string) $property->moderation_status === ModerationStatusEnum::APPROVED;
    }

    /**
     * Agents eligible for this property: whichever agents' drawn coverage
     * area contains its location, plus whichever agent is already assigned
     * (kept visible even if they no longer match, e.g. after the property's
     * location was edited). Admins aren't limited to location coverage -
     * they can assign any agent in the system.
     */
    protected function nearbyAgentsFor(Property $property, string $role = 'member')
    {
        if ($role === 'admin') {
            $agents = Account::query()->with('avatar')->orderBy('first_name')->orderBy('last_name')->get();
        } else {
            $agents = $property->latitude && $property->longitude
                ? Account::query()->with('avatar')->coveringPoint($property->longitude, $property->latitude)->get()
                : collect();

            if ($this->hasAssignedAgent($property) && !$agents->contains('id', $property->author_id)) {
                $existing = Account::with('avatar')->find($property->author_id);

                if ($existing) {
                    $agents->push($existing);
                }
            }
        }

        // Pre-compute each agent's listing count in one grouped query instead
        // of calling Account::no_of_listings() (one COUNT query per agent)
        // from the choose-agent view's loop.
        if ($agents->isNotEmpty()) {
            $listingCounts = Property::where('author_type', Account::class)
                ->whereIn('author_id', $agents->pluck('id'))
                ->groupBy('author_id')
                ->selectRaw('author_id, count(*) as cnt')
                ->pluck('cnt', 'author_id');

            $agents->each(function ($agent) use ($listingCounts) {
                $agent->setAttribute('no_of_listings_count', $listingCounts[$agent->id] ?? 0);
            });
        }

        return $agents;
    }

    protected function stepSavedResponse(string $role, Property $property, int $nextStep)
    {
        return response()->json([
            'success' => true,
            'wizard_step' => $property->wizard_step,
            'next_url' => route($this->routeName($role, 'show'), ['property' => $property->id]) . '?step=' . $nextStep,
        ]);
    }

    /**
     * The role is derived from the current route's name rather than taken as
     * a route parameter: mixing a plain scalar parameter with a route-model
     * bound parameter confuses Laravel 8's positional controller-argument
     * resolution (a route ->defaults() value is not part of the route's
     * bound parameters, so it does not reliably land in the right
     * constructor argument slot). Each of the 4 route groups this
     * controller is mounted under already has a distinctive name prefix.
     */
    protected function currentRole(Request $request): string
    {
        $name = optional($request->route())->getName() ?? '';

        if (strpos($name, 'public.account.') === 0) {
            return 'agent';
        }

        if (strpos($name, 'public.member.') === 0) {
            return 'member';
        }

        if (strpos($name, 'general-property-wizard') === 0) {
            return 'guest';
        }

        return 'admin';
    }

    /**
     * Each role owns its own route names (matching the existing per-role
     * naming conventions in routes/web.php); this maps a role + logical
     * action name to the concrete route name for that role.
     */
    protected function routeName(string $role, string $action): string
    {
        $map = [
            'admin' => 'property.wizard.' . $action,
            'agent' => 'public.account.properties.wizard.' . $action,
            'member' => 'public.member.properties.wizard.' . $action,
            'guest' => 'general-property-wizard.' . $action,
        ];

        return $map[$role] ?? $map['guest'];
    }

    protected function resolveForShow(string $role, ?Property $property): Property
    {
        if ($property && $role === 'guest' && (int) session('wizard_draft_id') !== (int) $property->id) {
            // A guest's "ownership" is only tracked for the lifetime of their
            // session (no login). A mismatch here just means a stale/expired
            // link, not an access violation - fall through to their current
            // draft (or a new one) instead of hard-erroring on a GET request.
            $property = null;
        }

        if ($property) {
            $this->authorizeAccess($role, $property);

            return $property;
        }

        if ($role === 'guest') {
            $sessionId = session('wizard_draft_id');

            if ($sessionId && ($existing = Property::find($sessionId))) {
                return $existing;
            }

            // Not saved until the first "Save & Continue" (saveBasics()).
            return $this->service->newDraft($this->contextFor($role));
        }

        if (in_array($role, ['member', 'agent'], true)) {
            $existingDraft = $this->ownedQuery($role)
                ->where('submission_status', 'draft')
                ->where('is_deleted', 0)
                ->latest('id')
                ->first();

            if ($existingDraft) {
                return $existingDraft;
            }
        }

        // Not saved until the first "Save & Continue" (saveBasics()).
        return $this->service->newDraft($this->contextFor($role));
    }

    protected function contextFor(string $role): array
    {
        switch ($role) {
            case 'agent':
                return [
                    'role' => 'agent',
                    'author_id' => auth('account')->id(),
                    'author_type' => Account::class,
                ];
            case 'member':
                return [
                    'role' => 'member',
                    'member_id' => auth('member')->id(),
                    'author_type' => Member::class,
                ];
            case 'admin':
                return [
                    'role' => 'admin',
                    'author_type' => Account::class,
                ];
            default:
                return [
                    'role' => 'guest',
                    'author_type' => Member::class,
                ];
        }
    }

    protected function ownedQuery(string $role)
    {
        if ($role === 'agent') {
            return Property::query()
                ->where('author_id', auth('account')->id())
                ->where('author_type', Account::class);
        }

        return Property::query()->where('member_id', auth('member')->id());
    }

    protected function authorizeAccess(string $role, Property $property): void
    {
        switch ($role) {
            case 'admin':
                abort_unless(auth()->user() && auth()->user()->hasPermission('property.edit'), 403);

                return;
            case 'agent':
                abort_unless(
                    $property->author_id == auth('account')->id() && $property->author_type === Account::class,
                    403
                );

                return;
            case 'member':
                abort_unless($property->member_id == auth('member')->id(), 403);

                return;
            default:
                abort_unless((int) session('wizard_draft_id') === (int) $property->id, 403);
        }
    }

    protected function wizardContext(string $role): array
    {
        return [
            'role' => $role,
            'can' => [
                'setFeatured' => $role === 'admin',
                'setModerationStatus' => $role === 'admin',
                'showVerification' => in_array($role, ['agent', 'admin'], true),
            ],
        ];
    }

    protected function defaultStepFor(Property $property): int
    {
        if ($property->isSubmitted()) {
            return 1;
        }

        return min(3, ((int) $property->wizard_step) + 1) ?: 1;
    }
}
