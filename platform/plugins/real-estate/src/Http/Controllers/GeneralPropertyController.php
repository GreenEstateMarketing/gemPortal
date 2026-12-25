<?php

namespace Botble\RealEstate\Http\Controllers;

use App;
use App\Models\Rating;
use Assets;
use Auth;
use BeyondCode\Vouchers\Models\Voucher;
use Botble\Base\Enums\BaseStatusEnum;
use Botble\Base\Events\CreatedContentEvent;
use Botble\Base\Http\Responses\BaseHttpResponse;
use Botble\Location\Repositories\Interfaces\CityAreaInterface;
use Botble\Location\Repositories\Interfaces\CityInterface;
use Botble\Media\Chunks\Exceptions\UploadMissingFileException;
use Botble\Media\Chunks\Handler\DropZoneUploadHandler;
use Botble\Media\Chunks\Receiver\FileReceiver;
use Botble\Page\Models\Page;
use Botble\Payment\Enums\PaymentStatusEnum;
use Botble\Payment\Repositories\Interfaces\PaymentInterface;
use Botble\RealEstate\Http\Requests\MemberSettingRequest;
use Botble\RealEstate\Http\Requests\UpdatePasswordRequest;
use Botble\RealEstate\Http\Resources\ActivityLogResource;
use Botble\RealEstate\Http\Resources\MemberResource;
use Botble\RealEstate\Http\Resources\PackageResource;
use Botble\RealEstate\Http\Resources\TransactionResource;
use Botble\RealEstate\Models\Account;
use Botble\RealEstate\Models\Currency;
use Botble\RealEstate\Mail\MemberVerificationMail;
use Botble\RealEstate\Models\Member;
use Botble\RealEstate\Models\Package;
use Botble\RealEstate\Models\Property;
use Botble\RealEstate\Repositories\Interfaces\AccountActivityLogInterface;
use Botble\RealEstate\Repositories\Interfaces\AccountInterface;
use Botble\RealEstate\Repositories\Interfaces\CategoryInterface;
use Botble\RealEstate\Repositories\Interfaces\MemberActivityLogInterface;
use Botble\RealEstate\Repositories\Interfaces\MemberInterface;
use Botble\RealEstate\Repositories\Interfaces\PackageInterface;
use Botble\RealEstate\Repositories\Interfaces\ProjectInterface;
use Botble\RealEstate\Repositories\Interfaces\PropertyInterface;
use Botble\RealEstate\Repositories\Interfaces\TransactionInterface;
use Botble\RealEstate\Services\PropertyImageValidationService;
use Botble\RealEstate\Tables\AccountPropertyTable;
use Botble\RealEstate\Tables\MemberPropertyTable;
use Carbon\Carbon;
use EmailHandler;
use Exception;
use File;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Log;
use RvMedia;
use SeoHelper;
use Theme;
use URL;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Mail;
use Botble\Location\Models\State;
use Botble\Location\Models\City;
use Botble\Location\Repositories\Interfaces\CountryInterface;
use Botble\Location\Repositories\Interfaces\StateInterface;
use Botble\RealEstate\Repositories\Interfaces\FavouritePropertyInterface;

class GeneralPropertyController extends Controller
{
    /**
     * @var AccountInterface
     */
    protected $memberRepository;
    protected $cityRepository;
    protected $cityAreaRepository;
    protected $countryRepository;
    protected $stateRepository;
    /**
     * @var PropertyInterface
     */
    protected $propertyRepository;

    protected $projectRepository;

    /**
     * @var AccountActivityLogInterface
     */
    protected $activityLogRepository;
    protected $memberLogRepository;
    protected $categoryRepository;

    /**
     * PublicController constructor.
     * @param Repository $config
     * @param AccountInterface $memberRepository
     * @param PropertyInterface $propertyRepository
     * @param AccountActivityLogInterface $accountActivityLogRepository
     */
    public function __construct(
        Repository $config,
        MemberInterface $memberRepository,
        PropertyInterface $propertyRepository,
        AccountActivityLogInterface $accountActivityLogRepository,
        CategoryInterface $categoryRepository,
        CityInterface $cityRepository,
        CountryInterface $countryRepository,
        StateInterface $stateRepository,
        CityAreaInterface $cityAreaRepository,
        MemberActivityLogInterface $memberActivityLogRepository,
        ProjectInterface $projectRepository
    ) {
        $this->memberRepository = $memberRepository;
        $this->propertyRepository = $propertyRepository;
        $this->cityRepository = $cityRepository;
        $this->cityAreaRepository = $cityAreaRepository;
        $this->countryRepository = $countryRepository;
        $this->stateRepository = $stateRepository;
        $this->categoryRepository = $categoryRepository;
        $this->activityLogRepository = $accountActivityLogRepository;
        $this->memberLogRepository = $memberActivityLogRepository;
        $this->projectRepository = $projectRepository;

        Assets::setConfig($config->get('plugins.real-estate.assets'));

    }

    /**
     * @param Request $request
     * @param AccountPropertyTable $propertyTable
     * @return \Illuminate\Http\JsonResponse|\Illuminate\View\View|\Response
     * @throws \Throwable
     */
    protected function guard()
    {
        return auth('member');
    }

    public function index(AccountPropertyTable $propertyTable)
    {
        SeoHelper::setTitle(__('Properties'));

        return $propertyTable->render('plugins/real-estate::account.table.base');
    }

    /**
     * @param $id
     * @param BaseHttpResponse $response
     * @return BaseHttpResponse
     * @throws Exception
     */
    public function destroy($id, BaseHttpResponse $response)
    {
        $property = $this->propertyRepository->getFirstBy([
            'id' => $id,
            'member_id' => auth('member')->user()->getAuthIdentifier()
            // 'author_type' => Member::class,
        ]);

        if (!$property) {
            abort(404);
        }

        $this->propertyRepository->delete($property);

        $this->memberLogRepository->createOrUpdate([
            'action' => 'delete_property',
            'reference_name' => $property->name,
        ]);

        return $response->setMessage(__('Delete property successfully!'));
    }

