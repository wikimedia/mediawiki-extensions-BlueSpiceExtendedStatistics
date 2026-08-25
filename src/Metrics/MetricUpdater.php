<?php

namespace BlueSpice\ExtendedStatistics\Metrics;

use BlueSpice\ExtendedStatistics\AttributeRegistryFactory;
use DateTimeZone;

class MetricUpdater {

	/**
	 * @param AttributeRegistryFactory $collectorFactory
	 * @param MetricStore $store
	 */
	public function __construct(
		private readonly AttributeRegistryFactory $collectorFactory,
		private readonly MetricStore $store
	) {
	}

	/**
	 * Collects the metrics of the previous day, in the timezone of the wiki. Metrics
	 * describe the wiki at the time of collection, so only the daily run produces
	 * meaningful data.
	 *
	 * @return array Number of collected metrics, per collector
	 */
	public function update(): array {
		$day = CollectionDay::newLastCompleteDay( new DateTimeZone( date_default_timezone_get() ) );

		$metrics = [];
		$collected = [];

		/**
		 * @var string $key
		 * @var IMetricCollector $collector
		 */
		foreach ( $this->collectorFactory->getAll() as $key => $collector ) {
			$metricsOfCollector = $collector->collect( $day );
			$collected[$key] = count( $metricsOfCollector );
			$metrics = array_merge( $metrics, $metricsOfCollector );
		}
		$this->store->persist( $day, $metrics );

		return [
			'date' => $day->getDate(),
			'collectors' => $collected,
		];
	}
}
