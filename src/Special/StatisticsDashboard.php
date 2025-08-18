<?php

namespace BlueSpice\ExtendedStatistics\Special;

use BlueSpice\ExtendedStatistics\Metrics\Metric;
use BlueSpice\ExtendedStatistics\Metrics\MetricStore;
use BlueSpice\ExtendedStatistics\Payload\StatisticsPayloadProvider;
use DateTimeImmutable;
use DateTimeZone;
use MediaWiki\Config\ConfigFactory;
use MediaWiki\Exception\ErrorPageError;
use MediaWiki\Exception\PermissionsError;
use MediaWiki\Html\Html;
use MediaWiki\MainConfigNames;
use MediaWiki\Permissions\PermissionStatus;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\NamespaceInfo;
use MediaWiki\Title\Title;
use MediaWiki\Title\TitleFactory;
use MWStake\MediaWiki\Component\JWT\KeyManager;
use MWStake\MediaWiki\Component\JWT\TokenService;
use Wikimedia\Rdbms\IConnectionProvider;

/**
 * Statistics dashboard of the wiki or of a single page.
 *
 * The charts are panels of an external dashboard service, which are embedded as iframes.
 * The dashboard service is currently Grafana, so the iframe URLs follow Grafana conventions.
 */
class StatisticsDashboard extends SpecialPage {

	/**
	 * Array with default panels configuration.
	 * 'id' is used for creating 'iframe' src URLs.
	 * 'titleMessage' is shown as panel heading and used as 'iframe' title,
	 * 'iframeTitleMessage' sets the 'iframe' title of panels without heading.
	 *
	 * Other configuration is also used on the frontend.
	 *
	 * @var array
	 */
	private $panelsConfig = [
		'general' => [
			'namespaces_users_pages' => [
				'id' => 1,

				'supportsTimeRange' => false,
				'supportsNamespaces' => false,
				'supportsTitle' => false,

				'displayTimeRange' => false
			],
			'views_last_week' => [
				'id' => 2,

				'supportsTimeRange' => false,
				'supportsNamespaces' => false,
				'supportsTitle' => false,

				'displayTimeRange' => false
			],
			'views_previous_week' => [
				'id' => 3,

				'supportsTimeRange' => false,
				'supportsNamespaces' => false,
				'supportsTitle' => false,

				'displayTimeRange' => false
			],
			'edits_last_week' => [
				'id' => 4,

				'supportsTimeRange' => false,
				'supportsNamespaces' => false,
				'supportsTitle' => false,

				'displayTimeRange' => false
			],
			'edits_previous_week' => [
				'id' => 5,

				'supportsTimeRange' => false,
				'supportsNamespaces' => false,
				'supportsTitle' => false,

				'displayTimeRange' => false
			],
			'most_viewed_pages' => [
				'id' => 6,

				'supportsTimeRange' => true,
				'supportsNamespaces' => false,
				'supportsTitle' => false,

				'displayTimeRange' => true,

				'titleMessage' => 'bs-statistics-dashboard-most-viewed-heading-page'
			],
			'most_viewed_namespaces' => [
				'id' => 7,

				'supportsTimeRange' => true,
				'supportsNamespaces' => false,
				'supportsTitle' => false,

				'displayTimeRange' => true,

				'titleMessage' => 'bs-statistics-dashboard-most-viewed-heading-namespace'
			],
			'most_viewed_categories' => [
				'id' => 8,

				'supportsTimeRange' => true,
				'supportsNamespaces' => false,
				'supportsTitle' => false,

				'displayTimeRange' => true,

				'titleMessage' => 'bs-statistics-dashboard-most-viewed-heading-category'
			],
			'pages_per_namespace' => [
				'id' => 9,

				'supportsTimeRange' => true,
				'supportsNamespaces' => false,
				'supportsTitle' => false,

				'displayTimeRange' => true,

				'titleMessage' => 'bs-statistics-dashboard-content-statistics-pages-per-namespace'
			],
			'new_pages_per_namespace' => [
				'id' => 10,

				'supportsTimeRange' => true,
				'supportsNamespaces' => false,
				'supportsTitle' => false,

				'displayTimeRange' => true,

				'titleMessage' => 'bs-statistics-dashboard-content-statistics-new-pages-per-namespace'
			],
			'pages_in_categories' => [
				'id' => 11,

				'supportsTimeRange' => true,
				'supportsNamespaces' => false,
				'supportsTitle' => false,

				'displayTimeRange' => true,

				'titleMessage' => 'bs-statistics-dashboard-content-statistics-pages-in-categories'
			],
			'namespace_views' => [
				'id' => 12,

				'supportsTimeRange' => true,
				'supportsNamespaces' => true,
				'supportsTitle' => false,

				'displayTimeRange' => false,

				'iframeTitleMessage' => 'bs-statistics-dashboard-content-statistics-views-per-namespace'
			]
		],
		// TODO: Title dashboard panels are not ready yet in the dashboard service.
		// Fill that when they'll be ready
		'title' => []
	];