    /**
     * @param $id
     * @param BaseHttpResponse $response
     * @return BaseHttpResponse
     */
    public function renew($id, BaseHttpResponse $response)
    {
        $job = $this->propertyRepository->findOrFail($id);

        $account = auth('member')->user();

        if ($account->credits < 1) {
            return $response->setError(true)->setMessage(__('You don\'t have enough credit to renew this property!'));
        }

        $job->expire_date = $job->expire_date->addDays(config('plugins.real-estate.real-estate.property_expired_after_x_days'));
        $job->save();

        $account->credits--;
        $account->save();

        return $response->setMessage(__('Renew property successfully'));
    }

    public function login(Request $request)
    {
        SeoHelper::setTitle(trans('plugins/real-estate::account.login'));

        // ?redirect= sends the member back after login (e.g. the property page
        // they clicked "Add Notes" on). Same-site URLs only - never an open
        // redirect to another host.
        $redirect = (string) $request->query('redirect', '');
        if ($redirect !== '' && $this->isSameSiteUrl($redirect)) {
            $request->session()->put('url.intended', $redirect);
        }

        if (view()->exists(Theme::getThemeNamespace() . '::views.real-estate.member.auth.login')) {

            return Theme::scope('real-estate.member.auth.login')->render();
        }

        return view('plugins/real-estate::member.auth.login');
        //return view('plugins/real-estate::member.auth.login');

    }

    /**
     * True for an absolute URL on this site's host, or a root-relative path
     * (but not a protocol-relative "//host" URL).
     */
    protected function isSameSiteUrl(string $url): bool
    {
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_starts_with($url, '/\\')) {
            return true;
        }

        $host = parse_url($url, PHP_URL_HOST);
        $scheme = parse_url($url, PHP_URL_SCHEME);

