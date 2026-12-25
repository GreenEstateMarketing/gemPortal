<?php

namespace Botble\RealEstate\Http\Controllers;

use Botble\Base\Events\CreatedContentEvent;
use Botble\Base\Events\DeletedContentEvent;
use Botble\Base\Events\UpdatedContentEvent;
use Botble\Base\Forms\FormBuilder;
use Botble\Base\Http\Controllers\BaseController;
use Botble\Base\Http\Responses\BaseHttpResponse;
use EmailHandler;
use Botble\Base\Traits\HasDeleteManyItemsTrait;
use Botble\RealEstate\Forms\AccountForm;
use Botble\RealEstate\Http\Requests\AccountCreateRequest;
use Botble\RealEstate\Http\Requests\AccountEditRequest;
use Botble\RealEstate\Http\Resources\AccountResource;
use Botble\RealEstate\Models\Account;
use Botble\RealEstate\Repositories\Interfaces\AccountInterface;
use Botble\RealEstate\Tables\AccountTable;
use Exception;
use Illuminate\Http\Request;
use DB;
use Log;
use Carbon\Carbon;

class AccountController extends BaseController
{
    use HasDeleteManyItemsTrait;

    /**
     * @var AccountInterface
     */
    protected $accountRepository;

    /**
     * @param AccountInterface $accountRepository
     */
    public function __construct(AccountInterface $accountRepository)
    {
        $this->accountRepository = $accountRepository;
    }

    /**
     * @param AccountTable $dataTable
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     * @throws \Throwable
     */
    public function index(AccountTable $dataTable)
    {
        page_title()->setTitle(trans('plugins/real-estate::account.name'));

        return $dataTable->renderTable();
    }

    /**
     * @param FormBuilder $formBuilder
     * @return string
     */
    public function create(FormBuilder $formBuilder)
    {
        page_title()->setTitle(trans('plugins/real-estate::account.create'));

        return $formBuilder
            ->create(AccountForm::class)
            ->remove('is_change_password')
            ->renderForm();
    }

