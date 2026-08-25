<?php

namespace BlueSpice\ExtendedStatistics\Metrics\Collector;

use BlueSpice\ExtendedStatistics\Metrics\CollectionDay;
use BlueSpice\ExtendedStatistics\Metrics\IMetricCollector;
use BlueSpice\ExtendedStatistics\Metrics\Metric;
use Wikimedia\Rdbms\IConnectionProvider;

class UserMetrics implements IMetricCollector {

	/**
	 * @param IConnectionProvider $connectionProvider
	 */
	public function __construct(
		private readonly IConnectionProvider $connectionProvider
	) {
	}

	/**
	 * @inheritDoc
	 */
	public function collect( CollectionDay $day ): array {
		$dbr = $this->connectionProvider->getReplicaDatabase();

		$total = (int)$dbr->newSelectQueryBuilder()
			->select( 'COUNT(*)' )
			->from( 'user' )
			->caller( __METHOD__ )
			->fetchField();

		$new = (int)$dbr->newSelectQueryBuilder()
			->select( 'COUNT(*)' )
			->from( 'user' )
			->where( [
				$dbr->expr( 'user_registration', '>=', $dbr->timestamp( $day->getFrom() ) ),
				$dbr->expr( 'user_registration', '<=', $dbr->timestamp( $day->getTo() ) ),
			] )
			->caller( __METHOD__ )
			->fetchField();

		return [
			new Metric( 'users.total', $total ),
			new Metric( 'users.new', $new ),
		];
	}
}
