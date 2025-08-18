<?php

namespace BlueSpice\ExtendedStatistics\Rest;

use BlueSpice\ExtendedStatistics\Metrics\MetricReadFilter;
use BlueSpice\ExtendedStatistics\Metrics\MetricStore;
use DateTimeImmutable;
use DateTimeZone;
use MediaWiki\Config\ConfigFactory;
use MediaWiki\Rest\HttpException;
use MediaWiki\Rest\Response;
use MediaWiki\Rest\SimpleHandler;
use MediaWiki\User\User;
use MediaWiki\User\UserFactory;
use MediaWiki\User\UserIdentityLookup;
use MediaWiki\WikiMap\WikiMap;
use Wikimedia\ParamValidator\ParamValidator;

/**
 * Serves the collected daily metrics as flat JSON rows.
 *
 * The dashboard service (currently Grafana) authenticates with the static API key and passes
 * the login of the dashboard viewer as "dashboardUser". Only rows that viewer is allowed to see
 * are returned.
 */
class MetricsHandler extends SimpleHandler {

	private const DEFAULT_FROM = '-30d';

	/**
	 * @param MetricStore $store
	 * @param MetricReadFilter $readFilter
	 * @param ConfigFactory $configFactory
	 * @param UserFactory $userFactory
	 * @param UserIdentityLookup $userIdentityLookup
	 */
	public function __construct(
		private readonly MetricStore $store,
		private readonly MetricReadFilter $readFilter,
		private readonly ConfigFactory $configFactory,
		private readonly UserFactory $userFactory,
		private readonly UserIdentityLookup $userIdentityLookup
	) {
	}

	/**
	 * @return Response
	 * @throws HttpException
	 */
	public function execute() {
		$this->assertValidApiKey();

		$params = $this->getValidatedParams();
		$user = $this->getDashboardUser( $this->assertUnambiguousDashboardUser( $params['dashboardUser'] ) );
		$from = $this->parseDate( $params['from'] ?: self::DEFAULT_FROM );
		$to = $this->parseDate( $params['to'] ?: 'today' );

		$rows = $this->store->query(
			$from,
			$to,
			$params['metric'],
			$params['dimensionType'],
			$params['dimensionId'],
			$params['latest']
		);

		return $this->getResponseFactory()->createJson( $this->readFilter->filter( $rows, $user ) );
	}

	/**
	 * @throws HttpException
	 */
	private function assertValidApiKey(): void {
		$expected = (string)$this->configFactory->makeConfig( 'bsg' )->get( 'StatisticsApiKey' );
		$provided = '';
		$header = trim( $this->getRequest()->getHeaderLine( 'Authorization' ) );
		if ( preg_match( '/^ApiKey\s+(\S+)$/i', $header, $matches ) ) {
			$provided = $matches[1];
		}

		if ( $expected === '' || $provided === '' || !hash_equals( $expected, $provided ) ) {
			throw new HttpException( 'Invalid or missing API key', 401 );
		}
	}

	/**
	 * The dashboard service sets "dashboardUser" server-side and replaces any param of the same
	 * name a viewer adds to a query. PHP normalizes param names when filling $_GET though, e.g.
	 * it cuts "dashboardUser%00x" at the NUL byte, which would let a viewer override the value.
	 * So the raw query must contain exactly one param with exactly this name, matching $_GET.
	 *
	 * @param string $parsedValue Value of "dashboardUser" from $_GET
	 * @return string
	 * @throws HttpException
	 */
	private function assertUnambiguousDashboardUser( string $parsedValue ): string {
		$rawValues = [];
		foreach ( explode( '&', $this->getRequest()->getUri()->getQuery() ) as $pair ) {
			[ $name, $value ] = array_pad( explode( '=', $pair, 2 ), 2, '' );
			if ( urldecode( $name ) === 'dashboardUser' ) {
				$rawValues[] = urldecode( $value );
			}
		}

		if ( $rawValues !== [ $parsedValue ] ) {
			throw new HttpException( 'Ambiguous dashboardUser parameter', 400 );
		}
		return $parsedValue;
	}

	/**
	 * Resolve the login of the dashboard viewer, which is the "sub" claim set by
	 * StatisticsPayloadProvider. Grafana (the current dashboard service) lowercases logins,
	 * so the wiki ID is compared case-insensitively.
	 *
	 * @param string $dashboardUser Login as "<user ID>@<wiki ID>"
	 * @return User
	 * @throws HttpException
	 */
	private function getDashboardUser( string $dashboardUser ): User {
		if ( !preg_match( '/^(\d+)@(.+)$/', $dashboardUser, $matches ) ) {
			throw new HttpException( "Invalid dashboardUser, expected '<user ID>@<wiki ID>'", 400 );
		}

		// Users of one farm instance must not see the data of another one
		if ( strtolower( $matches[2] ) !== strtolower( WikiMap::getCurrentWikiId() ) ) {
			throw new HttpException( 'dashboardUser belongs to a different wiki', 403 );
		}

		$userId = (int)$matches[1];
		// User ID 0 is an anonymous user, who gets the data anonymous users can read
		if ( $userId === 0 ) {
			return $this->userFactory->newAnonymous();
		}

		$userIdentity = $this->userIdentityLookup->getUserIdentityByUserId( $userId );
		if ( !$userIdentity ) {
			throw new HttpException( 'dashboardUser does not exist', 403 );
		}

		return $this->userFactory->newFromUserIdentity( $userIdentity );
	}

	/**
	 * @param string $date Day as 'Y-m-d', 'today' or an offset like '-7d'
	 * @return string
	 * @throws HttpException
	 */
	private function parseDate( string $date ): string {
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return $date;
		}

		if ( preg_match( '/^-(\d+)d$/', $date, $matches ) ) {
			$expression = '-' . $matches[1] . ' days';
		} elseif ( $date === 'today' ) {
			$expression = 'today';
		} else {
			throw new HttpException(
				"Invalid date '$date', expected 'Y-m-d', 'today' or an offset like '-7d'", 400
			);
		}

		$timezone = new DateTimeZone( date_default_timezone_get() );
		return ( new DateTimeImmutable( $expression, $timezone ) )->format( 'Y-m-d' );
	}

	/**
	 * @inheritDoc
	 */
	public function getParamSettings() {
		return [
			'from' => [
				self::PARAM_SOURCE => 'query',
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_DEFAULT => '',
			],
			'to' => [
				self::PARAM_SOURCE => 'query',
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_DEFAULT => '',
			],
			'metric' => [
				self::PARAM_SOURCE => 'query',
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_ISMULTI => true,
				ParamValidator::PARAM_DEFAULT => '',
			],
			'dimensionType' => [
				self::PARAM_SOURCE => 'query',
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_REQUIRED => false,
			],
			'dimensionId' => [
				self::PARAM_SOURCE => 'query',
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_REQUIRED => false,
			],
			'latest' => [
				self::PARAM_SOURCE => 'query',
				ParamValidator::PARAM_TYPE => 'boolean',
				ParamValidator::PARAM_DEFAULT => false,
			],
			'dashboardUser' => [
				self::PARAM_SOURCE => 'query',
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_REQUIRED => true,
			],
		];
	}

	/**
	 * @inheritDoc
	 * Access is granted by the static API key only
	 */
	public function needsReadAccess() {
		return false;
	}

	/**
	 * @inheritDoc
	 */
	public function needsWriteAccess() {
		return false;
	}
}
