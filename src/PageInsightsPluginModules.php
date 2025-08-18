<?php

namespace BlueSpice\ExtendedStatistics;

use MWStake\MediaWiki\Component\ManifestRegistry\ManifestAttributeBasedRegistry;

class PageInsightsPluginModules {

	/**
	 * @return array
	 */
	public static function getPluginModules(): array {
		$registry = new ManifestAttributeBasedRegistry(
			'BlueSpiceExtendedStatisticsPageInsightsPluginModules'
		);

		$pluginModules = [];
		foreach ( $registry->getAllKeys() as $key ) {
			$moduleName = $registry->getValue( $key );
			$pluginModules[] = $moduleName;
		}

		return $pluginModules;
	}
}
