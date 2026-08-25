<?php

use BlueSpice\ExtendedStatistics\Metrics\MetricUpdater;
use MediaWiki\Maintenance\Maintenance;

require_once dirname( __DIR__, 3 ) . '/maintenance/Maintenance.php';

class UpdateStatisticsMetrics extends Maintenance {

	public function __construct() {
		parent::__construct();
		$this->requireExtension( 'BlueSpiceExtendedStatistics' );
	}

	public function execute() {
		/** @var MetricUpdater $updater */
		$updater = $this->getServiceContainer()->getService( 'BlueSpice.ExtendedStatistics.MetricUpdater' );

		$res = $updater->update();
		$this->output( "{$res['date']}:\n" );
		foreach ( $res['collectors'] as $collector => $count ) {
			$this->output( "\t$collector: $count metrics\n" );
		}
	}
}

$maintClass = UpdateStatisticsMetrics::class;
require_once RUN_MAINTENANCE_IF_MAIN;
