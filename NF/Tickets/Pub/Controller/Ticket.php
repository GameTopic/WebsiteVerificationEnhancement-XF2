<?php

namespace TylerAustin\WebsiteVerificationEnhancement\NF\Tickets\Pub\Controller;

use TylerAustin\WebsiteVerificationEnhancement\Util\AddOnGuard;
use XF\Mvc\Reply\View;
use XF\Mvc\ParameterBag;

class Ticket extends XFCP_Ticket
{
	public function actionView(ParameterBag $params)
	{
		$reply = parent::actionView($params);
		$this->injectLicenseSidebar($reply);

		return $reply;
	}

	protected function injectLicenseSidebar($reply): void
	{
		if (!AddOnGuard::areActive($this->app(), ['NF/Tickets', 'OzzModz/WebsiteVerification']))
		{
			return;
		}

		if (!$reply instanceof View)
		{
			return;
		}

		$ticket = $reply->getParam('ticket');
		if (!$ticket || empty($ticket->User))
		{
			return;
		}

		/** @var \TylerAustin\WebsiteVerificationEnhancement\Service\Ticket\LicenseSidebarData $service */
		$service = $this->service('TylerAustin\\WebsiteVerificationEnhancement:Ticket\\LicenseSidebarData');
		$sidebarData = $service->getForUser($ticket->User);
		if ($sidebarData)
		{
			$reply->setParam('taWveLicenseSidebar', $sidebarData);
		}
	}
}
