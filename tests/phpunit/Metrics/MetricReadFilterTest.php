<?php

namespace BlueSpice\ExtendedStatistics\Tests\Metrics;

use BlueSpice\ExtendedStatistics\Metrics\Metric;
use BlueSpice\ExtendedStatistics\Metrics\MetricReadFilter;
use MediaWiki\Permissions\PermissionManager;
use MediaWiki\Title\Title;
use MediaWiki\Title\TitleFactory;
use MediaWiki\User\User;
use PHPUnit\Framework\TestCase;
use Wikimedia\Rdbms\FakeResultWrapper;
use Wikimedia\Rdbms\IConnectionProvider;
use Wikimedia\Rdbms\IReadableDatabase;
use Wikimedia\Rdbms\SelectQueryBuilder;

/**
 * @covers \BlueSpice\ExtendedStatistics\Metrics\MetricReadFilter
 */
class MetricReadFilterTest extends TestCase {

	private const NS_RESTRICTED = 3000;

	/**
	 * @return void
	 */
	public function testFilter(): void {
		$queriedPageIds = null;
		$queryBuilder = $this->createMock( SelectQueryBuilder::class );
		$queryBuilder->method( 'select' )->willReturnSelf();
		$queryBuilder->method( 'from' )->willReturnSelf();
		$queryBuilder->method( 'caller' )->willReturnSelf();
		$queryBuilder->method( 'where' )->willReturnCallback(
			static function ( array $conds ) use ( $queryBuilder, &$queriedPageIds ) {
				$queriedPageIds = $conds['page_id'];
				return $queryBuilder;
			}
		);
		// Page 12 does not exist anymore
		$queryBuilder->method( 'fetchResultSet' )->willReturn( new FakeResultWrapper( [
			[ 'page_id' => 10, 'page_namespace' => NS_MAIN ],
			[ 'page_id' => 11, 'page_namespace' => self::NS_RESTRICTED ],
		] ) );

		$rows = [
			$this->makeRow( Metric::DIMENSION_NONE, '' ),
			$this->makeRow( Metric::DIMENSION_NAMESPACE, (string)NS_MAIN ),
			$this->makeRow( Metric::DIMENSION_NAMESPACE, (string)self::NS_RESTRICTED ),
			$this->makeRow( Metric::DIMENSION_PAGE, '10' ),
			$this->makeRow( Metric::DIMENSION_PAGE, '11' ),
			$this->makeRow( Metric::DIMENSION_PAGE, '12' ),
			$this->makeRow( Metric::DIMENSION_PAGE, '10' ),
			$this->makeRow( Metric::DIMENSION_CATEGORY, 'Foo' ),
			$this->makeRow( 'unknown', '1' ),
		];

		$filtered = $this->makeFilter( [ self::NS_RESTRICTED ], $queryBuilder )
			->filter( $rows, $this->createMock( User::class ) );

		$this->assertSame( [ 10, 11, 12 ], $queriedPageIds );
		$this->assertSame( [ $rows[0], $rows[1], $rows[3], $rows[6], $rows[7] ], $filtered );
	}

	/**
	 * @return void
	 */
	public function testFilterWithoutPageRows(): void {
		$rows = [
			$this->makeRow( Metric::DIMENSION_NONE, '' ),
			$this->makeRow( Metric::DIMENSION_NAMESPACE, (string)NS_MAIN ),
			$this->makeRow( Metric::DIMENSION_CATEGORY, 'Foo' ),
		];

		$filtered = $this->makeFilter( [ NS_CATEGORY ], null )
			->filter( $rows, $this->createMock( User::class ) );

		$this->assertSame( [ $rows[0], $rows[1] ], $filtered );
	}

	/**
	 * @param int[] $unreadableNamespaces
	 * @param SelectQueryBuilder|null $queryBuilder Null if no database query is expected
	 * @return MetricReadFilter
	 */
	private function makeFilter( array $unreadableNamespaces, ?SelectQueryBuilder $queryBuilder ): MetricReadFilter {
		$titleFactory = $this->createMock( TitleFactory::class );
		$titleFactory->method( 'makeTitle' )->willReturnCallback( function ( int $namespace ) {
			$title = $this->createMock( Title::class );
			$title->method( 'getNamespace' )->willReturn( $namespace );
			return $title;
		} );

		$permissionManager = $this->createMock( PermissionManager::class );
		$permissionManager->method( 'userCan' )->willReturnCallback(
			static function ( string $action, User $user, Title $title ) use ( $unreadableNamespaces ) {
				return $action === 'read' && !in_array( $title->getNamespace(), $unreadableNamespaces, true );
			}
		);

		$dbr = $this->createMock( IReadableDatabase::class );
		if ( $queryBuilder ) {
			$dbr->method( 'newSelectQueryBuilder' )->willReturn( $queryBuilder );
		} else {
			$dbr->expects( $this->never() )->method( 'newSelectQueryBuilder' );
		}
		$connectionProvider = $this->createMock( IConnectionProvider::class );
		$connectionProvider->method( 'getReplicaDatabase' )->willReturn( $dbr );

		return new MetricReadFilter( $permissionManager, $titleFactory, $connectionProvider );
	}

	/**
	 * @param string $dimensionType
	 * @param string $dimensionId
	 * @return array
	 */
	private function makeRow( string $dimensionType, string $dimensionId ): array {
		return [
			'date' => '2026-01-01',
			'metric' => 'views',
			'dimensionType' => $dimensionType,
			'dimensionId' => $dimensionId,
			'dimensionLabel' => $dimensionId,
			'value' => 1,
		];
	}
}
