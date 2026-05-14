<?php

namespace TylerAustin\WebsiteVerificationEnhancement\Cron;

class RecheckRunner
{
	public static function runDaily(): void
	{
		$options = \XF::options();
		if (!$options->ta_wve_recheckDnsFileViaCron)
		{
			return;
		}

		$jobManager = \XF::app()->jobManager();
		$jobManager->enqueueUnique(
			'taWveWebsiteRecheck',
			'TylerAustin\\WebsiteVerificationEnhancement:WebsiteRecheck',
			[],
			false
		);
	}
}
