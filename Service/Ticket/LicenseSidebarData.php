<?php

namespace TylerAustin\WebsiteVerificationEnhancement\Service\Ticket;

use TylerAustin\WebsiteVerificationEnhancement\Util\AddOnGuard;
use XF\Mvc\Entity\Entity;

class LicenseSidebarData extends \XF\Service\AbstractService
{
	protected const RM_ID_COLUMNS = [
		'license_id',
		'id'
	];

	protected const RM_USER_COLUMNS = [
		'user_id',
		'buyer_user_id',
		'licensee_user_id',
		'purchase_user_id',
		'owner_user_id'
	];

	protected const RM_DOMAIN_COLUMNS = [
		'siteurl',
		'site_url',
		'domain',
		'license_domain',
		'url'
	];

	protected const RM_KEY_COLUMNS = [
		'license_key',
		'licence_key',
		'serial_key',
		'license_token',
		'validation_token',
		'key'
	];

	protected const RM_STATUS_COLUMNS = [
		'license_status',
		'status',
		'state',
		'is_active',
		'active',
		'is_valid',
		'valid'
	];

	protected const RM_PURCHASE_DATE_COLUMNS = [
		'purchase_date',
		'purchased_date',
		'date_purchased',
		'start_date',
		'create_date'
	];

	protected const RM_EXPIRY_DATE_COLUMNS = [
		'expiry_date',
		'expire_date',
		'expires_date',
		'expires_on',
		'end_date',
		'expiration_date',
		'valid_until'
	];

	protected const RM_RENEWAL_DATE_COLUMNS = [
		'renewal_date',
		'renew_date',
		'next_renewal_date',
		'next_renewal'
	];

	protected const RM_ORDER_COLUMNS = [
		'purchase_date',
		'purchased_date',
		'renewal_date',
		'expiry_date',
		'last_update',
		'create_date',
		'license_id'
	];

	public function getForUser(?\XF\Entity\User $user): ?array
	{
		if (!AddOnGuard::isActive($this->app, 'OzzModz/WebsiteVerification'))
		{
			return null;
		}

		if (!$user || !$user->user_id)
		{
			return null;
		}

		$visitor = \XF::visitor();
		if (!$visitor->is_admin && !$visitor->hasPermission('ozzmodz_wv', 'viewAny'))
		{
			return null;
		}

		$limit = max(1, min(20, (int)$this->app->options()->ta_wve_ticketSidebarLimit));

		$websites = $this->finder('OzzModz\\WebsiteVerification:Website')
			->where('user_id', $user->user_id)
			->with('XenforoLicense')
			->setDefaultOrder('validation_date', 'DESC')
			->fetch();

		$rmLicenseLookup = $this->getRmMarketplaceLicenseLookup($user);

		$data = [
			'user' => $user,
			'websiteCount' => $websites->count(),
			'verifiedCount' => 0,
			'rmMarketplaceInstalled' => $rmLicenseLookup['installed'],
			'rmReplaceLicenseUrlEnabled' => $rmLicenseLookup['replaceLicenseUrlEnabled'],
			'licenseRecordCount' => count($rmLicenseLookup['all']),
			'websites' => []
		];

		$matchedRmIds = [];

		foreach ($websites as $website)
		{
			/** @var \OzzModz\WebsiteVerification\Entity\Website $website */
			if ($website->is_verified)
			{
				$data['verifiedCount']++;
			}

			if (count($data['websites']) >= $limit)
			{
				continue;
			}

			$license = $website->XenforoLicense;
			$token = $license && $license->validation_token
				? $license->validation_token
				: $website->xenforo_validation_token;
			$rmLicense = $this->findMatchingRmLicense($website, $license, $rmLicenseLookup['byDomain']);
			if ($rmLicense && isset($rmLicense['id']) && $rmLicense['id'] !== '')
			{
				$matchedRmIds[(string)$rmLicense['id']] = true;
			}

			$data['websites'][] = $this->buildWebsiteRow($website, $license, $token, $rmLicense);
		}

		if (count($data['websites']) < $limit && !empty($rmLicenseLookup['all']))
		{
			foreach ($rmLicenseLookup['all'] as $rmLicense)
			{
				$rmId = (string)($rmLicense['id'] ?? '');
				if ($rmId !== '' && isset($matchedRmIds[$rmId]))
				{
					continue;
				}

				$data['websites'][] = $this->buildRmOnlyRow($rmLicense);
				if (count($data['websites']) >= $limit)
				{
					break;
				}
			}
		}

		return $data;
	}

