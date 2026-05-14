<?php

namespace TylerAustin\WebsiteVerificationEnhancement\XFA\RMMarketplaceCart\Pub\Controller;

use TylerAustin\WebsiteVerificationEnhancement\Util\AddOnGuard;
use XF\Mvc\ParameterBag;

class Cart extends XFCP_Cart
{
	public function actionAdd(ParameterBag $params)
	{
		$denied = $this->assertCanAddToCartViaWebsiteVerification();
		if ($denied)
		{
			return $denied;
		}

		return parent::actionAdd($params);
	}

	protected function assertCanAddToCartViaWebsiteVerification()
	{
		if (!AddOnGuard::areActive($this->app(), ['XFA/RMMarketplaceCart', 'OzzModz/WebsiteVerification']))
		{
			return null;
		}

		$visitor = \XF::visitor();
		if (!$visitor->user_id)
		{
			return null;
		}

		/** @var \OzzModz\WebsiteVerification\Repository\Website $websiteRepo */
		$websiteRepo = $this->repository('OzzModz\\WebsiteVerification:Website');
		if (!$websiteRepo->getVerifiedWebsitesForUser($visitor)->count())
		{
			return $this->getDeniedCartReply(\XF::phrase('ozzmodz_wv_you_dont_have_any_verified_website_verify_x_link', [
				'link' => $this->app()->router('public')->buildLink('account/website-verification')
			]));
		}

		/** @var \TylerAustin\WebsiteVerificationEnhancement\Service\Connection\RiskChecker $checker */
		$checker = $this->app()->service('TylerAustin\\WebsiteVerificationEnhancement:Connection\\RiskChecker');
		if ($checker->isBlockedCurrentRequest($type))
		{
			return $this->getDeniedCartReply(\XF::phrase('ta_wve_marketplace_blocked_connection_type', [
				'type' => \XF::phrase('ta_wve_connection_type_' . $type)
			]));
		}

		return null;
	}

	protected function getDeniedCartReply(\XF\Phrase $error)
	{
		$view = $this->view('', '', []);
		$view->setJsonParam('authorized', 0);
		$view->setJsonParam('unauthorizedTitle', \XF::phrase('xfa_rmmpc_add_failed')->render());
		$view->setJsonParam('unauthorizedContent', (string)$error);

		$cart = \XF::visitor()->XFARMMPCart;
		$view->setJsonParam('itemCount', $cart ? (int)$cart->item_count : 0);
		$view->setJsonParam('totalPrice', $cart ? (float)$cart->total_price : 0);
		$view->setJsonParam('currency', $cart ? (string)$cart->currency : '');

		return $view;
	}
}
