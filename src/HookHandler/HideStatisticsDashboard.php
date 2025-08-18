<?php

namespace BlueSpice\ExtendedStatistics\HookHandler;

use MediaWiki\Config\Config;
use MediaWiki\Config\ConfigFactory;
use MediaWiki\SpecialPage\Hook\SpecialPage_initListHook;

/**
 * Hides "Special:StatisticsDashboard" when no dashboard URL is configured.
 */
class HideStatisticsDashboard implements SpecialPage_initListHook {

	/** @var Config */
	private Config $bsgConfig;

	/**
	 * @param ConfigFactory $configFactory
	 */
	public function __construct( ConfigFactory $configFactory ) {
		$this->bsgConfig = $configFactory->makeConfig( 'bsg' );
	}

	/**
	 * @inheritDoc
	 */
	public function onSpecialPage_initList( &$list ) {
		$dashboardUrl = $this->bsgConfig->get( 'StatisticsDashboardBaseUrl' );
		if ( empty( $dashboardUrl ) ) {
			unset( $list['StatisticsDashboard'] );
		}

		return true;
	}
}
