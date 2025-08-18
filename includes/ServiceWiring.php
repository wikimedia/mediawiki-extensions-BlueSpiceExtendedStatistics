<?php

use BlueSpice\ExtendedStatistics\AttributeRegistryFactory;
use BlueSpice\ExtendedStatistics\DiagramFactory;
use BlueSpice\ExtendedStatistics\IReport;
use BlueSpice\ExtendedStatistics\ISnapshotProvider;
use BlueSpice\ExtendedStatistics\ISnapshotStore;
use BlueSpice\ExtendedStatistics\Metrics\IMetricCollector;
use BlueSpice\ExtendedStatistics\Metrics\MetricReadFilter;
use BlueSpice\ExtendedStatistics\Metrics\MetricStore;
use BlueSpice\ExtendedStatistics\Metrics\MetricUpdater;
use BlueSpice\ExtendedStatistics\SnapshotFactory;
use BlueSpice\ExtensionAttributeBasedRegistry;
use MediaWiki\MediaWikiServices;
use MediaWiki\Registration\ExtensionRegistry;

return [

	'BSExtendedStatisticsDiagramFactory' => static function ( MediaWikiServices $services ) {
		$registry = new ExtensionAttributeBasedRegistry(
			'BlueSpiceExtendedStatisticsDiagramRegistry'
		);
		return new DiagramFactory(
			$registry,
			$services->getConfigFactory()->makeConfig( 'bsg' )
		);
	},

	'ExtendedStatisticsSnapshotProviderFactory' => static function ( MediaWikiServices $services ) {
		$registry = ExtensionRegistry::getInstance()->getAttribute(
			'BlueSpiceExtendedStatisticsSnapshotProviders'
		);
		return new AttributeRegistryFactory(
			$registry, $services->getObjectFactory(), ISnapshotProvider::class
		);
	},

	'ExtendedStatisticsReportFactory' => static function ( MediaWikiServices $services ) {
		$registry = ExtensionRegistry::getInstance()->getAttribute(
			'BlueSpiceExtendedStatisticsReports'
		);
		return new AttributeRegistryFactory(
			$registry, $services->getObjectFactory(), IReport::class
		);
	},

	'ExtendedStatisticsSnapshotStore' => static function ( MediaWikiServices $services ) {
		$registry = ExtensionRegistry::getInstance()->getAttribute(
			'BlueSpiceExtendedStatisticsSnapshotStores'
		);
		$config = $services->getConfigFactory()->makeConfig( 'bsg' );
		$storeType = $config->get( 'StatisticsSnapshotStoreType' );

		if ( !isset( $registry[$storeType] ) ) {
			throw new LogicException( 'Snapshot store ' . $storeType . ' is not registered' );
		}
		$specs = $registry[$storeType];
		if ( is_string( $specs ) && is_callable( $specs ) ) {
			$specs = [ 'factory' => $specs ];
		}
		// Forward-compatibility to MW1.34+
		$objectFactory = $services->getObjectFactory();

		$instance = $objectFactory->createObject( $specs );
		if ( !$instance instanceof ISnapshotStore ) {
			throw new LogicException(
				"SnapshotStore must implement " . ISnapshotStore::class .
				', given ' . get_class( $instance )
			);
		}

		return $instance;
	},

	'ExtendedStatisticsSnapshotFactory' => static function ( MediaWikiServices $services ) {
		return new SnapshotFactory();
	},
	'BlueSpice.ExtendedStatistics.SnapshotGenerator' => static function ( MediaWikiServices $services ) {
		return new \BlueSpice\ExtendedStatistics\SnapshotGenerator(
			$services->getService( 'ExtendedStatisticsSnapshotProviderFactory' ),
			$services->getService( 'ExtendedStatisticsSnapshotStore' )
		);
	},

	'BlueSpice.ExtendedStatistics.MetricCollectorFactory' => static function ( MediaWikiServices $services ) {
		$registry = ExtensionRegistry::getInstance()->getAttribute(
			'BlueSpiceExtendedStatisticsMetricCollectors'
		);
		return new AttributeRegistryFactory(
			$registry, $services->getObjectFactory(), IMetricCollector::class
		);
	},

	'BlueSpice.ExtendedStatistics.MetricStore' => static function ( MediaWikiServices $services ) {
		return new MetricStore( $services->getConnectionProvider() );
	},

	'BlueSpice.ExtendedStatistics.MetricReadFilter' => static function ( MediaWikiServices $services ) {
		return new MetricReadFilter(
			$services->getPermissionManager(),
			$services->getTitleFactory(),
			$services->getConnectionProvider()
		);
	},

	'BlueSpice.ExtendedStatistics.MetricUpdater' => static function ( MediaWikiServices $services ) {
		return new MetricUpdater(
			$services->getService( 'BlueSpice.ExtendedStatistics.MetricCollectorFactory' ),
			$services->getService( 'BlueSpice.ExtendedStatistics.MetricStore' )
		);
	},
];
