<?php

namespace BlueSpice\ExtendedStatistics\Metrics;

use Wikimedia\Rdbms\IConnectionProvider;

/**
 * Reads and writes flat metrics in the wiki database
 */
class MetricStore {

	public const TABLE = 'bs_statistics_metric';

	/**
	 * @param IConnectionProvider $connectionProvider
	 */
	public function __construct(
		private readonly IConnectionProvider $connectionProvider
	) {
	}

	/**
	 * Replaces all metrics of the given day
	 *
	 * @param CollectionDay $day
	 * @param Metric[] $metrics
	 * @return int Number of stored metrics
	 */
	public function persist( CollectionDay $day, array $metrics ): int {
		$dbw = $this->connectionProvider->getPrimaryDatabase();

		$date = $day->getDate();
		$rows = [];
		foreach ( $metrics as $metric ) {
			$rows[] = [
				'sm_metric' => $metric->getKey(),
				'sm_date' => $date,
				'sm_dim_type' => $metric->getDimensionType(),
				'sm_dim_id' => substr( $metric->getDimensionId(), 0, 191 ),
				'sm_dim_label' => substr( $metric->getDimensionLabel(), 0, 255 ),
				'sm_value' => $metric->getValue(),
			];
		}

		$dbw->startAtomic( __METHOD__ );
		$dbw->newDeleteQueryBuilder()
			->deleteFrom( static::TABLE )
			->where( [ 'sm_date' => $date ] )
			->caller( __METHOD__ )
			->execute();
		if ( $rows ) {
			$dbw->newInsertQueryBuilder()
				->insertInto( static::TABLE )
				->rows( $rows )
				->caller( __METHOD__ )
				->execute();
		}
		$dbw->endAtomic( __METHOD__ );

		return count( $rows );
	}

	/**
	 * @param string $from Day (Y-m-d) to start at, inclusive
	 * @param string $to Day (Y-m-d) to end at, inclusive
	 * @param string[] $metrics Metric keys to restrict to, empty for all
	 * @param string|null $dimensionType Dimension type to restrict to, null for all
	 * @param string|null $dimensionId Dimension ID to restrict to, null for all
	 * @param bool $latestOnly Only return the most recent day within the range
	 * @return array[] Flat rows, ordered by day
	 */
	public function query(
		string $from, string $to, array $metrics = [], ?string $dimensionType = null,
		?string $dimensionId = null, bool $latestOnly = false
	): array {
		$dbr = $this->connectionProvider->getReplicaDatabase();

		$conds = [
			$dbr->expr( 'sm_date', '>=', $from ),
			$dbr->expr( 'sm_date', '<=', $to ),
		];
		if ( $metrics ) {
			$conds['sm_metric'] = $metrics;
		}
		if ( $dimensionType !== null ) {
			$conds['sm_dim_type'] = $dimensionType;
		}
		if ( $dimensionId !== null ) {
			$conds['sm_dim_id'] = $dimensionId;
		}

		if ( $latestOnly ) {
			$latest = $dbr->newSelectQueryBuilder()
				->select( 'MAX(sm_date)' )
				->from( static::TABLE )
				->where( $conds )
				->caller( __METHOD__ )
				->fetchField();
			if ( !$latest ) {
				return [];
			}
			$conds['sm_date'] = $latest;
		}

		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'sm_date', 'sm_metric', 'sm_dim_type', 'sm_dim_id', 'sm_dim_label', 'sm_value' ] )
			->from( static::TABLE )
			->where( $conds )
			->orderBy( [ 'sm_date', 'sm_metric', 'sm_dim_id' ] )
			->caller( __METHOD__ )
			->fetchResultSet();

		$rows = [];
		foreach ( $res as $row ) {
			$rows[] = [
				'date' => $row->sm_date,
				'metric' => $row->sm_metric,
				'dimensionType' => $row->sm_dim_type,
				'dimensionId' => $row->sm_dim_id,
				'dimensionLabel' => $row->sm_dim_label,
				'value' => (int)$row->sm_value,
			];
		}

		return $rows;
	}
}
