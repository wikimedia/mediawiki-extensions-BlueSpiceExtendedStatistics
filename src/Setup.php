<?php

namespace BlueSpice\ExtendedStatistics;

use BlueSpice\ExtendedStatistics\Payload\StatisticsPayloadProvider;
use MediaWiki\MediaWikiServices;
use MWStake\MediaWiki\Component\JWT\JwtProfileRegistry;

class Setup {

	/**
	 * Called via ExtensionFunctions in extension.json.
	 * Registers the JWT profile for the statistics dashboard (currently provided by Grafana)
	 * only when a dashboard URL is configured.
	 */
	public static function init(): void {
		$services = MediaWikiServices::getInstance();
		$config = $services->getConfigFactory()->makeConfig( 'bsg' );

		$dashboardUrl = $config->get( 'StatisticsDashboardBaseUrl' );
		if ( empty( $dashboardUrl ) ) {
			return;
		}

		$ttl = (int)$config->get( 'StatisticsDashboardJWTTTL' );

		$provider = new StatisticsPayloadProvider(
			$ttl
		);

		/** @var JwtProfileRegistry $registry */
		$registry = $services->getService( 'MWStake.JWT.ProfileRegistry' );
		$registry->register( StatisticsPayloadProvider::PROFILE_NAME, $provider );
	}
}
