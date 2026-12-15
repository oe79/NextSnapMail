<?php

namespace SnappyMail\HTTP\Request;

use SnappyMail\HTTP\Response;

class CURL extends \SnappyMail\HTTP\Request
{
	public bool $publicImageOnly = false;
	public array $publicImageExcludedHosts = [];
	public array $publicImageExcludedAddresses = [];

	private const DNS_HOST = '/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?\z/';

	// Use a single checked IPv4 address, bound to the original TLS hostname.
	private function publicImageTarget(string $url) : array
	{
		$parts = \parse_url($url);
		$scheme = \strtolower($parts['scheme'] ?? '');
		$host = \strtolower($parts['host'] ?? '');
		$port = self::getSchemePort($scheme);
		if (!$port || ($parts['port'] ?? $port) !== $port
		 || isset($parts['user']) || isset($parts['pass'])
		 || \preg_match('/[[:cntrl:]\\\\]/', $url)
		 || !\preg_match(self::DNS_HOST, $host)) {
			throw new \InvalidArgumentException('Unsupported image URL');
		}
		$excluded = $this->publicImageExcludedAddresses;
		foreach ($this->publicImageExcludedHosts as $ownHost) {
			if (!\is_string($ownHost)) {
				continue;
			}
			$ownHost = \rtrim(\strtolower(\parse_url('https://' . $ownHost, PHP_URL_HOST) ?: ''), '.');
			if ($host === $ownHost) {
				throw new \InvalidArgumentException('Image host is this Nextcloud server');
			}
			if (\filter_var($ownHost, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
				$excluded[] = $ownHost;
			} elseif (\preg_match(self::DNS_HOST, $ownHost)) {
				$excluded = \array_merge($excluded, \gethostbynamel($ownHost . '.') ?: []);
			}
		}
		foreach (\gethostbynamel($host . '.') ?: [] as $address) {
			if (!\in_array($address, $excluded, true)
			 && \filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
			 && !\preg_match('/\A(?:100\.(?:6[4-9]|[7-9][0-9]|1[01][0-9]|12[0-7])\.|192\.0\.(?:0|2)\.|192\.88\.99\.|198\.(?:18|19)\.|198\.51\.100\.|203\.0\.113\.|(?:22[4-9]|23[0-9])\.)/', $address)) {
				return ["{$host}:{$port}:{$address}"];
			}
		}
		throw new \RuntimeException('Image host has no public IPv4 address');
	}

	private
		$response_headers = array(),
		$response_body = '';

	public function supportsSSL() : bool
	{
		$v = \curl_version();
		if (\is_array($v)) {
			return \in_array('https', $v['protocols']);
		}
		return \is_string($v) ? !!\preg_match('/OpenSSL/i', $v) : false;
	}

	protected function __doRequest(string &$method, string &$request_url, &$body, array $extra_headers) : Response
	{
		$resolve = $this->publicImageOnly ? $this->publicImageTarget($request_url) : [];
		$c = \curl_init();
		if (false === $c) {
			throw new \RuntimeException("Could not initialize CURL for URL '{$request_url}'");
		}

		$cv = \curl_version();
		// php.net/curl_setopt
		\curl_setopt_array($c, array(
			CURLOPT_USERAGENT      => $this->user_agent,
			CURLOPT_CONNECTTIMEOUT => $this->timeout,
			CURLOPT_TIMEOUT        => $this->timeout,
			CURLOPT_URL            => $request_url,
			CURLOPT_HEADERFUNCTION => array($this, 'fetchHeader'),
			CURLOPT_WRITEFUNCTION  => array($this, \is_resource($this->stream) ? 'streamData' : 'fetchData'),
			CURLOPT_SSL_VERIFYPEER => ($this->verify_peer || $this->ca_bundle),
//			CURLOPT_SSL_VERIFYHOST => $this->verify_peer ? 2 : 0,
//			CURLOPT_FOLLOWLOCATION => false,       // follow redirects
//			CURLOPT_MAXREDIRS      => 0,           // stop after 0 redirects
		));
//		\curl_setopt($c, CURLOPT_ENCODING , 'gzip');
		if (\defined('CURLOPT_NOSIGNAL')) {
			\curl_setopt($c, CURLOPT_NOSIGNAL, true);
		}
		if ($this->ca_bundle) {
			\curl_setopt($c, CURLOPT_CAINFO, $this->ca_bundle);
		}
		if ($extra_headers) {
			\curl_setopt($c, CURLOPT_HTTPHEADER, $extra_headers);
		}
		if ($this->auth['user'] && $this->auth['type']) {
			if ($this->auth['type'] & self::AUTH_BEARER ) {
				\curl_setopt($c, CURLOPT_HTTPAUTH, CURLAUTH_BEARER);
				\curl_setopt($c, CURLOPT_XOAUTH2_BEARER, $this->auth['pass']);
			} else {
				$auth = 0;
				if ($this->auth['type'] & self::AUTH_BASIC) {
					$auth |= CURLAUTH_BASIC;
				}
				if ($this->auth['type'] & self::AUTH_DIGEST) {
					$auth |= CURLAUTH_DIGEST;
				}
				\curl_setopt($c, CURLOPT_HTTPAUTH, $auth);
				\curl_setopt($c, CURLOPT_USERPWD,  $this->auth['user'] . ':' . $this->auth['pass']);
			}
		}
		if ($this->proxy) {
			\curl_setopt($c, CURLOPT_PROXY, $this->proxy);
			if ($this->proxy_auth) {
				\curl_setopt($c, CURLOPT_PROXYUSERPWD, $this->proxy_auth);
			}
		}
		if ($resolve && !\curl_setopt_array($c, [
			CURLOPT_RESOLVE => $resolve,
			CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
			CURLOPT_PROXY => '',
			CURLOPT_FOLLOWLOCATION => false,
			(\defined('CURLOPT_PROTOCOLS_STR') ? CURLOPT_PROTOCOLS_STR : CURLOPT_PROTOCOLS) =>
				\defined('CURLOPT_PROTOCOLS_STR') ? 'http,https' : CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2
		])) {
			throw new \RuntimeException('Could not apply image proxy restrictions');
		}
		if ('HEAD' === $method) {
			\curl_setopt($c, CURLOPT_NOBODY, true);
		} else if ('GET' !== $method) {
			if ('POST' === $method) {
				\curl_setopt($c, CURLOPT_POST, true);
			} else {
				\curl_setopt($c, CURLOPT_CUSTOMREQUEST, $method);
			}
			if (!\is_null($body)) {
				\curl_setopt($c, CURLOPT_POSTFIELDS, $body);
			}
		}

		$success = \curl_exec($c);

		try {
			$code = \curl_getinfo($c, CURLINFO_RESPONSE_CODE);
			if (!$code || ($this->publicImageOnly && false === $success)) {
				throw new \RuntimeException("Error " . \curl_errno($c) . ": " . \curl_error($c) . " for {$request_url}");
			}
			return new Response($request_url, $code, $this->response_headers, $this->response_body);
		} finally {
			if (\PHP_VERSION_ID < 80500) {
				\curl_close($c);
			}
			$this->response_headers = array();
			$this->response_body = '';
		}
	}

	protected function fetchHeader($ch, $header)
	{
		static $headers = [];
		if (!\strlen(\rtrim($header))) {
			$this->response_headers = $headers;
			$headers = [];
		} else {
			$headers[] = \rtrim($header);
		}
		return \strlen($header);
	}

	protected function fetchData($ch, $data)
	{
		if ($this->max_response_kb) {
			$data = \substr($data, 0, \min(\strlen($data), ($this->max_response_kb*1024) - \strlen($this->response_body)));
		}
		$this->response_body .= $data;
		return \strlen($data);
	}

	protected function streamData($ch, $data)
	{
		if ($this->publicImageOnly && \ftell($this->stream) + \strlen($data) > $this->max_response_kb * 1024) {
			return 0;
		}
		return \fwrite($this->stream, $data);
	}

}
