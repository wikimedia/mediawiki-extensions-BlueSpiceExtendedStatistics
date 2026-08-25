<?php

namespace BlueSpice\ExtendedStatistics\Metrics\Collector;

use BlueSpice\ExtendedStatistics\Metrics\CollectionDay;
use BlueSpice\ExtendedStatistics\Metrics\IMetricCollector;
use BlueSpice\ExtendedStatistics\Metrics\Metric;
use BlueSpice\ExtendedStatistics\Metrics\MetricStore;
use MediaWiki\Language\Language;
use MediaWiki\Title\TitleFactory;
use Wikimedia\Rdbms\IConnectionProvider;
use Wikimedia\Rdbms\IReadableDatabase;

/**
 * Page views, based on the `hit_counter` table of the HitCounters extension.
 *
 * `hit_counter` only holds the all-time view count per page, so the current counters are
 * stored as `views.counter` metrics and the daily `views` are the difference to the most
 * recently stored counters. Without such a baseline (first run), only the counters are stored.
 */
class ViewMetrics implements IMetricCollector {

	private const TABLE = 'hit_counter';
	public const COUNTER_METRIC = 'views.counter';
	private const BATCH_SIZE = 500;

	/**
	 * @param IConnectionProvider $connectionProvider
	 * @param Language $contentLanguage
	 * @param TitleFactory $titleFactory
	 */
	public function __construct(
		private readonly IConnectionProvider $connectionProvider,
		private readonly Language $contentLanguage,
		private readonly TitleFactory $titleFactory
	) {
	}

	/**
	 * @inheritDoc
	 */
	public function collect( CollectionDay $day ): array {
		$dbr = $this->connectionProvider->getReplicaDatabase();
		if ( !$dbr->tableExists( static::TABLE, __METHOD__ ) ) {
			return [];
		}

		$previous = $this->getPreviousCounters( $dbr, $day );

		$metrics = [];
		$viewsPerPage = [];
		$total = 0;
		$namespaces = [];
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'page_id' => 'p.page_id', 'p.page_namespace', 'p.page_title', 'hc.page_counter' ] )
			->from( static::TABLE, 'hc' )
			->join( 'page', 'p', 'p.page_id = hc.page_id' )
			->where( $dbr->expr( 'hc.page_counter', '>', 0 ) )
			->caller( __METHOD__ )
			->fetchResultSet();
		foreach ( $res as $row ) {
			$pageId = (int)$row->page_id;
			$counter = (int)$row->page_counter;
			$title = $this->titleFactory->makeTitle( (int)$row->page_namespace, $row->page_title );
			$label = $title->getPrefixedText();
			$metrics[] = new Metric(
				static::COUNTER_METRIC, $counter, Metric::DIMENSION_PAGE, (string)$pageId, $label
			);
			if ( $previous === null ) {
				continue;
			}

			// Counters can shrink, e.g. after a page has been deleted and restored
			$views = max( 0, $counter - ( $previous[$pageId] ?? 0 ) );
			if ( $views === 0 ) {
				continue;
			}
			$viewsPerPage[$pageId] = $views;
			$total += $views;
			$namespace = (int)$row->page_namespace;
			$namespaces[$namespace] = ( $namespaces[$namespace] ?? 0 ) + $views;
			$metrics[] = new Metric(
				'views', $views, Metric::DIMENSION_PAGE, (string)$pageId, $label
			);
		}

		if ( $previous === null ) {
			return $metrics;
		}

		$metrics[] = new Metric( 'views', $total );
		foreach ( $namespaces as $namespace => $views ) {
			$label = $this->contentLanguage->getFormattedNsText( $namespace );
			$metrics[] = new Metric(
				'views', $views, Metric::DIMENSION_NAMESPACE, (string)$namespace,
				$label === '' ? wfMessage( 'blanknamespace' )->text() : $label
			);
		}
		foreach ( $this->getCategoryViews( $dbr, $viewsPerPage ) as $category => $views ) {
			$category = (string)$category;
			$metrics[] = new Metric(
				'views', $views, Metric::DIMENSION_CATEGORY,
				$category, str_replace( '_', ' ', $category )
			);
		}

		return $metrics;
	}

	/**
	 * @param IReadableDatabase $dbr
	 * @param CollectionDay $day
	 * @return int[]|null Counters by page ID of the most recent day before the given one,
	 *  null if there are none
	 */
	private function getPreviousCounters( IReadableDatabase $dbr, CollectionDay $day ): ?array {
		$conds = [
			'sm_metric' => static::COUNTER_METRIC,
			'sm_dim_type' => Metric::DIMENSION_PAGE,
		];
		$date = $dbr->newSelectQueryBuilder()
			->select( 'MAX(sm_date)' )
			->from( MetricStore::TABLE )
			->where( $conds )
			->andWhere( $dbr->expr( 'sm_date', '<', $day->getDate() ) )
			->caller( __METHOD__ )
			->fetchField();
		if ( !$date ) {
			return null;
		}

		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'sm_dim_id', 'sm_value' ] )
			->from( MetricStore::TABLE )
			->where( $conds + [ 'sm_date' => $date ] )
			->caller( __METHOD__ )
			->fetchResultSet();
		$counters = [];
		foreach ( $res as $row ) {
			$counters[(int)$row->sm_dim_id] = (int)$row->sm_value;
		}
		return $counters;
	}

	/**
	 * @param IReadableDatabase $dbr
	 * @param int[] $viewsPerPage
	 * @return int[] Views by category DB key
	 */
	private function getCategoryViews( IReadableDatabase $dbr, array $viewsPerPage ): array {
		$categories = [];
		foreach ( array_chunk( array_keys( $viewsPerPage ), static::BATCH_SIZE ) as $pageIds ) {
			$res = $dbr->newSelectQueryBuilder()
				->select( [ 'cl_from', 'lt_title' ] )
				->from( 'categorylinks' )
				->join( 'linktarget', null, 'lt_id = cl_target_id' )
				->where( [ 'cl_from' => $pageIds ] )
				->caller( __METHOD__ )
				->fetchResultSet();
			foreach ( $res as $row ) {
				$categories[$row->lt_title] = ( $categories[$row->lt_title] ?? 0 )
					+ $viewsPerPage[(int)$row->cl_from];
			}
		}
		return $categories;
	}
}