	protected function buildWebsiteRow(
		\OzzModz\WebsiteVerification\Entity\Website $website,
		?\OzzModz\WebsiteVerification\Entity\XenforoLicense $license,
		string $token,
		?array $rmLicense
	): array
	{
		$xfStatusCode = $this->getXfStatusCode($license);
		$licenseStatus = $rmLicense && $rmLicense['statusLabel'] !== ''
			? $rmLicense['statusLabel']
			: \XF::phrase('ta_wve_ticket_license_status_' . $xfStatusCode)->render();

		$licenseDomain = $rmLicense && $rmLicense['domain'] !== ''
			? (string)$rmLicense['domain']
			: ($license ? (string)$license->domain : (string)$website->domain);

		$licenseKey = $rmLicense && $rmLicense['licenseKeyMasked'] !== ''
			? (string)$rmLicense['licenseKeyMasked']
			: $this->maskToken($license ? (string)$license->license_token : '');

		if ($licenseKey === '')
		{
			$licenseKey = $this->maskToken((string)$token);
		}

		return [
			'domain' => $website->domain,
			'is_verified' => $website->is_verified,
			'dns_verified' => (bool)$website->dns_verified,
			'file_verified' => (bool)$website->file_verified,
			'validation_date' => (int)$website->validation_date,
			'xf_license_valid' => $license ? (bool)$license->is_valid : false,
			'xf_domain_match' => $license ? (bool)$license->domain_match : false,
			'xf_license_domain' => $license ? (string)$license->domain : '',
			'xf_last_check_date' => $license ? (int)$license->last_check_date : 0,
			'validation_token_masked' => $this->maskToken($token),
			'license_status' => $licenseStatus,
			'license_domain' => $licenseDomain,
			'license_key_masked' => $licenseKey,
			'purchase_date' => $rmLicense ? (int)$rmLicense['purchaseDate'] : 0,
			'expiry_date' => $rmLicense ? (int)$rmLicense['expiryDate'] : 0,
			'renewal_date' => $rmLicense ? (int)$rmLicense['renewalDate'] : 0,
			'rm_resource_title' => $rmLicense ? (string)$rmLicense['resourceTitle'] : ''
		];
	}

	protected function buildRmOnlyRow(array $rmLicense): array
	{
		$domain = trim((string)($rmLicense['domain'] ?? ''));
		if ($domain === '')
		{
			$domain = \XF::phrase('n_a')->render();
		}

		$status = trim((string)($rmLicense['statusLabel'] ?? ''));
		if ($status === '')
		{
			$status = \XF::phrase('ta_wve_ticket_license_status_not_checked')->render();
		}

		return [
			'domain' => $domain,
			'is_verified' => false,
			'dns_verified' => false,
			'file_verified' => false,
			'validation_date' => 0,
			'xf_license_valid' => false,
			'xf_domain_match' => false,
			'xf_license_domain' => '',
			'xf_last_check_date' => 0,
			'validation_token_masked' => '',
			'license_status' => $status,
			'license_domain' => $domain,
			'license_key_masked' => (string)($rmLicense['licenseKeyMasked'] ?? ''),
			'purchase_date' => (int)($rmLicense['purchaseDate'] ?? 0),
			'expiry_date' => (int)($rmLicense['expiryDate'] ?? 0),
			'renewal_date' => (int)($rmLicense['renewalDate'] ?? 0),
			'rm_resource_title' => (string)($rmLicense['resourceTitle'] ?? '')
		];
	}

