<?php

namespace TylerAustin\WebsiteVerificationEnhancement;

use TylerAustin\WebsiteVerificationEnhancement\Util\AddOnGuard;
use XF\Mvc\ParameterBag;
use XF\Pub\Controller\AbstractController;
use XF\Template\Templater;

class Listener
{
	public static function controllerPreDispatch(\XF\Mvc\Controller $controller, $action, ?ParameterBag $params = null): void
	{
		if (!$controller instanceof AbstractController)
		{
			return;
		}

		$app = $controller->app();
		if (!AddOnGuard::isActive($app, 'OzzModz/WebsiteVerification'))
		{
			return;
		}

		if (!(bool)$app->options()->ta_wve_blockRiskyConnections)
		{
			return;
		}

		$action = strtolower((string)$action);

		if (
			$action === 'download'
			&& (
				is_a($controller, 'XFRM\\Pub\\Controller\\ResourceItem')
				|| is_a($controller, 'XFRM\\Pub\\Controller\\ResourceVersion')
			)
		)
		{
			self::assertAllowedConnection($controller, 'ta_wve_download_blocked_connection_type');
			return;
		}

		if (
			is_a($controller, 'XFA\\RMMarketplace\\Pub\\Controller\\Purchase')
			&& AddOnGuard::isActive($app, 'XFA/RMMarketplace')
		)
		{
			self::assertAllowedConnection($controller, 'ta_wve_marketplace_blocked_connection_type');
			return;
		}

		if (
			is_a($controller, 'XFA\\RMMarketplace\\Pub\\Controller\\License')
			&& AddOnGuard::isActive($app, 'XFA/RMMarketplace')
			&& in_array($action, ['download-select', 'downloadselect', 'renew', 'download'], true)
		)
		{
			self::assertAllowedConnection($controller, 'ta_wve_marketplace_download_blocked_connection_type');
			return;
		}

		if (
			is_a($controller, 'XFA\\RMMarketplaceCart\\Pub\\Controller\\Cart')
			&& AddOnGuard::isActive($app, 'XFA/RMMarketplaceCart')
			&& in_array($action, ['add', 'checkout-seller', 'checkoutseller', 'checkout-seller-manual', 'checkoutsellermanual'], true)
		)
		{
			self::assertAllowedConnection($controller, 'ta_wve_marketplace_blocked_connection_type');
		}
	}

	protected static function assertAllowedConnection(AbstractController $controller, string $phraseKey): void
	{
		/** @var \TylerAustin\WebsiteVerificationEnhancement\Service\Connection\RiskChecker $checker */
		$checker = $controller->app()->service('TylerAustin\\WebsiteVerificationEnhancement:Connection\\RiskChecker');
		$type = null;
		if (!$checker->isBlockedCurrentRequest($type))
		{
			return;
		}

		throw $controller->exception(
			$controller->error(\XF::phrase($phraseKey, [
				'type' => \XF::phrase('ta_wve_connection_type_' . $type)
			]))
		);
	}

	public static function templaterTemplatePreRender(Templater $templater, &$type, &$template, array &$params): void
	{
		if ($type !== 'public')
		{
			return;
		}

		if (!in_array($template, ['mjst_ticket_view', 'nf_tickets_ticket_wrapper'], true))
		{
			return;
		}

		if (!empty($params['taWveLicenseSidebar']))
		{
			return;
		}

		$app = \XF::app();
		if (!AddOnGuard::isActive($app, 'OzzModz/WebsiteVerification'))
		{
			return;
		}

		$user = null;
		foreach (['ticket', 'supportTicket', 'mjstTicket'] as $paramKey)
		{
			$ticket = $params[$paramKey] ?? null;
			if (!$ticket)
			{
				continue;
			}

			try
			{
				if (!empty($ticket->User))
				{
					$user = $ticket->User;
					break;
				}

				$userId = (int)($ticket->user_id ?? 0);
				if ($userId)
				{
					$user = $app->em()->find('XF:User', $userId);
					if ($user)
					{
						break;
					}
				}
			}
			catch (\Throwable $e)
			{
			}
		}

		if (!$user || !$user->user_id)
		{
			return;
		}

		/** @var \TylerAustin\WebsiteVerificationEnhancement\Service\Ticket\LicenseSidebarData $service */
		$service = $app->service('TylerAustin\\WebsiteVerificationEnhancement:Ticket\\LicenseSidebarData');
		$sidebarData = $service->getForUser($user);
		if ($sidebarData)
		{
			$params['taWveLicenseSidebar'] = $sidebarData;
		}
	}
}
