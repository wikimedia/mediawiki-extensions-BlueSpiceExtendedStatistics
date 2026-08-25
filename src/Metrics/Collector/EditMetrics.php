<?php

namespace BlueSpice\ExtendedStatistics\Metrics\Collector;

use BlueSpice\ExtendedStatistics\Metrics\CollectionDay;
use BlueSpice\ExtendedStatistics\Metrics\IMetricCollector;
use BlueSpice\ExtendedStatistics\Metrics\Metric;
use MediaWiki\Language\Language;
use Wikimedia\Rdbms\IConnectionProvider;

class EditMetrics implements IMetricCollector {

	/**
	 * @param IConnectionProvider $connectionProvider
	 * @param Language $contentLanguage
	 */
	public function __construct(
		private readonly IConnectionProvider $connectionProvider,
		private readonly Language $contentLanguage
	) {
	}

	/**
	 * @inheritDoc
	 */
	public function collect( CollectionDay $day ): array {
		$dbr = $this->connectionProvider->getReplicaDatabase();
		$from = $dbr->timestamp( $day->getFrom() );
		$to = $dbr->timestamp( $day->getTo() );

		$metrics = [];
		$total = 0;
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'page_namespace', 'edits' => 'COUNT(*)' ] )
			->from( 'revision' )
			->join( 'page', null, 'rev_page = page_id' )
			->where( [
				$dbr->expr( 'rev_timestamp', '>=', $from ),
				$dbr->expr( 'rev_timestamp', '<=', $to ),
			] )
			->groupBy( 'page_namespace' )
			->caller( __METHOD__ )
			->fetchResultSet();
		foreach ( $res as $row ) {
			$namespace = (int)$row->page_namespace;
			$total += (int)$row->edits;
			$label = $this->contentLanguage->getFormattedNsText( $namespace );
			$metrics[] = new Metric(
				'edits', (int)$row->edits, Metric::DIMENSION_NAMESPACE, (string)$namespace,
				$label === '' ? wfMessage( 'blanknamespace' )->text() : $label
			);
		}
		$metrics[] = new Metric( 'edits', $total );

		return $metrics;
	}
}