	protected function getRmMarketplaceLicenseLookup(\XF\Entity\User $user): array
	{
		$result = [
			'installed' => false,
			'replaceLicenseUrlEnabled' => false,
			'byDomain' => [],
			'all' => []
		];

		if (!AddOnGuard::isActive($this->app, 'XFA/RMMarketplace'))
		{
			return $result;
		}

		$result['installed'] = true;
		$result['replaceLicenseUrlEnabled'] = (bool)$this->app->options()->ozzmodz_wv_xfa_rmmp_replaceLicenseUrl;

		try
		{
			$structure = $this->app->em()->getEntityStructure('XFA\\RMMarketplace:License');
		}
		catch (\Throwable $e)
		{
			return $result;
		}

		$columns = array_keys((array)$structure->columns);
		$idColumn = $this->pickFirstColumn($columns, self::RM_ID_COLUMNS);
		$userColumn = $this->pickFirstColumn($columns, self::RM_USER_COLUMNS);
		if (!$userColumn)
		{
			return $result;
		}

		$domainColumn = $this->pickFirstColumn($columns, self::RM_DOMAIN_COLUMNS);
		$keyColumn = $this->pickFirstColumn($columns, self::RM_KEY_COLUMNS);
		$statusColumn = $this->pickFirstColumn($columns, self::RM_STATUS_COLUMNS);
		$purchaseDateColumn = $this->pickFirstColumn($columns, self::RM_PURCHASE_DATE_COLUMNS);
		$expiryDateColumn = $this->pickFirstColumn($columns, self::RM_EXPIRY_DATE_COLUMNS);
		$renewalDateColumn = $this->pickFirstColumn($columns, self::RM_RENEWAL_DATE_COLUMNS);
		$orderColumn = $this->pickFirstColumn($columns, self::RM_ORDER_COLUMNS);

		try
		{
			$finder = $this->app->finder('XFA\\RMMarketplace:License')
				->where($userColumn, $user->user_id);

			if ($orderColumn)
			{
				$finder->setDefaultOrder($orderColumn, 'DESC');
			}

			if (isset($structure->relations['Resource']))
			{
				$finder->with('Resource');
			}

			$licenses = $finder->fetch();
		}
		catch (\Throwable $e)
		{
			return $result;
		}

		$fallbackId = 1;
		foreach ($licenses as $license)
		{
			/** @var Entity $license */
			$recordId = $idColumn ? (string)$this->getEntityColumnValue($license, $idColumn) : '';
			if ($recordId === '' || $recordId === '0')
			{
				$recordId = 'idx_' . $fallbackId;
			}
			$fallbackId++;

			$domain = $domainColumn ? (string)$this->getEntityColumnValue($license, $domainColumn) : '';
			$normalizedDomain = $this->normalizeDomain($domain);

			$expiryDate = $expiryDateColumn ? $this->toTimestamp($this->getEntityColumnValue($license, $expiryDateColumn)) : 0;
			$statusValue = $statusColumn ? $this->getEntityColumnValue($license, $statusColumn) : null;
			$statusLabel = $this->normalizeRmStatusLabel($statusValue, $expiryDate);
			$keyValue = $keyColumn ? (string)$this->getEntityColumnValue($license, $keyColumn) : '';
			$resourceTitle = '';

			try
			{
				$resource = $license->Resource ?? null;
				if ($resource && isset($resource->title))
				{
					$resourceTitle = (string)$resource->title;
				}
			}
			catch (\Throwable $e)
			{
			}

			$record = [
				'id' => $recordId,
				'domain' => $domain,
				'normalizedDomain' => $normalizedDomain,
				'statusLabel' => $statusLabel,
				'licenseKeyMasked' => $this->maskToken($keyValue),
				'purchaseDate' => $purchaseDateColumn ? $this->toTimestamp($this->getEntityColumnValue($license, $purchaseDateColumn)) : 0,
				'expiryDate' => $expiryDate,
				'renewalDate' => $renewalDateColumn ? $this->toTimestamp($this->getEntityColumnValue($license, $renewalDateColumn)) : 0,
				'resourceTitle' => $resourceTitle
			];

			$result['all'][] = $record;
			if ($normalizedDomain !== '')
			{
				$result['byDomain'][$normalizedDomain][] = $record;
			}
		}

		return $result;
	}