	/**
	 * Array with default parameters which are applied to any panel,
	 * when creating 'iframe' src URL for that panel.
	 * These are Grafana URL parameters, "var-*" set the dashboard variables.
	 *
	 * @var array
	 */
	private $panelDefaultParams = [
		// Custom parameters
		'var-period_days' => 30,
		'var-namespace_id' => 0,
		'var-page_id' => 1,

		// Visual parameters
		'theme' => 'light',
		'__feature.dashboardSceneSolo' => 'true',
		'hideLogo' => 'true',

		// Really not sure if we need that param for our case,
		// but it is always set by Grafana when embedding
		'timezone' => 'browser'
	];

	/**
	 * @var string|null
	 */
	private $baseUrl = null;

	/**
	 * @param TitleFactory $titleFactory
	 * @param ConfigFactory $configFactory
	 * @param NamespaceInfo $namespaceInfo
	 * @param IConnectionProvider $connectionProvider
	 * @param MetricStore $metricStore
	 * @param KeyManager $keyManager
	 * @param TokenService $tokenService
	 */
	public function __construct(
		private readonly TitleFactory $titleFactory,
		private readonly ConfigFactory $configFactory,
		private readonly NamespaceInfo $namespaceInfo,
		private readonly IConnectionProvider $connectionProvider,
		private readonly MetricStore $metricStore,
		private readonly KeyManager $keyManager,
		private readonly TokenService $tokenService
	) {
		// TODO: Add new dedicated permission for that special page
		parent::__construct( 'StatisticsDashboard' );
	}

	/**
	 * @inheritDoc
	 */
	public function getRestriction(): string {
		return 'edit';
	}

	/**
	 * @inheritDoc
	 */
	public function execute( $subPage ) {
		parent::execute( $subPage );

		$out = $this->getOutput();

		$this->baseUrl = $this->configFactory->makeConfig( 'bsg' )->get(
			'StatisticsDashboardBaseUrl'
		);

		if ( empty( $this->baseUrl ) ) {
			return;
		}

		$jwt = null;
		if ( $this->keyManager->isConfigured() ) {
			$jwt = $this->tokenService->mintForProfile( StatisticsPayloadProvider::PROFILE_NAME, $this->getUser() );
		}

		// `$subPage` variable stores argument which comes in URL after "<wiki_URL>/Special:StatisticsDashboard/"
		// For example, with such URL "<wiki_URL>/Special:StatisticsDashboard/Some%20title/Some%20subtitle"
		// `$subPage` will be "Some_title/Some_subtitle"
		// If there is no string after special page URL - `$subPage` is `null` or
		// `""` (depending if there is "/" in URL end).
		$titleObj = null;
		if ( $subPage !== null && $subPage !== '' ) {
			$titleObj = $this->titleFactory->newFromDBkey( $subPage );

			// Check read permission before existence, so that it is not revealed whether a page exists
			$status = PermissionStatus::newEmpty();
			if ( $titleObj && !$this->getAuthority()->authorizeRead( 'read', $titleObj, $status ) ) {
				throw new PermissionsError( 'read', $status );
			}

			if ( !$titleObj || !$titleObj->exists() ) {
				// TODO: Is that good approach, or warning box (as above) is better?
				throw new ErrorPageError(
					'bs-statistics-title-dashboard-nosuchpage',
					'bs-statistics-title-dashboard-nosuchpage-text'
				);
			}

			// For "title dashboard" output page title, as H2.
			$out->addHTML(
				Html::element( 'h2', [ 'id' => 'bs-statistics-dashboard-heading' ], $titleObj->getPrefixedText() )
			);

			$out->addHTML(
				Html::element( 'div', [ 'id' => 'bs-statistics-title-dashboard' ] )
			);

			$out->addJsConfigVars(
			'bsgExtendedStatisticsTitleHeader', $this->computeTitleHeaderStats( $titleObj )
			);
			$out->addJsConfigVars(
			'bsgExtendedStatisticsTitleWeeklyStats', $this->computeTitleWeeklyStats( $titleObj )
			);

			$panels = $this->makePanelsArray( 'title', $jwt );
		} else {
			// If that's general dashboard - just write "Wiki" in the heading.
			$out->addHTML(
				Html::element(
					'h2',
					[ 'id' => 'bs-statistics-dashboard-heading' ],
					$this->msg( 'bs-statistics-dashboard-heading' )->text()
				)
			);

			$out->addHTML(
				Html::element( 'div', [ 'id' => 'bs-statistics-dashboard' ] )
			);

			$panels = $this->makePanelsArray( 'general', $jwt );

			$out->addJsConfigVars( 'bsgExtendedStatisticsHeader', $this->computeHeaderStats() );
			$out->addJsConfigVars( 'bsgExtendedStatisticsWeeklyStats', $this->computeWeeklyStats() );
		}

		$out->addJsConfigVars(
			'bsgExtendedStatisticsPanels',
			$panels
		);

		$out->enableOOUI();
		$out->addModules( 'ext.bluespice.extendedstatistics.dashboard' );
	}

