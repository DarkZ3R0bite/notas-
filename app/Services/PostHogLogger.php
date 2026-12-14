<?php namespace App\Services;

/**
 * Dedicated logger that ships a handful of purpose-written lines to PostHog
 * Logs over OTLP/HTTP (JSON). It is NOT attached to the application's own
 * loggers: only lines emitted through this class leave the app.
 *
 * Records are buffered and sent once at shutdown (after the response has been
 * flushed to the client where possible), with a short timeout. Any failure is
 * swallowed so logging can never break or stall the app.
 */
class PostHogLogger {

	/**
	 * @var array
	 */
	protected static $records = array();

	/**
	 * @var bool
	 */
	protected static $registered = false;

	/**
	 * Emit an INFO line.
	 *
	 * @param  string  $message
	 * @param  array   $attributes  Scalar key/value pairs. No secrets or user data.
	 * @param  string|null  $distinctId  Stable user id (never an email) to link the line to a person.
	 * @return void
	 */
	public static function info($message, array $attributes = array(), $distinctId = null)
	{
		static::emit(9, 'INFO', $message, $attributes, $distinctId);
	}

	/**
	 * Emit a WARN line.
	 *
	 * @param  string  $message
	 * @param  array   $attributes
	 * @param  string|null  $distinctId
	 * @return void
	 */
	public static function warning($message, array $attributes = array(), $distinctId = null)
	{
		static::emit(13, 'WARN', $message, $attributes, $distinctId);
	}

	/**
	 * Buffer a record for delivery at shutdown.
	 */
	protected static function emit($severityNumber, $severityText, $message, array $attributes, $distinctId)
	{
		try
		{
			if ( ! config('services.posthog.project_token'))
			{
				return;
			}

			$attrs = array();

			foreach ($attributes as $key => $value)
			{
				if (is_scalar($value))
				{
					$attrs[] = static::attribute($key, $value);
				}
			}

			if ($distinctId !== null)
			{
				$attrs[] = static::attribute('posthogDistinctId', (string) $distinctId);
			}

			$micro = explode(' ', microtime());

			static::$records[] = array(
				'timeUnixNano' => $micro[1] . str_pad(substr($micro[0], 2, 6), 6, '0') . '000',
				'severityNumber' => $severityNumber,
				'severityText' => $severityText,
				'body' => array('stringValue' => (string) $message),
				'attributes' => $attrs,
			);

			if ( ! static::$registered)
			{
				static::$registered = true;
				register_shutdown_function(array(__CLASS__, 'flush'));
			}
		}
		catch (\Exception $e)
		{
			// Logging must never break the app.
		}
	}

	/**
	 * Send buffered records. Called once at shutdown.
	 *
	 * @return void
	 */
	public static function flush()
	{
		if (empty(static::$records) || ! function_exists('curl_init'))
		{
			return;
		}

		try
		{
			$token = config('services.posthog.project_token');
			$host = config('services.posthog.host');

			if ( ! $token || ! $host)
			{
				return;
			}

			$payload = array(
				'resourceLogs' => array(array(
					'resource' => array('attributes' => array(
						static::attribute('service.name', 'notas'),
					)),
					'scopeLogs' => array(array(
						'scope' => array('name' => 'notas.posthog'),
						'logRecords' => static::$records,
					)),
				)),
			);

			static::$records = array();

			// Let the client finish receiving the response before we send.
			if (function_exists('fastcgi_finish_request'))
			{
				fastcgi_finish_request();
			}

			$ch = curl_init(rtrim($host, '/') . '/i/v1/logs');
			curl_setopt_array($ch, array(
				CURLOPT_POST => true,
				CURLOPT_POSTFIELDS => json_encode($payload),
				CURLOPT_HTTPHEADER => array(
					'Content-Type: application/json',
					'Authorization: Bearer ' . $token,
				),
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_CONNECTTIMEOUT => 1,
				CURLOPT_TIMEOUT => 2,
			));
			curl_exec($ch);
			curl_close($ch);
		}
		catch (\Exception $e)
		{
			// Logging must never break the app.
		}
	}

	/**
	 * Build an OTLP key/value attribute.
	 */
	protected static function attribute($key, $value)
	{
		if (is_bool($value))
		{
			$typed = array('boolValue' => $value);
		}
		elseif (is_int($value))
		{
			$typed = array('intValue' => (string) $value);
		}
		elseif (is_float($value))
		{
			$typed = array('doubleValue' => $value);
		}
		else
		{
			$typed = array('stringValue' => (string) $value);
		}

		return array('key' => (string) $key, 'value' => $typed);
	}

}
