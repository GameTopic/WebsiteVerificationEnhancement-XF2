<?php

namespace TylerAustin\WebsiteVerificationEnhancement\XFA\RMMarketplaceCart\XFRM\Entity;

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

	public function canAddToCart()
	{
		$canAddToCart = parent::canAddToCart();
		if (!$canAddToCart)
		{
			return false;
		}

		if (!AddOnGuard::areActive($this->app(), ['XFA/RMMarketplaceCart', 'OzzModz/WebsiteVerification']))
		{
			return $canAddToCart;
		}

		$visitor = \XF::visitor();
		if (!$visitor->user_id)
		{
			return $canAddToCart;
		}

		/** @var \OzzModz\WebsiteVerification\Repository\Website $websiteRepo */
		$websiteRepo = $this->repository('OzzModz\\WebsiteVerification:Website');
		if (!$websiteRepo->getVerifiedWebsitesForUser($visitor)->count())
		{
			return false;
		}

		/** @var \TylerAustin\WebsiteVerificationEnhancement\Service\Connection\RiskChecker $checker */
		$checker = $this->app()->service('TylerAustin\\WebsiteVerificationEnhancement:Connection\\RiskChecker');
		if ($checker->isBlockedCurrentRequest($type))
		{
			return false;
		}

		return true;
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
