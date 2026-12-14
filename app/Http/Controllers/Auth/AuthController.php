<?php namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\PostHogLogger;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Auth\Registrar;
use Illuminate\Foundation\Auth\AuthenticatesAndRegistersUsers;
use Illuminate\Http\Request;

class AuthController extends Controller {

	/*
	|--------------------------------------------------------------------------
	| Registration & Login Controller
	|--------------------------------------------------------------------------
	|
	| This controller handles the registration of new users, as well as the
	| authentication of existing users. By default, this controller uses
	| a simple trait to add these behaviors. Why don't you explore it?
	|
	*/

	use AuthenticatesAndRegistersUsers {
		postRegister as traitPostRegister;
		postLogin as traitPostLogin;
	}

	/**
	 * Create a new authentication controller instance.
	 *
	 * @param  \Illuminate\Contracts\Auth\Guard  $auth
	 * @param  \Illuminate\Contracts\Auth\Registrar  $registrar
	 * @return void
	 */
	public function __construct(Guard $auth, Registrar $registrar)
	{
		$this->auth = $auth;
		$this->registrar = $registrar;

		$this->middleware('guest', ['except' => 'getLogout']);
	}

	/**
	 * Handle a registration request, then identify the new user in PostHog.
	 *
	 * @param  \Illuminate\Http\Request  $request
	 * @return \Illuminate\Http\Response
	 */
	public function postRegister(Request $request)
	{
		$response = $this->traitPostRegister($request);

		$this->identifyInPostHog();
		$this->captureInPostHog('user_signed_up');
		$this->logInPostHog('User registered');

		return $response;
	}

	/**
	 * Handle a login request, then identify the user in PostHog.
	 *
	 * @param  \Illuminate\Http\Request  $request
	 * @return \Illuminate\Http\Response
	 */
	public function postLogin(Request $request)
	{
		$response = $this->traitPostLogin($request);

		$this->identifyInPostHog();
		$this->captureInPostHog('user_logged_in');
		$this->logInPostHog('User logged in');

		return $response;
	}

	/**
	 * Log the user out, recording the event while the user is still known.
	 *
	 * @return \Illuminate\Http\Response
	 */
	public function getLogout()
	{
		$this->captureInPostHog('user_logged_out');
		$this->logInPostHog('User logged out');

		$this->auth->logout();

		return redirect(property_exists($this, 'redirectAfterLogout') ? $this->redirectAfterLogout : '/');
	}

	/**
	 * Send a purpose-written line to PostHog Logs for the signed-in user.
	 * Carries only the user's primary key, no email, name or request data.
	 *
	 * @param  string  $message
	 * @return void
	 */
	protected function logInPostHog($message)
	{
		if ( ! $this->auth->check())
		{
			return;
		}

		PostHogLogger::info($message, array('flow' => 'auth'), (string) $this->auth->user()->getKey());
	}

	/**
	 * Capture an event for the signed-in user. No-op if nobody is signed in
	 * or PostHog is absent.
	 *
	 * @param  string  $event
	 * @return void
	 */
	protected function captureInPostHog($event)
	{
		if ( ! class_exists('PostHog\PostHog') || ! $this->auth->check())
		{
			return;
		}

		try
		{
			\PostHog\PostHog::capture([
				'distinctId' => (string) $this->auth->user()->getKey(),
				'event' => $event,
			]);
		}
		catch (\Exception $e)
		{
			// Analytics must never break authentication.
		}
	}

	/**
	 * Identify the signed-in user, keyed by primary key; email and name are
	 * person properties only. No-op if nobody is signed in or PostHog is absent.
	 *
	 * @return void
	 */
	protected function identifyInPostHog()
	{
		if ( ! class_exists('PostHog\PostHog') || ! $this->auth->check())
		{
			return;
		}

		$user = $this->auth->user();

		try
		{
			\PostHog\PostHog::identify([
				'distinctId' => (string) $user->getKey(),
				'properties' => [
					'email' => $user->email,
					'name' => $user->name,
				],
			]);
		}
		catch (\Exception $e)
		{
			// Analytics must never break authentication.
		}
	}

}
