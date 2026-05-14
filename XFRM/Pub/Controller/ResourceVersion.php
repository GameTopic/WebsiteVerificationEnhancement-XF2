<?php

namespace TylerAustin\WebsiteVerificationEnhancement\XFRM\Pub\Controller;

use TylerAustin\WebsiteVerificationEnhancement\Util\AddOnGuard;
use XF\Mvc\ParameterBag;

class ResourceVersion extends XFCP_ResourceVersion
{
	public function actionDownload(ParameterBag $params)
	{
		$this->assertAllowedConnection();

		return parent::actionDownload($params);
	}

	protected function assertAllowedConnection(): void
	{
		if (!AddOnGuard::isActive($this->app(), 'OzzModz/WebsiteVerification'))
		{
			return;
		}

		/** @var \TylerAustin\WebsiteVerificationEnhancement\Service\Connection\RiskChecker $checker */
		$checker = $this->app()->service('TylerAustin\\WebsiteVerificationEnhancement:Connection\\RiskChecker');
		if ($checker->isBlockedCurrentRequest($type))
		{
			throw $this->errorException(\XF::phrase('ta_wve_download_blocked_connection_type', [
				'type' => \XF::phrase('ta_wve_connection_type_' . $type)
			]));
		}
	}
}
