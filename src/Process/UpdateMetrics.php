<?php

namespace BlueSpice\ExtendedStatistics\Process;

use BlueSpice\ExtendedStatistics\Metrics\MetricUpdater;
use MWStake\MediaWiki\Component\ProcessManager\IProcessStep;

class UpdateMetrics implements IProcessStep {

	/**
	 * @param MetricUpdater $updater
	 */
	public function __construct(
		private readonly MetricUpdater $updater
	) {
	}

	/**
	 * @param array $data
	 * @return array
	 */
	public function execute( $data = [] ): array {
		return $this->updater->update();
	}
}
