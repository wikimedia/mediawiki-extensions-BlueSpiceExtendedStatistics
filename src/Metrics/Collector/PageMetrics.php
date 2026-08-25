<?php

namespace BlueSpice\ExtendedStatistics\Metrics\Collector;

use BlueSpice\ExtendedStatistics\Metrics\CollectionDay;
use BlueSpice\ExtendedStatistics\Metrics\IMetricCollector;
use BlueSpice\ExtendedStatistics\Metrics\Metric;
use MediaWiki\Language\Language;
use Wikimedia\Rdbms\IConnectionProvider;

class PageMetrics implements IMetricCollector {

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
		$namespaces = 0;
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'page_namespace', 'pages' => 'COUNT(*)' ] )
			->from( 'page' )
			->groupBy( 'page_namespace' )
			->caller( __METHOD__ )
			->fetchResultSet();
		foreach ( $res as $row ) {
			$namespace = (int)$row->page_namespace;
			$total += (int)$row->pages;
			$namespaces++;
			$metrics[] = new Metric(
				'pages.total', (int)$row->pages, Metric::DIMENSION_NAMESPACE,
				(string)$namespace, $this->getNamespaceLabel( $namespace )
			);
		}
		$metrics[] = new Metric( 'pages.total', $total );
		$metrics[] = new Metric( 'namespaces.total', $namespaces );

		$categorized = (int)$dbr->newSelectQueryBuilder()
			->select( 'COUNT(DISTINCT cl_from)' )
			->from( 'categorylinks' )
			->caller( __METHOD__ )
			->fetchField();
		$metrics[] = new Metric( 'pages.categorized', $categorized );
		$metrics[] = new Metric( 'pages.uncategorized', max( $total - $categorized, 0 ) );

		$new = 0;
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'page_namespace', 'pages' => 'COUNT(*)' ] )
			->from( 'revision' )
			->join( 'page', null, 'rev_page = page_id' )
			->where( [
				'rev_parent_id' => 0,
				$dbr->expr( 'rev_timestamp', '>=', $from ),
				$dbr->expr( 'rev_timestamp', '<=', $to ),
			] )
			->groupBy( 'page_namespace' )
			->caller( __METHOD__ )
			->fetchResultSet();
		foreach ( $res as $row ) {
			$namespace = (int)$row->page_namespace;
			$new += (int)$row->pages;
			$metrics[] = new Metric(
				'pages.new', (int)$row->pages, Metric::DIMENSION_NAMESPACE,
				(string)$namespace, $this->getNamespaceLabel( $namespace )
			);
		}
		$metrics[] = new Metric( 'pages.new', $new );

		return $metrics;
	}

	/**
	 * @param int $namespace
	 * @return string
	 */
	private function getNamespaceLabel( int $namespace ): string {
		$label = $this->contentLanguage->getFormattedNsText( $namespace );
		if ( $label === '' ) {
			$label = wfMessage( 'blanknamespace' )->inLanguage( $this->contentLanguage )->text();
		}
		return $label;
	}
}