        return $host && in_array($scheme, ['http', 'https'], true)
            && strcasecmp($host, (string) parse_url(url('/'), PHP_URL_HOST)) === 0;
    }

    public function attemptLogin(Request $request)
    {
        $member = Member::where('email', $request->email)->first();

        if (!$member) {
            return back()->withErrors(['Invalid email'])->withInput();
        }

        if (!$member->email_verified) {
            return back()->withErrors([
                'Please verify your email before logging in.'
            ]);
        }

        if (Auth::guard('member')->attempt(['email' => $request->email, 'password' => $request->password], $request->boolean('remember'))) {
            return redirect()->intended('/member/dashboard');
        }

        return back()->withErrors(['Invalid password'])->withInput();
    }

    public function register()
    {
        SeoHelper::setTitle(trans('plugins/real-estate::account.register'));

        if (view()->exists(Theme::getThemeNamespace() . '::views.real-estate.member.auth.register')) {

            return Theme::scope('real-estate.member.auth.register')->render();
        }

        return view('plugins/real-estate::member.auth.register');

    }

    protected function createMember(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'full_name' => 'required|string|min:3|max:100|regex:^[a-zA-Z]{3,}(?: [a-zA-Z]+){0,2}$^',
            'email' => 'required|email|string',
            'mobile_no' => ['required', 'regex:/^\+?[1-9][0-9]{7,14}$/'],
            'cnic' => ['required', 'regex:/^\d{5}-\d{7}-\d{1}$/', 'unique:members,cnic'],
            'password' => 'required|min:6|confirmed',
        ], [
            'mobile_no.regex' => 'The phone number format is invalid. It must be a valid international number, e.g., +1234567890.',
            'cnic.regex' => 'The CNIC format is invalid. It must be in the format 11111-1111111-1.',
            'cnic.unique' => 'This CNIC is already registered to another account.',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator->errors())->withInput();
        }
        if (Member::where('email', $request['email'])->first()) {
            return redirect()->back()->with(array('error_msg' => 'Email already exists.'));
        } else {
            $token = Str::random(64);

            $member = Member::create([
                'full_name' => $request['full_name'],
                'email' => $request['email'],
                'mobile_no' => $request['mobile_no'],
                'cnic' => $request['cnic'],
                'password' => Hash::make($request['password']),
                'verification_token' => $token,
                'email_verified' => 0,
            ]);
        }

        // EmailHandler::setModule('real-estate')
        //     ->addVariables([
        //         'member_name' => 'Member Name',
        //         'login_url' => 'Login'
        //     ])
        //     ->setVariableValues([
        //         'member_name' => $member->full_name,
        //         'login_url' => route('member.login')
        //     ])
        //     ->sendUsingTemplate('memberregistered', $member->email, [], false, 'plugins', 'Account Created');
        $link = url('/member/verify/' . $token);

        Mail::to($member->email)->send(new MemberVerificationMail($link));

        return redirect()->intended('member-login')
            ->with('success_msg', 'Registration successful. Please check your email to verify your account.');
    }

    public function dashboard()
    {
        $user = auth('member')->user();

        SeoHelper::setTitle(auth('member')->user()->full_name);

        Assets::addScriptsDirectly('vendor/core/plugins/real-estate/js/components.js');

        $propertyCounts = $user->properties()
            ->selectRaw('moderation_status, count(*) as cnt')
            ->groupBy('moderation_status')
            ->pluck('cnt', 'moderation_status');

        // Counts for the Favourite Properties / Notes cards.
        $favouriteCount = \Botble\RealEstate\Models\FavouriteProperty::query()->forUser($user->getAuthIdentifier(), 'member')->count();
        $noteCount = \Botble\RealEstate\Models\PropertyNote::query()->forUser($user->getAuthIdentifier(), 'member')->count();

        return view('plugins/real-estate::member.dashboard.index', compact('user', 'propertyCounts', 'favouriteCount', 'noteCount'));

    }

    public function properties(MemberPropertyTable $propertyTable)
    {
        SeoHelper::setTitle(__('Properties'));
        return $propertyTable->render('plugins/real-estate::member.table.base');
    }

    public function delete_property($id, BaseHttpResponse $response)
    {
        $property = $this->propertyRepository->getFirstBy([
            'id' => $id,
            'member_id' => auth('member')->user()->getAuthIdentifier()
            //'author_type' => Account::class,
        ]);

        if (!$property) {
            abort(404);
        }

        $this->propertyRepository->delete($property);

        $this->memberLogRepository->createOrUpdate([
            'action' => 'delete_property',
            'reference_name' => $property->name,
        ]);

        //Send Email

        $memberRepository = App::make(MemberInterface::class);
        $accountRepository = App::make(AccountInterface::class);

        $member = $memberRepository->findOrFail(auth('member')->user()->getAuthIdentifier());

        //send to self
        $variables = [
            'name' => 'Name',
            'property_url' => 'Property Url',
            'by' => 'By',
            'title' => 'Title',
            'action' => 'Action'
        ];

        EmailHandler::setModule('real-estate')
            ->addVariables($variables)
            ->setVariableValues([
                'name' => $member->full_name,
                'property_url' => route('public.member.properties.edit', ['id' => $property->id]),
                'by' => 'you',
                'title' => $property->name,
                'action' => 'deleted'
            ])
            ->sendUsingTemplate('propertymodify', $member->email, [], false, 'plugins', 'Property Deleted');

        //Email to Agent if Present
        if ($property->author_id) {
            $author = $accountRepository->findOrFail($property->author_id);

            EmailHandler::setModule('real-estate')
                ->addVariables($variables)
                ->setVariableValues([
                    'name' => $author->first_name . ' ' . $author->last_name,
                    'property_url' => route('public.account.properties.edit', ['property' => $property->id]),
                    'by' => 'Member: ' . $member->full_name,
                    'title' => $property->name,
                    'action' => 'deleted'
                ])
                ->sendUsingTemplate('propertymodify', $author->email, [], false, 'plugins', 'Property Deleted');
        }

        //send to admin
        EmailHandler::setModule('real-estate')
            ->addVariables($variables)
            ->setVariableValues([
                'name' => 'Admin',
                'property_url' => route('property.edit', ['property' => $property->id]),
                'by' => 'Member: ' . $member->full_name,
                'title' => $property->name,
                'action' => 'deleted'
            ])
            ->sendUsingTemplate('propertymodify', 'admin@botble.com', [], false, 'plugins', 'Property Deleted');

        return $response->setMessage(__('Delete property successfully!'));
    }

    public function logout(Request $request, BaseHttpResponse $response)
    {
        do_action(AUTH_ACTION_AFTER_LOGOUT_SYSTEM, $request, $request->user('member'));
        Auth::guard('member')->logout();
        $request->session()->invalidate();

        return $response
            ->setNextUrl(route('public.index'))
            ->setMessage(trans('core/acl::auth.login.logout_success'));
    }

    /**member log**/
    public function getAllLogs($accountId, $paginate = 10)
    {
        /* return Member::select('*')->where('member_id', $accountId)
             ->latest('created_at')
             ->paginate($paginate);*/


    }

    public function term_conditions()
    {
        $res = Page::where('id', 5)->get(); //for terms & conditons
        /*$returnHTML = Theme::scope('real-estate.member.wanted',$data)->render();*/
        return response()->json(array('success' => true, 'html' => $res[0]->content));
    }

    public function wanted()
    {
        SeoHelper::setTitle(trans('plugins/real-estate::wanted.name'));

        $categories = $this->categoryRepository->allBy(
            ['status' => BaseStatusEnum::PUBLISHED, 'parent_id' => 0],
            [],
            ['id', 'parent_id', 'name']
        );

        // Prepare subcategories for each category
        $categories = $categories->map(function ($cat) {
            $cat->subcategories = $this->categoryRepository->allBy(
                ['status' => BaseStatusEnum::PUBLISHED, 'parent_id' => $cat->id],
                [],
                ['id', 'parent_id', 'name']
            );
            return $cat;
        });

        $countries = $this->countryRepository->pluck(
            'countries.name',
            'countries.id'
        );

        $states = [];

        $cityChoices = \Botble\Location\Models\City::where('country_id', 166)
            ->where('status', BaseStatusEnum::PUBLISHED)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();
        $projects = $this->projectRepository->allBy(
            [],
            [],
            ['re_projects.name', 're_projects.id']
        );

        $projectChoices = [];
        foreach ($projects as $project) {
            $projectChoices[$project->id] = $project->name;
        }

        $data = [
            'categories' => $categories,
            'countries' => $countries,
            'states' => $states,
            'city' => $cityChoices,
            'projects' => $projectChoices,
        ];

        if (view()->exists(Theme::getThemeNamespace() . '::views.real-estate.member.wanted')) {
            return Theme::scope('real-estate.member.wanted', $data)->render();
        }

        return view('plugins/real-estate::member.wanted', $data);
    }


    public function getSettings(Request $request)
    {
        SeoHelper::setTitle(trans('plugins/real-estate::account.account_settings'));

        $user = auth('member')->user();

        if ($request->query('return_to') === 'wizard-contract' && $propertyId = (int) $request->query('property')) {
            session(['wizard_contract_return_property_id' => $propertyId]);
        }

        return view('plugins/real-estate::member.settings.index', compact('user'));
    }

    public function postSettings(MemberSettingRequest $request, BaseHttpResponse $response)
    {
        $data = $request->except(['email', '_token', 'signature_file', 'signature_data']);

        $signaturePayload = $request->getSignaturePayload();

        if ($signaturePayload) {
            $data['signature'] = $signaturePayload['bytes'];
            $data['signature_source'] = $signaturePayload['source'];
            $data['signature_created_at'] = now();
        }

        $this->memberRepository->createOrUpdate($data,
            ['id' => auth('member')->user()->getAuthIdentifier()]);
        /*$this->activityLogRepository->createOrUpdate(['action' => 'update_setting']);*/

        if ($propertyId = session()->pull('wizard_contract_return_property_id')) {
            $property = Property::find($propertyId);

            if ($property && $property->member_id == auth('member')->id()) {
                return $response
                    ->setNextUrl(route('public.member.properties.wizard.sign-contract', ['property' => $property->id]))
                    ->setMessage(trans('plugins/real-estate::account.update_profile_success'));
            }
        }

        return $response
            ->setNextUrl(route('member.settings'))
            ->setMessage(trans('plugins/real-estate::account.update_profile_success'));
    }

    public function getSecurity()
    {
        SeoHelper::setTitle(trans('plugins/real-estate::account.security'));

        return view('plugins/real-estate::member.settings.security');
    }

    public function postSecurity(UpdatePasswordRequest $request, BaseHttpResponse $response)
    {

        Member::where('id', auth('member')->user()->getAuthIdentifier())
            ->update(['password' => bcrypt($request->input('password'))]);
        /*$this->activityLogRepository->createOrUpdate(['action' => 'update_security']);*/
        return $response
            ->setNextUrl(route('public.member.security'))
            ->setMessage(trans('plugins/real-estate::account.update_password_success'));

    }

    //////////package management//////
    public function getPackages(Request $request)
    {
        SeoHelper::setTitle(trans('plugins/real-estate::account.packages'));

        //        Assets::addScriptsDirectly('vendor/core/plugins/real-estate/js/components.js');
        Assets::addScriptsDirectly('js/app.js');

        $this->rememberPackagePurchaseRedirect($request);

        return view('plugins/real-estate::member.settings.package');
    }

    /**
     * A caller (e.g. the property wizard's Listing Payment step) can send
     * the member here to buy credits and get sent back afterwards, by
     * appending ?redirect_to=<url>. Stashed in session rather than threaded
     * through every package-purchase request/response, since the actual
     * purchase is a multi-request round trip (AJAX list -> AJAX subscribe ->
     * full-page redirect to the bank's hosted checkout -> bank redirects
     * back to our callback) that the caller has no other way to stay part
     * of. Restricted to same-host URLs (or host-less relative ones) so this
     * can't be turned into an open redirect via a crafted query string.
     */
    protected function rememberPackagePurchaseRedirect(Request $request): void
    {
        $redirectTo = $request->query('redirect_to');

        if (!$redirectTo) {
            return;
        }

        $host = parse_url($redirectTo, PHP_URL_HOST);

        if ($host === null || $host === $request->getHost()) {
            session(['package_purchase_redirect_to' => $redirectTo]);
        }
    }

    public function ajaxGetPackages(PackageInterface $packageRepository, BaseHttpResponse $response)
    {
        $member = $this->memberRepository->findOrFail(
            auth('member')->user()->getAuthIdentifier(),
            ['packages']
        );

        $packages = $packageRepository->getModel()
            ->where('status', BaseStatusEnum::PUBLISHED)
            ->get();

        $packages = $packages->filter(function ($package) use ($member) {
            return $package->account_limit === null || $member->packages->where(
                'id',
                $package->id
            )->count() < $package->account_limit;
        });

        return $response->setData([
            'packages' => PackageResource::collection($packages),
            'account' => new MemberResource($member),
        ]);
    }

    public function ajaxGetTransactions(Request $request, TransactionInterface $transactionRepository, BaseHttpResponse $response)
    {
        $page = request()->query('page', 1);
        $transactions = $transactionRepository->advancedGet([
            'condition' => [
                'account_id' => auth('member')->user()->id,
            ],
            'paginate' => [
                'per_page' => 2,
                'current_paged' => $page,
            ],
            'order_by' => ['created_at' => 'DESC'],
            'with' => ['payment', 'user'],
        ]);

        return $response->setData(TransactionResource::collection($transactions))->toApiResponse();
    }

    public function ajaxSubscribePackage(
        Request $request,
        PackageInterface $packageRepository,
        BaseHttpResponse $response,
        TransactionInterface $transactionRepository
    ) {
        $package = $packageRepository->findOrFail($request->input('id'));
        $member = $this->memberRepository->findOrFail(auth('member')->user()->getAuthIdentifier());

        if (
            $package->account_limit && $member->packages()->where(
                'package_id',
                $package->id
            )->count() >= $package->account_limit
        ) {
            abort(403);
        }

        if (((float) $package->price) > 0) {
            return $response->setData(['next_page' => route('public.member.package.subscribe', $package->id)]);
        }

        $this->savePayment($package, null, $transactionRepository, true);

        if ($redirectTo = session()->pull('package_purchase_redirect_to')) {
            // This response is JSON (AJAX), so BaseHttpResponse never gets a
            // chance to flash success_msg via its usual redirect() path -
            // the browser navigation to $redirectTo happens purely client
            // side (window.location.href). Flash it here instead so it's
            // waiting in session by the time that next page loads.
            session()->flash(
                'success_msg',
                'Your credits have been purchased successfully. Please continue with your property listing.'
            );

            return $response
                ->setData(['next_page' => $redirectTo])
                ->setMessage(trans('plugins/real-estate::package.add_credit_success'));
        }

        return $response
            ->setData(new MemberResource($member->refresh()))
            ->setMessage(trans('plugins/real-estate::package.add_credit_success'));
    }

    protected function savePayment(Package $package, ?string $chargeId, TransactionInterface $transactionRepository, bool $force = false)
    {
        $payment = app(PaymentInterface::class)->getFirstBy(['charge_id' => $chargeId]);
        if (!$payment && !$force) {
            return false;
        }

        if (($payment && $payment->status == PaymentStatusEnum::COMPLETED) || $force) {
            $member = auth('member')->user();
            $member->credits += $package->number_of_listings;
            $member->save();

            $member->packages()->attach($package);
        }

        $transactionRepository->createOrUpdate([
            'user_id' => 0,
            'account_id' => auth('member')->user()->getAuthIdentifier(),
            'credits' => $package->number_of_listings,
            'payment_id' => $payment ? $payment->id : null,
            'user_type' => 'member',
        ]);

        return true;
    }

    public function getSubscribePackage(
        $id,
        PackageInterface $packageRepository,
        PaymentInterface $paymentRepository,
        TransactionInterface $transactionRepository
    ) {
        $package = $packageRepository->findOrFail($id);
        $total_price = $package->price;
        $voucher = false;
        if (session('discount')) {
            $package->price = $total_price - session('discount');
        }

        // A package (or a discount applied to one) can end up with no fee
        // at all - never send that to the bank gateway, just credit it.
        if (((float) $package->price) <= 0) {
            $this->savePayment($package, null, $transactionRepository, true);

            if ($redirectTo = session()->pull('package_purchase_redirect_to')) {
                session()->flash(
                    'success_msg',
                    'Your credits have been purchased successfully. Please continue with your property listing.'
                );

                return redirect($redirectTo);
            }

            return redirect()
                ->route('public.member.packages')
                ->with('status', trans('plugins/real-estate::package.add_credit_success'));
        }

        //Create Payment With Pending Status
        $member = auth('member')->user();
        $orderId = 'GEMlisting-' . date('is') . '-' . rand(1000, 9999);
        $paymentData = [
            'amount' => $package->price,
            'currency' => 'PKR',
            'user_id' => $member->id,
            'charge_id' => $orderId,
            'payment_channel' => 'credit_card',
            'order_id' => $orderId,
            'status' => PaymentStatusEnum::PENDING,
            'payment_type' => 'confirm',
            'package_id' => $package->id,
            'user_type' => 'member'
        ];

        $payment = $paymentRepository->create($paymentData);

        //BankAlfalahPaymentImplementation
        $url = config('services.bank_alfalah.url');
        $bankorderId = $orderId;

        $Key1 = config('services.bank_alfalah.key1');
        $Key2 = config('services.bank_alfalah.key2');
        $HS_ChannelId = config('services.bank_alfalah.channel_id');
        $HS_MerchantId = config('services.bank_alfalah.merchant_id');
        $HS_StoreId = config('services.bank_alfalah.store_id');
        $HS_IsRedirectionRequest = 0;
        $HS_ReturnURL = route('package.callback');
        $HS_MerchantHash = config('services.bank_alfalah.merchant_hash');
        $HS_MerchantUsername = config('services.bank_alfalah.merchant_username');
        $HS_MerchantPassword = config('services.bank_alfalah.merchant_password');
        $HS_TransactionReferenceNumber = $bankorderId;
        $TransactionTypeId = "3";
        $TransactionAmount = $package->price;

        $cipher = "aes-128-cbc";

        $mapString =
            "HS_ChannelId=$HS_ChannelId"
            . "&HS_IsRedirectionRequest=$HS_IsRedirectionRequest"
            . "&HS_MerchantId=$HS_MerchantId"
            . "&HS_StoreId=$HS_StoreId"
            . "&HS_ReturnURL=$HS_ReturnURL"
            . "&HS_MerchantHash=$HS_MerchantHash"
            . "&HS_MerchantUsername=$HS_MerchantUsername"
            . "&HS_MerchantPassword=$HS_MerchantPassword"
            . "&HS_TransactionReferenceNumber=$HS_TransactionReferenceNumber";


        $cipher_text = openssl_encrypt($mapString, $cipher, $Key1, OPENSSL_RAW_DATA, $Key2);
        $hashRequest = base64_encode($cipher_text);


        $fields = [
            "HS_ChannelId" => $HS_ChannelId,
            "HS_IsRedirectionRequest" => $HS_IsRedirectionRequest,
            "HS_MerchantId" => $HS_MerchantId,
            "HS_StoreId" => $HS_StoreId,
            "HS_ReturnURL" => $HS_ReturnURL,
            "HS_MerchantHash" => $HS_MerchantHash,
            "HS_MerchantUsername" => $HS_MerchantUsername,
            "HS_MerchantPassword" => $HS_MerchantPassword,
            "HS_TransactionReferenceNumber" => $HS_TransactionReferenceNumber,
            "HS_RequestHash" => $hashRequest
        ];

        $fields_string = http_build_query($fields);

        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $fields_string);

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

        $result = curl_exec($ch);

        $handshake = json_decode($result);

        $AuthToken = $handshake->AuthToken;

        $RequestHash1 = NULL;
        $Currency = "PKR";
        $IsBIN = 0;

        $mapStringSSo =
            "AuthToken=$AuthToken"
            . "&RequestHash=$RequestHash1"
            . "&ChannelId=$HS_ChannelId"
            . "&Currency=$Currency"
            . "&IsBIN=$IsBIN"
            . "&ReturnURL=$HS_ReturnURL"
            . "&MerchantId=$HS_MerchantId"
            . "&StoreId=$HS_StoreId"
            . "&MerchantHash=$HS_MerchantHash"
            . "&MerchantUsername=$HS_MerchantUsername"
            . "&MerchantPassword=$HS_MerchantPassword"
            . "&TransactionTypeId=3"
            . "&TransactionReferenceNumber=$HS_TransactionReferenceNumber"
            . "&TransactionAmount=$TransactionAmount";


        $cipher_text = openssl_encrypt($mapStringSSo, $cipher, $Key1, OPENSSL_RAW_DATA, $Key2);
        $hashRequest1 = base64_encode($cipher_text);

        $ssoUrl = config('services.bank_alfalah.sso_url');

        SeoHelper::setTitle(trans('plugins/real-estate::package.subscribe_package', ['name' => $package->name]));
        //return Theme::scope('real-estate.member.wanted',$data)->render();
        return view('plugins/real-estate::member.checkout', compact(
            'package',
            'voucher',
            'total_price',
            'AuthToken',
            'hashRequest1',
            'HS_ChannelId',
            'HS_ReturnURL',
            'HS_MerchantId',
            'HS_StoreId',
            'HS_MerchantHash',
            'HS_MerchantUsername',
            'HS_MerchantPassword',
            'HS_TransactionReferenceNumber',
            'TransactionAmount',
            'Currency',
            'IsBIN',
            'TransactionTypeId',
            'ssoUrl'
        ));
    }

    public function genericPackageCallback(BaseHttpResponse $response)
    {
        $member = auth('member')->user();

        if ($member) {
            return $response
                ->setNextUrl(route('public.member.package.callback', [
                    'O' => $_GET['O'],
                    'TS' => $_GET['TS'],
                ]));
        } else if (auth('account')->user()) {
            return $response
                ->setNextUrl(route('public.account.package.callback', [
                    'O' => $_GET['O'],
                    'TS' => $_GET['TS'],
                ]));
        } else {
            return $response
                ->setNextUrl(route('public.index'));
        }
    }

    public function packageCallback(
        BaseHttpResponse $response,
        PaymentInterface $paymentRepository,
        TransactionInterface $transactionRepository,
        PackageInterface $packageRepository
    ) {
        $orderId = $_GET['O'];
        $transactionStatus = $_GET['TS'];

        try {
            if ($transactionStatus == 'P') {

                //Temporarry, need to change before comminging
                $payment = $paymentRepository->getFirstBy(['charge_id' => $orderId]);
                // $payment = $paymentRepository->getLastRecord();
                $package = $packageRepository->findById($payment->package_id);

                $member = auth('member')->user();
                $member->credits += $package->number_of_listings;
                $member->save();

                $member->packages()->attach($package);

                //Update payment data
                $dataToUpdate = ['status' => PaymentStatusEnum::COMPLETED];
                $paymentRepository->getModel()->update($dataToUpdate);

                $transactionRepository->createOrUpdate([
                    'user_id' => $member->id,
                    'account_id' => auth('member')->user()->getAuthIdentifier(),
                    'credits' => $package->number_of_listings,
                    'payment_id' => $payment ? $payment->id : null,
                    'user_type' => 'member'
                ]);

                $redirectTo = session()->pull('package_purchase_redirect_to');
                $message = $redirectTo
                    ? 'Your credits have been purchased successfully. Please continue with your property listing.'
                    : 'Your payment has been received. Credits have been added to your account';

                event(new CreatedContentEvent(PACKAGE_MODULE_SCREEN_NAME, $payment, $package));

                return $response
                    ->setNextUrl($redirectTo ?: route('public.member.packages'))
                    ->setMessage($message);
            } else {
                $message = 'Something went wrong with the payment. Please try again';

                return $response
                    ->setNextUrl(route('public.member.packages'))
                    ->setError()
                    ->setMessage($message);
            }
        } catch (Exception $e) {
            $message = 'Something went wrong. Please try again';

            return $response
                ->setNextUrl(route('public.member.packages'))
                ->setError()
                ->setMessage($e->getMessage());
        }
    }

    public function packageNotify()
    {
        echo "notification rec";
    }

    public function getPackageSubscribeCallback(
        $packageId,
        Request $request,
        PackageInterface $packageRepository,
        TransactionInterface $transactionRepository,
        BaseHttpResponse $response
    ) {
        $package = $packageRepository->findOrFail($packageId);

        $this->savePayment($package, $request->input('charge_id'), $transactionRepository);

        $redirectTo = session()->pull('package_purchase_redirect_to');

        return $response
            ->setNextUrl($redirectTo ?: route('public.member.packages'))
            ->setMessage($redirectTo
                ? 'Your credits have been purchased successfully. Please continue with your property listing.'
                : trans('plugins/real-estate::package.add_credit_success'));
    }


    public function getActivityLogs(BaseHttpResponse $response)
    {
        $activities = $this->memberLogRepository->getAllLogs(auth('member')->user()->getAuthIdentifier());

        Assets::addScriptsDirectly('vendor/core/plugins/real-estate/js/components.js');
        Assets::addScriptsDirectly('js/app.js');
        return $response->setData(ActivityLogResource::collection($activities))->toApiResponse();
    }

    public function checkout($id, Request $request)
    {
        $package = Package::findOrFail($id);
        $total_price = $package->price;
        $voucher = false;
        return Theme::scope('real-estate.member.checkout', compact('package', 'total_price', 'voucher'))->render();
        // return view('checkout',compact('package','total_price','voucher'));
    }

    public function postcheckout(Request $request, MemberInterface $memberRepository)
    {
        $package = Package::findOrFail($request->id);
        $total_price = $package->price;
        $voucher = false;
        if (isset($request->voucher)) {
            // echo $request->voucher;exit;
            try {
                $voucher = auth('member')->user()->redeemCode($request->voucher);
                $member = $memberRepository->findOrFail(auth('member')->user()->getAuthIdentifier());
                $member->credits++;
                $member->save();
                $total_price = round($total_price * (1 - $voucher->data->get('discount_percent') / 100), 2);

            } catch (\Exception $ex) {
                session()->flash('error', $ex->getMessage());
            }
        }
        return Theme::scope('real-estate.member.checkout', compact('package', 'total_price', 'voucher'))->render();

        // return view('checkout',compact('package','total_price','voucher'));
    }

    public function discountPackage(Request $request, MemberInterface $memberRepository, BaseHttpResponse $response)
    {
        $package = Package::findOrFail($request->id);
        $total_price = $package->price;
        $voucher = false;
        if (isset($request->voucher)) {
            $ceck = Voucher::where('code', $request->voucher)->where('model_id', $request->id)->get();

            if (count($ceck) > 0) {
                try {

                    $voucher = auth('member')->user()->redeemCode($request->voucher);
                    // dd($voucher);exit;
                    $member = $memberRepository->findOrFail(auth('member')->user()->getAuthIdentifier());
                    $discount_price = round($total_price * ($voucher->data->get('discount_percent') / 100), 2);
                    // echo $total_price.$discount_price;exit;
                    if ($total_price == $discount_price) {
                        //echo ('public.member.packages');exit;die;
                        $member->credits++;
                        $member->save();
                        $arr = array('status' => true, 'message' => 'Discount Applied Success', 'url' => route('public.member.packages'));
                        echo json_encode($arr);
                        /* return $response
                             ->setNextUrl(route('public.member.packages'))
                             ->setMessage(trans('plugins/real-estate::package.add_credit_success'));*/
                    } else {
                        // session('discount',$discount_price);
                        session(['discount' => $discount_price, 'discount_percent' => $voucher->data->get('discount_percent')]);
                        session()->flash('success', 'Discount Applied Success');
                        $arr = array('status' => true, 'message' => 'Discount Applied Success', 'url' => route('public.member.package.subscribe', $package->id), 'data' => array('discount' => $discount_price, 'discount_percent' => $voucher->data->get('discount_percent')));
                        echo json_encode($arr);
                        /* return $response
                             ->setNextUrl(route('public.member.package.subscribe', $package->id));*/
                    }

                } catch (\Exception $ex) {
                    session()->flash('error', $ex->getMessage());
                    $arr = array('status' => false, 'message' => $ex->getMessage(), 'url' => route('public.member.package.subscribe', $package->id));
                    echo json_encode($arr);
                    /*return $response
                        ->setNextUrl(route('public.member.package.subscribe', $package->id));*/
                }
            } else {
                session()->flash('error', 'This Code is invalid for this package');
                $arr = array('status' => false, 'message' => 'This Code is invalid for this package', 'url' => route('public.member.package.subscribe', $package->id));
                echo json_encode($arr);
                /*return $response
                    ->setNextUrl(route('public.member.package.subscribe', $package->id));*/

            }
        } else {
            $arr = array('status' => false, 'message' => 'No voucher code add', 'url' => route('public.member.package.subscribe', $package->id));
            echo json_encode($arr);
            /*return $response
                ->setNextUrl(route('public.member.package.subscribe', $package->id));*/
        }
    }
    /*    ->setMessage(trans('plugins/real-estate::package.add_credit_success')*/
    // return Theme::scope('real-estate.member.checkout',compact('package','total_price','voucher'))->render();
    // return view('checkout',compact('package','total_price','voucher'));
    public function rateSave(Request $request)
    {
        // A rating is 1-5 stars; never store an empty or out-of-range one.
        $stars = (int) $request->input('rating');
        if ($stars < 1 || $stars > 5) {
            echo json_encode(['status' => false, 'message' => __('Please choose a star rating')]);

            return;
        }

        try {
            $request['user_id'] = auth('member')->user()->getAuthIdentifier();
            $rate = Rating::where('user_id', $request['user_id'])->where('agent_id', $request['agent_id'])->where('property_id', $request['property_id'])->get();
            if (count($rate) > 0) {

                $data = array('status' => false, 'message' => 'Already added!');
                echo json_encode($data);
            } else {
                $res = Rating::create($request->input());

                $data = array('status' => true, 'message' => 'Rating Added Successfully!');
                echo json_encode($data);
            }

        } catch (Exception\Exception $ex) {
            $data = array('status' => false, 'message' => $ex->getMessage());
            echo json_encode($data);
        }
    }

    public function getAgent(Request $request, AccountInterface $accountRepository)
    {
        $id = $_GET['id'];

        try {

            $account = $accountRepository->findOrFail($id);
            $account->url = $account->avatar_url;
            $response = [
                'status' => true,
                'data' => [
                    'fname' => $account->first_name,
                    'lname' => $account->last_name,
                    // Same precedence as the property page: a real uploaded photo
                    // first, else the generated initials avatar.
                    'avatar' => $account->image_path ? \Storage::url($account->image_path) : $account->avatar_url,
                ],
                'message' => 'Agent retrieved successfully!',
            ];
            return json_encode($response);

        } catch (Exception\Exception $ex) {
            $data = array('status' => false, 'message' => $ex->getMessage());
            return json_encode($data);
        }
    }

    public function getAgentFro(Request $request, AccountInterface $accountRepository)
    {
        $id = $_GET['id'];

        try {

            $account = $accountRepository->findOrFail($id);
            $account->url = $account->avatar_url;
            $res = array('status' => true, 'data' => $account, 'message' => 'Agent  Successfully!');
            echo json_encode($res);

        } catch (Exception\Exception $ex) {
            $data = array('status' => false, 'message' => $ex->getMessage());
            echo json_encode($data);
        }
    }

    /**
     * Saves the visitor's chosen area unit in their own cookie (1 year), the
     * same way the currency switcher works. It used to overwrite the global
     * 'real_estate_square_unit' setting, which changed the unit for every
     * visitor; that setting is now only the admin's default.
     */
    public function area_unit_update(Request $request)
    {
        $areaUnit = $request->input('area_unit');

        if (!is_string($areaUnit) || !array_key_exists($areaUnit, area_unit_choices())) {
            return response()->json(['status' => false, 'message' => 'Unknown area unit'], 422);
        }

        return response()
            ->json(['status' => true, 'message' => 'Area unit updated'])
            ->withCookie(cookie(AREA_UNIT_COOKIE, $areaUnit, 60 * 24 * 365));
    }

    public function postUpload(Request $request, BaseHttpResponse $response, PropertyImageValidationService $propertyImageValidationService)
    {
        if (setting('media_chunk_enabled') != '1') {
            // The wizard's per-category document slots (Media & Documents
            // step) share this same endpoint with the property-photo
            // uploader, but can legitimately be PDFs, Word docs, etc. per
            // whatever the admin configured for that document type - only
            // the photo uploader should be restricted to images here.
            // Document uploads instead rely on RvMedia::handleUpload()'s own
            // config-driven mime whitelist below (core.media.media.allowed_mime_types),
            // same as the admin role already does.
            // SCRUM-122 - Property Video (House): its own size/format check.
            if ($request->input('type') === 'video') {
                if ($videoError = \Botble\RealEstate\Services\PropertySubmissionService::videoUploadError($request)) {
                    return $response->setError()->setMessage($videoError);
                }

                $result = \Botble\RealEstate\Services\PropertySubmissionService::storeVideo($request, 'members');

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
            $result = RvMedia::handleUpload(Arr::first($request->file('file')), 0, 'members', ! $isDocument);

            if ($result['error']) {
                return $response->setError(true)->setMessage($result['message']);
            }

            return $response->setData($result['data']);
        }

        try {
            // Create the file receiver
            $receiver = new FileReceiver('file', $request, DropZoneUploadHandler::class);
            // Check if the upload is success, throw exception or return response you need
            if ($receiver->isUploaded() === false) {
                throw new UploadMissingFileException;
            }
            // Receive the file
            $save = $receiver->receive();
            // Check if the upload has finished (in chunk mode it will send smaller files)
            if ($save->isFinished()) {
                $result = RvMedia::handleUpload($save->getFile(), 0, 'accounts');

                if ($result['error'] == false) {
                    return $response->setData($result['data']);
                }

                return $response->setError(true)->setMessage($result['message']);
            }
            // We are in chunk mode, lets send the current progress
            $handler = $save->handler();
            return response()->json([
                'done' => $handler->getPercentageDone(),
                'status' => true,
            ]);
        } catch (Exception $exception) {
            return $response->setError(true)->setMessage($exception->getMessage());
        }
    }
    public function getStates(Request $request)
    {
        return State::where('country_id', $request->country_id)
            ->where('status', BaseStatusEnum::PUBLISHED)
            ->orderBy('name')
            ->get([
                'id',
                'name'
            ]);
    }
    public function getCities(Request $request)
    {
        return City::where('state_id', $request->state_id)
            ->where('status', BaseStatusEnum::PUBLISHED)
            ->orderBy('name')
            ->get([
                'id',
                'name'
            ]);
    }

    public function toggleFavouriteProperty(
        Request $request,
        $propertyId,
        FavouritePropertyInterface $favouritePropertyRepository,
        BaseHttpResponse $response
    ) {
        $userType = 'member';
        $user = auth('member')->user();

        if (!$user) {
            $user = auth('account')->user();
            $userType = 'agent';
        }

        if (!$user) {
            // Remember the heart click so it is saved right after login
            // (Listeners\ApplyPendingFavourite), and send the visitor back to
            // the page they were on.
            if ($request->boolean('is_favourite') && Property::query()->whereKey($propertyId)->exists()) {
                $request->session()->put(\Botble\RealEstate\Listeners\ApplyPendingFavourite::SESSION_KEY, (int) $propertyId);
            }

            $back = $request->headers->get('referer');

            return $response
                ->setError()
                ->setMessage('UserNotAuthenticated')
                ->setData(['login_url' => route('member.login', $back ? ['redirect' => $back] : [])]);
        }

        $userId = $user->getAuthIdentifier();

        // Get the desired state from the frontend
        $isFavourite = $request->boolean('is_favourite');

        $favouriteData = [
            'user_id' => $userId,
            'property_id' => $propertyId,
            'user_type' => $userType,
        ];

        if ($isFavourite) {
            // Mark as favourite only if it doesn't already exist
            if (!$favouritePropertyRepository->isFavourite($userId, $propertyId, $userType)) {
                $favouritePropertyRepository->create($favouriteData);
            }

            return $response->setMessage('FavouriteAdded');
        }

        // Remove favourite
        if ($favouritePropertyRepository->isFavourite($userId, $propertyId, $userType)) {
            $favouritePropertyRepository->deleteBy($favouriteData);
        }

        return $response->setMessage('FavouriteRemoved');
    }

    public function favouriteProperties(
        FavouritePropertyInterface $favouritePropertyRepository,
        BaseHttpResponse $response
    ) {
        $userType = 'member';
        $user = auth('member')->user();

        if (!$user) {
            $user = auth('account')->user();
            $userType = 'agent';
        }

        if (!$user) {
            return $response->setError()->setMessage('UserNotAuthenticated');
        }

        $userId = $user->getAuthIdentifier();

        $favouriteProperties = $favouritePropertyRepository->getFavouritePropertiesByUser(
            $userId,
            $userType
        );

        return $response->setData([
            'favourite_properties' => $favouriteProperties,
        ]);
    }
}
