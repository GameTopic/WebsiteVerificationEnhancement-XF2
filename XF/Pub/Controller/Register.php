<?php

namespace TylerAustin\WebsiteVerificationEnhancement\XF\Pub\Controller;

class Register extends XFCP_Register
{
	public function actionRegister()
	{
		if ($this->isPost() && $this->options()->ta_wve_registrationEnabled)
		{
			$errors = $this->validateRegistrationWebsiteVerification();
			if ($errors)
			{
				return $this->error($errors);
			}
		}

		return parent::actionRegister();
	}

	protected function validateRegistrationWebsiteVerification(): array
	{
		$options = $this->options();
		$errors = [];

		$domainInput = trim($this->filter('ta_wve_domain', 'str'));
		$token = trim($this->filter('ta_wve_xf_token', 'str'));

		$domain = null;
		if ($domainInput !== '')
		{
			$domain = $this->normalizeDomain($domainInput);
			if (!$domain)
			{
				$errors[] = \XF::phrase('ta_wve_registration_invalid_domain');
			}
		}

		if ($options->ta_wve_registrationRequireDomain && !$domain)
		{
			$errors[] = \XF::phrase('ta_wve_registration_domain_required');
		}

		if ($options->ta_wve_registrationRequireToken && $token === '')
		{
			$errors[] = \XF::phrase('ta_wve_registration_token_required');
		}

		if ($domain && $this->domainExists($domain))
		{
			$errors[] = \XF::phrase('ta_wve_registration_domain_already_verified');
		}

		$licenseInfo = null;
		if ($token !== '' && $options->ta_wve_registrationRequireValidLicense)
		{
			/** @var \OzzModz\WebsiteVerification\Helper\XenforoLicenseApi $licenseHelper */
			$licenseHelper = $this->app->helper('OzzModz\\WebsiteVerification:XenforoLicenseApi');
			$licenseInfo = $licenseHelper->getLicenseInfo($token, $domain ?: null);

			if ($licenseHelper->getError())
			{
				$errors[] = \XF::phrase('ta_wve_registration_license_lookup_failed', [
					'error' => $licenseHelper->getError()
				]);
			}
			else
			{
				if (empty($licenseInfo['is_valid']))
				{
					$errors[] = \XF::phrase('ta_wve_registration_invalid_license_token');
				}

				if ($domain && $options->ta_wve_registrationRequireDomainMatch && empty($licenseInfo['domain_match']))
				{
					$errors[] = \XF::phrase('ozzmodz_wv_xf_license_domain_does_not_match');
				}
			}
		}

		if (!$errors && ($domain || $token))
		{
			$this->app->container()->set('taWveRegistrationData', [
				'domain' => (string)$domain,
				'token' => $token,
				'license_info' => is_array($licenseInfo) ? $licenseInfo : []
			]);
		}

		return $errors;
	}

	protected function normalizeDomain(string $domain): ?string
	{
		$domain = preg_replace('#^https?://#i', '', trim($domain));
		$domain = trim($domain, "/ \t\n\r\0\x0B");
		if ($domain === '')
		{
			return null;
		}

		$fakeUrl = 'http://' . $domain;
		$host = parse_url($fakeUrl, PHP_URL_HOST);
		if (!$host || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME))
		{
			return null;
		}

		return strtolower($host);
	}

	protected function domainExists(string $domain): bool
	{
		return (bool)$this->finder('OzzModz\\WebsiteVerification:Website')
			->where('domain', $domain)
			->total();
	}
}