    /**
     * @param AccountCreateRequest $request
     * @param BaseHttpResponse $response
     * @return BaseHttpResponse
     */
    public function store(AccountCreateRequest $request, BaseHttpResponse $response)
{
    $pass = $request->input('password');

    $request->merge([
        'password' => bcrypt($pass),
        'confirmed_at' => Carbon::now()->format('Y-m-d H:i:s')
    ]);

    $ap = null;

    if ($request['agent_area'] != "") {
        try {
            $data = json_decode($request['agent_area']) ?: [];

            foreach ($data as $item) {
                if (count($item) < 3) {
                    throw new Exception('A coverage area ring must have at least 3 points.');
                }
            }

            $total_ar = count($data);
            $i = 0;

            if ($total_ar == 1)
                $po = 'POLYGON((';
            else
                $kp = 'MultiPolygon((';

            $mo = '';
            $first = '';

            foreach ($data as $k => $item) {

                $mo .= '(';
                $rp = '';
                $total = count($item);
                $q = 0;

                foreach ($item as $w => $kk) {

                    // FIXED: Store as longitude latitude
                    $first = $item[0]->lng . ' ' . $item[0]->lat;

                    if ($total_ar == 1) {
                        // FIXED
                        $po .= $kk->lng . ' ' . $kk->lat;
                        $po .= ',';
                        $i++;
                    } else {
                        // FIXED
                        $rp .= $kk->lng . ' ' . $kk->lat;
                        $rp .= ',';
                        $q++;
                    }
                }

                $rp .= $first;

                $mo .= rtrim($rp, ',');
                $mo .= '),';
            }

            if ($total_ar == 1) {

                $po .= $first;

                // Explicit axis-order avoids MySQL 8's default lat-first axis
                // interpretation for SRID 4326, which silently swapped the
                // lng/lat this code writes as text (see AccountController's
                // store()/update() for the counterpart write, and the
                // corresponding property-side ST_Contains query in
                // PropertyWizardController).
                $ap = "ST_GeomFromText('" . rtrim($po, ',') . "))',4326,'axis-order=long-lat')";

            } else {

                $kp .= rtrim($mo, ',');

                // Explicit axis-order avoids MySQL 8's default lat-first axis
                // interpretation for SRID 4326, which silently swapped the
                // lng/lat this code writes as text (see AccountController's
                // store()/update() for the counterpart write, and the
                // corresponding property-side ST_Contains query in
                // PropertyWizardController).
                $ap = "ST_GeomFromText('" . rtrim($kp, ',') . "))',4326,'axis-order=long-lat')";
            }
        } catch (\Throwable $exception) {
            Log::error($exception);

            return $response
                ->setError()
                ->setMessage('We could not save the coverage area you drew. Please redraw it and try again.');
        }
    }

    $request['city_area_id'] = implode(',', $request['city_area_id']);

    $account = Account::create($request->except('agent_area'));

    if ($ap) {
        try {
            $account->agent_area = \DB::raw($ap);
            $account->save();
        } catch (\Throwable $exception) {
            Log::error($exception);
            $account->delete();

            return $response
                ->setError()
                ->setMessage('We could not save the coverage area you drew. Please redraw it and try again.');
        }
    }

    $account->confirmed_at = Carbon::now()->format('Y-m-d H:i:s');
    $account->save();

    $account->spokenLanguages()->sync($request->input('languages', []));
    $account->specialties()->sync($request->input('specialties', []));

    event(new CreatedContentEvent(ACCOUNT_MODULE_SCREEN_NAME, $request, $account));

    EmailHandler::setModule(ACCOUNT_MODULE_SCREEN_NAME)
        ->addVariables([
            'account_name' => 'Account Name',
            'username' => 'Username',
            'password' => 'Password',
            'phone' => 'Phone',
            'login_url' => 'Login'
        ])
        ->setVariableValues([
            'account_name' => $account->first_name . ' ' . $account->last_name,
            'username' => $account->username,
            'password' => $pass,
            'phone' => $account->phone,
            'login_url' => route('public.account.login'),
        ])
        ->sendUsingTemplate('accountcreated', $account->email, [], false, 'plugins', 'Agent Account Created');

    return $response
        ->setPreviousUrl(route('account.index'))
        ->setNextUrl(route('account.edit', $account->id))
        ->setMessage(trans('core/base::notices.create_success_message'));
}

    /**
     * @param $id
     * @param FormBuilder $formBuilder
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View|string
     */
    public function edit($id, FormBuilder $formBuilder)
    {
        $account = $this->accountRepository->findOrFail($id);
        $name = $this->accountRepository->getPolygon($id);
        page_title()->setTitle(trans('plugins/real-estate::account.edit', ['name' => $account->getFullName()]));
        $account->password = null;
        $account->coordinate = $name;
        return $formBuilder
            ->create(AccountForm::class, ['model' => $account])
            ->renderForm();

    }

