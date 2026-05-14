<?php

namespace TylerAustin\WebsiteVerificationEnhancement\OzzModz\WebsiteVerification\Entity;

class XenforoLicense extends XFCP_XenforoLicense
{
	public function setFromApiResponse($licenseInfo)
	{
		$licenseInfo = is_array($licenseInfo) ? $licenseInfo : [];

		$this->bulkSet([
			'validation_token' => $licenseInfo['validation_token'] ?? $this->validation_token,
			'customer_token' => $licenseInfo['customer_token'] ?? $this->customer_token,
			'license_token' => $licenseInfo['license_token'] ?? $this->license_token,
			'subscription_token' => $licenseInfo['subscription_token'] ?? $this->subscription_token,
			'is_valid' => array_key_exists('is_valid', $licenseInfo) ? $licenseInfo['is_valid'] : $this->is_valid,
			'can_transfer' => array_key_exists('can_transfer', $licenseInfo) ? $licenseInfo['can_transfer'] : $this->can_transfer,
			'domain_match' => array_key_exists('domain_match', $licenseInfo) ? $licenseInfo['domain_match'] : $this->domain_match,
			'domain' => (
				array_key_exists('test_domain', $licenseInfo) && $licenseInfo['test_domain'] !== null
			)
				? $licenseInfo['test_domain']
				: $this->domain
		]);
	}
}
