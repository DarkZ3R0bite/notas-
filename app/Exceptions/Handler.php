<?php namespace App\Exceptions;

use Exception;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;

class Handler extends ExceptionHandler {

	/**
	 * A list of the exception types that should not be reported.
	 *
	 * @var array
	 */
	protected $dontReport = [
		'Symfony\Component\HttpKernel\Exception\HttpException'
	];

	/**
	 * Report or log an exception.
	 *
	 * This is a great spot to send exceptions to Sentry, Bugsnag, etc.
	 *
	 * @param  \Exception  $e
	 * @return void
	 */
	public function report(Exception $e)
	{
		$this->reportToPostHog($e);

		return parent::report($e);
	}

	/**
	 * Send a reported exception to PostHog error tracking. Never throws.
	 *
	 * @param  \Exception  $e
	 * @return void
	 */
	protected function reportToPostHog(Exception $e)
	{
		try
		{
			if ( ! $this->shouldReport($e) || ! config('services.posthog.project_token') || ! class_exists('PostHog\PostHog'))
			{
				return;
			}

			$distinctId = \Auth::check() ? (string) \Auth::user()->getAuthIdentifier() : null;

			\PostHog\PostHog::captureException($e, $distinctId, [
				'$current_url' => \Request::fullUrl(),
				'$request_method' => \Request::method(),
			]);
		}
		catch (\Exception $captureError)
		{
			// Error tracking must never break the app's own error handling.
		}
	}

	/**
	 * Render an exception into an HTTP response.
	 *
	 * @param  \Illuminate\Http\Request  $request
	 * @param  \Exception  $e
	 * @return \Illuminate\Http\Response
	 */
	public function render($request, Exception $e)
	{
		return parent::render($request, $e);
	}

}