    /**
     * @param $id
     * @param AccountEditRequest $request
     * @param BaseHttpResponse $response
     * @return BaseHttpResponse
     */
    public function update($id, AccountEditRequest $request, BaseHttpResponse $response)
{
    $agent_area = json_decode($request->input('agent_area')) ?: [];
    $agent_area_edit = json_decode($request->input('agent_area_edit')) ?: [];

    $geom = null;

    if (count($agent_area) > 0) {
        try {
            foreach ($agent_area as $polygon) {
                if (count($polygon) < 3) {
                    throw new Exception('A coverage area ring must have at least 3 points.');
                }
            }

            $isMulti = count($agent_area) > 1;
            $wkt = $isMulti ? 'MULTIPOLYGON(' : 'POLYGON(';

            $polygons = [];

            foreach ($agent_area as $polygon) {

                $coordinates = [];

                foreach ($polygon as $point) {
                    // IMPORTANT:
                    // Store as LONGITUDE LATITUDE
                    $coordinates[] = $point->lng . ' ' . $point->lat;
                }

                // Close polygon if needed
                if ($coordinates[0] !== end($coordinates)) {
                    $coordinates[] = $coordinates[0];
                }

                $ring = '(' . implode(',', $coordinates) . ')';

                if ($isMulti) {
                    $polygons[] = '(' . $ring . ')';
                } else {
                    $polygons[] = $ring;
                }
            }

            $wkt .= implode(',', $polygons) . ')';

            // Explicit axis-order avoids MySQL 8's default lat-first axis
            // interpretation for SRID 4326 (see the store() method above).
            $geom = DB::raw("ST_GeomFromText('{$wkt}',4326,'axis-order=long-lat')");
        } catch (\Throwable $exception) {
            Log::error($exception);

            return $response
                ->setError()
                ->setMessage('We could not save the coverage area you drew. Please redraw it and try again.');
        }
    }

    $account = Account::findOrFail($id);

    $request['city_area_id'] = implode(',', $request['city_area_id']);

    $account->update($request->except('agent_area', 'password'));

    if ($geom) {
        try {
            $account->agent_area = $geom;
            $account->save();
        } catch (\Throwable $exception) {
            Log::error($exception);

            return $response
                ->setError()
                ->setMessage('We could not save the coverage area you drew. Please redraw it and try again.');
        }
    } elseif (count($agent_area_edit) == 0) {
        $account->agent_area = null;
        $account->save();
    }

    if ($request->input('is_change_password') == 1) {
        $account->password = bcrypt($request->input('password'));
        $account->save();
    }

    $account->spokenLanguages()->sync($request->input('languages', []));
    $account->specialties()->sync($request->input('specialties', []));

    event(new UpdatedContentEvent(ACCOUNT_MODULE_SCREEN_NAME, $request, $account));

    return $response
        ->setPreviousUrl(route('account.index'))
        ->setMessage(trans('core/base::notices.update_success_message'));
}

    /**
     * @param Request $request
     * @param $id
     * @param BaseHttpResponse $response
     * @return BaseHttpResponse
     */
    public function destroy(Request $request, $id, BaseHttpResponse $response)
    {
        try {
            $account = $this->accountRepository->findOrFail($id);
            $this->accountRepository->delete($account);
            event(new DeletedContentEvent(ACCOUNT_MODULE_SCREEN_NAME, $request, $account));

            return $response->setMessage(trans('core/base::notices.delete_success_message'));
        } catch (Exception $exception) {
            return $response
                ->setError()
                ->setMessage(trans('core/base::notices.cannot_delete'));
        }
    }

    /**
     * @param Request $request
     * @param BaseHttpResponse $response
     * @return BaseHttpResponse
     * @throws Exception
     */
    public function deletes(Request $request, BaseHttpResponse $response)
    {
        return $this->executeDeleteItems($request, $response, $this->accountRepository, ACCOUNT_MODULE_SCREEN_NAME);
    }

    /**
     * @param Request $request
     * @param BaseHttpResponse $response
     */
    public function getList(Request $request, BaseHttpResponse $response)
    {
        $keyword = $request->input('q');

        if (!$keyword) {
            return $response->setData([]);
        }

        $data = $this->accountRepository->getModel()
            ->where('re_accounts.first_name', 'LIKE', '%' . $keyword . '%')
            ->orWhere('re_accounts.last_name', 'LIKE', '%' . $keyword . '%')
            ->select(['re_accounts.id', 're_accounts.first_name', 're_accounts.last_name'])
            ->take(10)
            ->get();

        return $response->setData(AccountResource::collection($data));
    }
    /**
     * Outline of a named place for the agent form's coverage-area map
     * (narrowest first: city area, city, state, country). See LocationBoundary.
     */
    public function locationBoundary(Request $request, BaseHttpResponse $response)
    {
        $parts = [];
        foreach (['area', 'city', 'state', 'country'] as $key) {
            $value = $request->input($key);
            $parts[] = is_string($value) ? mb_substr($value, 0, 120) : null;
        }

        // The city is the narrowest part when no city area is given.
        $isCity = $parts[0] === null && $parts[1] !== null;

        return $response->setData(\Botble\RealEstate\Supports\LocationBoundary::find($parts, $isCity));
    }

