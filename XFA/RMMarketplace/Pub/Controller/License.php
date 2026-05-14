<?php

namespace TylerAustin\WebsiteVerificationEnhancement\XFA\RMMarketplace\Pub\Controller;

use TylerAustin\WebsiteVerificationEnhancement\Util\AddOnGuard;
use XF\Mvc\ParameterBag;

class License extends XFCP_License
{
	public function actionDownloadSelect(ParameterBag $params)
	{
		$this->assertAllowedConnection();
		return parent::actionDownloadSelect($params);
	}

	protected function assertRenewableLicense($licenseId, array $extraWith = [])
	{
		$license = parent::assertRenewableLicense($licenseId, $extraWith);
		$this->assertAllowedConnection();

		return $license;
	}

	protected function assertAllowedConnection(): void
	{
		if (!AddOnGuard::areActive($this->app(), ['XFA/RMMarketplace', 'OzzModz/WebsiteVerification']))
		{
			return;
		}

		/** @var \TylerAustin\WebsiteVerificationEnhancement\Service\Connection\RiskChecker $checker */
		$checker = $this->app()->service('TylerAustin\\WebsiteVerificationEnhancement:Connection\\RiskChecker');
		if ($checker->isBlockedCurrentRequest($type))
		{
			throw $this->errorException(\XF::phrase('ta_wve_marketplace_download_blocked_connection_type', [
				'type' => \XF::phrase('ta_wve_connection_type_' . $type)
			]));
		}
	}
}
