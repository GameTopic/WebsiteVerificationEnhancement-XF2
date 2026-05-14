<?php

namespace TylerAustin\WebsiteVerificationEnhancement\XFRM\Entity;

use TylerAustin\WebsiteVerificationEnhancement\Util\AddOnGuard;

class ResourceItem extends XFCP_ResourceItem
{
	public function canDownload(&$error = null)
	{
		$canDownload = parent::canDownload($error);
		if (!$canDownload)
		{
			return false;
		}

		$websiteVerificationActive = AddOnGuard::isActive($this->app(), 'OzzModz/WebsiteVerification');
		$countryRestrictActive = AddOnGuard::isActive($this->app(), 'OzzModz/XFRMDownloadCountryRestrict');

		if (!$websiteVerificationActive && !$countryRestrictActive)
		{
			return true;
		}

		if (!$websiteVerificationActive)
		{
			return true;
		}

		/** @var \TylerAustin\WebsiteVerificationEnhancement\Service\Connection\RiskChecker $checker */
		$checker = $this->app()->service('TylerAustin\\WebsiteVerificationEnhancement:Connection\\RiskChecker');
		if ($checker->isBlockedCurrentRequest($type))
		{
			$error = \XF::phrase('ta_wve_download_blocked_connection_type', [
				'type' => \XF::phrase('ta_wve_connection_type_' . $type)
			]);
			return false;
		}

		return true;
	}
}