    public function getAgentInAreas(Request $request)
    {
        $data = json_decode($request['agent_area']);
        //  dd($request['agent_area']);exit;die;
        $i = 0;
        if ($request['agent_area'] != "") {
            $total_ar = count($data);
            // echo $total_ar;exit;
            if ($total_ar == 1)
                $po = 'POLYGON((';
            else
                $kp = 'MultiPolygon((';
            //'MultiPolygon(((0 0,0 3,3 3,3 0,0 0),(1 1,1 2,2 2,2 1,1 1)))';
            //MultiPolygon(('(33.636439241201 70.973612444285,33.723290719941 71.62180580366,33.636439241201 70.973612444285),(33.7735330363 72.28098549116,35.225962172694 73.277578568501,34.951777200511 74.716787552876,34.721834185944 74.041128373189,33.7735330363 72.28098549116)))',4326)
            $ap = 'ST_GeomFromText(';
            $mo = '';
            $first = '';
            foreach ($data as $k => $item) {
                $mo .= '(';
                $rp = '';
                $total = count($item);
                $q = 0;
                foreach ($item as $w => $kk) {
                    $first = $item[0]->lat . ' ' . $item[0]->lng;
                    if ($total_ar == 1) {
                        if ($i == $total - 1) {
                            /* echo $i; echo  't '.($total-1);
                             echo '<br>';*/
                            // $po .= $item[0]->lat . ' ' . $item[0]->lng; //first as last
                            $po .= $kk->lat . ' ' . $kk->lng;
                        } else
                            $po .= $kk->lat . ' ' . $kk->lng;
                        $po .= ',';
                        $i++;
                    } else {
                        if ($q == $total - 1) {
                            /* echo $i; echo  't '.($total-1);
                             echo '<br>';*/
                            $rp .= $kk->lat . ' ' . $kk->lng;
                            //$rp .= $item[0]->lat . ' ' . $item[0]->lng; //first as last
                            // $po.=$kk->lat.' '.$kk->lng;
                        } else
                            $rp .= $kk->lat . ' ' . $kk->lng;
                        $rp .= ',';
                        $q++;
                    }

                }
                //    echo $po;
                $rp .= $first;

                $mo .= rtrim($rp, ',');
                $mo .= '),';

            }
            if ($total_ar == 1) {
                $po .= $first;
                $ap .= "'";
                $ap .= rtrim($po, ',');
                $ap .= '))';
                // Explicit axis-order avoids MySQL 8's default lat-first axis
            // interpretation for SRID 4326, which silently swapped the
            // lng/lat this code writes as text (see AccountController's
            // store()/update() for the counterpart write, and the
            // corresponding property-side ST_Contains query in
            // PropertyWizardController).
            $ap .= "',4326,'axis-order=long-lat')";
            } else {
                /*$kp .= "'";

                $kp .= '))';
                $kp.="',4326)";
                //*/
                $kp .= rtrim($mo, ',');
                $ap .= "'";
                $ap .= rtrim($kp, ',');
                $ap .= '))';
                // Explicit axis-order avoids MySQL 8's default lat-first axis
            // interpretation for SRID 4326, which silently swapped the
            // lng/lat this code writes as text (see AccountController's
            // store()/update() for the counterpart write, and the
            // corresponding property-side ST_Contains query in
            // PropertyWizardController).
            $ap .= "',4326,'axis-order=long-lat')";

            }
            //DB::raw('ST_GeomFromText(agent_area) as agent_area')
            $res = Account::select(DB::raw('ST_AsGeoJson(agent_area) as agent_area'), 'id', 'first_name', 'last_name', 'email', 'phone')->whereRaw("ST_CONTAINS(" . $ap . ",agent_area)")->get();
            foreach ($res as $k => $val) {
                $res[$k]->avatar_url = $val->getAvatarUrlAttribute();
            }

            echo json_encode($res);
        }
    }
}
