<?php

namespace BlueSpice\ExtendedStatistics\Metrics;

use MediaWiki\Permissions\PermissionManager;
use MediaWiki\Title\TitleFactory;
use MediaWiki\User\User;
use Wikimedia\Rdbms\IConnectionProvider;

/**
 * Removes metric rows that reveal content the user cannot read.
 *
 * Read permissions are checked per namespace, which matches the namespace based permission model
 * of BlueSpice. Restrictions on single pages are not taken into account.
 *
 * - Rows without dimension (wiki-wide totals) are always kept
 * - Namespace rows are kept if the user can read the namespace
 * - Page rows are kept if the page still exists and the user can read its namespace
 * - Category rows are kept if the user can read the category namespace
 * - Rows of any other dimension are removed, as it is unknown what they reveal
 */
class MetricReadFilter {

	private const PAGE_BATCH_SIZE = 500;

	/**
	 * @param PermissionManager $permissionManager
	 * @param TitleFactory $titleFactory
	 * @param IConnectionProvider $connectionProvider
	 */
	public function __construct(
		private readonly PermissionManager $permissionManager,
		private readonly TitleFactory $titleFactory,
		private readonly IConnectionProvider $connectionProvider
	) {
	}

	/**
	 * @param array[] $rows Rows as returned by MetricStore::query()
	 * @param User $user
	 * @return array[]
	 */
	public function filter( array $rows, User $user ): array {
		$pageNamespaces = $this->getPageNamespaces( $rows );

		$readableNamespaces = [];
		$canRead = function ( int $namespace ) use ( $user, &$readableNamespaces ): bool {
			$readableNamespaces[$namespace] ??= $this->permissionManager->userCan(
				'read',
				$user,
				$this->titleFactory->makeTitle( $namespace, 'Dummy' ),
				PermissionManager::RIGOR_FULL
			);
			return $readableNamespaces[$namespace];
		};

		$filtered = [];
		foreach ( $rows as $row ) {
			$visible = match ( $row['dimensionType'] ) {
				Metric::DIMENSION_NONE => true,
				Metric::DIMENSION_NAMESPACE => $canRead( (int)$row['dimensionId'] ),
				Metric::DIMENSION_PAGE => isset( $pageNamespaces[(int)$row['dimensionId']] )
					&& $canRead( $pageNamespaces[(int)$row['dimensionId']] ),
				Metric::DIMENSION_CATEGORY => $canRead( NS_CATEGORY ),
				default => false,
			};
			if ( $visible ) {
				$filtered[] = $row;
			}
		}

		return $filtered;
	}

	/**
	 * @param array[] $rows
	 * @return int[] Current namespace ID per page ID, for all pages of the rows that still exist
	 */
	private function getPageNamespaces( array $rows ): array {
		$pageIds = [];
		foreach ( $rows as $row ) {
			if ( $row['dimensionType'] === Metric::DIMENSION_PAGE ) {
				$pageIds[(int)$row['dimensionId']] = true;
			}
		}
		if ( !$pageIds ) {
			return [];
		}

		$dbr = $this->connectionProvider->getReplicaDatabase();
		$namespaces = [];
		foreach ( array_chunk( array_keys( $pageIds ), self::PAGE_BATCH_SIZE ) as $batch ) {
			$res = $dbr->newSelectQueryBuilder()
				->select( [ 'page_id', 'page_namespace' ] )
				->from( 'page' )
				->where( [ 'page_id' => $batch ] )
				->caller( __METHOD__ )
				->fetchResultSet();
			foreach ( $res as $page ) {
				$namespaces[(int)$page->page_id] = (int)$page->page_namespace;
			}
		}

		return $namespaces;
	}
}
