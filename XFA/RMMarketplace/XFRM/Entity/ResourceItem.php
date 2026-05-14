<?php

namespace TylerAustin\WebsiteVerificationEnhancement\XFA\RMMarketplace\XFRM\Entity;

use TylerAustin\WebsiteVerificationEnhancement\Util\AddOnGuard;

class ResourceItem extends XFCP_ResourceItem
{
	public function canBuy()
	{
		$canBuy = parent::canBuy();
		if (!$canBuy)
		{
			return false;
		}

		return !$this->isBlockedByRiskChecker();
	}

	public function canBuyForFriend()
	{
		$canBuyForFriend = parent::canBuyForFriend();
		if (!$canBuyForFriend)
		{
			return false;
		}

		return !$this->isBlockedByRiskChecker();
	}

	public function isPurchasable()
	{
		$isPurchasable = parent::isPurchasable();
		if (!$isPurchasable)
		{
			return false;
		}

		return !$this->isBlockedByRiskChecker();
	}

	public function isPurchasableForFriend()
	{
		$isPurchasableForFriend = parent::isPurchasableForFriend();
		if (!$isPurchasableForFriend)
		{
			return false;
		}

		return !$this->isBlockedByRiskChecker();
	}

	public function canViewPurchaseButton()
	{
		$canViewPurchaseButton = parent::canViewPurchaseButton();
		if (!$canViewPurchaseButton)
		{
			return false;
		}

		return !$this->isBlockedByRiskChecker();
	}

	protected function isBlockedByRiskChecker(): bool
	{
		if (!AddOnGuard::areActive($this->app(), ['XFA/RMMarketplace', 'OzzModz/WebsiteVerification']))
		{
			return false;
		}

		/** @var \TylerAustin\WebsiteVerificationEnhancement\Service\Connection\RiskChecker $checker */
		$checker = $this->app()->service('TylerAustin\\WebsiteVerificationEnhancement:Connection\\RiskChecker');
		return $checker->isBlockedCurrentRequest($type);
	}
}
