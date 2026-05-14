<?php

namespace TylerAustin\WebsiteVerificationEnhancement\Service\Connection;

class RiskChecker extends \XF\Service\AbstractService
{
	protected static array $lookupCache = [];

	public function isBlockedCurrentRequest(?string &$type = null, &$lookupData = null): bool
	{
		$ip = $this->resolveClientIp();
		if (!$ip)
		{
			$type = null;
			$lookupData = null;
			return false;
		}

		return $this->isBlockedIp($ip, $type, $lookupData);
	}

	public function isBlockedIp(string $ip, ?string &$type = null, &$lookupData = null): bool
	{
		$type = null;
		$lookupData = null;

		$options = $this->app->options();
		if (!$options->ta_wve_blockRiskyConnections)
		{
			return false;
		}

		$types = (array)$options->ta_wve_blockConnectionTypes;
		if (!$types)
		{
			return false;
		}

		if (!filter_var($ip, FILTER_VALIDATE_IP))
		{
			return false;
		}

		// Skip local/private ranges to avoid false positives in dev/staging setups.
		if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))
		{
			return false;
		}

		$lookupData = $this->lookupIp($ip);
		if (!$lookupData)
		{
			return false;
		}

		$mapping = [
			'vpn' => ['is_vpn', 'vpn', 'security.vpn'],
			'proxy' => ['is_proxy', 'proxy', 'security.proxy'],
			'tor' => ['is_tor', 'tor', 'security.tor'],
			'datacenter' => ['is_datacenter', 'datacenter', 'hosting', 'security.hosting']
		];

		foreach ($mapping as $checkType => $fields)
		{
			if (!$this->isTypeEnabled($types, $checkType))
			{
				continue;
			}

			foreach ($fields as $field)
			{
				if ($this->isTruthyField($lookupData, $field))
				{
					$type = $checkType;
					return true;
				}
			}
		}

		return false;
	}

	public function resolveClientIp(): ?string
	{
		$server = $_SERVER;
		$publicIp = null;
		$fallbackIp = null;

		$considerIp = function(?string $ip) use (&$publicIp, &$fallbackIp): void
		{
			if (!$ip)
			{
				return;
			}

			if ($publicIp === null && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))
			{
				$publicIp = $ip;
				return;
			}

			if ($fallbackIp === null)
			{
				$fallbackIp = $ip;
			}
		};

		// Prefer explicit proxy headers commonly set by Cloudflare/CDNs.
		foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP', 'HTTP_X_CLIENT_IP', 'HTTP_CLIENT_IP'] as $header)
		{
			$considerIp($this->extractValidIpFromHeader($server[$header] ?? null));
		}

		// RFC 7239 Forwarded: for=203.0.113.43;proto=https;by=...
		$forwarded = (string)($server['HTTP_FORWARDED'] ?? '');
		if ($forwarded !== '')
		{
			foreach (explode(',', $forwarded) as $forwardedPart)
			{
				if (preg_match('/for=([^;]+)/i', $forwardedPart, $match))
				{
					$considerIp($this->extractValidIpFromHeader($match[1]));
				}
			}
		}

		// XFF may contain a list: client, proxy1, proxy2...
		$xff = (string)($server['HTTP_X_FORWARDED_FOR'] ?? '');
		if ($xff !== '')
		{
			foreach (explode(',', $xff) as $part)
			{
				$considerIp($this->extractValidIpFromHeader($part));
			}
		}

		$xForwarded = (string)($server['HTTP_X_FORWARDED'] ?? '');
		if ($xForwarded !== '')
		{
			foreach (explode(',', $xForwarded) as $part)
			{
				$considerIp($this->extractValidIpFromHeader($part));
			}
		}

		$considerIp($this->extractValidIpFromHeader($server['HTTP_X_REAL_IP'] ?? null));

		$requestIp = null;
		try
		{
			$requestIp = $this->app->request()->getIp();
		}
		catch (\Throwable $e)
		{
		}

		$considerIp($this->extractValidIpFromHeader($requestIp));
		$considerIp($this->extractValidIpFromHeader($server['REMOTE_ADDR'] ?? null));

		return $publicIp ?? $fallbackIp;
	}

	protected function lookupIp(string $ip): ?array
	{
		if (array_key_exists($ip, self::$lookupCache))
		{
			return self::$lookupCache[$ip];
		}

		$options = $this->app->options();
		$urlTemplate = trim((string)$options->ta_wve_connectionApiUrl);
		if ($urlTemplate === '')
		{
			self::$lookupCache[$ip] = null;
			return null;
		}

		$timeout = max(1, min(15, (int)$options->ta_wve_connectionApiTimeout));
		$url = $this->buildLookupUrl($urlTemplate, $ip);

		try
		{
			$client = $this->app->http()->client([
				'timeout' => $timeout,
				'connect_timeout' => $timeout
			]);
			$response = $client->request('GET', $url);
			if ($response->getStatusCode() >= 400)
			{
				self::$lookupCache[$ip] = null;
				return null;
			}

			$decoded = json_decode((string)$response->getBody(), true);
			if (!is_array($decoded))
			{
				self::$lookupCache[$ip] = null;
				return null;
			}

			self::$lookupCache[$ip] = $decoded;
			return $decoded;
		}
		catch (\Throwable $e)
		{
			self::$lookupCache[$ip] = null;
			return null;
		}
	}

	protected function buildLookupUrl(string $urlTemplate, string $ip): string
	{
		if (strpos($urlTemplate, '{ip}') !== false)
		{
			return str_replace('{ip}', rawurlencode($ip), $urlTemplate);
		}

		// Query-string based endpoints are assumed to be complete URLs.
		if (strpos($urlTemplate, '?') !== false)
		{
			return $urlTemplate;
		}

		return rtrim($urlTemplate, '/') . '/' . rawurlencode($ip);
	}

	protected function isTypeEnabled(array $types, string $checkType): bool
	{
		if (array_key_exists($checkType, $types))
		{
			return (bool)$types[$checkType];
		}

		foreach ($types as $value)
		{
			if ((string)$value === $checkType)
			{
				return true;
			}
		}

		return false;
	}

	protected function isTruthyField(array $data, string $path): bool
	{
		$value = $this->getValueByPath($data, $path);
		if (is_bool($value))
		{
			return $value;
		}
		if (is_int($value) || is_float($value))
		{
			return $value > 0;
		}
		if (is_string($value))
		{
			$normalized = strtolower(trim($value));
			return in_array($normalized, ['1', 'true', 'yes', 'on'], true);
		}

		return false;
	}

	protected function getValueByPath(array $data, string $path)
	{
		if (array_key_exists($path, $data))
		{
			return $data[$path];
		}

		$segments = explode('.', $path);
		$current = $data;
		foreach ($segments as $segment)
		{
			if (!is_array($current) || !array_key_exists($segment, $current))
			{
				return null;
			}
			$current = $current[$segment];
		}

		return $current;
	}

	protected function extractValidIpFromHeader($value): ?string
	{
		if (!is_scalar($value))
		{
			return null;
		}

		$value = trim((string)$value);
		if ($value === '')
		{
			return null;
		}

		$value = trim($value, "\"'");

		// RFC7239 style token such as "for=1.2.3.4" or "for=\"[2001:db8::1]:4711\""
		if (stripos($value, 'for=') === 0)
		{
			$value = trim(substr($value, 4), "\"'");
		}

		// Bracketed IPv6 with optional port: [2001:db8::1]:4711
		if (preg_match('/^\[([a-f0-9:]+)\](?::\d+)?$/i', $value, $match))
		{
			$value = $match[1];
		}
		// IPv4 with optional port: 203.0.113.5:53281
		else if (preg_match('/^(\d{1,3}(?:\.\d{1,3}){3})(?::\d+)?$/', $value, $match))
		{
			$value = $match[1];
		}

		if (filter_var($value, FILTER_VALIDATE_IP))
		{
			return $value;
		}

		return null;
	}
}
