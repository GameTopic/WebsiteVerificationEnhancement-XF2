<?php

namespace TylerAustin\WebsiteVerificationEnhancement\XFA\RMMarketplace\Pub\Controller;

use TylerAustin\WebsiteVerificationEnhancement\Util\AddOnGuard;

class Purchase extends XFCP_Purchase
{
	protected function assertCustomPurchasableResource($resourceId, array $extraWith = [])
	{
		$resource = parent::assertCustomPurchasableResource($resourceId, $extraWith);
		$this->assertAllowedConnection();

		return $resource;
	}

	protected function assertPurchasableResource($resourceId, array $extraWith = [])
	{
		$resource = parent::assertPurchasableResource($resourceId, $extraWith);
		$this->assertAllowedConnection();

		return $resource;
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
			throw $this->errorException(\XF::phrase('ta_wve_marketplace_blocked_connection_type', [
				'type' => \XF::phrase('ta_wve_connection_type_' . $type)
			]));
		}
	}
}
