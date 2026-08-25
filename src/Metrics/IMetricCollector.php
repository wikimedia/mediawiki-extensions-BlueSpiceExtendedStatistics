<?php

namespace BlueSpice\ExtendedStatistics\Metrics;

interface IMetricCollector {

	/**
	 * Run the (potentially expensive) queries for the given day
	 *
	 * @param CollectionDay $day
	 * @return Metric[]
	 */
	public function collect( CollectionDay $day ): array;
}