	protected function findMatchingRmLicense(
		\OzzModz\WebsiteVerification\Entity\Website $website,
		?\OzzModz\WebsiteVerification\Entity\XenforoLicense $license,
		array $byDomain
	): ?array
	{
		$candidates = [
			$this->normalizeDomain((string)$website->domain),
			$this->normalizeDomain($license ? (string)$license->domain : '')
		];

		foreach ($candidates as $domain)
		{
			if ($domain !== '' && !empty($byDomain[$domain]))
			{
				return $byDomain[$domain][0];
			}
		}

		return null;
	}

	protected function getXfStatusCode(?\OzzModz\WebsiteVerification\Entity\XenforoLicense $license): string
	{
		if (!$license)
		{
			return 'not_checked';
		}

		if (!(bool)$license->is_valid)
		{
			return 'invalid';
		}

		if ((bool)$this->app->options()->ozzmodz_wv_xfLicenseDomainMatch && !(bool)$license->domain_match)
		{
			return 'domain_mismatch';
		}

		return 'valid';
	}

	protected function pickFirstColumn(array $columns, array $candidates): ?string
	{
		foreach ($candidates as $candidate)
		{
			if (in_array($candidate, $columns, true))
			{
				return $candidate;
			}
		}

		return null;
	}

	protected function getEntityColumnValue(Entity $entity, string $column)
	{
		try
		{
			return $entity->get($column);
		}
		catch (\Throwable $e)
		{
			return null;
		}
	}

	protected function normalizeDomain(string $value): string
	{
		$value = strtolower(trim($value));
		if ($value === '')
		{
			return '';
		}

		if (strpos($value, '://') === false)
		{
			$value = 'http://' . $value;
		}

		$host = parse_url($value, PHP_URL_HOST);
		if (!is_string($host) || $host === '')
		{
			$host = explode('/', $value, 2)[0];
		}

		$host = strtolower(trim($host));
		$host = preg_replace('/^www\./i', '', $host);

		return rtrim($host, '.');
	}

	protected function toTimestamp($value): int
	{
		if ($value === null || $value === '' || $value === 0 || $value === '0')
		{
			return 0;
		}

		if ($value instanceof \DateTimeInterface)
		{
			return $value->getTimestamp();
		}

		if (is_numeric($value))
		{
			$timestamp = (int)$value;
			return $timestamp > 0 ? $timestamp : 0;
		}

		$timestamp = strtotime((string)$value);
		return $timestamp ? (int)$timestamp : 0;
	}

	protected function normalizeRmStatusLabel($statusValue, int $expiryDate): string
	{
		if (is_bool($statusValue))
		{
			return $statusValue
				? \XF::phrase('ta_wve_ticket_license_status_active')->render()
				: \XF::phrase('ta_wve_ticket_license_status_inactive')->render();
		}

		if (is_int($statusValue) || is_float($statusValue))
		{
			$intValue = (int)$statusValue;
			if ($intValue === 1)
			{
				return \XF::phrase('ta_wve_ticket_license_status_active')->render();
			}

			if ($intValue === 0)
			{
				return \XF::phrase('ta_wve_ticket_license_status_inactive')->render();
			}
		}

		if (is_string($statusValue))
		{
			$normalized = trim($statusValue);
			if ($normalized !== '')
			{
				return ucwords(str_replace(['_', '-'], ' ', $normalized));
			}
		}

		if ($expiryDate && $expiryDate < \XF::$time)
		{
			return \XF::phrase('ta_wve_ticket_license_status_expired')->render();
		}

		if ($expiryDate && $expiryDate >= \XF::$time)
		{
			return \XF::phrase('ta_wve_ticket_license_status_active')->render();
		}

		return '';
	}

	protected function maskToken(?string $token): string
	{
		$token = (string)$token;
		$length = strlen($token);
		if ($length <= 8)
		{
			return $token;
		}

		return substr($token, 0, 4) . str_repeat('*', max(0, $length - 8)) . substr($token, -4);
	}
}