	/**
	 * @param string $key 'general' for panels of general dashboard, 'title' for panels of title dashboard
	 * @param string|null $jwt Signed JWT to embed in each iframe URL as auth_token, or null to omit
	 * @return array
	 */
	private function makePanelsArray( string $key, ?string $jwt = null ): array {
		$panels = [];

		// The dashboard service queries the REST API of the wiki that embeds the panel,
		// e.g. "/w/rest.php" or "/<farm instance>/rest.php"
		$restPath = $this->getConfig()->get( MainConfigNames::RestPath );

		// Construct panels array for general dashboard for the frontend
		foreach ( $this->panelsConfig[ $key ] as $panelName => $panelConfig ) {
			$iframeUrl = $this->baseUrl;
			foreach ( $this->panelDefaultParams as $paramName => $paramValue ) {
				$iframeUrl .= '&' . $paramName . '=' . $paramValue;
			}
			$iframeUrl .= '&var-api_path=' . rawurlencode( $restPath );

			// Add panel ID
			$iframeUrl .= '&panelId=' . 'panel-' . $panelConfig['id'];

			// Bake the JWT directly into the URL so the dashboard service can authenticate without cookies
			if ( $jwt !== null ) {
				$iframeUrl .= '&auth_token=' . urlencode( $jwt );
			}

			$panels[$panelName] = $panelConfig;

			$panels[$panelName]['iframeUrl'] = $iframeUrl;

			// No need to pass that to the frontend, we won't use it there
			unset( $panels[$panelName]['id'] );
		}

		return $panels;
	}

	/**
	 * Return counts for the dashboard header: content namespaces, articles, and users.
	 *
	 * @return array{namespaces: int, pages: int, users: int}
	 */
	private function computeHeaderStats(): array {
		$dbr = $this->connectionProvider->getReplicaDatabase();

		$pagesCount = $dbr->newSelectQueryBuilder()
			->select( 'COUNT(page_id)' )
			->from( 'page' )
			->caller( __METHOD__ )
			->fetchField();

		$usersCount = $dbr->newSelectQueryBuilder()
			->select( 'COUNT(user_id)' )
			->from( 'user' )
			->caller( __METHOD__ )
			->fetchField();

		return [
			'namespaces' => count( $this->namespaceInfo->getContentNamespaces() ),
			'pages' => $pagesCount,
			'users' => $usersCount,
		];
	}

