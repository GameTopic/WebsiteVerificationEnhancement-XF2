<?php

namespace TylerAustin\WebsiteVerificationEnhancement\XF\Service\User;

class Registration extends XFCP_Registration
{
	protected function _save()
	{
		$user = parent::_save();
		$this->autoAddVerifiedWebsite($user);

		return $user;
	}

	protected function autoAddVerifiedWebsite(\XF\Entity\User $user): void
	{
		$options = $this->app->options();
		if (!$options->ta_wve_registrationEnabled || !$options->ta_wve_registrationAutoAddWebsite)
		{
			return;
		}

		if (!$this->app->container()->offsetExists('taWveRegistrationData'))
		{
			return;
		}

		$data = (array)$this->app->container()->offsetGet('taWveRegistrationData');
		$this->app->container()->offsetUnset('taWveRegistrationData');

		$domain = trim((string)($data['domain'] ?? ''));
		$token = trim((string)($data['token'] ?? ''));
		$licenseInfo = isset($data['license_info']) && is_array($data['license_info']) ? $data['license_info'] : [];

		if ($domain === '' || !$user->user_id)
		{
			return;
		}

		$existing = $this->finder('OzzModz\\WebsiteVerification:Website')
			->where('user_id', $user->user_id)
			->where('domain', $domain)
			->fetchOne();
		if ($existing)
		{
			return;
		}

		try
		{
			/** @var \OzzModz\WebsiteVerification\Service\Website\Create $creator */
			$creator = $this->service('OzzModz\\WebsiteVerification:Website\\Create');
			$creator->setUser($user);
			$creator->setDomain($domain);
			if (!$creator->validate($errors))
			{
				return;
			}

			/** @var \OzzModz\WebsiteVerification\Entity\Website $website */
			$website = $creator->save();

			if ($token !== '')
			{
				if (empty($licenseInfo['validation_token']))
				{
					$licenseInfo['validation_token'] = $token;
				}

				/** @var \OzzModz\WebsiteVerification\Entity\XenforoLicense $license */
				$license = $website->getRelationOrDefault('XenforoLicense');
				$license->setFromApiResponse($licenseInfo);
				$license->save();

				$website->xenforo_validation_token = $token;
				$website->validation_date = \XF::$time;
				$website->save();
			}
		}
		catch (\Throwable $e)
		{
			// Registration should not fail if post-registration website sync fails.
		}
	}
}
