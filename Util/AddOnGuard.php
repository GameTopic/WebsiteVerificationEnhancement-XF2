<?php

namespace TylerAustin\WebsiteVerificationEnhancement\Util;

class AddOnGuard
{
	protected static array $cache = [];

	public static function isActive(\XF\App $app, string $addOnId): bool
	{
		if (array_key_exists($addOnId, self::$cache))
		{
			return self::$cache[$addOnId];
		}

		try
		{
			$candidates = self::getIdCandidates($addOnId);

			/** @var \XF\Entity\AddOn|null $addOn */
			$addOn = $app->finder('XF:AddOn')
				->where('addon_id', $candidates)
				->where('active', 1)
				->fetchOne();

			$active = (bool)$addOn;
		}
		catch (\Throwable $e)
		{
			$active = false;
		}

		self::$cache[$addOnId] = $active;
		return $active;
	}

	public static function areActive(\XF\App $app, array $addOnIds): bool
	{
		foreach ($addOnIds as $addOnId)
		{
			if (!self::isActive($app, (string)$addOnId))
			{
				return false;
			}
		}

		return true;
	}

	protected static function getIdCandidates(string $addOnId): array
	{
		$addOnId = trim($addOnId);
		$candidates = [$addOnId];

		if (strpos($addOnId, '/') !== false)
		{
			$candidates[] = str_replace('/', '-', $addOnId);
		}

		if (strpos($addOnId, '-') !== false)
		{
			[$vendor, $rest] = explode('-', $addOnId, 2);
			if ($vendor !== '' && $rest !== '')
			{
				$candidates[] = $vendor . '/' . $rest;
			}
		}

		return array_values(array_unique(array_filter($candidates, static function($value)
		{
			return is_string($value) && $value !== '';
		})));
	}
}
