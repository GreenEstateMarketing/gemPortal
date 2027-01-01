<?php

namespace Botble\SocialLogin\Http\Controllers;

use Assets;
use Botble\RealEstate\Repositories\Interfaces\MemberInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Botble\Base\Http\Controllers\BaseController;
use Botble\Base\Http\Responses\BaseHttpResponse;
use Botble\Setting\Supports\SettingStore;
use Botble\SocialLogin\Http\Requests\SocialLoginRequest;
use Exception;
use Illuminate\Support\Str;
use Socialite;

class SocialLoginController extends BaseController
{
    /**
     * Seconds a callback outcome is kept for a replayed request.
     */
    protected const REPLAY_TTL = 120;

    /**
     * Redirect the user to the {provider} authentication page.
     *
     * Agents don't get social login at all right now - only members do,
     * regardless of the admin's per-provider settings - so anything that
     * doesn't explicitly ask for the member flow is refused here before
     * ever reaching the provider.
     *
     * @param Request $request
     * @param BaseHttpResponse $response
     * @param string $provider
     * @return mixed
     */
    public function redirectToProvider(Request $request, BaseHttpResponse $response, $provider)
    {
        if ($request->query('type') !== 'member') {
            return $response
                ->setError()
                ->setNextUrl(route('public.account.login'))
                ->setMessage(__('Social login is not available for agents.'));
        }

        session(['social_login_type' => 'member']);

        return Socialite::driver($provider)->redirect();
    }

    /**
     * Obtain the user information from {provider}.
     *
     * The web server on the live host (LiteSpeed) sometimes replays this
     * GET a second later with the same cookie and query string, and the
     * browser only ever receives the replay's response. The first run has
     * already used up the one-time session values (and on success logged
     * the member in under a new session id), so a naive replay always
     * fails. Each run's outcome is therefore remembered for a short time,
     * keyed by the provider's one-time state plus the session id the
     * request arrived with, and a replay repeats that outcome.
     *
     * @param Request $request
     * @param string $provider
     * @param BaseHttpResponse $response
     * @return BaseHttpResponse
     */
    public function handleProviderCallback(Request $request, $provider, BaseHttpResponse $response)
    {
        $replayKey = 'social_login_callback:' . sha1($provider . '|' . $request->query('state') . '|' . session()->getId());

        if ($request->query('state') && $outcome = Cache::get($replayKey)) {
            return $this->replayCallbackOutcome($outcome, $response);
        }

        $type = session()->pull('social_login_type');

        if ($type !== 'member') {
            return $response
                ->setError()
                ->setNextUrl(route('public.account.login'))
                ->setMessage(__('Social login is not available for agents.'));
        }

        try {
            /**
             * @var \Laravel\Socialite\AbstractUser $oAuth
             */
            $oAuth = Socialite::driver($provider)->user();
        } catch (Exception $ex) {
            Cache::put($replayKey, ['error' => $ex->getMessage()], self::REPLAY_TTL);

            return $response
                ->setError()
                ->setNextUrl(route('member.login'))
                ->setMessage($ex->getMessage());
        }

        if (!$oAuth->getEmail()) {
            Cache::put($replayKey, ['error' => __('Cannot login, no email provided!')], self::REPLAY_TTL);

            return $response
                ->setError()
                ->setNextUrl(route('member.login'))
                ->setMessage(__('Cannot login, no email provided!'));
        }

        $user = $this->findOrCreateSocialMember($oAuth);

        Cache::put($replayKey, ['member_id' => $user->id], self::REPLAY_TTL);

        return $this->loginMember($user, $response);
    }

    /**
     * Repeat what the first run of a replayed callback did.
     *
     * @param array $outcome
     * @param BaseHttpResponse $response
     * @return BaseHttpResponse
     */
    protected function replayCallbackOutcome(array $outcome, BaseHttpResponse $response)
    {
        if (!empty($outcome['member_id'])) {
            $user = app(MemberInterface::class)->findById($outcome['member_id']);

            if ($user) {
                return $this->loginMember($user, $response);
            }
        }

        return $response
            ->setError()
            ->setNextUrl(route('member.login'))
            ->setMessage($outcome['error'] ?? __('Cannot login, please try again.'));
    }

    /**
     * @param \Laravel\Socialite\AbstractUser $oAuth
     * @return \Botble\RealEstate\Models\Member
     */
    protected function findOrCreateSocialMember($oAuth)
    {
        $user = app(MemberInterface::class)->getFirstBy(['email' => $oAuth->getEmail()]);

        if (!$user) {
            $user = app(MemberInterface::class)->createOrUpdate([
                'full_name'      => $oAuth->getName(),
                'email'          => $oAuth->getEmail(),
                'mobile_no'      => '',
                'password'       => bcrypt(Str::random(36)),
                'email_verified' => true,
            ]);
        }

        return $user;
    }

    /**
     * @param \Botble\RealEstate\Models\Member $user
     * @param BaseHttpResponse $response
     * @return BaseHttpResponse
     */
    protected function loginMember($user, BaseHttpResponse $response)
    {
        Auth::guard('member')->login($user, true);

        return $response
            ->setNextUrl(route('member.dashboard'))
            ->setMessage(trans('core/acl::auth.login.success'));
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function getSettings()
    {
        page_title()->setTitle(trans('plugins/social-login::social-login.settings.title'));

        Assets::addScriptsDirectly('vendor/core/plugins/social-login/js/social-login.js');

        return view('plugins/social-login::settings');
    }

    /**
     * @param SocialLoginRequest $request
     * @param BaseHttpResponse $response
     * @param SettingStore $setting
     * @return BaseHttpResponse
     */
    public function postSettings(SocialLoginRequest $request, BaseHttpResponse $response, SettingStore $setting)
    {
        foreach ($request->except(['_token']) as $settingKey => $settingValue) {
            $setting->set($settingKey, $settingValue);
        }

        $setting->save();

        return $response
            ->setPreviousUrl(route('social-login.settings'))
            ->setMessage(trans('core/base::notices.update_success_message'));
    }
}