	/**
	 * Return total view and edit counts for a specific page.
	 *
	 * Views are taken from the all-time counter in the hit_counter table of HitCounters.
	 * Edits are counted from the revision table.
	 *
	 * @param Title $titleObj
	 * @return array{views: int, edits: int}
	 */
	private function computeTitleHeaderStats( Title $titleObj ): array {
		$dbr = $this->connectionProvider->getReplicaDatabase();
		$pageId = $titleObj->getArticleID();

		$views = (int)$dbr->newSelectQueryBuilder()
			->select( 'page_counter' )
			->from( 'hit_counter' )
			->where( $dbr->expr( 'page_id', '=', $pageId ) )
			->caller( __METHOD__ )
			->fetchField();

		$edits = (int)$dbr->newSelectQueryBuilder()
			->select( 'COUNT(*)' )
			->from( 'revision' )
			->where( $dbr->expr( 'rev_page', '=', $pageId ) )
			->caller( __METHOD__ )
			->fetchField();

		return [
			'views' => $views,
			'edits' => $edits,
		];
	}

	/**
	 * Return view totals for a specific page for the last 7 days and the 7 days before that.
	 *
	 * Views are taken from the daily "views" metric of the page.
	 *
	 * @param Title $titleObj
	 * @return array{
	 *   views: array{lastWeek: int, previousWeek: int}
	 * }
	 */
	private function computeTitleWeeklyStats( Title $titleObj ): array {
		return [
			'views' => $this->computeWeeklyViews(
				Metric::DIMENSION_PAGE,
				(string)$titleObj->getArticleID()
			)
		];
	}

	/**
	 * Return edit and view totals for the last 7 days and the 7 days before that.
	 *
	 * Views are taken from the daily wiki-wide "views" metric.
	 * Edits are counted from the revision table.
	 *
	 * @return array{
	 *   views: array{lastWeek: int, previousWeek: int},
	 *   edits: array{lastWeek: int, previousWeek: int}
	 * }
	 */
	private function computeWeeklyStats(): array {
		$dbr = $this->connectionProvider->getReplicaDatabase();

		$now = time();
		$weekAgo = $dbr->timestamp( $now - 7 * 24 * 3600 );
		$twoWeeksAgo = $dbr->timestamp( $now - 14 * 24 * 3600 );

		$views = $this->computeWeeklyViews( Metric::DIMENSION_NONE );

		// Get weekly edits
		$lastWeekEdits = (int)$dbr->newSelectQueryBuilder()
			->select( 'COUNT(*)' )
			->from( 'revision' )
			->where(
				$dbr->expr( 'rev_timestamp', '>=', $weekAgo )
			)
			->caller( __METHOD__ )
			->fetchField();

		$previousWeekEdits = (int)$dbr->newSelectQueryBuilder()
			->select( 'COUNT(*)' )
			->from( 'revision' )
			->where(
				$dbr->expr( 'rev_timestamp', '>=', $twoWeeksAgo )
			)
			->andWhere(
				$dbr->expr( 'rev_timestamp', '<', $weekAgo )
			)
			->caller( __METHOD__ )
			->fetchField();

		return [
			'views' => $views,
			'edits' => [
				'lastWeek' => $lastWeekEdits,
				'previousWeek' => $previousWeekEdits,
			],
		];
	}

	/**
	 * Sum the daily "views" metric for the last 7 days and the 7 days before that.
	 *
	 * Uses the same ranges as the dashboard panels ("-7d" to today and "-14d" to "-8d").
	 * Metrics are collected for complete days only, so the current day has no data yet.
	 *
	 * @param string $dimensionType One of the Metric::DIMENSION_* constants,
	 *  Metric::DIMENSION_NONE for the wiki-wide totals
	 * @param string|null $dimensionId
	 * @return array{lastWeek: int, previousWeek: int}
	 */
	private function computeWeeklyViews( string $dimensionType, ?string $dimensionId = null ): array {
		$metricStore = $this->metricStore;

		// Metric dates are stored in the timezone of the wiki, see CollectionDay
		$today = new DateTimeImmutable( 'today', new DateTimeZone( date_default_timezone_get() ) );
		$daysAgo = static fn ( int $days ): string => $today->modify( "-$days days" )->format( 'Y-m-d' );

		$sumViews = static function ( string $from, string $to ) use (
			$metricStore, $dimensionType, $dimensionId
		): int {
			$rows = $metricStore->query( $from, $to, [ 'views' ], $dimensionType, $dimensionId );
			return array_sum( array_column( $rows, 'value' ) );
		};

		return [
			'lastWeek' => $sumViews( $daysAgo( 7 ), $daysAgo( 0 ) ),
			'previousWeek' => $sumViews( $daysAgo( 14 ), $daysAgo( 8 ) ),
		];
	}
}
