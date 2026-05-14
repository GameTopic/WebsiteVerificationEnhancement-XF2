<?php

namespace TylerAustin\WebsiteVerificationEnhancement\Job;

class WebsiteRecheck extends \XF\Job\AbstractJob
{
	public function run($maxRunTime)
	{
		$interval = (int)\XF::options()->ozzmodz_wv_xfLicenseCheckInterval * 86400;
		if ($interval <= 0)
		{
			return $this->complete();
		}

		$cutOff = \XF::$time - $interval;
		$startTime = microtime(true);

		do
		{
			$websites = $this->app->finder('OzzModz\\WebsiteVerification:Website')
				->where('validation_date', '<', $cutOff)
				->setDefaultOrder('validation_date')
				->fetch(10);

			if (!$websites->count())
			{
				return $this->complete();
			}

			foreach ($websites as $website)
			{
				/** @var \OzzModz\WebsiteVerification\Entity\Website $website */
				$this->recheckWebsite($website);

				if (microtime(true) - $startTime >= $maxRunTime)
				{
					return $this->resume();
				}
			}
		}
		while (microtime(true) - $startTime < $maxRunTime);

		return $this->resume();
	}

	protected function recheckWebsite(\OzzModz\WebsiteVerification\Entity\Website $website): void
	{
		$filePath = $website->getVerificationFilePath();

		/** @var \OzzModz\WebsiteVerification\Helper\Http $httpHelper */
		$httpHelper = $this->app->helper('OzzModz\\WebsiteVerification:Http');
		$contents = $httpHelper->getFileContents('http://' . $filePath, $error);
		if ($contents === false || $contents === null)
		{
			$contents = $httpHelper->getFileContents('https://' . $filePath, $error);
		}

		$contents = is_string($contents) ? trim($contents) : '';
		$verificationCode = (string)$website->verification_code;
		$website->file_verified = ($contents !== '' && hash_equals($verificationCode, $contents));

		/** @var \OzzModz\WebsiteVerification\Helper\Dns $dnsHelper */
		$dnsHelper = $this->app->helper('OzzModz\\WebsiteVerification:Dns');
		$website->dns_verified = (bool)$dnsHelper->findTxtRecord($website->domain, $website->getTxtRecord());

		$website->validation_date = \XF::$time;
		$website->save();
	}

	public function getStatusMessage()
	{
		return \XF::phrase('ta_wve_rechecking_dns_and_file_verifications');
	}

	public function canCancel()
	{
		return false;
	}

	public function canTriggerByChoice()
	{
		return true;
	}
}
